<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/employees.php';
require __DIR__ . '/../../src/idface.php';

require_perm('funcionarios');
$pdo = db();
$owner = is_owner();
$id = get_param('id');
$s = $pdo->prepare('SELECT * FROM employees WHERE id = ?');
$s->execute([$id]);
$emp = $s->fetch();
if (!$emp) back_with('error', 'Funcionário não encontrado.', '/admin/funcionarios.php');
$login = $pdo->prepare('SELECT * FROM users WHERE employee_id = ? LIMIT 1');
$login->execute([$id]);
$login = $login->fetch() ?: null;

switch (post_action()) {
    case null:
        break;

    case 'update': {
        $d = employee_input($owner);
        $sql = 'UPDATE employees SET name=?, position=?, job_title=?, cpf=?, email=?, phone=?, birth_date=?, hired_at=?, address=?, notes=?, updated_at=?';
        $args = [$d['name'], $d['position'], $d['job_title'], $d['cpf'], $d['email'], $d['phone'], $d['birth_date'], $d['hired_at'], $d['address'], $d['notes'], now()];
        if ($owner) {
            $sql .= ', salary_cents=?, permissions=?';
            array_push($args, $d['salary_cents'], $d['permissions']);
        }
        $args[] = $id;
        $pdo->prepare($sql . ' WHERE id=?')->execute($args);
        back_with('ok', 'Ficha atualizada.');
    }

    case 'toggle_active': {
        $pdo->prepare('UPDATE employees SET active = 1 - active, updated_at = ? WHERE id = ?')->execute([now(), $id]);
        back_with('ok', (int)$emp['active'] ? 'Funcionário desligado. O login dele deixa de funcionar.' : 'Funcionário reativado.');
    }

    case 'set_login': {
        if (!$owner) back_with('error', 'Só o gestor pode criar ou alterar logins.');
        $email = strtolower(post('login_email'));
        $password = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'Informe um e-mail válido.');
        if ((!$login || $password !== '') && mb_strlen($password) < 6) back_with('error', 'A senha precisa ter pelo menos 6 caracteres.');
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $chk->execute([$email, $login['id'] ?? '']);
        if ($chk->fetch()) back_with('error', 'Este e-mail já é usado por outro acesso.');
        if ($login) {
            $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $login['id']]);
            if ($password !== '') $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $login['id']]);
            back_with('ok', 'Login atualizado.');
        }
        $pdo->prepare('INSERT INTO users (id, email, password_hash, role, employee_id, active, created_at) VALUES (?, ?, ?, "staff", ?, 1, ?)')
            ->execute([uuid(), $email, password_hash($password, PASSWORD_DEFAULT), $id, now()]);
        back_with('ok', 'Login criado. Passe o e-mail e a senha para o funcionário.');
    }

    case 'toggle_login': {
        if (!$owner) back_with('error', 'Só o gestor pode alterar logins.');
        if ($login) $pdo->prepare('UPDATE users SET active = 1 - active WHERE id = ?')->execute([$login['id']]);
        back_with('ok', 'Acesso atualizado.');
    }

    case 'add_shift': {
        $days = array_map('intval', (array)($_POST['days'] ?? []));
        $start = post('start_time');
        $end = post('end_time');
        if (!$days) back_with('error', 'Escolha pelo menos um dia da semana.');
        if (!preg_match('/^\d{2}:\d{2}$/', $start) || !preg_match('/^\d{2}:\d{2}$/', $end)) back_with('error', 'Horário inválido.');
        $ins = $pdo->prepare('INSERT INTO employee_shifts (id, employee_id, weekday, start_time, end_time, label) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($days as $d) {
            if ($d >= 0 && $d <= 6) $ins->execute([uuid(), $id, $d, $start, $end, post('label') ?: null]);
        }
        back_with('ok', 'Turno(s) adicionado(s) à escala.');
    }

    case 'remove_shift': {
        $chk = $pdo->prepare('SELECT id FROM employee_shifts WHERE id = ? AND employee_id = ?');
        $chk->execute([post('shift_id'), $id]);
        if ($sh = $chk->fetchColumn()) sync_delete('employee_shifts', $sh);
        back_with('ok', 'Turno removido.');
    }

    default:
        back_with('error', 'Ação desconhecida.');
}

$shifts = $pdo->prepare('SELECT * FROM employee_shifts WHERE employee_id = ? ORDER BY weekday, start_time');
$shifts->execute([$id]);
$shifts = $shifts->fetchAll();
$hours = 0;
foreach ($shifts as $sh) {
    $diff = (strtotime($sh['end_time']) - strtotime($sh['start_time'])) / 3600;
    $hours += $diff < 0 ? $diff + 24 : $diff;
}
$perms = array_filter(explode(',', (string)$emp['permissions']));
$hid = fn(string $a) => csrf_field() . '<input type="hidden" name="action" value="' . h($a) . '">';

$GLOBALS['bf_nav'] = '/admin/funcionarios.php';
page_start($emp['name'], 'admin');
?>
<div class="page-head">
  <div><a class="back" href="/admin/funcionarios.php">← Funcionários</a><h1><?= h($emp['name']) ?></h1>
    <p><?= h(position_label($emp['position'])) ?><?= $emp['job_title'] ? ' · ' . h($emp['job_title']) : '' ?><?= $emp['hired_at'] ? ' · desde ' . date_br($emp['hired_at']) : '' ?></p></div>
  <div class="head-actions"><?= (int)$emp['active'] ? '<span class="badge badge-ok">Ativo</span>' : '<span class="badge badge-bad">Desligado</span>' ?></div>
</div>

<div class="cols">
  <div>
    <section class="panel">
      <h2>Ficha</h2>
      <form method="post"><?= $hid('update') ?>
        <?php employee_form($emp, $owner); ?>
        <div class="form-actions"><button class="btn btn-sm" type="submit">Salvar ficha</button></div>
      </form>
      <form method="post" class="form-actions" data-confirm="<?= (int)$emp['active'] ? 'Desligar este funcionário? O login dele deixa de funcionar.' : 'Reativar este funcionário?' ?>"><?= $hid('toggle_active') ?>
        <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$emp['active'] ? 'Desligar funcionário' : 'Reativar funcionário' ?></button></form>
    </section>
  </div>

  <div>
    <?= face_panel('employee', $emp, (int)$emp['active'] === 1) ?>

    <section class="panel">
      <div class="panel-head"><h2>Acesso ao sistema</h2><?= $login ? ((int)$login['active'] ? '<span class="badge badge-ok">Ativo</span>' : '<span class="badge badge-muted">Desativado</span>') : '<span class="badge badge-muted">Sem login</span>' ?></div>
      <?php if (!$owner): ?>
        <p class="muted">Só o gestor cria e altera os logins da equipe.</p>
      <?php else: ?>
        <form method="post"><?= $hid('set_login') ?>
          <label>E-mail de login <input type="email" name="login_email" value="<?= h($login['email'] ?? $emp['email']) ?>" required></label>
          <label style="margin-top:12px"><?= $login ? 'Nova senha (em branco mantém a atual)' : 'Senha' ?> <input type="password" name="password" minlength="6" autocomplete="new-password" <?= $login ? '' : 'required' ?>></label>
          <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('key') ?> <?= $login ? 'Salvar login' : 'Criar login' ?></button></div>
        </form>
        <?php if ($login): ?>
          <p class="hint" style="margin-top:10px">Último acesso: <?= $login['last_login_at'] ? h(date('d/m/Y H:i', strtotime($login['last_login_at']))) : 'nunca entrou' ?></p>
          <form method="post" class="form-actions"><?= $hid('toggle_login') ?><button class="btn btn-sm btn-ghost" type="submit"><?= (int)$login['active'] ? 'Desativar login' : 'Reativar login' ?></button></form>
        <?php endif; ?>
      <?php endif; ?>
      <p class="hint" style="margin-top:14px">Pode acessar: <?= $perms ? h(implode(', ', array_map(fn($p) => MODULES[$p] ?? $p, $perms))) : 'nenhuma área' ?>.</p>
    </section>

    <section class="panel">
      <div class="panel-head"><h2>Escala semanal</h2><span class="muted"><?= rtrim(rtrim(number_format($hours, 1, ',', ''), '0'), ',') ?>h por semana</span></div>
      <?php if (!$shifts): ?>
        <p class="muted">Nenhum turno cadastrado.</p>
      <?php else: ?>
        <div class="table-wrap"><table>
          <tbody><?php foreach ($shifts as $sh): ?>
            <tr><td><b><?= h(weekday_name((int)$sh['weekday'])) ?></b></td><td><?= h(substr($sh['start_time'], 0, 5)) ?> – <?= h(substr($sh['end_time'], 0, 5)) ?><?= $sh['label'] ? '<span class="sub">' . h($sh['label']) . '</span>' : '' ?></td>
                <td class="actions"><form method="post" class="inline-form"><?= $hid('remove_shift') ?><input type="hidden" name="shift_id" value="<?= h($sh['id']) ?>"><button class="btn btn-sm btn-ghost btn-icon" type="submit" title="Remover"><?= icon('trash') ?></button></form></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
      <h3 style="margin-top:20px">Adicionar turno</h3>
      <form method="post"><?= $hid('add_shift') ?>
        <div class="checks" style="grid-template-columns:repeat(auto-fill,minmax(90px,1fr))">
          <?php foreach ([1, 2, 3, 4, 5, 6, 0] as $d): ?><label class="check"><input type="checkbox" name="days[]" value="<?= $d ?>" <?= $d >= 1 && $d <= 5 ? 'checked' : '' ?>> <?= h(weekday_name($d, true)) ?></label><?php endforeach; ?>
        </div>
        <div class="form-grid" style="margin-top:12px">
          <label>Entrada <input type="time" name="start_time" value="06:00" required></label>
          <label>Saída <input type="time" name="end_time" value="14:00" required></label>
          <label class="full">Observação <input name="label" placeholder="Recepção, aulas de funcional..."></label>
        </div>
        <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('plus') ?> Adicionar</button></div>
      </form>
    </section>
  </div>
</div>
<?php page_end();

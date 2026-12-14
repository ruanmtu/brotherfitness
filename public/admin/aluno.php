<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';
require __DIR__ . '/../../src/idface.php';

$me = require_perm('alunos');
$pdo = db();
$id = get_param('id');
$stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$id]);
$student = $stmt->fetch();
if (!$student) back_with('error', 'Aluno não encontrado.', '/admin/alunos.php');

$login = $pdo->prepare('SELECT * FROM users WHERE student_id = ? LIMIT 1');
$login->execute([$id]);
$login = $login->fetch() ?: null;
$canMoney = can('financeiro');

switch (post_action()) {
    case null:
        break;

    case 'update': {
        $name = post('name');
        $email = strtolower(post('email')) ?: null;
        $birth = post('birth_date');
        if (mb_strlen($name) < 2) back_with('error', 'Informe o nome.');
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'E-mail inválido.');
        if ($birth !== '' && !valid_date($birth)) back_with('error', 'Data de nascimento inválida.');
        try {
            $pdo->prepare('UPDATE students SET name=?, cpf=?, email=?, phone=?, birth_date=?, address=?, emergency_contact=?, notes=?, updated_at=? WHERE id=?')
                ->execute([$name, post('cpf') ?: null, $email, post('phone') ?: null, $birth ?: null, post('address') ?: null,
                           post('emergency_contact') ?: null, post('notes') ?: null, now(), $id]);
        } catch (PDOException $e) {
            back_with('error', str_contains($e->getMessage(), 'Duplicate') ? 'CPF já cadastrado em outro aluno.' : 'Não foi possível salvar.');
        }
        back_with('ok', 'Dados atualizados.');
    }

    case 'toggle_active': {
        $pdo->prepare('UPDATE students SET active = 1 - active, updated_at = ? WHERE id = ?')->execute([now(), $id]);
        back_with('ok', (int)$student['active'] ? 'Cadastro desativado. A catraca fica bloqueada.' : 'Cadastro reativado.');
    }

    case 'set_login': {
        $email = strtolower(post('login_email'));
        $password = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'Informe um e-mail válido para o login.');
        if (!$login && mb_strlen($password) < 6) back_with('error', 'A senha precisa ter pelo menos 6 caracteres.');
        if ($password !== '' && mb_strlen($password) < 6) back_with('error', 'A senha precisa ter pelo menos 6 caracteres.');
        $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
        $chk->execute([$email, $login['id'] ?? '']);
        if ($chk->fetch()) back_with('error', 'Este e-mail já é usado por outro acesso.');
        if ($login) {
            $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $login['id']]);
            if ($password !== '') {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $login['id']]);
            }
            back_with('ok', $password !== '' ? 'Login atualizado com a nova senha.' : 'Login atualizado.');
        }
        $pdo->prepare('INSERT INTO users (id, email, password_hash, role, student_id, active, created_at) VALUES (?, ?, ?, "student", ?, 1, ?)')
            ->execute([uuid(), $email, password_hash($password, PASSWORD_DEFAULT), $id, now()]);
        back_with('ok', 'Acesso à área do aluno criado.');
    }

    case 'toggle_login': {
        if ($login) $pdo->prepare('UPDATE users SET active = 1 - active WHERE id = ?')->execute([$login['id']]);
        back_with('ok', 'Acesso à área do aluno atualizado.');
    }

    case 'new_membership': {
        $plan = find_plan(post('plan_id'));
        $start = post('start_date');
        if (!$plan) back_with('error', 'Plano não encontrado.');
        if (!valid_date($start)) back_with('error', 'Data de início inválida.');
        $pdo->beginTransaction();
        $end = create_membership($id, $plan, $start);
        $pdo->commit();
        back_with('ok', 'Matrícula criada até ' . date_br($end) . '.');
    }

    case 'block':
    case 'unblock': {
        $m = latest_membership($id);
        if (!$m) back_with('error', 'Aluno sem matrícula ativa.');
        $pdo->prepare('UPDATE memberships SET manual_block = ?, updated_at = ? WHERE id = ?')
            ->execute([$_POST['action'] === 'block' ? 1 : 0, now(), $m['id']]);
        back_with('ok', $_POST['action'] === 'block' ? 'Acesso bloqueado.' : 'Acesso liberado.');
    }

    case 'cancel_membership': {
        $pdo->prepare('UPDATE memberships SET cancelled = 1, updated_at = ? WHERE id = ? AND student_id = ?')
            ->execute([now(), post('membership_id'), $id]);
        back_with('ok', 'Matrícula cancelada.');
    }

    case 'add_payment': {
        if (!$canMoney) back_with('error', 'Sem permissão para o financeiro.');
        $amount = parse_money(post('amount'));
        $due = post('due_date');
        $m = latest_membership($id);
        if (!$m) back_with('error', 'Aluno sem matrícula.');
        if ($amount === null) back_with('error', 'Valor inválido.');
        if (!valid_date($due)) back_with('error', 'Vencimento inválido.');
        $pdo->prepare('INSERT INTO payments (id, membership_id, amount_cents, due_date, paid_at, method, updated_at) VALUES (?, ?, ?, ?, NULL, NULL, ?)')
            ->execute([uuid(), $m['id'], $amount, $due, now()]);
        back_with('ok', 'Mensalidade lançada.');
    }

    case 'pay': {
        if (!$canMoney) back_with('error', 'Sem permissão para o financeiro.');
        $method = post('method', 'dinheiro');
        if (!isset(PAYMENT_METHODS[$method])) $method = 'dinheiro';
        $s = $pdo->prepare('UPDATE payments p JOIN memberships m ON m.id = p.membership_id
                            SET p.paid_at = ?, p.method = ?, p.received_by = ?, p.updated_at = ?
                            WHERE p.id = ? AND p.paid_at IS NULL AND m.student_id = ?');
        $s->execute([now(), $method, $me['id'], now(), post('payment_id'), $id]);
        back_with($s->rowCount() ? 'ok' : 'error', $s->rowCount() ? 'Pagamento recebido.' : 'Mensalidade não encontrada ou já paga.');
    }

    case 'remove_payment': {
        if (!$canMoney) back_with('error', 'Sem permissão para o financeiro.');
        $s = $pdo->prepare('DELETE p FROM payments p JOIN memberships m ON m.id = p.membership_id
                            WHERE p.id = ? AND p.paid_at IS NULL AND m.student_id = ?');
        $s->execute([post('payment_id'), $id]);
        back_with('ok', 'Mensalidade removida.');
    }

    default:
        back_with('error', 'Ação desconhecida.');
}

$access = student_access($id);
$m = $access['membership'];
$plans = $pdo->query('SELECT id, name, price_cents, duration_days FROM plans WHERE active = 1 ORDER BY sort_order, price_cents')->fetchAll();
$hist = $pdo->prepare('SELECT m.*, p.name AS plan_name FROM memberships m JOIN plans p ON p.id = m.plan_id WHERE m.student_id = ? ORDER BY m.start_date DESC');
$hist->execute([$id]);
$hist = $hist->fetchAll();
$pays = $pdo->prepare('SELECT p.*, pl.name AS plan_name FROM payments p JOIN memberships m ON m.id = p.membership_id JOIN plans pl ON pl.id = m.plan_id
                       WHERE m.student_id = ? ORDER BY p.due_date DESC LIMIT 36');
$pays->execute([$id]);
$pays = $pays->fetchAll();
$events = $pdo->prepare('SELECT occurred_at, granted, reason, device_id FROM access_events WHERE student_id = ? ORDER BY occurred_at DESC LIMIT 15');
$events->execute([$id]);
$events = $events->fetchAll();

$GLOBALS['bf_nav'] = '/admin/alunos.php';
page_start($student['name'], 'admin');
$hid = fn(string $action) => csrf_field() . '<input type="hidden" name="action" value="' . h($action) . '">';
?>
<div class="page-head">
  <div><a class="back" href="/admin/alunos.php">← Alunos</a><h1><?= h($student['name']) ?></h1><p>Cadastrado em <?= date_br($student['created_at']) ?><?= $m ? ' · Plano ' . h($m['plan_name']) : '' ?></p></div>
  <div class="head-actions">
    <?php if ($m): ?>
      <?php if ((int)$m['manual_block']): ?>
        <form method="post" class="inline-form"><?= $hid('unblock') ?><button class="btn btn-ok" type="submit"><?= icon('check') ?> Desbloquear</button></form>
      <?php else: ?>
        <form method="post" class="inline-form" data-confirm="Bloquear o acesso deste aluno na catraca?"><?= $hid('block') ?><button class="btn btn-danger" type="submit"><?= icon('lock') ?> Bloquear acesso</button></form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<div class="status-hero <?= $access['granted'] ? 'ok' : 'bad' ?>">
  <span class="s-ico"><?= icon($access['granted'] ? 'check' : 'lock') ?></span>
  <div class="grow"><strong>Catraca <?= $access['granted'] ? 'liberada' : 'bloqueada' ?></strong><span>Situação: <?= h($access['label']) ?><?= $m ? ' · vigência até ' . date_br($m['end_date']) : '' ?></span></div>
  <?= status_badge($access['status']) ?>
</div>

<div class="cols">
  <div>
    <section class="panel">
      <div class="panel-head"><h2>Matrícula</h2></div>
      <?php if ($m): ?>
        <dl class="kv">
          <dt>Plano</dt><dd><?= h($m['plan_name']) ?> · <?= money((int)$m['price_cents']) ?></dd>
          <dt>Vigência</dt><dd><?= date_br($m['start_date']) ?> até <?= date_br($m['end_date']) ?></dd>
          <dt>Bloqueio manual</dt><dd><?= (int)$m['manual_block'] ? 'Sim' : 'Não' ?></dd>
        </dl>
        <form method="post" class="form-actions" data-confirm="Cancelar a matrícula atual?"><?= $hid('cancel_membership') ?><input type="hidden" name="membership_id" value="<?= h($m['id']) ?>"><button class="btn btn-sm btn-ghost" type="submit"><?= icon('x') ?> Cancelar matrícula</button></form>
      <?php else: ?>
        <p class="muted">Sem matrícula ativa.</p>
      <?php endif; ?>

      <h3 style="margin-top:22px"><?= $m ? 'Renovar ou nova matrícula' : 'Matricular' ?></h3>
      <?php if (!$plans): ?>
        <p class="muted">Cadastre um plano antes. <a href="/admin/planos.php">Ir para planos</a></p>
      <?php else: ?>
        <form method="post"><?= $hid('new_membership') ?>
          <div class="form-grid">
            <label>Plano
              <select name="plan_id" required><?php foreach ($plans as $p): ?><option value="<?= h($p['id']) ?>"><?= h($p['name']) ?> · <?= money((int)$p['price_cents']) ?></option><?php endforeach; ?></select>
            </label>
            <label>Início <input type="date" name="start_date" value="<?= h(renewal_start($id)) ?>" required></label>
          </div>
          <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('plus') ?> Matricular (gera a 1ª mensalidade)</button></div>
        </form>
      <?php endif; ?>
    </section>

    <section class="panel">
      <div class="panel-head"><h2>Mensalidades</h2></div>
      <?php if (!$pays): ?>
        <div class="empty"><?= icon('wallet') ?><div>Nenhuma mensalidade.</div></div>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Vencimento</th><th>Valor</th><th>Situação</th><?php if ($canMoney): ?><th></th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($pays as $p): ?>
            <tr>
              <td><?= date_br($p['due_date']) ?><span class="sub"><?= h($p['plan_name']) ?></span></td>
              <td><?= money((int)$p['amount_cents']) ?></td>
              <td><?php if ($p['paid_at']): ?><span class="badge badge-ok">Paga <?= date_br($p['paid_at']) ?></span><span class="sub"><?= h(method_label($p['method'])) ?></span>
                  <?php elseif ($p['due_date'] < today()): ?><span class="badge badge-bad">Vencida</span>
                  <?php else: ?><span class="badge badge-warn">Em aberto</span><?php endif; ?></td>
              <?php if ($canMoney): ?>
              <td class="actions">
                <?php if (!$p['paid_at']): ?>
                  <form method="post" class="inline-form" style="display:inline-flex;gap:6px"><?= $hid('pay') ?><input type="hidden" name="payment_id" value="<?= h($p['id']) ?>">
                    <select name="method" style="width:auto;padding:7px 10px"><?php foreach (PAYMENT_METHODS as $k => $l): if (in_array($k, ['online', 'manual'], true)) continue; ?><option value="<?= h($k) ?>"><?= h($l) ?></option><?php endforeach; ?></select>
                    <button class="btn btn-sm btn-ok" type="submit">Receber</button></form>
                  <form method="post" class="inline-form" data-confirm="Remover esta mensalidade em aberto?"><?= $hid('remove_payment') ?><input type="hidden" name="payment_id" value="<?= h($p['id']) ?>"><button class="btn btn-sm btn-ghost btn-icon" type="submit" title="Remover"><?= icon('trash') ?></button></form>
                <?php endif; ?>
              </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
      <?php if ($m && $canMoney): ?>
        <h3 style="margin-top:22px">Lançar mensalidade</h3>
        <form method="post"><?= $hid('add_payment') ?>
          <div class="form-grid">
            <label>Valor (R$) <input name="amount" value="<?= h(number_format((int)$m['price_cents'] / 100, 2, ',', '')) ?>" required></label>
            <label>Vencimento <input type="date" name="due_date" value="<?= today() ?>" required></label>
          </div>
          <div class="form-actions"><button class="btn btn-sm btn-ghost" type="submit"><?= icon('plus') ?> Lançar</button></div>
        </form>
      <?php endif; ?>
    </section>

    <?php if (count($hist) > 1): ?>
    <section class="panel">
      <h2>Histórico de matrículas</h2>
      <div class="table-wrap"><table>
        <thead><tr><th>Plano</th><th>Vigência</th><th>Situação</th></tr></thead>
        <tbody><?php foreach ($hist as $x): ?>
          <tr><td><?= h($x['plan_name']) ?></td><td><?= date_br($x['start_date']) ?> – <?= date_br($x['end_date']) ?></td>
              <td><?= (int)$x['cancelled'] ? '<span class="badge badge-muted">Cancelada</span>' : ($x['end_date'] < today() ? '<span class="badge badge-muted">Encerrada</span>' : '<span class="badge badge-ok">Vigente</span>') ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </section>
    <?php endif; ?>
  </div>

  <div>
    <section class="panel">
      <h2>Dados do aluno</h2>
      <form method="post"><?= $hid('update') ?>
        <div class="form-grid">
          <label class="full">Nome <input name="name" value="<?= h($student['name']) ?>" required></label>
          <label>CPF <input name="cpf" value="<?= h($student['cpf']) ?>"></label>
          <label>Nascimento <input type="date" name="birth_date" value="<?= h($student['birth_date']) ?>"></label>
          <label>Telefone <input name="phone" value="<?= h($student['phone']) ?>"></label>
          <label>E-mail <input type="email" name="email" value="<?= h($student['email']) ?>"></label>
          <label class="full">Endereço <input name="address" value="<?= h($student['address']) ?>"></label>
          <label class="full">Contato de emergência <input name="emergency_contact" value="<?= h($student['emergency_contact']) ?>"></label>
          <label class="full">Observações <textarea name="notes"><?= h($student['notes']) ?></textarea></label>
        </div>
        <div class="form-actions"><button class="btn btn-sm" type="submit">Salvar dados</button></div>
      </form>
      <form method="post" class="form-actions" data-confirm="<?= (int)$student['active'] ? 'Desativar o cadastro? A catraca fica bloqueada.' : 'Reativar o cadastro?' ?>"><?= $hid('toggle_active') ?>
        <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$student['active'] ? 'Desativar cadastro' : 'Reativar cadastro' ?></button>
      </form>
    </section>

    <?= face_panel('student', $student, $access['granted']) ?>

    <section class="panel">
      <div class="panel-head"><h2>Área do aluno</h2><?= $login ? ((int)$login['active'] ? '<span class="badge badge-ok">Acesso ativo</span>' : '<span class="badge badge-muted">Desativado</span>') : '<span class="badge badge-muted">Sem acesso</span>' ?></div>
      <form method="post"><?= $hid('set_login') ?>
        <div class="form-grid">
          <label class="full">E-mail de login <input type="email" name="login_email" value="<?= h($login['email'] ?? $student['email']) ?>" required></label>
          <label class="full"><?= $login ? 'Nova senha (deixe em branco para manter)' : 'Senha' ?> <input type="password" name="password" minlength="6" autocomplete="new-password" <?= $login ? '' : 'required' ?>></label>
        </div>
        <div class="form-actions">
          <button class="btn btn-sm" type="submit"><?= icon('key') ?> <?= $login ? 'Salvar login' : 'Criar acesso' ?></button>
        </div>
      </form>
      <?php if ($login): ?>
        <p class="hint" style="margin-top:10px">Último acesso: <?= $login['last_login_at'] ? h(date('d/m/Y H:i', strtotime($login['last_login_at']))) : 'nunca entrou' ?></p>
        <form method="post" class="form-actions"><?= $hid('toggle_login') ?><button class="btn btn-sm btn-ghost" type="submit"><?= (int)$login['active'] ? 'Desativar acesso' : 'Reativar acesso' ?></button></form>
      <?php endif; ?>
    </section>

    <section class="panel">
      <div class="panel-head"><h2>Últimos acessos</h2><?php if (can('acesso')): ?><a class="muted" href="/admin/acesso.php?q=<?= h(urlencode($student['name'])) ?>">Registrar entrada →</a><?php endif; ?></div>
      <?php if (!$events): ?>
        <div class="empty"><?= icon('door') ?><div>Nenhum acesso registrado.</div></div>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Data e hora</th><th>Resultado</th></tr></thead>
          <tbody><?php foreach ($events as $e): ?>
            <tr><td><?= h(date('d/m/Y H:i', strtotime($e['occurred_at']))) ?><span class="sub"><?= str_starts_with($e['device_id'], 'recepcao') ? 'Recepção' : 'Catraca' ?></span></td>
                <td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Liberado</span>' : '<span class="badge badge-bad">Negado</span>' ?><?= $e['reason'] ? '<span class="sub">' . h($e['reason']) . '</span>' : '' ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php page_end();

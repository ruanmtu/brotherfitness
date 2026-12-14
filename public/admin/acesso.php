<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';
require __DIR__ . '/../../src/idface.php';

$me = require_perm('acesso');
$pdo = db();
$newToken = null;

switch (post_action()) {
    case null:
        break;

    case 'checkin': {
        $sid = post('student_id');
        $acc = student_access($sid);
        $force = post('force') === '1';
        $q = post('q');
        $back = '/admin/acesso.php' . ($q !== '' ? '?q=' . urlencode($q) : '');
        $name = $pdo->prepare('SELECT name FROM students WHERE id = ?');
        $name->execute([$sid]);
        $name = $name->fetchColumn();
        if (!$name) back_with('error', 'Aluno não encontrado.', $back);
        if ($acc['granted']) {
            record_access($sid, true, 'recepcao', null, $me['id']);
            $turn = open_turnstile_if_configured();
            back_with('ok', "Entrada liberada: $name." . $turn, '/admin/acesso.php');
        }
        if ($force) {
            $why = post('reason') ?: 'Liberado pela recepção';
            record_access($sid, true, 'recepcao', 'Exceção: ' . mb_substr($why, 0, 48), $me['id']);
            $turn = open_turnstile_if_configured();
            back_with('ok', "Entrada liberada por exceção: $name." . $turn, '/admin/acesso.php');
        }
        record_access($sid, false, 'recepcao', $acc['label'], $me['id']);
        back_with('error', "Entrada negada: $name ({$acc['label']}).", $back);
    }

    case 'device_create': {
        if (!is_owner()) back_with('error', 'Só o gestor pode cadastrar dispositivos.');
        $name = post('name');
        if ($name === '') back_with('error', 'Dê um nome ao dispositivo.');
        $token = 'bf_' . bin2hex(random_bytes(24));
        $pdo->prepare('INSERT INTO access_devices (id, name, token_hash, active, created_at) VALUES (?, ?, ?, 1, ?)')
            ->execute([uuid(), $name, hash('sha256', $token), now()]);
        $_SESSION['new_device_token'] = $token;
        back_with('ok', 'Dispositivo cadastrado. Copie a chave abaixo agora: ela não aparece de novo.', '/admin/acesso.php#dispositivos');
    }

    case 'device_toggle': {
        if (!is_owner()) back_with('error', 'Só o gestor pode alterar dispositivos.');
        $pdo->prepare('UPDATE access_devices SET active = 1 - active WHERE id = ?')->execute([post('device_id')]);
        back_with('ok', 'Dispositivo atualizado.', '/admin/acesso.php#dispositivos');
    }

    case 'device_delete': {
        if (!is_owner()) back_with('error', 'Só o gestor pode remover dispositivos.');
        $pdo->prepare('DELETE FROM access_devices WHERE id = ?')->execute([post('device_id')]);
        back_with('ok', 'Dispositivo removido.', '/admin/acesso.php#dispositivos');
    }

    default:
        back_with('error', 'Ação desconhecida.');
}

$newToken = $_SESSION['new_device_token'] ?? null;
unset($_SESSION['new_device_token']);

$q = get_param('q');
$results = [];
if ($q !== '') {
    $ql = mb_strtolower($q);
    $digits = preg_replace('/\D/', '', $q);
    foreach (students_overview() as $r) {
        if (str_contains(mb_strtolower($r['name']), $ql) || ($digits !== '' && strlen($digits) >= 3 && str_contains(preg_replace('/\D/', '', (string)$r['cpf']), $digits))) {
            $results[] = $r;
            if (count($results) >= 12) break;
        }
    }
}

$day = get_param('dia', today());
if (!valid_date($day)) $day = today();
$log = $pdo->prepare('SELECT e.*, COALESCE(s.name, em.name, e.person_name) AS name, s.id AS sid FROM access_events e LEFT JOIN students s ON s.id = e.student_id LEFT JOIN employees em ON em.id = e.employee_id
                      WHERE e.occurred_at BETWEEN ? AND ? ORDER BY e.occurred_at DESC LIMIT 300');
$log->execute([$day . ' 00:00:00', $day . ' 23:59:59']);
$log = $log->fetchAll();
$granted = count(array_filter($log, fn($e) => (int)$e['granted']));
$people = count(array_unique(array_column(array_filter($log, fn($e) => (int)$e['granted'] && $e['student_id']), 'student_id')));
$devices = is_owner() ? $pdo->query('SELECT * FROM access_devices ORDER BY created_at')->fetchAll() : [];

page_start('Recepção', 'admin');
?>
<div class="page-head">
  <div><h1>Recepção</h1><p>Busque o aluno, confira a situação e registre a entrada.</p></div>
</div>

<div class="cols">
  <div>
    <section class="panel">
      <form method="get" class="checkin-search">
        <?= icon('search') ?>
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Nome ou CPF do aluno" autofocus autocomplete="off">
      </form>
      <?php if ($q !== '' && !$results): ?>
        <div class="empty"><?= icon('users') ?><div>Nenhum aluno encontrado para “<?= h($q) ?>”.</div></div>
      <?php endif; ?>
      <div class="result-list">
        <?php foreach ($results as $r): ?>
          <div class="result <?= $r['granted'] ? 'ok' : 'bad' ?>">
            <span class="avatar"><?= h(mb_strtoupper(mb_substr($r['name'], 0, 1))) ?></span>
            <div class="grow">
              <b><?= h($r['name']) ?></b>
              <span class="sub"><?= h($r['plan_name'] ?? 'Sem plano') ?><?= $r['end_date'] ? ' · até ' . date_br($r['end_date']) : '' ?></span>
            </div>
            <?= status_badge($r['status']) ?>
            <form method="post" class="inline-form" style="display:flex;gap:8px;flex-wrap:wrap">
              <?= csrf_field() ?><input type="hidden" name="action" value="checkin"><input type="hidden" name="student_id" value="<?= h($r['id']) ?>"><input type="hidden" name="q" value="<?= h($q) ?>">
              <?php if ($r['granted']): ?>
                <button class="btn btn-ok" type="submit"><?= icon('check') ?> Registrar entrada</button>
              <?php else: ?>
                <button class="btn btn-ghost" type="submit">Registrar tentativa</button>
                <button class="btn btn-danger" type="submit" name="force" value="1" onclick="var r=prompt('Motivo da liberação por exceção:','Pagamento na recepção');if(r===null)return false;this.form.reason.value=r;">Liberar exceção</button>
                <input type="hidden" name="reason" value="">
              <?php endif; ?>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="panel">
      <div class="panel-head">
        <h2>Registro do dia</h2>
        <form method="get" style="display:flex;gap:8px;align-items:center"><input type="date" name="dia" value="<?= h($day) ?>" style="width:auto" onchange="this.form.submit()"></form>
      </div>
      <?php if (!$log): ?>
        <div class="empty"><?= icon('door') ?><div>Nenhum registro em <?= date_br($day) ?>.</div></div>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Hora</th><th>Aluno</th><th>Origem</th><th>Resultado</th></tr></thead>
          <tbody><?php foreach ($log as $e): ?>
            <tr>
              <td><?= h(date('H:i', strtotime($e['occurred_at']))) ?></td>
              <td><?= $e['sid'] && can('alunos') ? '<a class="row-link" href="/admin/aluno.php?id=' . h($e['sid']) . '">' . h($e['name']) . '</a>' : h($e['name'] ?? 'Não identificado') ?></td>
              <td><?= str_starts_with($e['device_id'], 'recepcao') ? 'Recepção' : ($e['device_id'] === 'idface' ? 'Leitor facial' : 'Catraca') ?><?= $e['employee_id'] ? '<span class="sub">Funcionário</span>' : '' ?></td>
              <td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Liberado</span>' : '<span class="badge badge-bad">Negado</span>' ?><?= $e['reason'] ? '<span class="sub">' . h($e['reason']) . '</span>' : '' ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
    </section>
  </div>

  <div>
    <div class="kpis" style="grid-template-columns:1fr 1fr">
      <div class="kpi ok"><div class="k-ico"><?= icon('door') ?></div><div class="k-num"><?= $granted ?></div><div class="k-lbl">Entradas liberadas</div></div>
      <div class="kpi"><div class="k-ico"><?= icon('users') ?></div><div class="k-num"><?= $people ?></div><div class="k-lbl">Alunos diferentes</div></div>
    </div>

    <?php if (is_owner()): ?>
    <section class="panel" id="dispositivos">
      <div class="panel-head"><h2>Catraca e dispositivos</h2></div>
      <p class="hint">Cada catraca ou leitor recebe uma chave própria para consultar e registrar os acessos no sistema.</p>
      <?php if ($newToken): ?>
        <div class="token-box" id="tok"><?= h($newToken) ?></div>
        <div class="form-actions"><button class="btn btn-sm" type="button" data-copy="#tok">Copiar chave</button></div>
      <?php endif; ?>
      <?php if ($devices): ?>
        <div class="table-wrap" style="margin-top:14px"><table>
          <thead><tr><th>Dispositivo</th><th>Último contato</th><th></th></tr></thead>
          <tbody><?php foreach ($devices as $d): ?>
            <tr>
              <td><b><?= h($d['name']) ?></b><span class="sub"><?= (int)$d['active'] ? 'Ativo' : 'Desativado' ?></span></td>
              <td><?= $d['last_seen_at'] ? h(date('d/m H:i', strtotime($d['last_seen_at']))) : 'nunca' ?></td>
              <td class="actions">
                <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="device_toggle"><input type="hidden" name="device_id" value="<?= h($d['id']) ?>"><button class="btn btn-sm btn-ghost" type="submit"><?= (int)$d['active'] ? 'Desativar' : 'Ativar' ?></button></form>
                <form method="post" class="inline-form" data-confirm="Remover este dispositivo? A chave deixa de funcionar."><?= csrf_field() ?><input type="hidden" name="action" value="device_delete"><input type="hidden" name="device_id" value="<?= h($d['id']) ?>"><button class="btn btn-sm btn-ghost btn-icon" type="submit" title="Remover"><?= icon('trash') ?></button></form>
              </td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
      <?php endif; ?>
      <form method="post" style="margin-top:16px"><?= csrf_field() ?><input type="hidden" name="action" value="device_create">
        <label>Nome do dispositivo <input name="name" placeholder="Catraca da entrada" required></label>
        <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('cpu') ?> Gerar chave de acesso</button></div>
      </form>
      <p class="hint" style="margin-top:14px">Endereço da integração: <code>/api/catraca.php</code></p>
    </section>
    <?php endif; ?>
  </div>
</div>
<?php page_end();

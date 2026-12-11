<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

$user = require_role('student');
if (empty($user['student_id'])) {
    flash_set('error', 'Esta conta não está vinculada a um aluno.');
    redirect('/logout.php');
}

$stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$user['student_id']]);
$student = $stmt->fetch();
$access = student_access($user['student_id']);
$m = $access['membership'];

$events = db()->prepare('SELECT occurred_at, granted, reason FROM access_events WHERE student_id = ? ORDER BY occurred_at DESC LIMIT 15');
$events->execute([$user['student_id']]);
$events = $events->fetchAll();

page_start('Minha conta', 'aluno');
?>
<div class="page-head">
  <div>
    <div class="muted">Olá,</div>
    <h1><?= h($student['name'] ?? '') ?></h1>
  </div>
</div>

<div class="access-banner <?= $access['granted'] ? 'ok' : 'bad' ?>">
  <span class="dot"></span>
  <div>
    <strong>Catraca: <?= $access['granted'] ? 'liberada' : 'bloqueada' ?></strong>
    <span class="muted">Situação da matrícula: <?= h($access['label']) ?></span>
  </div>
</div>

<div class="detail">
  <div class="card">
    <h3>Minha matrícula</h3>
    <?php if ($m): ?>
      <dl class="kv">
        <dt>Plano</dt><dd><?= h($m['plan_name']) ?></dd>
        <dt>Início</dt><dd><?= date_br($m['start_date']) ?></dd>
        <dt>Vencimento</dt><dd><?= date_br($m['end_date']) ?></dd>
        <dt>Situação</dt><dd><?= status_badge($access['status']) ?></dd>
      </dl>
    <?php else: ?>
      <p class="muted">Você ainda não tem matrícula ativa. Fale com a recepção.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h3>Mensalidades</h3>
    <?php if (!$access['payments']): ?>
      <p class="muted">Nenhuma mensalidade registrada.</p>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Vencimento</th><th>Valor</th><th>Situação</th></tr></thead>
        <tbody>
        <?php foreach ($access['payments'] as $p): ?>
          <tr>
            <td><?= date_br($p['due_date']) ?></td>
            <td><?= money((int)$p['amount_cents']) ?></td>
            <td><?= $p['paid_at'] ? '<span class="badge badge-ok">Paga em ' . date_br($p['paid_at']) . '</span>' : '<span class="badge badge-bad">Em aberto</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </div>
</div>

<div class="card section-gap">
  <h3>Últimos acessos</h3>
  <?php if (!$events): ?>
    <p class="muted">Nenhum acesso registrado ainda.</p>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Data e hora</th><th>Resultado</th></tr></thead>
      <tbody>
      <?php foreach ($events as $e): ?>
        <tr>
          <td><?= h(date('d/m/Y H:i', strtotime($e['occurred_at']))) ?></td>
          <td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Entrada liberada</span>' : '<span class="badge badge-bad">Negado</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
<?php page_end();

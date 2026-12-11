<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

require_role('admin');
$id = (string)($_GET['id'] ?? '');
$stmt = db()->prepare('SELECT * FROM students WHERE id = ?');
$stmt->execute([$id]);
$student = $stmt->fetch();
if (!$student) {
    flash_set('error', 'Aluno não encontrado.');
    redirect('/admin/');
}

$access = student_access($id);
$m = $access['membership'];
$plans = db()->query('SELECT id, name, price_cents, duration_days FROM plans WHERE active = 1 ORDER BY price_cents')->fetchAll();
$events = db()->prepare('SELECT occurred_at, granted, reason FROM access_events WHERE student_id = ? ORDER BY occurred_at DESC LIMIT 20');
$events->execute([$id]);
$events = $events->fetchAll();
$back = '/admin/aluno.php?id=' . urlencode($id);

page_start($student['name'], 'admin');
?>
<div class="page-head">
  <div><a href="/admin/" class="muted">← Alunos</a><h1><?= h($student['name']) ?></h1></div>
  <?= status_badge($access['status']) ?>
</div>

<div class="access-banner <?= $access['granted'] ? 'ok' : 'bad' ?>">
  <span class="dot"></span>
  <div>
    <strong>Catraca: <?= $access['granted'] ? 'liberada' : 'bloqueada' ?></strong>
    <span class="muted">Situação: <?= h($access['label']) ?></span>
  </div>
</div>

<div class="detail">
  <div>
    <div class="card">
      <h3>Dados</h3>
      <dl class="kv">
        <dt>CPF</dt><dd><?= h($student['cpf'] ?? '—') ?></dd>
        <dt>E-mail</dt><dd><?= h($student['email'] ?? '—') ?></dd>
        <dt>Telefone</dt><dd><?= h($student['phone'] ?? '—') ?></dd>
        <dt>Cadastro</dt><dd><?= date_br($student['created_at']) ?></dd>
      </dl>
    </div>

    <div class="card section-gap">
      <h3>Matrícula</h3>
      <?php if ($m): ?>
        <dl class="kv">
          <dt>Plano</dt><dd><?= h($m['plan_name']) ?></dd>
          <dt>Vigência</dt><dd><?= date_br($m['start_date']) ?> até <?= date_br($m['end_date']) ?></dd>
          <dt>Bloqueio manual</dt><dd><?= (int)$m['manual_block'] ? 'Sim' : 'Não' ?></dd>
        </dl>
        <div class="section-gap" style="display:flex;gap:10px;flex-wrap:wrap">
          <?php if ((int)$m['manual_block']): ?>
            <form method="post" action="/admin/acao.php"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="student_id" value="<?= h($id) ?>"><input type="hidden" name="back" value="<?= h($back) ?>"><button class="btn btn-sm" type="submit">Desbloquear</button></form>
          <?php else: ?>
            <form method="post" action="/admin/acao.php"><?= csrf_field() ?><input type="hidden" name="action" value="block"><input type="hidden" name="student_id" value="<?= h($id) ?>"><input type="hidden" name="back" value="<?= h($back) ?>"><button class="btn btn-sm btn-danger" type="submit">Bloquear acesso</button></form>
          <?php endif; ?>
          <form method="post" action="/admin/acao.php" onsubmit="return confirm('Cancelar a matrícula?')"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_membership"><input type="hidden" name="membership_id" value="<?= h($m['id']) ?>"><input type="hidden" name="back" value="<?= h($back) ?>"><button class="btn btn-sm btn-ghost" type="submit">Cancelar matrícula</button></form>
        </div>
      <?php else: ?>
        <p class="muted">Sem matrícula ativa.</p>
      <?php endif; ?>

      <h3 class="section-gap">Nova matrícula</h3>
      <?php if (!$plans): ?>
        <p class="muted">Cadastre um plano antes. <a href="/admin/planos.php">Ir para planos</a></p>
      <?php else: ?>
        <form method="post" action="/admin/acao.php" class="stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="new_membership"><input type="hidden" name="student_id" value="<?= h($id) ?>"><input type="hidden" name="back" value="<?= h($back) ?>">
          <div class="row">
            <label>Plano
              <select name="plan_id" required>
                <?php foreach ($plans as $p): ?>
                  <option value="<?= h($p['id']) ?>"><?= h($p['name']) ?> · <?= money((int)$p['price_cents']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>Início <input type="date" name="start_date" value="<?= today() ?>" required></label>
          </div>
          <button class="btn btn-sm" type="submit">Matricular (gera a 1ª mensalidade)</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="card section-gap">
      <h3>Mensalidades</h3>
      <?php if (!$access['payments']): ?>
        <p class="muted">Nenhuma mensalidade.</p>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Vencimento</th><th>Valor</th><th>Situação</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($access['payments'] as $p): ?>
            <tr>
              <td><?= date_br($p['due_date']) ?></td>
              <td><?= money((int)$p['amount_cents']) ?></td>
              <td><?= $p['paid_at'] ? '<span class="badge badge-ok">Paga ' . date_br($p['paid_at']) . '</span>' : '<span class="badge badge-bad">Em aberto</span>' ?></td>
              <td class="actions">
                <?php if (!$p['paid_at']): ?>
                  <form method="post" action="/admin/acao.php"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="payment_id" value="<?= h($p['id']) ?>"><input type="hidden" name="back" value="<?= h($back) ?>"><button class="btn btn-sm" type="submit">Marcar como paga</button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>

      <?php if ($m): ?>
        <h3 class="section-gap">Lançar mensalidade</h3>
        <form method="post" action="/admin/acao.php" class="stack">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_payment"><input type="hidden" name="membership_id" value="<?= h($m['id']) ?>"><input type="hidden" name="back" value="<?= h($back) ?>">
          <div class="row">
            <label>Valor (R$) <input name="amount" placeholder="99,00" required></label>
            <label>Vencimento <input type="date" name="due_date" value="<?= today() ?>" required></label>
          </div>
          <button class="btn btn-sm btn-ghost" type="submit">Lançar</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div>
    <div class="card">
      <h3>Últimos acessos</h3>
      <?php if (!$events): ?>
        <p class="muted">Nenhum acesso registrado ainda. Os registros chegam pela recepção.</p>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Data e hora</th><th>Resultado</th></tr></thead>
          <tbody>
          <?php foreach ($events as $e): ?>
            <tr><td><?= h(date('d/m/Y H:i', strtotime($e['occurred_at']))) ?></td><td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Liberado</span>' : '<span class="badge badge-bad">Negado</span>' ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php page_end();

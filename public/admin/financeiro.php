<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

$me = require_perm('financeiro');
$pdo = db();

switch (post_action()) {
    case null:
        break;

    case 'pay': {
        $method = post('method', 'dinheiro');
        if (!isset(PAYMENT_METHODS[$method])) $method = 'dinheiro';
        $s = $pdo->prepare('UPDATE payments SET paid_at = ?, method = ?, received_by = ?, updated_at = ? WHERE id = ? AND paid_at IS NULL');
        $s->execute([now(), $method, $me['id'], now(), post('payment_id')]);
        back_with($s->rowCount() ? 'ok' : 'error', $s->rowCount() ? 'Pagamento recebido.' : 'Mensalidade não encontrada ou já paga.');
    }

    case 'approve': {
        $r = $pdo->prepare("SELECT * FROM plan_requests WHERE id = ? AND status = 'pendente'");
        $r->execute([post('request_id')]);
        $r = $r->fetch();
        if (!$r) back_with('error', 'Solicitação não encontrada.');
        $plan = find_plan($r['plan_id']);
        if (!$plan) back_with('error', 'O plano pedido não está mais ativo.');
        $start = post('start_date') ?: renewal_start($r['student_id']);
        if (!valid_date($start)) back_with('error', 'Data de início inválida.');
        $pdo->beginTransaction();
        $end = create_membership($r['student_id'], $plan, $start);
        $pdo->prepare("UPDATE plan_requests SET status = 'aprovado', resolved_at = ?, resolved_by = ? WHERE id = ?")->execute([now(), $me['id'], $r['id']]);
        $pdo->commit();
        back_with('ok', 'Solicitação aprovada. Nova matrícula até ' . date_br($end) . ', com a mensalidade lançada.');
    }

    case 'reject': {
        $pdo->prepare("UPDATE plan_requests SET status = 'recusado', resolved_at = ?, resolved_by = ? WHERE id = ? AND status = 'pendente'")
            ->execute([now(), $me['id'], post('request_id')]);
        back_with('ok', 'Solicitação recusada.');
    }

    default:
        back_with('error', 'Ação desconhecida.');
}

$tab = get_param('tab', 'vencidas');
$month = get_param('mes', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$mStart = $month . '-01';
$mEnd = date('Y-m-t', strtotime($mStart));

$base = 'SELECT p.*, s.id AS sid, s.name, pl.name AS plan_name FROM payments p
         JOIN memberships m ON m.id = p.membership_id JOIN students s ON s.id = m.student_id JOIN plans pl ON pl.id = m.plan_id';
$q = [
    'vencidas' => [$base . ' WHERE p.paid_at IS NULL AND p.due_date < ? ORDER BY p.due_date', [today()]],
    'aberto'   => [$base . ' WHERE p.paid_at IS NULL AND p.due_date >= ? ORDER BY p.due_date', [today()]],
    'pagas'    => [$base . ' WHERE p.paid_at BETWEEN ? AND ? ORDER BY p.paid_at DESC', [$mStart . ' 00:00:00', $mEnd . ' 23:59:59']],
];
$counts = [];
foreach ($q as $k => [$sql, $args]) {
    $s = $pdo->prepare(preg_replace('/^SELECT .*? FROM/s', 'SELECT COUNT(*) FROM', $sql));
    $s->execute($args);
    $counts[$k] = (int)$s->fetchColumn();
}
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM plan_requests WHERE status = 'pendente'")->fetchColumn();
if (!isset($q[$tab]) && $tab !== 'solicitacoes') $tab = 'vencidas';

$rows = [];
if (isset($q[$tab])) {
    $s = $pdo->prepare($q[$tab][0]);
    $s->execute($q[$tab][1]);
    $rows = $s->fetchAll();
}
$requests = [];
if ($tab === 'solicitacoes') {
    $requests = $pdo->query("SELECT r.*, s.name, p.name AS plan_name, p.price_cents, p.duration_days FROM plan_requests r
                             JOIN students s ON s.id = r.student_id JOIN plans p ON p.id = r.plan_id
                             ORDER BY r.status = 'pendente' DESC, r.created_at DESC LIMIT 60")->fetchAll();
}

$sum = function (string $sql, array $args) use ($pdo): int {
    $s = $pdo->prepare($sql);
    $s->execute($args);
    return (int)$s->fetchColumn();
};
$received = $sum('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE paid_at BETWEEN ? AND ?', [$mStart . ' 00:00:00', $mEnd . ' 23:59:59']);
$overdue = $sum('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE paid_at IS NULL AND due_date < ?', [today()]);
$open = $sum('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE paid_at IS NULL AND due_date BETWEEN ? AND ?', [today(), add_days(today(), 30)]);
$byMethod = $pdo->prepare('SELECT method, SUM(amount_cents) t FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY method ORDER BY t DESC');
$byMethod->execute([$mStart . ' 00:00:00', $mEnd . ' 23:59:59']);
$byMethod = $byMethod->fetchAll();

$months = ['', 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$monthLabel = $months[(int)substr($month, 5)] . ' de ' . substr($month, 0, 4);

page_start('Financeiro', 'admin');
?>
<div class="page-head">
  <div><h1>Financeiro</h1><p>Mensalidades, recebimentos e pedidos de plano.</p></div>
  <form method="get" class="head-actions"><input type="hidden" name="tab" value="<?= h($tab) ?>"><input type="month" name="mes" value="<?= h($month) ?>" style="width:auto" onchange="this.form.submit()"></form>
</div>

<div class="kpis">
  <div class="kpi ok"><div class="k-ico"><?= icon('money') ?></div><div class="k-num"><?= money($received) ?></div><div class="k-lbl">Recebido em <?= h($monthLabel) ?></div></div>
  <div class="kpi bad"><div class="k-ico"><?= icon('alert') ?></div><div class="k-num"><?= money($overdue) ?></div><div class="k-lbl">Vencido a receber</div></div>
  <div class="kpi warn"><div class="k-ico"><?= icon('calendar') ?></div><div class="k-num"><?= money($open) ?></div><div class="k-lbl">A vencer em 30 dias</div></div>
</div>

<div class="tabs">
  <a href="?tab=vencidas&mes=<?= h($month) ?>" class="<?= $tab === 'vencidas' ? 'on' : '' ?>">Vencidas<span class="count"><?= $counts['vencidas'] ?></span></a>
  <a href="?tab=aberto&mes=<?= h($month) ?>" class="<?= $tab === 'aberto' ? 'on' : '' ?>">A vencer<span class="count"><?= $counts['aberto'] ?></span></a>
  <a href="?tab=pagas&mes=<?= h($month) ?>" class="<?= $tab === 'pagas' ? 'on' : '' ?>">Pagas no mês<span class="count"><?= $counts['pagas'] ?></span></a>
  <a href="?tab=solicitacoes&mes=<?= h($month) ?>" class="<?= $tab === 'solicitacoes' ? 'on' : '' ?>">Solicitações<span class="count"><?= $pendingCount ?></span></a>
</div>

<div class="cols">
  <section class="panel">
    <?php if ($tab === 'solicitacoes'): ?>
      <?php if (!$requests): ?>
        <div class="empty"><?= icon('tag') ?><div>Nenhuma solicitação de plano.</div></div>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Aluno</th><th>Pedido</th><th>Situação</th><th></th></tr></thead>
          <tbody><?php foreach ($requests as $r): ?>
            <tr>
              <td><a class="row-link" href="/admin/aluno.php?id=<?= h($r['student_id']) ?>"><?= h($r['name']) ?></a><span class="sub"><?= h(date('d/m/Y H:i', strtotime($r['created_at']))) ?></span></td>
              <td class="wrap-cell"><?= $r['kind'] === 'troca' ? 'Troca para' : 'Renovar' ?> <b><?= h($r['plan_name']) ?></b> · <?= money((int)$r['price_cents']) ?><?= $r['note'] ? '<span class="sub">“' . h($r['note']) . '”</span>' : '' ?></td>
              <td><?= $r['status'] === 'pendente' ? '<span class="badge badge-warn">Pendente</span>' : ($r['status'] === 'aprovado' ? '<span class="badge badge-ok">Aprovado</span>' : '<span class="badge badge-muted">Recusado</span>') ?></td>
              <td class="actions">
                <?php if ($r['status'] === 'pendente'): ?>
                  <form method="post" class="inline-form" style="display:inline-flex;gap:6px;align-items:center"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="request_id" value="<?= h($r['id']) ?>">
                    <input type="date" name="start_date" value="<?= h(renewal_start($r['student_id'])) ?>" style="width:auto;padding:7px 10px" title="Início da nova matrícula">
                    <button class="btn btn-sm btn-ok" type="submit">Aprovar</button></form>
                  <form method="post" class="inline-form" data-confirm="Recusar esta solicitação?"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="request_id" value="<?= h($r['id']) ?>"><button class="btn btn-sm btn-ghost" type="submit">Recusar</button></form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <p class="hint" style="margin-top:12px">Ao aprovar, o sistema cria a nova matrícula e lança a mensalidade para receber.</p>
      <?php endif; ?>
    <?php elseif (!$rows): ?>
      <div class="empty"><?= icon('wallet') ?><div><?= $tab === 'pagas' ? 'Nenhum pagamento em ' . h($monthLabel) . '.' : 'Nada por aqui.' ?></div></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Aluno</th><th>Vencimento</th><th>Valor</th><th><?= $tab === 'pagas' ? 'Pago em' : '' ?></th></tr></thead>
        <tbody><?php foreach ($rows as $p): ?>
          <tr>
            <td><a class="row-link" href="/admin/aluno.php?id=<?= h($p['sid']) ?>"><?= h($p['name']) ?></a><span class="sub"><?= h($p['plan_name']) ?></span></td>
            <td><?= date_br($p['due_date']) ?><?php if (!$p['paid_at'] && $p['due_date'] < today()): ?><span class="sub" style="color:#ff8e8b"><?= (int)((strtotime(today()) - strtotime($p['due_date'])) / 86400) ?> dias de atraso</span><?php endif; ?></td>
            <td><b><?= money((int)$p['amount_cents']) ?></b></td>
            <td class="actions">
              <?php if ($p['paid_at']): ?>
                <?= h(date('d/m H:i', strtotime($p['paid_at']))) ?><span class="sub"><?= h(method_label($p['method'])) ?></span>
              <?php else: ?>
                <form method="post" class="inline-form" style="display:inline-flex;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="payment_id" value="<?= h($p['id']) ?>">
                  <select name="method" style="width:auto;padding:7px 10px"><?php foreach (PAYMENT_METHODS as $k => $l): if (in_array($k, ['online', 'manual'], true)) continue; ?><option value="<?= h($k) ?>"><?= h($l) ?></option><?php endforeach; ?></select>
                  <button class="btn btn-sm btn-ok" type="submit">Receber</button></form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>Recebido por forma de pagamento</h2>
    <p class="hint" style="margin:-8px 0 14px"><?= h($monthLabel) ?></p>
    <?php if (!$byMethod): ?>
      <div class="empty"><?= icon('money') ?><div>Sem recebimentos no mês.</div></div>
    <?php else: ?>
      <?php foreach ($byMethod as $b): $pct = $received ? round($b['t'] * 100 / $received) : 0; ?>
        <div style="margin-bottom:14px">
          <div style="display:flex;justify-content:space-between;font-size:.9rem"><span><?= h(method_label($b['method'])) ?></span><b><?= money((int)$b['t']) ?></b></div>
          <div style="height:8px;border-radius:8px;background:#0c0f14;margin-top:6px;overflow:hidden"><div style="height:100%;width:<?= $pct ?>%;background:linear-gradient(90deg,var(--blue-hi),var(--blue-dark))"></div></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>
<?php page_end();

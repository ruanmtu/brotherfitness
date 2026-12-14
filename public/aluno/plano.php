<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

[$u, $student] = student_me();
$sid = $student['id'];
$pdo = db();

switch (post_action()) {
    case null:
        break;
    case 'request': {
        $plan = find_plan(post('plan_id'));
        if (!$plan) back_with('error', 'Plano indisponível.');
        $dup = $pdo->prepare("SELECT 1 FROM plan_requests WHERE student_id = ? AND status = 'pendente'");
        $dup->execute([$sid]);
        if ($dup->fetch()) back_with('error', 'Você já tem um pedido aguardando a recepção. Cancele-o para fazer outro.');
        $cur = latest_membership($sid);
        $kind = $cur && $cur['plan_id'] === $plan['id'] ? 'renovacao' : 'troca';
        $pdo->prepare('INSERT INTO plan_requests (id, student_id, plan_id, kind, status, note, created_at) VALUES (?, ?, ?, ?, "pendente", ?, ?)')
            ->execute([uuid(), $sid, $plan['id'], $kind, mb_substr(post('note'), 0, 250) ?: null, now()]);
        back_with('ok', 'Pedido enviado! A recepção vai confirmar e lançar a mensalidade.');
    }
    case 'cancel_request': {
        $chk = $pdo->prepare("SELECT id FROM plan_requests WHERE id = ? AND student_id = ? AND status = 'pendente'");
        $chk->execute([post('request_id'), $sid]);
        if ($rq = $chk->fetchColumn()) sync_delete('plan_requests', $rq);
        back_with('ok', 'Pedido cancelado.');
    }
    default:
        back_with('error', 'Ação desconhecida.');
}

$access = student_access($sid);
$m = $access['membership'];
$pays = $pdo->prepare('SELECT p.*, pl.name AS plan_name FROM payments p JOIN memberships ms ON ms.id = p.membership_id JOIN plans pl ON pl.id = ms.plan_id
                       WHERE ms.student_id = ? ORDER BY p.due_date DESC LIMIT 24');
$pays->execute([$sid]);
$pays = $pays->fetchAll();
$plans = $pdo->query('SELECT * FROM plans WHERE active = 1 ORDER BY sort_order, price_cents')->fetchAll();
$reqs = $pdo->prepare('SELECT r.*, p.name AS plan_name FROM plan_requests r JOIN plans p ON p.id = r.plan_id WHERE r.student_id = ? ORDER BY r.created_at DESC LIMIT 5');
$reqs->execute([$sid]);
$reqs = $reqs->fetchAll();
$pending = array_filter($reqs, fn($r) => $r['status'] === 'pendente');
$defaults = site_content()['plans']['features'];

page_start('Meu plano', 'aluno');
?>
<div class="page-head"><div><h1>Meu plano</h1><p>Sua matrícula, mensalidades e renovação.</p></div></div>

<div class="cols">
  <div>
    <section class="panel">
      <div class="panel-head"><h2>Matrícula atual</h2><?= status_badge($access['status']) ?></div>
      <?php if ($m): ?>
        <div class="price-big"><?= h($m['plan_name']) ?></div>
        <dl class="kv" style="margin-top:16px">
          <dt>Valor</dt><dd><?= money((int)$m['price_cents']) ?></dd>
          <dt>Início</dt><dd><?= date_br($m['start_date']) ?></dd>
          <dt>Válido até</dt><dd><?= date_br($m['end_date']) ?></dd>
        </dl>
      <?php else: ?>
        <p class="muted">Você não tem um plano ativo. Escolha um abaixo e peça a matrícula.</p>
      <?php endif; ?>
    </section>

    <section class="panel">
      <h2>Mensalidades</h2>
      <?php if (!$pays): ?>
        <div class="empty"><?= icon('wallet') ?><div>Nenhuma mensalidade registrada.</div></div>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>Vencimento</th><th>Valor</th><th>Situação</th></tr></thead>
          <tbody><?php foreach ($pays as $p): ?>
            <tr><td><?= date_br($p['due_date']) ?><span class="sub"><?= h($p['plan_name']) ?></span></td><td><?= money((int)$p['amount_cents']) ?></td>
                <td><?php if ($p['paid_at']): ?><span class="badge badge-ok">Paga em <?= date_br($p['paid_at']) ?></span>
                    <?php elseif ($p['due_date'] < today()): ?><span class="badge badge-bad">Vencida</span>
                    <?php else: ?><span class="badge badge-warn">Em aberto</span><?php endif; ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <p class="hint" style="margin-top:12px">Pague na recepção em dinheiro, Pix ou cartão. A baixa aparece aqui na hora.</p>
      <?php endif; ?>
    </section>
  </div>

  <div>
    <section class="panel" id="renovar">
      <h2><?= $m ? 'Renovar ou trocar de plano' : 'Escolher um plano' ?></h2>
      <?php if ($pending): $r = reset($pending); ?>
        <div class="status-hero" style="margin-bottom:0">
          <span class="s-ico" style="background:var(--warn-tint);color:var(--warn-tx)"><?= icon('clock') ?></span>
          <div class="grow"><strong>Pedido em análise</strong><span><?= $r['kind'] === 'troca' ? 'Troca para' : 'Renovação do' ?> <?= h($r['plan_name']) ?>, enviado em <?= h(date('d/m H:i', strtotime($r['created_at']))) ?>.</span></div>
          <form method="post" data-confirm="Cancelar este pedido?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_request"><input type="hidden" name="request_id" value="<?= h($r['id']) ?>"><button class="btn btn-sm btn-ghost" type="submit">Cancelar</button></form>
        </div>
      <?php elseif (!$plans): ?>
        <p class="muted">Nenhum plano disponível no momento.</p>
      <?php else: ?>
        <div class="result-list" style="margin-top:0">
          <?php foreach ($plans as $p): $isCur = $m && $m['plan_id'] === $p['id']; ?>
            <div class="result" style="<?= $isCur ? 'border-color:rgba(86,168,242,.5)' : '' ?>">
              <div class="grow">
                <b><?= h($p['name']) ?></b><?= $isCur ? ' <span class="badge badge-ok">Seu plano</span>' : '' ?>
                <span class="sub"><?= money((int)$p['price_cents']) ?> · <?= (int)$p['duration_days'] ?> dias<?= $p['description'] ? ' · ' . h($p['description']) : '' ?></span>
              </div>
              <form method="post" class="inline-form" data-confirm="<?= $isCur ? 'Pedir a renovação do' : 'Pedir a troca para o' ?> plano <?= h($p['name']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="request"><input type="hidden" name="plan_id" value="<?= h($p['id']) ?>">
                <button class="btn btn-sm<?= $isCur ? '' : ' btn-outline' ?>" type="submit"><?= $isCur ? 'Renovar' : ($m ? 'Trocar' : 'Escolher') ?></button></form>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="hint" style="margin-top:12px">A recepção confirma o pedido e lança a mensalidade. O novo período começa quando o atual terminar.</p>
      <?php endif; ?>
    </section>

    <?php if ($reqs): ?>
    <section class="panel">
      <h2>Meus pedidos</h2>
      <div class="table-wrap"><table><tbody>
        <?php foreach ($reqs as $r): ?>
          <tr><td><?= h($r['plan_name']) ?><span class="sub"><?= h(date('d/m/Y', strtotime($r['created_at']))) ?></span></td>
              <td><?= $r['status'] === 'pendente' ? '<span class="badge badge-warn">Em análise</span>' : ($r['status'] === 'aprovado' ? '<span class="badge badge-ok">Aprovado</span>' : '<span class="badge badge-muted">Recusado</span>') ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>
</div>
<?php page_end();

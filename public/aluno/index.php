<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

[$u, $student] = student_me();
$sid = $student['id'];
$access = student_access($sid);
$m = $access['membership'];
$open = array_values(array_filter($access['payments'], fn($p) => !$p['paid_at']));
usort($open, fn($a, $b) => strcmp($a['due_date'], $b['due_date']));
$next = $open[0] ?? null;

$s = db()->prepare('SELECT COUNT(*) FROM access_events WHERE student_id = ? AND granted = 1 AND occurred_at >= ?');
$s->execute([$sid, date('Y-m-01') . ' 00:00:00']);
$monthVisits = (int)$s->fetchColumn();
$s = db()->prepare('SELECT occurred_at FROM access_events WHERE student_id = ? AND granted = 1 ORDER BY occurred_at DESC LIMIT 1');
$s->execute([$sid]);
$last = $s->fetchColumn();
$daysLeft = $m ? (int)((strtotime($m['end_date']) - strtotime(today())) / 86400) : null;
$videos = db()->query('SELECT * FROM videos WHERE active = 1 ORDER BY created_at DESC LIMIT 3')->fetchAll();
$first = explode(' ', $student['name'])[0];

page_start('Início', 'aluno');
?>
<div class="page-head"><div><h1>Olá, <?= h($first) ?>!</h1><p>Bom treino. Aqui está o resumo da sua matrícula.</p></div></div>

<div class="status-hero <?= $access['granted'] ? 'ok' : 'bad' ?>">
  <span class="s-ico"><?= icon($access['granted'] ? 'check' : 'lock') ?></span>
  <div class="grow">
    <strong><?= $access['granted'] ? 'Seu acesso está liberado' : 'Seu acesso está bloqueado' ?></strong>
    <span><?= $access['granted'] ? 'É só chegar e passar pela catraca.' : 'Situação: ' . h($access['label']) . '. Fale com a recepção ou veja seu plano.' ?></span>
  </div>
  <?php if (!$access['granted']): ?><a class="btn btn-sm" href="/aluno/plano.php">Ver meu plano</a><?php endif; ?>
</div>

<div class="kpis">
  <div class="kpi"><div class="k-ico"><?= icon('tag') ?></div><div class="k-num" style="font-size:1.7rem"><?= h($m['plan_name'] ?? '—') ?></div><div class="k-lbl"><?= $m ? 'Válido até ' . date_br($m['end_date']) : 'Sem plano ativo' ?></div></div>
  <div class="kpi <?= $daysLeft !== null && $daysLeft <= 7 ? 'warn' : '' ?>"><div class="k-ico"><?= icon('calendar') ?></div><div class="k-num"><?= $daysLeft === null ? '—' : max(0, $daysLeft) ?></div><div class="k-lbl">Dias restantes no plano</div></div>
  <div class="kpi <?= $next && $next['due_date'] < today() ? 'bad' : '' ?>"><div class="k-ico"><?= icon('wallet') ?></div><div class="k-num" style="font-size:1.7rem"><?= $next ? money((int)$next['amount_cents']) : 'Em dia' ?></div><div class="k-lbl"><?= $next ? ($next['due_date'] < today() ? 'Vencida em ' : 'Vence em ') . date_br($next['due_date']) : 'Nenhuma mensalidade em aberto' ?></div></div>
  <div class="kpi ok"><div class="k-ico"><?= icon('door') ?></div><div class="k-num"><?= $monthVisits ?></div><div class="k-lbl">Treinos neste mês<?= $last ? ' · último ' . h(date('d/m', strtotime($last))) : '' ?></div></div>
</div>

<?php if ($daysLeft !== null && $daysLeft <= 7): ?>
  <section class="panel" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin-bottom:20px">
    <div style="flex:1;min-width:220px"><h2 style="margin:0 0 4px">Seu plano está terminando</h2><p class="muted" style="margin:0">Renove agora para não ficar sem acesso.</p></div>
    <a class="btn" href="/aluno/plano.php#renovar">Renovar plano</a>
  </section>
<?php endif; ?>

<section class="panel">
  <div class="panel-head"><h2>Videoaulas recentes</h2><a class="muted" href="/aluno/videos.php">Ver todas →</a></div>
  <?php if (!$videos): ?>
    <div class="empty"><?= icon('play') ?><div>As videoaulas dos aparelhos vão aparecer aqui.</div></div>
  <?php else: ?>
    <div class="video-grid">
      <?php foreach ($videos as $v): ?>
        <article class="video-card">
          <button type="button" class="video-thumb" data-video="<?= h($v['youtube_id']) ?>" data-title="<?= h($v['title']) ?>" data-desc="<?= h($v['description']) ?>" style="background-image:url('https://i.ytimg.com/vi/<?= h($v['youtube_id']) ?>/hqdefault.jpg')" aria-label="Assistir <?= h($v['title']) ?>"><span class="play"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span></button>
          <div class="video-body"><span class="cat"><?= h($v['category'] ?: 'Treino') ?></span><h3><?= h($v['title']) ?></h3><?php if ($v['equipment']): ?><p><?= h($v['equipment']) ?></p><?php endif; ?></div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<div class="video-modal" id="video-modal" role="dialog" aria-modal="true">
  <div class="box"><div class="frame"></div><div class="meta"><div><h3></h3><p></p></div><button class="btn btn-sm btn-ghost close" type="button"><?= icon('x') ?> Fechar</button></div></div>
</div>
<?php page_end();

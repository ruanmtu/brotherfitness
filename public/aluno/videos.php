<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

student_me();
$videos = db()->query('SELECT * FROM videos WHERE active = 1 ORDER BY category, sort_order, title')->fetchAll();
$cats = array_values(array_unique(array_filter(array_column($videos, 'category'))));

page_start('Videoaulas', 'aluno');
?>
<div class="page-head"><div><h1>Videoaulas</h1><p>Aprenda a usar cada aparelho com a postura certa.</p></div></div>
<?php if (!$videos): ?>
  <section class="panel"><div class="empty"><?= icon('play') ?><div>Nenhuma videoaula publicada ainda.</div></div></section>
<?php else: ?>
  <?php if (count($cats) > 1): ?>
    <div class="tabs" data-filter-group="#vgrid">
      <button class="chip-btn on" type="button" data-filter="*">Todos</button>
      <?php foreach ($cats as $c): ?><button class="chip-btn" type="button" data-filter="<?= h($c) ?>"><?= h($c) ?></button><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="video-grid" id="vgrid">
    <?php foreach ($videos as $v): ?>
      <article class="video-card" data-cat="<?= h($v['category']) ?>">
        <button type="button" class="video-thumb" data-video="<?= h($v['youtube_id']) ?>" data-title="<?= h($v['title']) ?>" data-desc="<?= h($v['description']) ?>" style="background-image:url('https://i.ytimg.com/vi/<?= h($v['youtube_id']) ?>/hqdefault.jpg')" aria-label="Assistir <?= h($v['title']) ?>"><span class="play"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span></button>
        <div class="video-body">
          <span class="cat"><?= h($v['category'] ?: 'Treino') ?></span>
          <h3><?= h($v['title']) ?></h3>
          <?php if ($v['equipment']): ?><p><?= icon('dumbbell') ?> <?= h($v['equipment']) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<div class="video-modal" id="video-modal" role="dialog" aria-modal="true">
  <div class="box"><div class="frame"></div><div class="meta"><div><h3></h3><p></p></div><button class="btn btn-sm btn-ghost close" type="button"><?= icon('x') ?> Fechar</button></div></div>
</div>
<?php page_end();

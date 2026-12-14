<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$plans = db()->query('SELECT name, price_cents, duration_days, description, features, featured FROM plans WHERE active = 1 ORDER BY sort_order, price_cents')->fetchAll();
$c = site_content();
$gym = $c['gym'];
$wa = preg_replace('/\D/', '', (string)$gym['whatsapp']);
$contactHref = $wa !== '' ? 'https://wa.me/' . $wa : '#contato';
$lines = fn(string $t) => array_values(array_filter(array_map('trim', explode("\n", $t))));

page_start('Início', 'site');
?>
<section class="hero">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap hero-grid">
    <div class="hero-copy reveal">
      <div class="eyebrow"><?= h($c['hero']['eyebrow']) ?></div>
      <h1><?= h($c['hero']['title']) ?> <span class="hl"><?= h($c['hero']['title_hl']) ?></span></h1>
      <p class="lead"><?= h($c['hero']['lead']) ?></p>
      <div class="cta">
        <a class="btn btn-lg" href="#planos"><?= h($c['hero']['btn1']) ?> <?= icon('arrow') ?></a>
        <a class="btn btn-lg btn-outline" href="<?= h($contactHref) ?>"><?= h($c['hero']['btn2']) ?></a>
      </div>
      <dl class="hero-stats">
        <?php for ($i = 1; $i <= 3; $i++): if ($c['hero']["stat{$i}_v"] === '') continue; ?>
          <div><dt><?= h($c['hero']["stat{$i}_v"]) ?></dt><dd><?= h($c['hero']["stat{$i}_l"]) ?></dd></div>
        <?php endfor; ?>
      </dl>
    </div>
    <div class="hero-mark reveal" aria-hidden="true">
      <div class="mark-ring"></div>
      <img src="/assets/img/logo.svg" alt="" class="mark-logo" width="656" height="512">
      <?php if ($c['hero']['chip1_t'] !== ''): ?><div class="chip chip-a"><?= icon('face') ?><span><b><?= h($c['hero']['chip1_t']) ?></b><?= h($c['hero']['chip1_s']) ?></span></div><?php endif; ?>
      <?php if ($c['hero']['chip2_t'] !== ''): ?><div class="chip chip-b"><?= icon('clock') ?><span><b><?= h($c['hero']['chip2_t']) ?></b><?= h($c['hero']['chip2_s']) ?></span></div><?php endif; ?>
    </div>
  </div>
</section>

<?php $words = array_values(array_filter(array_map('trim', explode(',', $c['ticker']['words'])))); ?>
<?php if ($c['ticker']['show'] === '1' && $words): ?>
<div class="ticker" aria-hidden="true">
  <div class="ticker-track">
    <?php for ($i = 0; $i < (count($words) < 5 ? 4 : 2); $i++): foreach ($words as $w): ?><span><?= h($w) ?></span><?php endforeach; endfor; ?>
  </div>
</div>
<?php endif; ?>

<section class="block" id="sobre">
  <div class="wrap">
    <div class="section-head reveal">
      <div class="kicker"><?= h($c['about']['kicker']) ?></div>
      <h2><?= h($c['about']['title']) ?></h2>
      <p><?= h($c['about']['text']) ?></p>
    </div>
    <div class="features">
      <?php foreach (['dumbbell', 'face', 'clock', 'chart'] as $i => $ico): $n = $i + 1; if ($c['about']["f{$n}_t"] === '') continue; ?>
        <article class="feature reveal"><div class="f-ico"><?= icon($ico) ?></div><h3><?= h($c['about']["f{$n}_t"]) ?></h3><p><?= h($c['about']["f{$n}_p"]) ?></p></article>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php if ($c['steps']['show'] === '1'): ?>
<section class="block steps-block">
  <div class="wrap split">
    <div class="section-head reveal">
      <div class="kicker"><?= h($c['steps']['kicker']) ?></div>
      <h2><?= h($c['steps']['title']) ?></h2>
      <p><?= h($c['steps']['text']) ?></p>
      <a class="btn" href="<?= h($contactHref) ?>"><?= h($c['steps']['btn']) ?> <?= icon('arrow') ?></a>
    </div>
    <ol class="steps">
      <?php for ($i = 1; $i <= 3; $i++): if ($c['steps']["s{$i}_t"] === '') continue; ?>
        <li class="reveal"><span class="n">0<?= $i ?></span><div><h3><?= h($c['steps']["s{$i}_t"]) ?></h3><p><?= h($c['steps']["s{$i}_p"]) ?></p></div></li>
      <?php endfor; ?>
    </ol>
  </div>
</section>
<?php endif; ?>

<section class="block alt" id="planos">
  <div class="wrap">
    <div class="section-head center reveal">
      <div class="kicker"><?= h($c['plans']['kicker']) ?></div>
      <h2><?= h($c['plans']['title']) ?></h2>
      <p><?= h($c['plans']['text']) ?></p>
    </div>
    <?php if (!$plans): ?>
      <p class="muted center">Os planos serão publicados em breve. <a href="#contato">Fale com a gente</a> para saber os valores.</p>
    <?php else: ?>
      <?php
        $featured = array_search(1, array_map('intval', array_column($plans, 'featured')), true);
        if ($featured === false) $featured = count($plans) > 1 ? 1 : -1;
      ?>
      <div class="plans">
        <?php foreach ($plans as $i => $p): ?>
          <?php $days = (int)$p['duration_days']; $items = $lines($p['features'] ?: $c['plans']['features']); ?>
          <div class="plan reveal<?= $i === $featured ? ' featured' : '' ?>">
            <?php if ($i === $featured): ?><span class="tag">Mais escolhido</span><?php endif; ?>
            <h3><?= h($p['name']) ?></h3>
            <div class="price"><?= money((int)$p['price_cents']) ?><small>/ <?= $days === 30 ? 'mês' : h($days) . ' dias' ?></small></div>
            <?php if ($p['description']): ?><p class="plan-desc"><?= h($p['description']) ?></p><?php endif; ?>
            <ul>
              <?php foreach ($items as $it): ?><li><?= icon('check') ?><?= h($it) ?></li><?php endforeach; ?>
            </ul>
            <a class="btn btn-block<?= $i === $featured ? '' : ' btn-outline' ?>" href="<?= h($contactHref) ?>" data-track="plano" data-label="<?= h($p['name']) ?>"><?= h($c['plans']['btn']) ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="block" id="horarios">
  <div class="wrap info-grid">
    <div class="info-card reveal">
      <div class="kicker">Horários</div>
      <h2>Funcionamento</h2>
      <div class="hours"><?= icon('clock') ?><p><?= h($gym['hours']) ?></p></div>
      <p class="muted"><?= h($c['hours']['note']) ?></p>
      <a class="btn btn-block btn-outline" href="<?= h($contactHref) ?>"><?= h($c['hero']['btn2']) ?></a>
    </div>
    <div class="info-card reveal" id="contato">
      <div class="kicker">Contato</div>
      <h2>Venha conhecer</h2>
      <ul class="contact-list">
        <li><?= icon('pin') ?><div><b>Endereço</b><span><?= h($gym['address']) ?></span></div></li>
        <li><?= icon('phone') ?><div><b>Telefone</b><a href="tel:<?= h(preg_replace('/\D/', '', $gym['phone'])) ?>"><?= h($gym['phone']) ?></a></div></li>
        <li><?= icon('mail') ?><div><b>E-mail</b><a href="mailto:<?= h($gym['email']) ?>"><?= h($gym['email']) ?></a></div></li>
      </ul>
      <?php if ($wa !== ''): ?><a class="btn btn-block" href="https://wa.me/<?= h($wa) ?>">Chamar no WhatsApp</a><?php endif; ?>
    </div>
  </div>
</section>

<?php if ($c['cta']['show'] === '1'): ?>
<section class="final-cta">
  <div class="wrap reveal">
    <h2><?= h($c['cta']['title']) ?> <span class="hl"><?= h($c['cta']['title_hl']) ?></span></h2>
    <p><?= h($c['cta']['text']) ?></p>
    <div class="cta">
      <a class="btn btn-lg btn-light" href="#planos"><?= h($c['cta']['btn1']) ?></a>
      <a class="btn btn-lg btn-outline-light" href="/login.php"><?= h($c['cta']['btn2']) ?></a>
    </div>
  </div>
</section>
<?php endif; ?>
<?php
page_end();

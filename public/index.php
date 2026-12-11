<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$plans = db()->query('SELECT name, price_cents, duration_days FROM plans WHERE active = 1 ORDER BY price_cents')->fetchAll();
$gym = config()['gym'];

page_start('Início', 'site');
?>
<section class="hero">
  <div class="wrap">
    <?= logo_html('logo-hero') ?>
    <div class="eyebrow">Academia · Treino · Resultado</div>
    <h1>Treine onde a disciplina<br>encontra a força.</h1>
    <p class="lead">A Brother Fitness é uma academia para quem leva o treino a sério: equipamentos de alto nível, espaço de musculação e acompanhamento de perto, com acesso por reconhecimento facial 24 horas.</p>
    <div class="cta">
      <a class="btn" href="#planos">Conheça os planos</a>
      <a class="btn btn-outline" href="#contato">Fale com a gente</a>
    </div>
    <div class="stats-inline">
      <div><b>24h</b><span>Acesso facial</span></div>
      <div><b>Musculação</b><span>e treino funcional</span></div>
      <div><b>Área do aluno</b><span>Pagamentos e acessos</span></div>
    </div>
  </div>
</section>

<section class="block" id="sobre">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">Sobre a academia</div>
      <h2>Mais do que um espaço de treino</h2>
    </div>
    <div class="grid">
      <div class="card"><div class="icon">01</div><h3>Estrutura completa</h3><p>Musculação, área funcional e equipamentos revisados com frequência para o seu treino render mais e com segurança.</p></div>
      <div class="card"><div class="icon">24</div><h3>Acesso 24 horas</h3><p>Entre com o seu rosto a qualquer hora, dentro do horário que o seu plano permite.</p></div>
      <div class="card"><div class="icon">✓</div><h3>Acompanhamento</h3><p>Acompanhe sua mensalidade, seus pagamentos e seus acessos direto pela área do aluno.</p></div>
    </div>
  </div>
</section>

<section class="block alt" id="planos">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">Planos</div>
      <h2>Escolha o seu ritmo</h2>
    </div>
    <?php if (!$plans): ?>
      <p class="muted">Os planos serão publicados em breve.</p>
    <?php else: ?>
      <div class="grid">
        <?php foreach ($plans as $i => $p): ?>
          <div class="card plan <?= $i === 0 ? '' : ($i === 1 ? 'featured' : '') ?>">
            <?php if ($i === 1): ?><span class="tag">Mais escolhido</span><?php endif; ?>
            <h3><?= h($p['name']) ?></h3>
            <div class="price"><?= money((int)$p['price_cents']) ?> <small>/ <?= (int)$p['duration_days'] === 30 ? 'mês' : h($p['duration_days']) . ' dias' ?></small></div>
            <ul>
              <li>Acesso pela catraca com reconhecimento facial</li>
              <li>Área de musculação e treino funcional</li>
              <li>Acompanhamento pela área do aluno</li>
            </ul>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<section class="block" id="horarios">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">Horários</div>
      <h2>Funcionamento</h2>
    </div>
    <ul class="info-list"><li><b>Horário</b><?= h($gym['hours']) ?></li></ul>
  </div>
</section>

<section class="block alt" id="contato">
  <div class="wrap">
    <div class="section-head">
      <div class="kicker">Contato</div>
      <h2>Venha conhecer</h2>
    </div>
    <ul class="info-list">
      <li><b>Endereço</b><?= h($gym['address']) ?></li>
      <li><b>Telefone</b><?= h($gym['phone']) ?></li>
      <li><b>E-mail</b><a href="mailto:<?= h($gym['email']) ?>"><?= h($gym['email']) ?></a></li>
    </ul>
  </div>
</section>
<?php
page_end();

<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$plans = db()->query('SELECT name, price_cents, duration_days FROM plans WHERE active = 1 ORDER BY price_cents')->fetchAll();
$gym = config()['gym'];
$wa = preg_replace('/\D/', '', (string)($gym['whatsapp'] ?? ''));
$contactHref = $wa !== '' ? 'https://wa.me/' . $wa : '#contato';

page_start('Início', 'site');
?>
<section class="hero">
  <div class="hero-bg" aria-hidden="true"></div>
  <div class="wrap hero-grid">
    <div class="hero-copy reveal">
      <div class="eyebrow">Academia · Musculação · Funcional</div>
      <h1>Treine onde a disciplina <span class="hl">encontra a força.</span></h1>
      <p class="lead">Na Brother Fitness você treina com equipamentos de alto nível, espaço amplo de musculação e acompanhamento de perto, e entra com o seu rosto, a qualquer hora do dia.</p>
      <div class="cta">
        <a class="btn btn-lg" href="#planos">Ver planos <?= icon('arrow') ?></a>
        <a class="btn btn-lg btn-outline" href="<?= h($contactHref) ?>">Agende uma visita</a>
      </div>
      <dl class="hero-stats">
        <div><dt>24h</dt><dd>Acesso liberado</dd></div>
        <div><dt>100%</dt><dd>Entrada por reconhecimento facial</dd></div>
        <div><dt>Online</dt><dd>Mensalidade e acessos na área do aluno</dd></div>
      </dl>
    </div>
    <div class="hero-mark reveal" aria-hidden="true">
      <div class="mark-ring"></div>
      <img src="/assets/img/logo.svg" alt="" class="mark-logo" width="656" height="512">
      <div class="chip chip-a"><?= icon('face') ?><span><b>Acesso facial</b>Sem cartão, sem fila</span></div>
      <div class="chip chip-b"><?= icon('clock') ?><span><b>Aberto 24h</b>No horário do seu plano</span></div>
    </div>
  </div>
</section>

<div class="ticker" aria-hidden="true">
  <div class="ticker-track">
    <?php for ($i = 0; $i < 2; $i++): ?>
      <span>Força</span><span>Disciplina</span><span>Musculação</span><span>Funcional</span><span>Resultado</span><span>Irmandade</span><span>Constância</span><span>Evolução</span>
    <?php endfor; ?>
  </div>
</div>

<section class="block" id="sobre">
  <div class="wrap">
    <div class="section-head reveal">
      <div class="kicker">A academia</div>
      <h2>Mais do que um lugar para treinar</h2>
      <p>Estrutura pensada para quem leva o treino a sério, do primeiro dia até o próximo recorde.</p>
    </div>
    <div class="features">
      <article class="feature reveal"><div class="f-ico"><?= icon('dumbbell') ?></div><h3>Estrutura completa</h3><p>Musculação e área funcional com equipamentos revisados com frequência, para o treino render mais e com segurança.</p></article>
      <article class="feature reveal"><div class="f-ico"><?= icon('face') ?></div><h3>Entrada pelo rosto</h3><p>Catraca com reconhecimento facial: chegou, olhou, entrou. Sem cartão para esquecer em casa.</p></article>
      <article class="feature reveal"><div class="f-ico"><?= icon('clock') ?></div><h3>Treine no seu horário</h3><p>Acesso 24 horas, dentro do horário que o seu plano permite. A academia se encaixa na sua rotina.</p></article>
      <article class="feature reveal"><div class="f-ico"><?= icon('chart') ?></div><h3>Tudo na palma da mão</h3><p>Acompanhe mensalidade, pagamentos e histórico de acessos direto pela área do aluno.</p></article>
    </div>
  </div>
</section>

<section class="block steps-block">
  <div class="wrap split">
    <div class="section-head reveal">
      <div class="kicker">Como começar</div>
      <h2>Do primeiro contato ao primeiro treino em três passos</h2>
      <p>Sem burocracia. Você escolhe o plano, faz o cadastro na recepção e já sai treinando.</p>
      <a class="btn" href="<?= h($contactHref) ?>">Quero começar <?= icon('arrow') ?></a>
    </div>
    <ol class="steps">
      <li class="reveal"><span class="n">01</span><div><h3>Escolha o plano</h3><p>Veja as opções abaixo e escolha a que combina com o seu ritmo.</p></div></li>
      <li class="reveal"><span class="n">02</span><div><h3>Cadastre o rosto</h3><p>Na recepção registramos sua foto para liberar a catraca facial.</p></div></li>
      <li class="reveal"><span class="n">03</span><div><h3>Bora treinar</h3><p>Acesso liberado. Acompanhe tudo pela área do aluno.</p></div></li>
    </ol>
  </div>
</section>

<section class="block alt" id="planos">
  <div class="wrap">
    <div class="section-head center reveal">
      <div class="kicker">Planos</div>
      <h2>Escolha o seu ritmo</h2>
      <p>Todos os planos incluem acesso facial, musculação, área funcional e a área do aluno.</p>
    </div>
    <?php if (!$plans): ?>
      <p class="muted center">Os planos serão publicados em breve. <a href="#contato">Fale com a gente</a> para saber os valores.</p>
    <?php else: ?>
      <?php $featured = count($plans) > 1 ? 1 : -1; ?>
      <div class="plans">
        <?php foreach ($plans as $i => $p): ?>
          <?php $days = (int)$p['duration_days']; ?>
          <div class="plan reveal<?= $i === $featured ? ' featured' : '' ?>">
            <?php if ($i === $featured): ?><span class="tag">Mais escolhido</span><?php endif; ?>
            <h3><?= h($p['name']) ?></h3>
            <div class="price"><?= money((int)$p['price_cents']) ?><small>/ <?= $days === 30 ? 'mês' : h($days) . ' dias' ?></small></div>
            <ul>
              <li><?= icon('check') ?>Acesso pela catraca com reconhecimento facial</li>
              <li><?= icon('check') ?>Musculação e treino funcional</li>
              <li><?= icon('check') ?>Área do aluno com pagamentos e acessos</li>
            </ul>
            <a class="btn btn-block<?= $i === $featured ? '' : ' btn-outline' ?>" href="<?= h($contactHref) ?>">Assinar plano</a>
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
      <p class="muted">Com o acesso facial, você entra dentro do horário que o seu plano permite.</p>
      <a class="btn btn-block btn-outline" href="<?= h($contactHref) ?>">Agende uma visita</a>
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

<section class="final-cta">
  <div class="wrap reveal">
    <h2>Seu próximo treino começa <span class="hl">hoje.</span></h2>
    <p>Venha conhecer a estrutura da Brother Fitness e treine com quem leva a sério.</p>
    <div class="cta">
      <a class="btn btn-lg btn-light" href="#planos">Escolher meu plano</a>
      <a class="btn btn-lg btn-outline-light" href="/login.php">Já sou aluno</a>
    </div>
  </div>
</section>
<?php
page_end();

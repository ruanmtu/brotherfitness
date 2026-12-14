<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT * FROM users WHERE (email = ? OR username = ?) AND active = 1 LIMIT 1');
    $stmt->execute([$email, $email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash']) && is_local_node() && $user['role'] === 'student') {
        $error = 'Este painel é só para a gestão. Alunos acessam pelo site.';
    } elseif ($user && password_verify($password, $user['password_hash'])) {
        start_session_for($user);
        $me = auth_user();
        if ($me) {
            db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([now(), $user['id']]);
            redirect(home_for($me));
        }
        $_SESSION = [];
        $error = 'Este acesso está desativado. Fale com a recepção.';
    } else {
        $error = 'Login ou senha inválidos.';
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($me = auth_user())) {
    redirect(home_for($me));
}

$local = is_local_node();
page_start($local ? 'Gestão' : 'Entrar', 'site');
?>
<section class="login">
  <div class="login-bg" aria-hidden="true"></div>
  <div class="wrap login-grid">
    <aside class="login-side">
      <img src="/assets/img/logo.svg" alt="" class="login-mark" width="656" height="512">
      <?php if ($local): ?>
      <div class="eyebrow">Área da gestão</div>
      <h1>Bem-vindo de <span class="hl">volta.</span></h1>
      <p>Painel de gerenciamento da recepção. Funciona mesmo sem internet.</p>
      <ul class="login-perks">
        <li><span class="fi"><?= icon('face') ?></span>Catraca facial conectada</li>
        <li><span class="fi"><?= icon('chart') ?></span>Alunos, planos e pagamentos</li>
        <li><span class="fi"><?= icon('shield') ?></span>Sincroniza sozinho com a nuvem</li>
      </ul>
      <?php else: ?>
      <div class="eyebrow">Área do aluno e gestão</div>
      <h1>Bem-vindo de <span class="hl">volta.</span></h1>
      <p>Acompanhe sua mensalidade, pagamentos e acessos em um só lugar.</p>
      <ul class="login-perks">
        <li><span class="fi"><?= icon('chart') ?></span>Mensalidade e pagamentos em dia</li>
        <li><span class="fi"><?= icon('face') ?></span>Histórico de acessos pela catraca facial</li>
        <li><span class="fi"><?= icon('shield') ?></span>Acesso protegido e individual</li>
      </ul>
      <?php endif; ?>
    </aside>

    <div class="login-card">
      <div class="login-head">
        <a href="<?= $local ? '/login.php' : '/' ?>" class="brand-link login-logo-sm" aria-label="Brother Fitness"><?= logo_html() ?></a>
        <h2>Entrar</h2>
        <p><?= $local ? 'Use o mesmo e-mail (ou usuário) e senha do site.' : 'Aluno ou gestão: use o seu e-mail (ou usuário) e senha.' ?></p>
      </div>
      <?= flash_html() ?>
      <?php if ($error): ?>
        <div class="login-error" role="alert"><?= icon('alert') ?><span><?= h($error) ?></span></div>
      <?php endif; ?>
      <form method="post" class="login-form" novalidate>
        <?= csrf_field() ?>
        <label class="field">
          <span class="field-label">E-mail ou usuário</span>
          <span class="field-box"><?= icon('mail') ?>
            <input type="text" name="email" value="<?= h($_POST['email'] ?? '') ?>" placeholder="seuemail@exemplo.com" autocapitalize="none" spellcheck="false" autocomplete="username" required <?= $error ? '' : 'autofocus' ?>>
          </span>
        </label>
        <label class="field">
          <span class="field-label">Senha</span>
          <span class="field-box"><?= icon('lock') ?>
            <input type="password" name="password" id="password" placeholder="Sua senha" autocomplete="current-password" required <?= $error ? 'autofocus' : '' ?>>
            <button type="button" class="pw-toggle" aria-label="Mostrar senha" aria-pressed="false"><?= icon('eye') ?></button>
          </span>
        </label>
        <button class="btn btn-lg btn-block login-submit" type="submit">Entrar <?= icon('arrow') ?></button>
      </form>
      <?php if ($local): ?>
      <div class="login-foot">
        <p>Esqueceu a senha? Peça ao dono da academia para trocar em Funcionários.</p>
      </div>
      <?php else: ?>
      <div class="login-foot">
        <p>Esqueceu a senha? <a href="/#contato">Fale com a recepção</a></p>
        <p>Ainda não é aluno? <a href="/#planos">Conheça os planos</a></p>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>
<script>
document.querySelector('.pw-toggle').addEventListener('click', function () {
  var i = document.getElementById('password'), show = i.type === 'password';
  i.type = show ? 'text' : 'password';
  this.setAttribute('aria-pressed', show); this.setAttribute('aria-label', show ? 'Ocultar senha' : 'Mostrar senha');
  this.classList.toggle('on', show); i.focus();
});
</script>
<?php page_end();

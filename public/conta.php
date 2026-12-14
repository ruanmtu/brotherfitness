<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';
require __DIR__ . '/../src/account.php';

$u = require_login();
if (($action = post_action()) !== null) account_handle($u, $action);

$area = $u['role'] === 'student' ? 'aluno' : 'admin';
$dt = fn(?string $v): string => $v ? date('d/m/Y \à\s H:i', strtotime($v)) : '—';
page_start('Minha conta', $area);
?>
<div class="page-head"><div><h1>Minha conta</h1><p>Seus dados de perfil, acesso e segurança.</p></div></div>

<section class="panel account-hero">
  <?= avatar_html($u, 'avatar avatar-xl') ?>
  <div class="who">
    <b><?= h($u['display_name']) ?></b>
    <span><?= h($u['role_label']) ?> · <?= h($u['email']) ?><?= $u['username'] ? ' · @' . h($u['username']) : '' ?></span>
  </div>
</section>

<div class="cols-2">
  <section class="panel" id="perfil">
    <h2><?= icon('user') ?> Perfil</h2>
    <form method="post" enctype="multipart/form-data" class="avatar-form"><?= csrf_field() ?><input type="hidden" name="action" value="avatar">
      <?= avatar_html($u, 'avatar avatar-lg') ?>
      <div class="avatar-actions">
        <label class="btn btn-sm btn-ghost file-btn"><?= icon('camera') ?> <span>Escolher foto</span>
          <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-autosubmit></label>
        <?php if ($u['avatar_at']): ?>
          <button class="btn btn-sm btn-ghost" type="submit" name="action" value="avatar_remove" data-confirm-click="Remover a foto de perfil?"><?= icon('trash') ?> Remover</button>
        <?php endif; ?>
        <small class="muted">JPG, PNG ou WEBP. A foto é recortada em quadrado.</small>
      </div>
    </form>
    <form method="post" style="margin-top:22px"><?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <div class="form-grid">
        <label class="full">Nome exibido no sistema <input name="name" value="<?= h($u['display_name']) ?>" required maxlength="160" autocomplete="name"></label>
      </div>
      <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('check') ?> Salvar nome</button></div>
    </form>
  </section>

  <section class="panel" id="acesso">
    <h2><?= icon('login') ?> Dados de acesso</h2>
    <p class="muted" style="margin-top:-6px">Você pode entrar no sistema com o e-mail ou com o usuário.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="login">
      <div class="form-grid">
        <label class="full">E-mail <input type="email" name="email" value="<?= h($u['email']) ?>" required autocomplete="email"></label>
        <label class="full">Usuário <span class="input-prefix"><i>@</i><input name="username" value="<?= h($u['username']) ?>" placeholder="ex.: ruan.uchoa" pattern="[A-Za-z0-9._]{3,40}" maxlength="40" autocapitalize="none" spellcheck="false" autocomplete="username"></span></label>
        <label class="full">Senha atual (para confirmar) <input type="password" name="current" required autocomplete="current-password"></label>
      </div>
      <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('check') ?> Salvar acesso</button></div>
    </form>
  </section>

  <section class="panel" id="senha">
    <h2><?= icon('key') ?> Alterar senha</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
      <div class="form-grid">
        <label class="full">Senha atual <input type="password" name="current" required autocomplete="current-password"></label>
        <label>Nova senha <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
        <label>Repita a nova senha <input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
      </div>
      <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('key') ?> Alterar senha</button></div>
    </form>
  </section>

  <section class="panel" id="seguranca">
    <h2><?= icon('shield') ?> Segurança</h2>
    <dl class="kv">
      <dt>Último login</dt><dd><?= $dt($u['last_login_at']) ?></dd>
      <dt>Senha alterada em</dt><dd><?= $dt($u['password_changed_at']) ?></dd>
      <dt>Conta criada em</dt><dd><?= $dt($u['created_at']) ?></dd>
    </dl>
    <form method="post" style="margin-top:20px" data-confirm="Encerrar o login em todos os outros aparelhos? Você continua conectado aqui."><?= csrf_field() ?><input type="hidden" name="action" value="sessions">
      <p class="muted">Esqueceu o sistema aberto em outro computador ou celular? Encerre todos os outros acessos.</p>
      <button class="btn btn-sm btn-ghost" type="submit"><?= icon('logout') ?> Sair dos outros aparelhos</button>
    </form>
  </section>
</div>
<?php page_end();

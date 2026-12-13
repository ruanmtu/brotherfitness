<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';
require __DIR__ . '/../src/password.php';

$u = require_login();
if ($u['role'] === 'student') redirect('/aluno/perfil.php');
if (post_action() === 'password') handle_password_change($u);

page_start('Minha senha', 'admin');
?>
<div class="page-head"><div><h1>Minha conta</h1><p><?= h($u['display_name']) ?> · <?= h($u['role_label']) ?> · <?= h($u['email']) ?></p></div></div>
<section class="panel" style="max-width:620px">
  <h2>Alterar senha</h2>
  <?php password_form(); ?>
</section>
<?php page_end();

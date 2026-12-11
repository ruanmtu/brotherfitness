<?php
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/layout.php';

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? AND active = 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        $_SESSION['user'] = ['id' => $user['id'], 'email' => $user['email'],
            'role' => $user['role'], 'student_id' => $user['student_id']];
        redirect($user['role'] === 'admin' ? '/admin/' : '/aluno/');
    }
    $error = 'E-mail ou senha inválidos.';
}

page_start('Entrar', 'site');
?>
<div class="auth-wrap">
  <div class="auth-card">
    <a href="/" class="brand-link"><?= logo_html() ?></a>
    <h2 style="text-align:center;margin-top:14px">Entrar</h2>
    <p class="muted" style="text-align:center">Aluno ou gestão, use seu e-mail e senha.</p>
    <?php if ($error): ?><div class="flash flash-error"><?= h($error) ?></div><?php endif; ?>
    <form method="post" class="stack">
      <?= csrf_field() ?>
      <label>E-mail <input type="email" name="email" required autofocus></label>
      <label>Senha <input type="password" name="password" required></label>
      <button class="btn btn-block" type="submit">Entrar</button>
    </form>
  </div>
</div>
<?php page_end();

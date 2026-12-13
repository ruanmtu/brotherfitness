<?php
declare(strict_types=1);

/** Troca de senha do próprio usuário (gestão e aluno). */
function handle_password_change(array $u): void
{
    $cur = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $rep = (string)($_POST['repeat'] ?? '');
    $s = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $s->execute([$u['id']]);
    if (!password_verify($cur, (string)$s->fetchColumn())) back_with('error', 'A senha atual está incorreta.');
    if (mb_strlen($new) < 8) back_with('error', 'A nova senha precisa ter pelo menos 8 caracteres.');
    if ($new !== $rep) back_with('error', 'A confirmação não confere com a nova senha.');
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    back_with('ok', 'Senha alterada.');
}

function password_form(): void
{ ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="password">
    <div class="form-grid">
      <label class="full">Senha atual <input type="password" name="current" required autocomplete="current-password"></label>
      <label>Nova senha <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
      <label>Repita a nova senha <input type="password" name="repeat" required minlength="8" autocomplete="new-password"></label>
    </div>
    <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('key') ?> Alterar senha</button></div>
  </form>
<?php }

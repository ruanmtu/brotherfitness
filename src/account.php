<?php
declare(strict_types=1);

/** Minha conta: perfil, login, foto, senha e sessões do próprio usuário. */

function account_password_ok(array $u, string $password): bool
{
    $s = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $s->execute([$u['id']]);
    return password_verify($password, (string)$s->fetchColumn());
}

function account_handle(array $u, string $action): void
{
    switch ($action) {
        case 'profile': {
            $name = preg_replace('/\s+/', ' ', post('name'));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 160) back_with('error', 'Informe um nome válido.');
            if ($u['role'] === 'student' && $u['student_id']) {
                db()->prepare('UPDATE students SET name = ?, updated_at = ? WHERE id = ?')->execute([$name, now(), $u['student_id']]);
            } elseif ($u['role'] === 'staff' && $u['employee_id']) {
                db()->prepare('UPDATE employees SET name = ?, updated_at = ? WHERE id = ?')->execute([$name, now(), $u['employee_id']]);
            }
            db()->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, $u['id']]);
            back_with('ok', 'Nome atualizado.');
        }
        case 'login': {
            $email = mb_strtolower(post('email'));
            $username = mb_strtolower(post('username'));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'Informe um e-mail válido.');
            if ($username !== '' && !preg_match('/^[a-z0-9._]{3,40}$/', $username)) {
                back_with('error', 'O usuário deve ter de 3 a 40 caracteres: letras sem acento, números, ponto ou sublinhado.');
            }
            if ($username !== '' && str_contains($username, '@')) back_with('error', 'O usuário não pode conter @.');
            if (!account_password_ok($u, (string)($_POST['current'] ?? ''))) back_with('error', 'Senha atual incorreta. Nada foi alterado.');
            $s = db()->prepare('SELECT COUNT(*) FROM users WHERE id <> ? AND (email = ? OR email = ? OR (username IS NOT NULL AND (username = ? OR username = ?)))');
            $s->execute([$u['id'], $email, $username ?: $email, $email, $username ?: $email]);
            if ((int)$s->fetchColumn() > 0) back_with('error', 'Esse e-mail ou usuário já está em uso por outra conta.');
            db()->prepare('UPDATE users SET email = ?, username = ? WHERE id = ?')->execute([$email, $username ?: null, $u['id']]);
            $_SESSION['user']['email'] = $email;
            back_with('ok', 'Dados de acesso atualizados. Use o novo e-mail' . ($username ? ' ou o usuário' : '') . ' no próximo login.');
        }
        case 'password': {
            $new = (string)($_POST['new'] ?? '');
            if (!account_password_ok($u, (string)($_POST['current'] ?? ''))) back_with('error', 'A senha atual está incorreta.');
            if (mb_strlen($new) < 8) back_with('error', 'A nova senha precisa ter pelo menos 8 caracteres.');
            if ($new !== (string)($_POST['repeat'] ?? '')) back_with('error', 'A confirmação não confere com a nova senha.');
            db()->prepare('UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), now(), $u['id']]);
            back_with('ok', 'Senha alterada.');
        }
        case 'avatar':
            account_save_avatar($u);
        case 'avatar_remove':
            db()->prepare('DELETE FROM user_avatars WHERE user_id = ?')->execute([$u['id']]);
            db()->prepare('UPDATE users SET avatar_at = NULL WHERE id = ?')->execute([$u['id']]);
            back_with('ok', 'Foto removida.');
        case 'sessions': {
            // Invalida todos os logins abertos e mantém só este.
            db()->prepare('UPDATE users SET session_ver = session_ver + 1 WHERE id = ?')->execute([$u['id']]);
            $s = db()->prepare('SELECT * FROM users WHERE id = ?');
            $s->execute([$u['id']]);
            start_session_for($s->fetch());
            back_with('ok', 'Pronto: as sessões abertas em outros aparelhos foram encerradas.');
        }
        default:
            back_with('error', 'Ação desconhecida.');
    }
}

/** Recebe a foto, recorta em quadrado e reduz para 320px (fica guardada no banco, não se perde em deploy). */
function account_save_avatar(array $u): void
{
    $f = $_FILES['photo'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) back_with('error', 'Escolha uma foto.');
    if ($f['error'] !== UPLOAD_ERR_OK) back_with('error', 'Não foi possível enviar a foto (tamanho máximo do servidor excedido?).');
    if ($f['size'] > 8 * 1024 * 1024) back_with('error', 'A foto deve ter no máximo 8 MB.');
    $info = @getimagesize($f['tmp_name']);
    $mime = $info['mime'] ?? '';
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) back_with('error', 'Envie uma imagem JPG, PNG ou WEBP.');

    $data = null;
    $outMime = $mime;
    if (function_exists('imagecreatetruecolor')) {
        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($f['tmp_name']),
            'image/png'  => @imagecreatefrompng($f['tmp_name']),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
            'image/gif'  => @imagecreatefromgif($f['tmp_name']),
        };
        if (!$src) back_with('error', 'Não foi possível ler essa imagem.');
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) $src = imagerotate($src, $rot, 0);
        }
        $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
        $size = min(320, $side);
        $dst = imagecreatetruecolor($size, $size);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 16, 20, 27));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);
        ob_start();
        imagejpeg($dst, null, 86);
        $data = ob_get_clean();
        $outMime = 'image/jpeg';
    } else {
        if ($f['size'] > 1024 * 1024) back_with('error', 'Envie uma foto de até 1 MB.');
        $data = file_get_contents($f['tmp_name']);
    }
    db()->prepare('REPLACE INTO user_avatars (user_id, mime, data, updated_at) VALUES (?, ?, ?, ?)')
        ->execute([$u['id'], $outMime, $data, now()]);
    db()->prepare('UPDATE users SET avatar_at = ? WHERE id = ?')->execute([now(), $u['id']]);
    back_with('ok', 'Foto de perfil atualizada.');
}

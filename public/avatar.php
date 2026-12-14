<?php
require __DIR__ . '/../src/bootstrap.php';

// Foto de perfil: só para quem está logado no sistema.
if (!auth_user()) { http_response_code(403); exit; }
$s = db()->prepare('SELECT mime, data FROM user_avatars WHERE user_id = ?');
$s->execute([(string)($_GET['id'] ?? '')]);
$a = $s->fetch();
if (!$a) { http_response_code(404); exit; }
header('Content-Type: ' . $a['mime']);
header('Cache-Control: private, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
echo $a['data'];

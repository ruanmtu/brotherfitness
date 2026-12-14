<?php
// Roteador do servidor local (php -S): bloqueia a pasta app/ (configuração e código) e serve o resto normalmente.
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if (preg_match('~^/app(/|$)~i', $path) || str_contains($path, '..')) {
    http_response_code(403);
    exit('Acesso negado.');
}
// Painel da recepção é só gestão: página inicial do site e área do aluno levam ao login
if ($path === '/' || $path === '/index.php' || preg_match('~^/aluno(/|$)~', $path)) {
    header('Location: /login.php');
    exit;
}
return false;

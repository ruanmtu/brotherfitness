<?php
declare(strict_types=1);

/** Inicialização comum: configuração, banco, sessão e funções auxiliares. */

$config = require __DIR__ . '/../config.php';
date_default_timezone_set($config['timezone']);

/* Erro inesperado: registra em logs/php-erros.log. No PC da recepção também mostra o motivo na tela. */
set_exception_handler(function (Throwable $e): void {
    $msg = get_class($e) . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine();
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($dir . '/php-erros.log', date('c') . ' ' . ($_SERVER['REQUEST_URI'] ?? 'cli') . ' ' . $msg . "\n", FILE_APPEND);
    if (PHP_SAPI === 'cli') { fwrite(STDERR, $msg . "\n"); exit(1); }
    if (!headers_sent()) http_response_code(500);
    $local = (($GLOBALS['config']['node'] ?? 'cloud') === 'local');
    echo '<!doctype html><meta charset="utf-8"><title>Erro</title><body style="font-family:system-ui;background:#111;color:#eee;padding:40px">'
       . '<h1>Algo deu errado</h1><p>Tente de novo em instantes.</p>'
       . ($local ? '<pre style="white-space:pre-wrap;background:#222;padding:16px;border-radius:8px">' . htmlspecialchars($msg) . '</pre>'
                 . '<p>Tire um print desta tela e envie para o suporte.</p>' : '')
       . '</body>';
});

if (PHP_SAPI !== 'cli') {
    session_name('bfsess');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function config(): array
{
    global $config;
    return $config;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config()['db'];
        $pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        // Horário do banco em UTC: as marcas de sincronização (sync_at) ficam iguais na nuvem e no PC da recepção.
        $pdo->exec("SET time_zone = '+00:00'");
        require_once __DIR__ . '/migrate.php';
        migrate($pdo);
    }
    return $pdo;
}

/** Escapa texto para HTML. Use em toda saída de dados. */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function today(): string
{
    return date('Y-m-d');
}

function add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime("$date {$days} day"));
}

function money(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}

function date_br(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '—';
}

/** Converte "99,90" ou "99.90" em centavos. Devolve null se inválido. */
function parse_money(string $value): ?int
{
    $value = str_replace(['R$', ' '], '', $value);
    $value = str_replace(['.', ','], ['', '.'], $value);
    if (!is_numeric($value) || (float)$value < 0) return null;
    return (int)round((float)$value * 100);
}

function valid_date(?string $value): bool
{
    return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$value) && strtotime((string)$value) !== false;
}

/* ---------- Sessão, CSRF, mensagens e redirecionamento ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Toda ação POST passa por aqui. */
function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sessão expirada. Volte à página anterior e tente de novo.');
    }
}

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Usuário logado (guardado na sessão no login). */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/sync.php';
require_once __DIR__ . '/content.php';

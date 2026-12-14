<?php
declare(strict_types=1);

/**
 * Estatísticas do site público, sem cookies e sem guardar IP:
 * cada visitante vira um código anônimo que muda todo dia (hash de IP + navegador + data + segredo).
 */

function stats_is_bot(string $ua): bool
{
    return $ua === '' || (bool)preg_match('~bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|curl|wget|python|java/|go-http|headless|lighthouse|pingdom|uptime|monitor|scan~i', $ua);
}

/** Visitas da equipe (gestor e funcionários) não contam. */
function stats_should_track(): bool
{
    if (is_local_node()) return false;
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (stats_is_bot($ua)) return false;
    $purpose = strtolower((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''));
    if (str_contains($purpose, 'prefetch')) return false;
    $u = current_user();
    return !$u || ($u['role'] ?? '') === 'student';
}

function stats_visitor(): string
{
    $salt = setting_get('stats_salt');
    if (!$salt) {
        $salt = bin2hex(random_bytes(16));
        setting_set('stats_salt', $salt);
    }
    $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
    return substr(hash('sha256', $salt . '|' . today() . '|' . $ip . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
}

function stats_device(string $ua): string
{
    if (preg_match('~ipad|tablet|kindle|silk|(android(?!.*mobile))~i', $ua)) return 'tablet';
    if (preg_match('~mobi|iphone|ipod|android|phone~i', $ua)) return 'celular';
    return 'computador';
}

function stats_browser(string $ua): string
{
    foreach (['Instagram' => '~Instagram~', 'Facebook' => '~FBAN|FBAV~', 'Samsung' => '~SamsungBrowser~', 'Edge' => '~Edg/~',
              'Opera' => '~OPR/|Opera~', 'Chrome' => '~Chrome|CriOS~', 'Firefox' => '~Firefox|FxiOS~', 'Safari' => '~Safari~'] as $n => $re) {
        if (preg_match($re, $ua)) return $n;
    }
    return 'Outro';
}

/** De onde o visitante veio: utm_source, ou o site que mandou o link. */
function stats_source(?string &$refHost): string
{
    $refHost = null;
    $utm = strtolower(trim((string)($_GET['utm_source'] ?? '')));
    if ($utm !== '') {
        $map = ['ig' => 'Instagram', 'instagram' => 'Instagram', 'fb' => 'Facebook', 'facebook' => 'Facebook',
                'google' => 'Google', 'whatsapp' => 'WhatsApp', 'wa' => 'WhatsApp', 'tiktok' => 'TikTok'];
        return $map[$utm] ?? mb_substr(ucfirst($utm), 0, 40);
    }
    $ref = (string)($_SERVER['HTTP_REFERER'] ?? '');
    $host = strtolower((string)parse_url($ref, PHP_URL_HOST));
    $self = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '' ) return 'Direto';
    $host = preg_replace('~^(www\.|m\.|l\.|lm\.)~', '', $host);
    if ($host === preg_replace('~^www\.~', '', $self)) return 'Interno';
    $refHost = mb_substr($host, 0, 120);
    foreach (['Google' => 'google.', 'Instagram' => 'instagram.', 'Facebook' => 'facebook.', 'WhatsApp' => 'whatsapp.',
              'Bing' => 'bing.', 'TikTok' => 'tiktok.', 'YouTube' => 'youtube.', 'Yahoo' => 'yahoo.', 'DuckDuckGo' => 'duckduckgo.'] as $n => $needle) {
        if (str_contains($host, $needle)) return $n;
    }
    if ($host === 't.co' || str_contains($host, 'twitter.') || str_contains($host, 'x.com')) return 'X (Twitter)';
    return 'Outros sites';
}

/** Registra a visualização da página atual (site público). Nunca quebra a página. */
function track_visit(string $label): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !stats_should_track()) return;
    try {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $source = stats_source($refHost);
        db()->prepare('INSERT INTO site_visits (created_at, day, visitor, path, source, referrer_host, device, browser) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([now(), today(), stats_visitor(), mb_substr($label, 0, 190), $source, $refHost, stats_device($ua), stats_browser($ua)]);
        if (random_int(1, 200) === 1) {
            // Limpeza: guarda 2 anos de histórico.
            db()->prepare('DELETE FROM site_visits WHERE day < ?')->execute([add_days(today(), -730)]);
            db()->prepare('DELETE FROM site_events WHERE day < ?')->execute([add_days(today(), -730)]);
        }
    } catch (Throwable $e) {
        error_log('stats: ' . $e->getMessage());
    }
}

/** Cliques que interessam ao dono (contato, planos, entrar). */
const STATS_EVENTS = [
    'whatsapp'  => 'Clique no WhatsApp',
    'telefone'  => 'Clique no telefone',
    'email'     => 'Clique no e-mail',
    'mapa'      => 'Abriu a localização',
    'instagram' => 'Abriu o Instagram',
    'plano'     => 'Clique em um plano',
    'entrar'    => 'Clique em Entrar',
];

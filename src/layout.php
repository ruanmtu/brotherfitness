<?php
declare(strict_types=1);

/** Logo: usa o arquivo enviado pela academia se existir; senão, a marca em texto. */
function logo_html(string $extraClass = ''): string
{
    // Logo vetorial (nítido em qualquer tamanho); PNG de reserva se o SVG não existir.
    foreach (['logo.svg', 'logo.png'] as $file) {
        if (is_file(__DIR__ . '/../public/assets/img/' . $file)) {
            return '<img class="logo ' . h($extraClass) . '" src="/assets/img/' . $file . '" alt="Brother Fitness">';
        }
    }
    return '<span class="brand ' . h($extraClass) . '">BROTHER<b>FITNESS</b></span>';
}

/** URL de arquivo estático com versão (data de modificação), para o navegador e o cache do servidor baixarem a versão nova a cada deploy. */
function asset(string $path): string
{
    $file = __DIR__ . '/../public' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Ícones de traço (SVG inline, herdam a cor do texto). */
function icon(string $name): string
{
    $p = [
        'dumbbell' => '<path d="M6.5 6.5v11M17.5 6.5v11M3 9v6M21 9v6M6.5 12h11"/>',
        'face'     => '<path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><path d="M9 10h.01M15 10h.01M9.5 15a3.5 3.5 0 0 0 5 0"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'pin'      => '<path d="M12 21s-7-6.1-7-11a7 7 0 0 1 14 0c0 4.9-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'phone'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
        'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
        'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'home'     => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
        'building' => '<rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M9 7h.01M12 7h.01M15 7h.01M9 11h.01M12 11h.01M15 11h.01M9 15h.01M15 15h.01M11 21v-4h2v4"/>',
        'tag'      => '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><path d="M7.5 7.5h.01"/>',
        'login'    => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><path d="M10 17l5-5-5-5M15 12H3"/>',
        'shield'   => '<path d="M12 3 5 6v6c0 4.5 3 7.7 7 9 4-1.3 7-4.5 7-9V6z"/><path d="M12 9v3.5M12 16h.01"/>',
        'chat'     => '<path d="M20 11.5a8 8 0 0 1-11.8 7L4 20l1.5-4.2A8 8 0 1 1 20 11.5z"/>',
        'up'       => '<path d="M12 19V5M6 11l6-6 6 6"/>',
        'lock'     => '<rect x="4.5" y="10.5" width="15" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 14.5v2"/>',
        'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off'  => '<path d="M3 3l18 18M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
        'alert'    => '<circle cx="12" cy="12" r="9"/><path d="M12 8v4.5M12 16h.01"/>',
        'check'    => '<path d="m5 12 5 5L20 7"/>',
    ][$name] ?? '';
    return '<svg class="ico" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function flash_html(): string
{
    $f = flash_get();
    if (!$f) return '';
    return '<div class="flash flash-' . h($f['type']) . '">' . h($f['message']) . '</div>';
}

/**
 * Início de página. $area: 'site' (público), 'admin' (gestão), 'aluno' (portal).
 */
function page_start(string $title, string $area = 'site'): void
{
    $GLOBALS['bf_area'] = $area;
    $user = current_user();
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($title) . ' · Brother Fitness</title>'
        . '<meta name="theme-color" content="#0a0c0f">'
        . '<meta name="description" content="Brother Fitness: musculação, treino funcional e acesso 24h por reconhecimento facial.">'
        . '<link rel="icon" type="image/svg+xml" href="/assets/img/logo.svg">'
        . '<link rel="apple-touch-icon" href="/assets/img/icon-192.png">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,600;0,700;0,800;1,800&family=Inter:wght@400;500;600;700;800&display=swap">'
        . '<link rel="stylesheet" href="' . asset('/assets/css/style.css') . '"></head><body class="area-' . h($area) . '">';

    if ($area === 'site') {
        echo '<header class="topbar site-top" id="topo"><div class="wrap nav">'
            . '<a href="/" class="brand-link" aria-label="Brother Fitness, página inicial">' . logo_html() . '</a>'
            . '<input type="checkbox" id="menu-toggle" class="menu-toggle" aria-hidden="true">'
            . '<label for="menu-toggle" class="menu-btn" aria-label="Abrir menu"><span></span><span></span><span></span></label>'
            . '<nav class="site-nav"><a href="/#sobre">A academia</a><a href="/#planos">Planos</a><a href="/#horarios">Horários</a><a href="/#contato">Contato</a>'
            . '<a class="btn btn-sm" href="/login.php">Área do aluno</a></nav></div></header>';
    } else {
        $links = $area === 'admin'
            ? [['/admin/', 'Painel'], ['/admin/alunos.php', 'Alunos'], ['/admin/planos.php', 'Planos']]
            : [['/aluno/', 'Minha conta']];
        echo '<header class="topbar app"><div class="wrap nav">'
            . '<a href="' . ($area === 'admin' ? '/admin/' : '/aluno/') . '" class="brand-link">' . logo_html('small') . '</a>'
            . '<nav>';
        foreach ($links as [$href, $label]) {
            echo '<a href="' . h($href) . '">' . h($label) . '</a>';
        }
        echo '<span class="who">' . h($user['email'] ?? '') . '</span>'
            . '<a class="btn btn-sm btn-ghost" href="/logout.php">Sair</a></nav></div></header>';
    }
    echo '<main class="' . ($area === 'site' ? 'site' : 'wrap') . '">' . ($area === 'site' ? '' : flash_html());
}

function site_footer_html(): string
{
    $g = config()['gym'];
    $year = date('Y');
    $wa = preg_replace('/\D/', '', (string)($g['whatsapp'] ?? ''));
    $tel = preg_replace('/\D/', '', (string)$g['phone']);
    $map = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode('Brother Fitness ' . $g['address']);
    $item = fn(string $href, string $ico, string $label, bool $ext = false): string =>
        '<li><a href="' . h($href) . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>'
        . '<span class="fi">' . icon($ico) . '</span><span>' . h($label) . '</span></a></li>';

    return '<footer class="site-footer"><div class="wrap">'
        . '<div class="fgrid">'
        . '<div class="fcol fbrand"><a href="/" class="brand-link">' . logo_html('flogo') . '</a>'
        . '<p>Musculação, treino funcional e acompanhamento de perto. Acesso 24h por reconhecimento facial.</p></div>'
        . '<div class="fcol"><h4>Navegação</h4><ul>'
        . $item('/', 'home', 'Início')
        . $item('/#sobre', 'building', 'A academia')
        . $item('/#planos', 'tag', 'Planos')
        . $item('/#horarios', 'clock', 'Horários')
        . '</ul></div>'
        . '<div class="fcol"><h4>Acesso rápido</h4><ul>'
        . $item('/login.php', 'login', 'Área do aluno')
        . $item('/login.php', 'shield', 'Painel de gestão')
        . $item('/#planos', 'check', 'Assinar plano')
        . ($wa !== '' ? $item('https://wa.me/' . $wa, 'chat', 'WhatsApp', true) : $item('/#contato', 'chat', 'Fale conosco'))
        . '</ul></div>'
        . '<div class="fcol"><h4>Fale com a academia</h4><ul>'
        . $item($map, 'pin', 'Localização', true)
        . $item('mailto:' . $g['email'], 'mail', 'E-mail')
        . $item('tel:' . $tel, 'phone', 'Contato')
        . '<li class="fhours"><span class="fi">' . icon('clock') . '</span><span><small>Funcionamento</small>'
        . h($g['hours']) . '</span></li>'
        . '</ul></div>'
        . '</div>'
        . '<div class="fbottom"><p>© ' . $year . ' Brother Fitness | Todos os direitos reservados.</p>'
        . '<p>Desenvolvido por <a href="https://instagram.com/ruanmtu_" target="_blank" rel="noopener">Ruan Uchoa</a></p></div>'
        . '</div>'
        . '<a href="#topo" class="to-top" aria-label="Voltar ao topo">' . icon('up') . '</a>'
        . '</footer>';
}

function page_end(): void
{
    if (($GLOBALS['bf_area'] ?? 'site') === 'site') {
        echo '</main>' . site_footer_html()
            . '<script src="' . asset('/assets/js/site.js') . '" defer></script></body></html>';
        return;
    }
    echo '</main><footer class="footer"><div class="wrap">© ' . date('Y') . ' Brother Fitness · Todos os direitos reservados</div></footer>'
        . '</body></html>';
}

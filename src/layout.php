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
        . '<link rel="stylesheet" href="/assets/css/style.css"></head><body class="area-' . h($area) . '">';

    if ($area === 'site') {
        echo '<header class="topbar"><div class="wrap nav">'
            . '<a href="/" class="brand-link">' . logo_html() . '</a>'
            . '<nav><a href="#sobre">Sobre</a><a href="#planos">Planos</a><a href="#horarios">Horários</a><a href="#contato">Contato</a>'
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
    $wa = trim((string)($g['whatsapp'] ?? ''));
    return '<footer class="site-footer"><div class="wrap">'
        . '<div class="fgrid">'
        . '<div class="fcol fbrand">' . logo_html('small') . '<p>Musculação, treino funcional e acompanhamento de perto. Venha treinar com a gente.</p></div>'
        . '<div class="fcol"><h4>Academia</h4><ul>'
        . '<li><a href="/#sobre">Sobre</a></li><li><a href="/#planos">Planos</a></li>'
        . '<li><a href="/#horarios">Horários</a></li><li><a href="/#contato">Contato</a></li></ul></div>'
        . '<div class="fcol"><h4>Contato</h4><ul>'
        . '<li>' . h($g['address']) . '</li>'
        . '<li><a href="tel:' . h(preg_replace('/\D/', '', $g['phone'])) . '">' . h($g['phone']) . '</a></li>'
        . ($wa !== '' ? '<li><a href="https://wa.me/' . h(preg_replace('/\D/', '', $wa)) . '">WhatsApp</a></li>' : '')
        . '<li><a href="mailto:' . h($g['email']) . '">' . h($g['email']) . '</a></li></ul></div>'
        . '<div class="fcol"><h4>Acesso</h4><ul>'
        . '<li><a href="/login.php">Área do aluno</a></li>'
        . '<li><a href="/login.php">Painel de gestão</a></li>'
        . '<li>' . h($g['hours']) . '</li></ul></div>'
        . '</div>'
        . '<div class="fbottom"><span>© ' . $year . ' Brother Fitness · Todos os direitos reservados</span>'
        . '<span>Feito com dedicação para quem treina</span></div>'
        . '</div></footer>';
}

function page_end(): void
{
    if (($GLOBALS['bf_area'] ?? 'site') === 'site') {
        echo '</main>' . site_footer_html() . '</body></html>';
        return;
    }
    echo '</main><footer class="footer"><div class="wrap">© ' . date('Y') . ' Brother Fitness · Todos os direitos reservados</div></footer>'
        . '</body></html>';
}

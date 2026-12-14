<?php
declare(strict_types=1);

require_once __DIR__ . '/stats.php';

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

/** Tema do sistema escolhido pelo usuário (claro ou escuro), guardado num cookie do navegador. */
function ui_theme(): string
{
    return ($_COOKIE['bf_theme'] ?? '') === 'light' ? 'light' : 'dark';
}

/** Botão que alterna entre tema claro e escuro. */
function theme_toggle(string $class = 'side-link'): string
{
    return '<button type="button" class="' . h($class) . ' theme-toggle" data-theme-toggle aria-label="Alternar tema claro ou escuro">'
        . '<span class="t-dark">' . icon('sun') . '<span>Tema claro</span></span>'
        . '<span class="t-light">' . icon('moon') . '<span>Tema escuro</span></span></button>';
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
        'users'    => '<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.5-3.35M15.5 4.6a3.5 3.5 0 0 1 0 6.8"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'wallet'   => '<path d="M19 7V5a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-4a2 2 0 0 0 0 4h4v2a1 1 0 0 1-1 1H5a2 2 0 0 1-2-2V6"/>',
        'door'     => '<path d="M13 4H6v16h7M13 4l6 2v14l-6 1z"/><path d="M10.5 12h.01"/>',
        'play'     => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="m10 9 5 3-5 3z"/>',
        'layout'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M9 20V9"/>',
        'briefcase'=> '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 13h18"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
        'trash'    => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'x'        => '<path d="M6 6l12 12M18 6 6 18"/>',
        'key'      => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M15 8l2 2"/>',
        'cpu'      => '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'money'    => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'check'    => '<path d="m5 12 5 5L20 7"/>',
        'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'moon'     => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
        'camera'   => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
        'trend'    => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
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
    $theme = $area === 'site' ? 'dark' : ui_theme();
    echo '<!doctype html><html lang="pt-BR" data-theme="' . $theme . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . h($title) . ' · Brother Fitness</title>'
        . '<meta name="theme-color" content="' . ($theme === 'light' ? '#f3f5f8' : '#0a0c0f') . '">'
        . '<meta name="description" content="Brother Fitness: musculação, treino funcional e acesso 24h por reconhecimento facial.">'
        . '<link rel="icon" type="image/png" sizes="32x32" href="/assets/img/app-32.png">'
        . '<link rel="icon" type="image/png" sizes="48x48" href="/assets/img/app-48.png">'
        . '<link rel="icon" type="image/png" sizes="96x96" href="/assets/img/app-96.png">'
        . '<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/app-192.png">'
        . '<link rel="icon" type="image/png" sizes="256x256" href="/assets/img/app-256.png">'
        . '<link rel="apple-touch-icon" sizes="180x180" href="/assets/img/app-180.png">'
        . '<link rel="manifest" href="/assets/manifest.json">'
        . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,600;0,700;0,800;1,800&family=Inter:wght@400;500;600;700;800&display=swap">'
        . '<link rel="stylesheet" href="' . asset('/assets/css/style.css') . '"></head><body class="area-' . h($area) . ($area === 'site' ? '' : ' app-body') . '">';

    if ($area === 'site' && is_local_node()) {
        // PC da recepção: painel de gestão, sem o cabeçalho e o rodapé do site
        echo '<main class="site site-local">';
        return;
    }
    if ($area === 'site') {
        echo '<header class="topbar site-top" id="topo"><div class="wrap nav">'
            . '<a href="/" class="brand-link" aria-label="Brother Fitness, página inicial">' . logo_html() . '</a>'
            . '<input type="checkbox" id="menu-toggle" class="menu-toggle" aria-hidden="true">'
            . '<label for="menu-toggle" class="menu-btn" aria-label="Abrir menu"><span></span><span></span><span></span></label>'
            . '<nav class="site-nav"><a href="/#sobre">A academia</a><a href="/#planos">Planos</a><a href="/#horarios">Horários</a><a href="/#contato">Contato</a>'
            . '<a class="btn btn-sm btn-enter" href="/login.php" data-track="entrar">' . icon('login') . '<span>Entrar</span></a></nav></div></header>';
        echo '<main class="site">';
        track_visit(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
        return;
    }
    app_shell_start($title, $area);
}

/** Funções que a busca do menu encontra: [link, ícone, nome, palavras-chave]. */
function app_commands(string $area): array
{
    $k = [
        '/admin/' => 'inicio resumo dashboard visao geral', '/admin/acesso.php' => 'entrada check-in liberar portaria',
        '/admin/catraca.php' => 'leitor facial idface rosto face biometria sincronizacao instalador programa recepcao',
        '/admin/alunos.php' => 'lista clientes matriculas', '/admin/financeiro.php' => 'pagamentos mensalidades receber caixa',
        '/admin/planos.php' => 'precos valores mensalidade', '/admin/videos.php' => 'youtube aparelhos treinos',
        '/admin/funcionarios.php' => 'equipe colaboradores permissoes', '/admin/escala.php' => 'horarios turnos plantao',
        '/admin/site.php' => 'textos pagina inicial index conteudo banner editar', '/admin/estatisticas.php' => 'visitas acessos relatorios analytics graficos',
        '/aluno/' => 'inicio resumo', '/aluno/plano.php' => 'mensalidade renovar trocar pagar', '/aluno/videos.php' => 'treinos aparelhos youtube',
        '/aluno/acessos.php' => 'frequencia catraca entradas historico', '/aluno/perfil.php' => 'telefone endereco contato emergencia cadastro',
    ];
    $out = [];
    foreach (app_nav($area) as [$href, $ico, $label]) $out[] = [$href, $ico, $label, $k[$href] ?? ''];
    if ($area === 'aluno') {
        $out[] = ['/aluno/plano.php', 'wallet', 'Renovar ou trocar de plano', 'pagar mensalidade solicitar'];
    } else {
        $extra = [
            ['alunos', '/admin/aluno_novo.php', 'plus', 'Novo aluno', 'cadastrar matricular matricula adicionar'],
            ['acesso', '/admin/acesso.php', 'door', 'Registrar entrada manual', 'liberar catraca excecao check-in'],
            ['financeiro', '/admin/financeiro.php?tab=vencidas', 'alert', 'Mensalidades vencidas', 'inadimplentes atraso cobranca devendo'],
            ['financeiro', '/admin/financeiro.php?tab=aberto', 'wallet', 'Pagamentos em aberto', 'pendentes a receber'],
            ['financeiro', '/admin/financeiro.php?tab=pagas', 'money', 'Pagamentos recebidos', 'receita caixa faturamento'],
            ['financeiro', '/admin/financeiro.php?tab=solicitacoes', 'tag', 'Solicitações de plano', 'renovacao troca pedidos aprovar'],
            ['planos', '/admin/planos.php', 'plus', 'Criar plano', 'novo preco valor'],
            ['videos', '/admin/videos.php', 'plus', 'Adicionar videoaula', 'novo video youtube'],
            ['funcionarios', '/admin/funcionarios.php', 'plus', 'Novo funcionário', 'contratar cadastrar equipe'],
            ['site', '/', 'external', 'Ver o site', 'abrir pagina publica'],
        ];
        foreach ($extra as [$mod, $href, $ico, $label, $kw]) if (can($mod)) $out[] = [$href, $ico, $label, $kw];
        if (can('acesso')) $out[] = ['/admin/catraca.php', 'door', 'Liberar catraca', 'abrir giro'];
        if (can('alunos')) $out[] = ['/admin/catraca.php', 'camera', 'Cadastrar rosto no leitor', 'face facial biometria'];
        if (is_owner()) $out[] = ['/admin/catraca.php#config', 'cpu', 'Configurar leitor facial', 'idface ip senha'];
        if (is_owner() && !is_local_node()) $out[] = ['/admin/catraca.php#programa', 'layout', 'Instalar programa da recepção', 'instalador windows pc offline'];
        if (is_owner()) $out[] = ['/admin/acesso.php#dispositivos', 'key', 'Chaves de integração (API)', 'dispositivos token integracao'];
    }
    return array_merge($out, [
        ['/conta.php', 'settings', 'Minha conta', 'perfil configuracoes dados'],
        ['/conta.php#perfil', 'camera', 'Trocar foto de perfil', 'avatar imagem nome'],
        ['/conta.php#acesso', 'mail', 'Alterar e-mail ou usuário', 'login'],
        ['/conta.php#senha', 'key', 'Alterar senha', 'password'],
        ['/conta.php#seguranca', 'shield', 'Sair dos outros aparelhos', 'sessoes seguranca'],
        ['/logout.php', 'logout', 'Sair do sistema', 'logout deslogar encerrar'],
    ]);
}

/** No PC da recepção, avisa quando está sem internet (trabalhando só no banco local). */
function local_banner(): string
{
    if (!is_local_node()) return '';
    $st = local_status();
    if (!empty($st['sync']['ok']) && $st['online']) return '';
    $since = !empty($st['sync']['ok_at']) ? ' Última sincronização ' . ago_text(time() - strtotime($st['sync']['ok_at'] . ' UTC')) . '.' : '';
    return '<div class="flash flash-warn offline-banner">' . icon('alert') . '<span><b>Sem conexão com o site.</b> O sistema continua funcionando aqui na recepção e envia as alterações assim que a internet voltar.' . h($since) . '</span></div>';
}

/** Menu lateral do sistema (gestão e área do aluno). */
function app_nav(string $area): array
{
    if ($area === 'aluno') {
        return [['/aluno/', 'home', 'Início'], ['/aluno/plano.php', 'wallet', 'Meu plano'],
                ['/aluno/videos.php', 'play', 'Videoaulas'], ['/aluno/acessos.php', 'door', 'Meus acessos'],
                ['/aluno/perfil.php', 'user', 'Meus dados']];
    }
    $items = [
        ['painel', '/admin/', 'chart', 'Painel'],
        ['acesso', '/admin/acesso.php', 'door', 'Recepção'],
        ['acesso', '/admin/catraca.php', 'face', 'Catraca'],
        ['alunos', '/admin/alunos.php', 'users', 'Alunos'],
        ['financeiro', '/admin/financeiro.php', 'money', 'Financeiro'],
        ['planos', '/admin/planos.php', 'tag', 'Planos'],
        ['videos', '/admin/videos.php', 'play', 'Videoaulas'],
        ['funcionarios', '/admin/funcionarios.php', 'briefcase', 'Funcionários'],
        ['funcionarios', '/admin/escala.php', 'calendar', 'Escala'],
        ['site', '/admin/site.php', 'layout', 'Site'],
        ['site', '/admin/estatisticas.php', 'trend', 'Estatísticas'],
    ];
    $out = [];
    foreach ($items as [$mod, $href, $ico, $label]) {
        if (can($mod)) $out[] = [$href, $ico, $label];
    }
    return $out;
}

function app_shell_start(string $title, string $area): void
{
    $u = auth_user();
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $path = preg_replace('~/index\.php$~', '/', $path);
    $active = $GLOBALS['bf_nav'] ?? $path;
    $cmds = array_map(fn($c) => ['h' => $c[0], 'i' => icon($c[1]), 'l' => $c[2], 'k' => $c[3]], app_commands($area));
    $find = ($area === 'admin' && can('alunos')) ? '/admin/alunos.php?q=' : '';
    echo '<input type="checkbox" id="side-toggle" class="side-toggle" aria-hidden="true">'
        . '<div class="app">'
        . '<aside class="sidebar"><div class="side-brand"><a href="' . ($area === 'aluno' ? '/aluno/' : '/admin/') . '">' . logo_html('side-logo') . '</a>'
        . '<span class="side-tag">' . ($area === 'aluno' ? 'Área do aluno' : 'Gestão') . (is_local_node() ? '<small class="local-pill">Recepção · local</small>' : '') . '</span></div>'
        . '<div class="side-search" data-find="' . h($find) . '"><label class="ss-box">' . icon('search')
        . '<input type="search" id="side-q" placeholder="Buscar função…" autocomplete="off" spellcheck="false" aria-label="Buscar função no sistema (Ctrl+K)" aria-controls="side-results">'
        . '</label></div>'
        . '<script type="application/json" id="side-cmds">' . json_encode($cmds, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<div class="side-results" id="side-results" role="listbox" hidden></div>'
        . '<nav class="side-nav">';
    foreach (app_nav($area) as [$href, $ico, $label]) {
        echo '<a href="' . h($href) . '"' . ($active === $href ? ' class="on" aria-current="page"' : '') . '>' . icon($ico) . '<span>' . h($label) . '</span></a>';
    }
    echo '</nav><div class="side-foot">'
        . theme_toggle()
        . '<a href="/" target="_blank" rel="noopener" class="side-link">' . icon('external') . '<span>Ver site</span></a>'
        . '<a href="/conta.php" class="side-link' . ($active === '/conta.php' ? ' on' : '') . '">' . icon('settings') . '<span>Minha conta</span></a>'
        . '<div class="side-user"><a href="/conta.php" class="side-me" title="Minha conta">' . avatar_html($u ?? []) 
        . '<span class="who"><b>' . h($u['display_name'] ?? '') . '</b><small>' . h($u['role_label'] ?? '') . '</small></span></a>'
        . '<a href="/logout.php" class="logout" title="Sair" aria-label="Sair">' . icon('logout') . '</a></div>'
        . '</div></aside>'
        . '<label for="side-toggle" class="side-backdrop" aria-hidden="true"></label>'
        . '<div class="app-main"><header class="app-top"><label for="side-toggle" class="side-btn" aria-label="Abrir menu"><span></span><span></span><span></span></label>'
        . '<span class="app-title">' . h($title) . '</span>' . theme_toggle('top-theme') . '</header>'
        . '<main class="app-content">' . local_banner() . flash_html();
}

function site_footer_html(): string
{
    $g = gym();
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
        . '<p>' . h(site_content()['footer']['text']) . '</p></div>'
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
        echo '</main>' . (is_local_node() ? '' : site_footer_html())
            . '<script src="' . asset('/assets/js/site.js') . '" defer></script></body></html>';
        return;
    }
    echo '</main></div></div><script src="' . asset('/assets/js/app.js') . '" defer></script></body></html>';
}

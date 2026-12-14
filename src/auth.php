<?php
declare(strict_types=1);

/**
 * Acesso ao sistema.
 *  - admin:   dono/gestor, vê tudo.
 *  - staff:   funcionário, vê só os módulos liberados na ficha dele.
 *  - student: aluno, só a área do aluno.
 */

const MODULES = [
    'painel'       => 'Painel',
    'acesso'       => 'Recepção e acesso',
    'alunos'       => 'Alunos',
    'financeiro'   => 'Financeiro',
    'planos'       => 'Planos',
    'videos'       => 'Videoaulas',
    'funcionarios' => 'Funcionários',
    'site'         => 'Site',
];

/** Cargos e as permissões que cada um recebe por padrão (podem ser ajustadas na ficha). */
const POSITIONS = [
    'gerente'   => ['Gerente',   ['painel', 'acesso', 'alunos', 'financeiro', 'planos', 'videos', 'site']],
    'recepcao'  => ['Recepção',  ['painel', 'acesso', 'alunos', 'financeiro']],
    'instrutor' => ['Instrutor', ['painel', 'acesso', 'alunos', 'videos']],
    'limpeza'   => ['Limpeza',   []],
    'outro'     => ['Outro',     ['painel']],
];

function position_label(string $key): string
{
    return POSITIONS[$key][0] ?? ucfirst($key);
}

/** Dados do usuário logado, relidos do banco a cada página (desativação vale na hora). */
function auth_user(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $sess = current_user();
    if (!$sess) return $cache = null;

    $st = db()->prepare('SELECT u.id, u.email, u.role, u.student_id, u.employee_id, u.active, u.name, u.username,
                                u.avatar_at, u.session_ver, u.created_at, u.last_login_at, u.password_changed_at,
                                e.name AS emp_name, e.permissions, e.position, e.active AS emp_active,
                                s.name AS stu_name
                         FROM users u
                         LEFT JOIN employees e ON e.id = u.employee_id
                         LEFT JOIN students s ON s.id = u.student_id
                         WHERE u.id = ?');
    $st->execute([$sess['id']]);
    $u = $st->fetch();
    if (!$u || !(int)$u['active'] || ($u['role'] === 'staff' && !(int)$u['emp_active'])
        || (int)$u['session_ver'] !== (int)($sess['ver'] ?? 0)) {
        $_SESSION = [];
        return $cache = null;
    }
    $u['perms'] = $u['role'] === 'admin'
        ? array_keys(MODULES)
        : ($u['role'] === 'staff' ? array_values(array_filter(explode(',', (string)$u['permissions']))) : []);
    $u['display_name'] = $u['emp_name'] ?: ($u['stu_name'] ?: ($u['name'] ?: ($u['role'] === 'admin' ? 'Gestor' : $u['email'])));
    $u['role_label'] = $u['role'] === 'admin' ? 'Gestor' : ($u['role'] === 'staff' ? position_label((string)$u['position']) : 'Aluno');
    return $cache = $u;
}

function can(string $module): bool
{
    $u = auth_user();
    return $u && in_array($module, $u['perms'], true);
}

function is_owner(): bool
{
    $u = auth_user();
    return $u && $u['role'] === 'admin';
}

/** Primeira tela que o funcionário pode abrir (para onde mandar depois do login). */
function home_for(array $u): string
{
    if ($u['role'] === 'student') return '/aluno/';
    $map = ['painel' => '/admin/', 'acesso' => '/admin/acesso.php', 'alunos' => '/admin/alunos.php',
            'financeiro' => '/admin/financeiro.php', 'planos' => '/admin/planos.php', 'videos' => '/admin/videos.php',
            'funcionarios' => '/admin/funcionarios.php', 'site' => '/admin/site.php'];
    foreach ($map as $mod => $url) {
        if (in_array($mod, $u['perms'], true)) return $url;
    }
    return '/conta.php';
}

/** Exige login de equipe com acesso ao módulo. */
function require_perm(string $module): array
{
    $u = auth_user();
    if (!$u || !in_array($u['role'], ['admin', 'staff'], true)) redirect('/login.php');
    if (!in_array($module, $u['perms'], true)) {
        flash_set('error', 'Você não tem acesso a essa área.');
        $home = home_for($u);
        redirect($home === ($_SERVER['SCRIPT_NAME'] ?? '') ? '/conta.php' : $home);
    }
    return $u;
}

function require_owner(): array
{
    $u = auth_user();
    if (!$u || $u['role'] !== 'admin') redirect('/login.php');
    return $u;
}

function require_login(): array
{
    $u = auth_user();
    if (!$u) redirect('/login.php');
    return $u;
}

/** Compatível com as telas antigas. */
function require_role(string $role): array
{
    if ($role === 'admin') return require_perm('painel');
    $u = auth_user();
    if (!$u || $u['role'] !== $role) redirect('/login.php');
    return $u;
}

/** Valida o POST (CSRF) e volta para a própria página com mensagem. */
function post_action(): ?string
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return null;
    csrf_check();
    return (string)($_POST['action'] ?? '');
}

function back_with(string $type, string $message, ?string $url = null): void
{
    flash_set($type, $message);
    redirect($url ?? ($_SERVER['REQUEST_URI'] ?? '/'));
}

function post(string $key, string $default = ''): string
{
    return trim((string)($_POST[$key] ?? $default));
}

function get_param(string $key, string $default = ''): string
{
    return trim((string)($_GET[$key] ?? $default));
}

function weekday_name(int $d, bool $short = false): string
{
    $n = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'][$d] ?? '';
    return $short ? mb_substr($n, 0, 3) : $n;
}

/** Grava o login na sessão (usado no login e ao encerrar as outras sessões). */
function start_session_for(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    $_SESSION['user'] = ['id' => $user['id'], 'email' => $user['email'], 'role' => $user['role'],
        'student_id' => $user['student_id'], 'ver' => (int)($user['session_ver'] ?? 0)];
}

/** Foto de perfil ou a inicial do nome. */
function avatar_html(array $u, string $class = 'avatar'): string
{
    if (!empty($u['avatar_at'])) {
        return '<span class="' . h($class) . ' has-img"><img src="/avatar.php?id=' . rawurlencode((string)$u['id'])
            . '&amp;v=' . strtotime((string)$u['avatar_at']) . '" alt=""></span>';
    }
    $n = (string)($u['display_name'] ?? $u['name'] ?? '?');
    return '<span class="' . h($class) . '">' . h(mb_strtoupper(mb_substr($n, 0, 1))) . '</span>';
}

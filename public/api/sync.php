<?php
/**
 * Nuvem <-> PC da recepção. Só responde com a chave de sincronização (Authorization: Bearer ...).
 *   POST ?acao=sync    recebe as mudanças do PC e devolve as da nuvem
 *   GET  ?acao=versao  versão do sistema publicada
 *   GET  ?acao=pacote  arquivos do sistema (instalação e atualização automática do PC)
 */
require __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (is_local_node() || !sync_check_token()) {
    http_response_code(401);
    exit(json_encode(['erro' => 'Chave de sincronização inválida.']));
}

$acao = (string)($_GET['acao'] ?? '');

if ($acao === 'versao') {
    exit(json_encode(['version' => app_version()]));
}

if ($acao === 'sync' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    set_time_limit(120);
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { http_response_code(400); exit(json_encode(['erro' => 'Corpo inválido.'])); }
    $applied = sync_apply(is_array($in['push'] ?? null) ? $in['push'] : []);
    $changes = sync_export(is_array($in['cursors'] ?? null) ? $in['cursors'] : []);
    setting_set('sync_last_contact', json_encode(['at' => gmdate('Y-m-d H:i:s'), 'node' => mb_substr((string)($in['node'] ?? ''), 0, 60),
        'version' => mb_substr((string)($in['version'] ?? ''), 0, 40)]));
    exit(json_encode(['ok' => true, 'server_time' => time(), 'applied' => $applied, 'changes' => $changes], JSON_UNESCAPED_UNICODE));
}

if ($acao === 'pacote') {
    // Monta o zip com os arquivos do sistema (sem config.local.php, sem logs).
    set_time_limit(300);
    $root = realpath(__DIR__ . '/..');
    $tmp = tempnam(sys_get_temp_dir(), 'bfpkg');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $allow = ['index.php', 'login.php', 'logout.php', 'conta.php', 'avatar.php', 'admin', 'aluno', 'api', 'assets', 'app'];
    foreach (scandir($root) as $name) {
        if ($name === '.' || $name === '..') continue;
        if (!in_array($name, $allow, true) && !preg_match('/^[a-z0-9_-]+\.php$/', $name)) continue;
        $path = "$root/$name";
        if (is_file($path)) { $zip->addFile($path, $name); continue; }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
            if (preg_match('~^app/(config\.local\.php|logs/)|\.(log|zip)$~', $rel)) continue;
            $zip->addFile($f->getPathname(), $rel);
        }
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="brotherfitness-recepcao.zip"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

http_response_code(400);
echo json_encode(['erro' => 'Ação desconhecida.']);

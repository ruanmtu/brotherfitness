<?php
/**
 * Programa da recepção (roda sem parar no PC da academia):
 *  - sincroniza o banco local com a nuvem a cada 3 segundos (quando há internet);
 *  - mantém o leitor facial iDFace igual ao sistema (quem passa e quem é barrado);
 *  - traz as passagens da catraca e executa os pedidos do painel (cadastrar rosto, liberar catraca);
 *  - se atualiza sozinho quando sai uma versão nova na nuvem.
 *
 * Uso: php worker.php            (fica rodando)
 *      php worker.php --once     (uma rodada só, para teste)
 */
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/idface.php';

if (!is_local_node()) {
    fwrite(STDERR, "Este programa roda só no PC da recepção (config.local.php com 'node' => 'local').\n");
    exit(1);
}
set_time_limit(0);
$once = in_array('--once', $argv, true);
$sync = config()['sync'] ?? [];
$logFile = __DIR__ . '/logs/worker.log';
@mkdir(dirname($logFile), 0775, true);

function wlog(string $msg): void
{
    global $logFile, $once;
    $line = date('d/m H:i:s') . "  $msg\n";
    if ($once) echo $line;
    if (is_file($logFile) && filesize($logFile) > 2_000_000) @rename($logFile, $logFile . '.old');
    @file_put_contents($logFile, $line, FILE_APPEND);
}

function cloud_request(string $acao, ?array $body = null, int $timeout = 40): array
{
    global $sync;
    $ch = curl_init(rtrim((string)$sync['url'], '/') . '/api/sync.php?acao=' . $acao);
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $timeout,
             CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $sync['token'], 'Content-Type: application/json'],
             CURLOPT_ENCODING => ''];
    if ($body !== null) $opts += [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)];
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new RuntimeException("sem conexão com a nuvem ($err)");
    $data = json_decode((string)$raw, true);
    if ($code !== 200 || !is_array($data)) throw new RuntimeException("nuvem respondeu HTTP $code: " . mb_substr(strip_tags((string)$raw), 0, 160));
    return $data;
}

/** Uma rodada de sincronização: envia o que mudou aqui e recebe o que mudou na nuvem. */
function sync_round(): array
{
    $push = json_decode((string)setting_get('sync_push_cursor', '{}'), true) ?: [];
    $pull = json_decode((string)setting_get('sync_pull_cursor', '{}'), true) ?: [];
    $sent = 0; $got = 0; $skew = null;
    for ($i = 0; $i < 30; $i++) {
        $out = sync_export($push);
        $t0 = time();
        $resp = cloud_request('sync', ['node' => gethostname(), 'version' => app_version(),
            'push' => ['tables' => $out['tables'], 'tombstones' => $out['tombstones']], 'cursors' => $pull]);
        $skew = isset($resp['server_time']) ? (int)$resp['server_time'] - $t0 : null;
        $push = $out['cursors'];
        setting_set('sync_push_cursor', json_encode($push));
        foreach ($out['tables'] as $rows) $sent += count($rows);
        $changes = $resp['changes'] ?? [];
        $st = sync_apply($changes);
        $got += $st['gravadas'] + $st['excluidas'];
        $pull = $changes['cursors'] ?? $pull;
        setting_set('sync_pull_cursor', json_encode($pull));
        if (empty($out['more']) && empty($changes['more'])) break;
    }
    return ['sent' => $sent, 'got' => $got, 'skew' => $skew];
}

/** Baixa a versão nova do sistema e substitui os arquivos (mantém config.local.php). */
function self_update(): bool
{
    $tmp = sys_get_temp_dir() . '/bf-update-' . getmypid();
    @mkdir($tmp, 0775, true);
    $zipFile = $tmp . '.zip';
    global $sync;
    $fp = fopen($zipFile, 'wb');
    $ch = curl_init(rtrim((string)$sync['url'], '/') . '/api/sync.php?acao=pacote');
    curl_setopt_array($ch, [CURLOPT_FILE => $fp, CURLOPT_TIMEOUT => 300, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $sync['token']]]);
    $ok = curl_exec($ch) && curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
    curl_close($ch);
    fclose($fp);
    $zip = new ZipArchive();
    if (!$ok || $zip->open($zipFile) !== true) { @unlink($zipFile); return false; }
    $zip->extractTo($tmp);
    $zip->close();
    if (!is_file("$tmp/index.php") || !is_file("$tmp/app/src/bootstrap.php")) return false;
    $root = dirname(__DIR__);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($tmp) + 1);
        if (str_replace('\\', '/', $rel) === 'app/config.local.php') continue;
        $dest = $root . DIRECTORY_SEPARATOR . $rel;
        if ($f->isDir()) { @mkdir($dest, 0775, true); continue; }
        copy($f->getPathname(), $dest);
    }
    @unlink($zipFile);
    return true;
}

$state = json_decode((string)setting_get('local_status', '{}'), true) ?: [];
$lastReconcile = 0; $lastUpdateCheck = time(); $lastSyncOk = $state['sync']['ok_at'] ?? null;
wlog('Programa da recepção iniciado (versão ' . app_version() . ').');

while (true) {
    $loopStart = microtime(true);
    $status = ['at' => gmdate('Y-m-d H:i:s'), 'host' => gethostname(), 'version' => app_version(),
               'sync' => ['ok' => false, 'ok_at' => $lastSyncOk], 'device' => ['configured' => false]];

    // 1) Nuvem
    if (!empty($sync['url']) && !empty($sync['token'])) {
        try {
            $r = sync_round();
            $lastSyncOk = gmdate('Y-m-d H:i:s');
            $status['sync'] = ['ok' => true, 'ok_at' => $lastSyncOk, 'skew' => $r['skew']];
            if ($r['sent'] || $r['got']) wlog("Sincronizado: {$r['sent']} enviado(s), {$r['got']} recebido(s).");
        } catch (Throwable $e) {
            $status['sync']['error'] = $e->getMessage();
            if (($state['sync']['error'] ?? '') !== $e->getMessage()) wlog('Sincronização: ' . $e->getMessage());
        }
    } else {
        $status['sync']['error'] = 'Sem endereço/chave da nuvem no config.local.php.';
    }

    // 2) Leitor facial
    $cfg = idface_cfg();
    if ($cfg['enabled'] && $cfg['ip'] !== '') {
        $status['device'] = ['configured' => true, 'ip' => $cfg['ip'], 'ok' => false];
        try {
            $n = idface_pull_logs();
            if ($n) wlog("$n passagem(ns) nova(s) da catraca.");
            $cmds = idface_run_commands();
            if ($cmds || time() - $lastReconcile >= 20) {
                $rc = idface_reconcile();
                $lastReconcile = time();
                if ($rc['created'] || $rc['blocked'] || $rc['unblocked'] || $rc['renamed'] || $rc['matched']) {
                    wlog("Leitor: {$rc['matched']} vinculado(s) pelo nome, {$rc['created']} criado(s), {$rc['blocked']} bloqueado(s), {$rc['unblocked']} liberado(s), {$rc['renamed']} renomeado(s).");
                }
                $status['device']['users'] = $rc['users'];
            } else {
                $status['device']['users'] = $state['device']['users'] ?? null;
            }
            $status['device']['ok'] = true;
            $status['device']['ok_at'] = gmdate('Y-m-d H:i:s');
        } catch (Throwable $e) {
            $status['device']['error'] = $e->getMessage();
            $status['device']['ok_at'] = $state['device']['ok_at'] ?? null;
            if (($state['device']['error'] ?? '') !== $e->getMessage()) wlog('Leitor: ' . $e->getMessage());
        }
    }

    $state = $status;
    setting_set('local_status', json_encode($status, JSON_UNESCAPED_UNICODE));

    // 3) Atualização automática (a cada 10 min)
    if (!$once && !empty($status['sync']['ok']) && time() - $lastUpdateCheck > 600) {
        $lastUpdateCheck = time();
        try {
            $v = cloud_request('versao')['version'] ?? '';
            if ($v !== '' && $v !== app_version() && app_version() !== 'dev') {
                wlog("Versão nova na nuvem ($v). Atualizando...");
                if (self_update()) { wlog('Atualizado. Reiniciando.'); exit(0); }
                wlog('Não foi possível atualizar agora.');
            }
        } catch (Throwable $e) {
            wlog('Verificação de versão: ' . $e->getMessage());
        }
    }

    if ($once) break;
    $wait = 3 - (microtime(true) - $loopStart);
    if ($wait > 0) usleep((int)($wait * 1_000_000));
}

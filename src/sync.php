<?php
declare(strict_types=1);

/**
 * Sincronização entre o sistema na nuvem (Hostinger) e o sistema local do PC da recepção.
 *
 * Cada tabela sincronizada tem a coluna sync_at (UTC, em milissegundos), atualizada sozinha pelo banco
 * a cada alteração. O PC da recepção envia o que mudou nele e recebe o que mudou na nuvem.
 * Em conflito (a mesma linha alterada nos dois lados sem internet), vale a alteração mais recente.
 * Exclusões viram "lápides" (sync_tombstones) para serem repetidas do outro lado.
 */

/** Tabelas sincronizadas, na ordem em que devem ser gravadas => chave primária. */
const SYNC_TABLES = [
    'plans'           => 'id',
    'students'        => 'id',
    'employees'       => 'id',
    'users'           => 'id',
    'memberships'     => 'id',
    'payments'        => 'id',
    'plan_requests'   => 'id',
    'employee_shifts' => 'id',
    'videos'          => 'id',
    'access_events'   => 'id',
    'user_avatars'    => 'user_id',
    'device_commands' => 'id',
    'settings'        => 'k',
];

/** Só estas configurações viajam entre nuvem e recepção (o resto é de cada lado). */
const SYNC_SETTINGS = ['site_content', 'idface_config', 'idface_users', 'local_status'];

/** Colunas binárias (vão em base64). */
const SYNC_BINARY = ['user_avatars' => ['data']];

/** Quantas linhas por tabela em cada rodada. */
const SYNC_LIMIT = ['user_avatars' => 20];

function sync_node(): string
{
    return (string)(config()['node'] ?? 'cloud');
}

function is_local_node(): bool
{
    return sync_node() === 'local';
}

/** Exclui uma linha e deixa a lápide para o outro lado excluir também. */
function sync_delete(string $table, string $id): void
{
    $pk = SYNC_TABLES[$table] ?? 'id';
    db()->prepare("DELETE FROM `$table` WHERE `$pk` = ?")->execute([$id]);
    if (isset(SYNC_TABLES[$table])) {
        db()->prepare('INSERT INTO sync_tombstones (tbl, row_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE sync_at = CURRENT_TIMESTAMP(3)')
            ->execute([$table, $id]);
    }
}

function sync_columns(string $table): array
{
    static $cache = [];
    if (!isset($cache[$table])) {
        $s = db()->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
        $s->execute([$table]);
        $cache[$table] = $s->fetchAll(PDO::FETCH_COLUMN);
    }
    return $cache[$table];
}

/**
 * Linhas alteradas depois do cursor de cada tabela.
 * Cursor = [sync_at, chave] da última linha recebida (paginação estável mesmo com muitas linhas no mesmo instante).
 */
function sync_export(array $cursors, int $limit = 300): array
{
    $pdo = db();
    $out = ['tables' => [], 'tombstones' => [], 'cursors' => $cursors, 'more' => false];
    $tables = SYNC_TABLES + ['sync_tombstones' => 'tbl'];
    foreach ($tables as $table => $pk) {
        $lim = SYNC_LIMIT[$table] ?? $limit;
        [$ts, $key] = $cursors[$table] ?? ['1970-01-01 00:00:00.000', ''];
        $keyExpr = $table === 'sync_tombstones' ? "CONCAT(tbl, '|', row_id)" : "`$pk`";
        $where = "(sync_at > ? OR (sync_at = ? AND $keyExpr > ?))";
        $args = [$ts, $ts, $key];
        if ($table === 'settings') {
            $where .= ' AND k IN (' . implode(',', array_fill(0, count(SYNC_SETTINGS), '?')) . ')';
            $args = array_merge($args, SYNC_SETTINGS);
        }
        $s = $pdo->prepare("SELECT *, $keyExpr AS _key FROM `$table` WHERE $where ORDER BY sync_at, $keyExpr LIMIT " . ($lim + 1));
        $s->execute($args);
        $rows = $s->fetchAll();
        if (count($rows) > $lim) {
            array_pop($rows);
            $out['more'] = true;
        }
        if (!$rows) continue;
        $last = end($rows);
        $out['cursors'][$table] = [$last['sync_at'], $last['_key']];
        foreach ($rows as &$r) {
            unset($r['_key']);
            foreach (SYNC_BINARY[$table] ?? [] as $col) {
                if (isset($r[$col])) $r[$col] = base64_encode($r[$col]);
            }
        }
        unset($r);
        if ($table === 'sync_tombstones') $out['tombstones'] = $rows;
        else $out['tables'][$table] = $rows;
    }
    return $out;
}

/** Grava o que veio do outro lado. Vale a versão mais recente de cada linha. */
function sync_apply(array $payload): array
{
    $pdo = db();
    $stats = ['gravadas' => 0, 'ignoradas' => 0, 'excluidas' => 0, 'erros' => []];
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach (SYNC_TABLES as $table => $pk) {
            $rows = $payload['tables'][$table] ?? [];
            if (!$rows) continue;
            $cols = array_flip(sync_columns($table));
            $get = $pdo->prepare("SELECT sync_at FROM `$table` WHERE `$pk` = ?");
            $tomb = $pdo->prepare('SELECT sync_at FROM sync_tombstones WHERE tbl = ? AND row_id = ?');
            foreach ($rows as $row) {
                if (!is_array($row) || !isset($row[$pk], $row['sync_at'])) continue;
                if ($table === 'settings' && !in_array($row['k'], SYNC_SETTINGS, true)) continue;
                $row = array_intersect_key($row, $cols);
                foreach (SYNC_BINARY[$table] ?? [] as $col) {
                    if (isset($row[$col])) $row[$col] = base64_decode((string)$row[$col]);
                }
                $get->execute([$row[$pk]]);
                $current = $get->fetchColumn();
                try {
                    if ($current === false) {
                        $tomb->execute([$table, (string)$row[$pk]]);
                        $deletedAt = $tomb->fetchColumn();
                        if ($deletedAt !== false && $deletedAt >= $row['sync_at']) { $stats['ignoradas']++; continue; }
                        $names = array_keys($row);
                        $pdo->prepare("INSERT INTO `$table` (`" . implode('`,`', $names) . '`) VALUES (' . implode(',', array_fill(0, count($names), '?')) . ')')
                            ->execute(array_values($row));
                        $stats['gravadas']++;
                    } elseif ($current < $row['sync_at']) {
                        $set = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($row)));
                        $pdo->prepare("UPDATE `$table` SET $set WHERE `$pk` = ?")->execute([...array_values($row), $row[$pk]]);
                        $stats['gravadas']++;
                    } else {
                        $stats['ignoradas']++;
                    }
                } catch (PDOException $e) {
                    // Ex.: o mesmo e-mail cadastrado nos dois lados sem internet. Registra e segue.
                    $stats['erros'][] = "$table {$row[$pk]}: " . $e->getMessage();
                }
            }
        }
        $upTomb = $pdo->prepare('INSERT INTO sync_tombstones (tbl, row_id, sync_at) VALUES (?, ?, ?)
                                 ON DUPLICATE KEY UPDATE sync_at = GREATEST(sync_at, VALUES(sync_at))');
        foreach ($payload['tombstones'] ?? [] as $t) {
            $table = (string)($t['tbl'] ?? '');
            if (!isset(SYNC_TABLES[$table])) continue;
            $pk = SYNC_TABLES[$table];
            if ($table === 'settings' && !in_array($t['row_id'], SYNC_SETTINGS, true)) continue;
            $del = $pdo->prepare("DELETE FROM `$table` WHERE `$pk` = ? AND sync_at <= ?");
            $del->execute([$t['row_id'], $t['sync_at']]);
            $stats['excluidas'] += $del->rowCount();
            $upTomb->execute([$table, $t['row_id'], $t['sync_at']]);
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    if ($stats['erros']) {
        error_log('sync: ' . implode(' | ', array_slice($stats['erros'], 0, 5)));
        $log = json_decode((string)setting_get('sync_errors', '[]'), true) ?: [];
        foreach ($stats['erros'] as $e) array_unshift($log, ['em' => now(), 'erro' => mb_substr($e, 0, 300)]);
        setting_set('sync_errors', json_encode(array_slice($log, 0, 30), JSON_UNESCAPED_UNICODE));
    }
    return $stats;
}

/** Chave que o PC da recepção usa para falar com a nuvem. */
function sync_check_token(): bool
{
    $h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    $given = preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : (string)($_GET['chave'] ?? '');
    $token = (string)setting_get('sync_token', '');
    return $token !== '' && $given !== '' && hash_equals($token, $given);
}

/** Situação do PC da recepção (enviada por ele a cada poucos segundos). */
function local_status(): array
{
    $s = json_decode((string)setting_get('local_status', '{}'), true) ?: [];
    $s['online'] = isset($s['at']) && (time() - strtotime($s['at'] . ' UTC')) < 60;
    $s['ago'] = isset($s['at']) ? time() - strtotime($s['at'] . ' UTC') : null;
    return $s;
}

function ago_text(?int $sec): string
{
    if ($sec === null) return 'nunca';
    if ($sec < 10) return 'agora';
    if ($sec < 60) return "há {$sec}s";
    if ($sec < 3600) return 'há ' . intdiv($sec, 60) . ' min';
    if ($sec < 86400) return 'há ' . intdiv($sec, 3600) . ' h';
    return 'há ' . intdiv($sec, 86400) . ' dia(s)';
}

/** Versão do sistema (gravada no deploy), para o PC da recepção se atualizar sozinho. */
function app_version(): string
{
    $f = __DIR__ . '/../VERSION';
    return is_file($f) ? trim((string)file_get_contents($f)) : 'dev';
}

/** Pasta com os scripts do PC da recepção (local/ no projeto, app/local/ no servidor). */
function local_dir(): string
{
    return is_dir(__DIR__ . '/../local') ? realpath(__DIR__ . '/../local') : __DIR__ . '/local';
}

/** Instalador (.bat) com o endereço da nuvem e a chave já preenchidos. */
function installer_bat(string $url, string $token): string
{
    $ps = (string)file_get_contents(local_dir() . '/instalar.ps1');
    $ps = str_replace(['__URL__', '__TOKEN__'], [str_replace("'", "''", $url), $token], $ps);
    $head = "@echo off\r\n"
        . "title Brother Fitness - instalador da recepcao\r\n"
        . "net session >nul 2>&1\r\n"
        . "if %errorlevel% equ 0 goto admin\r\n"
        . "echo Pedindo permissao de administrador...\r\n"
        . "powershell -NoProfile -Command \"Start-Process -FilePath '%~f0' -Verb RunAs\"\r\n"
        . "exit /b\r\n"
        . ":admin\r\n"
        . "powershell -NoProfile -ExecutionPolicy Bypass -Command \"\$c = [IO.File]::ReadAllText('%~f0'); \$i = \$c.IndexOf('#' + 'PS1-INICIO'); Invoke-Expression \$c.Substring(\$i)\"\r\n"
        . "exit /b\r\n"
        . "#PS1-INICIO\r\n";
    return $head . str_replace(["\r\n", "\n"], ["\n", "\r\n"], $ps);
}

<?php
declare(strict_types=1);

/**
 * Ponte com o leitor facial Control iD iDFace (roda no PC da recepção, que enxerga o leitor pela rede interna).
 *
 * Como o acesso é decidido:
 *  - O leitor reconhece o rosto e decide sozinho, mesmo sem internet e sem o PC ligado.
 *  - O sistema mantém no leitor um grupo "BF - Mensalidade bloqueada", ligado a uma regra de BLOQUEIO.
 *    Regras de bloqueio valem antes das de liberação: quem está no grupo é barrado; quem sai do grupo volta a passar.
 *  - O rosto continua cadastrado; só muda o grupo. Pagou, libera em segundos.
 *  - As passagens (access_logs) são trazidas para o sistema e sobem para a nuvem.
 */

require_once __DIR__ . '/membership.php';

const IDFACE_GROUP = 'BF - Mensalidade bloqueada';
const IDFACE_RULE = 'BF - Bloqueio por mensalidade';
const IDFACE_TZ = 'BF - 24 horas';

/** Códigos de evento do access_logs do iDFace. */
const IDFACE_EVENTS = [
    1 => 'Equipamento inválido', 2 => 'Parâmetros inválidos', 3 => 'Rosto não identificado', 4 => 'Identificação pendente',
    5 => 'Tempo esgotado', 6 => 'Barrado pelo leitor', 7 => 'Liberado pelo leitor', 8 => 'Acesso pendente',
    9 => 'Tentou abrir o menu', 10 => 'Liberado pelo sistema', 11 => 'Liberado pela botoeira', 12 => 'Liberado pela interface web',
    13 => 'Desistiu de passar', 14 => 'Sem resposta', 15 => 'Liberado pela interfonia',
];
const IDFACE_GRANTED = [7, 10, 11, 12, 15];

function idface_cfg(): array
{
    $c = json_decode((string)setting_get('idface_config', '{}'), true) ?: [];
    return $c + ['ip' => '', 'port' => 80, 'login' => 'admin', 'password' => 'admin', 'open_action' => 'sec_box', 'open_param' => 'id=65793, reason=3', 'enabled' => false, 'mode' => 'teste'];
}

final class IdFaceError extends RuntimeException {}

/** Chamada à API do leitor (JSON). Refaz o login se a sessão expirar. */
function idface_call(string $endpoint, array $body = [], int $timeout = 8, bool $retry = true): array
{
    static $session = null;
    $c = idface_cfg();
    if ($c['ip'] === '') throw new IdFaceError('Leitor sem IP configurado.');
    $base = 'http://' . $c['ip'] . ':' . (int)$c['port'] . '/';
    if ($session === null && $endpoint !== 'login.fcgi') {
        $r = idface_call('login.fcgi', ['login' => $c['login'], 'password' => $c['password']], 6, false);
        if (empty($r['session'])) throw new IdFaceError('Login no leitor recusado. Confira usuário e senha.');
        $session = $r['session'];
    }
    $url = $base . $endpoint . ($endpoint !== 'login.fcgi' ? '?session=' . rawurlencode((string)$session) : '');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass()),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => $timeout,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new IdFaceError('Leitor não respondeu (' . $err . ').');
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) $data = [];
    if (($code === 401 || stripos((string)($data['error'] ?? ''), 'session') !== false) && $retry && $endpoint !== 'login.fcgi') {
        $session = null;
        return idface_call($endpoint, $body, $timeout, false);
    }
    if ($code >= 400 || isset($data['error'])) {
        throw new IdFaceError('Leitor: ' . ($data['error'] ?? "HTTP $code"));
    }
    return $data;
}

function idface_load(string $object, array $where = [], array $extra = []): array
{
    $body = ['object' => $object] + $extra;
    if ($where) $body['where'] = [$object => $where];
    return idface_call('load_objects.fcgi', $body)[$object] ?? [];
}

function idface_create(string $object, array $values): array
{
    return idface_call('create_objects.fcgi', ['object' => $object, 'values' => $values])['ids'] ?? [];
}

function idface_destroy(string $object, array $where): void
{
    idface_call('destroy_objects.fcgi', ['object' => $object, 'where' => [$object => $where]]);
}

/** Cria (uma vez) grupo, horário e regra de bloqueio no leitor. Devolve o id do grupo de bloqueio. */
function idface_ensure_setup(): int
{
    static $cached = null, $at = 0;
    if ($cached !== null && time() - $at < 600) return $cached;

    $find = function (string $object, array $where) {
        $r = idface_load($object, $where);
        return $r ? (int)$r[0]['id'] : null;
    };
    $tz = $find('time_zones', ['name' => IDFACE_TZ]) ?? (int)idface_create('time_zones', [['name' => IDFACE_TZ]])[0];
    if (!idface_load('time_spans', ['time_zone_id' => $tz])) {
        idface_create('time_spans', [['time_zone_id' => $tz, 'start' => 0, 'end' => 86399, 'sun' => 1, 'mon' => 1, 'tue' => 1,
            'wed' => 1, 'thu' => 1, 'fri' => 1, 'sat' => 1, 'hol1' => 1, 'hol2' => 1, 'hol3' => 1]]);
    }
    $group = $find('groups', ['name' => IDFACE_GROUP]) ?? (int)idface_create('groups', [['name' => IDFACE_GROUP]])[0];
    $rule = $find('access_rules', ['name' => IDFACE_RULE]) ?? (int)idface_create('access_rules', [['name' => IDFACE_RULE, 'type' => 0, 'priority' => 0]])[0];
    if (!idface_load('group_access_rules', ['group_id' => $group, 'access_rule_id' => $rule])) {
        idface_create('group_access_rules', [['group_id' => $group, 'access_rule_id' => $rule]]);
    }
    if (!idface_load('access_rule_time_zones', ['access_rule_id' => $rule, 'time_zone_id' => $tz])) {
        idface_create('access_rule_time_zones', [['access_rule_id' => $rule, 'time_zone_id' => $tz]]);
    }
    foreach (idface_load('portals') as $p) {
        if (!idface_load('portal_access_rules', ['portal_id' => (int)$p['id'], 'access_rule_id' => $rule])) {
            idface_create('portal_access_rules', [['portal_id' => (int)$p['id'], 'access_rule_id' => $rule]]);
        }
    }
    $at = time();
    return $cached = $group;
}

/** Nome normalizado para comparar (sem acento, minúsculo, espaços simples). */
function name_key(string $name): string
{
    $n = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    return strtr($n, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
        'í' => 'i', 'î' => 'i', 'ì' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ö' => 'o',
        'ú' => 'u', 'û' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
}

/** Id do usuário no leitor, derivado do id do cadastro (não depende de numeração combinada entre nuvem e PC). */
function face_id_candidate(string $uuid, int $bump = 0): int
{
    return 100000 + ((crc32($uuid) + $bump) & 0x3FFFFFFF);
}

/** Quem deve estar no leitor e se deve passar. */
function idface_people(): array
{
    $pdo = db();
    $people = [];
    foreach (students_overview(true) as $s) {
        $people[] = ['type' => 'student', 'id' => $s['id'], 'name' => $s['name'], 'cpf' => (string)$s['cpf'],
                     'face_id' => $s['face_id'] ? (int)$s['face_id'] : null, 'active' => (int)$s['active'] === 1,
                     'allowed' => (bool)$s['granted'], 'status' => $s['status']];
    }
    foreach ($pdo->query('SELECT id, name, cpf, face_id, active FROM employees')->fetchAll() as $e) {
        $people[] = ['type' => 'employee', 'id' => $e['id'], 'name' => $e['name'], 'cpf' => (string)$e['cpf'],
                     'face_id' => $e['face_id'] ? (int)$e['face_id'] : null, 'active' => (int)$e['active'] === 1,
                     'allowed' => (int)$e['active'] === 1, 'status' => (int)$e['active'] ? 'active' : 'inactive'];
    }
    return $people;
}

/**
 * Deixa o leitor igual ao sistema: cria usuários que faltam, acerta nomes e bloqueios.
 * Usuários cadastrados direto no leitor e ainda sem vínculo não são mexidos (aparecem no painel para vincular).
 */
/**
 * Modo teste: o sistema só mexe no leitor para as pessoas que você cadastrar o rosto ou vincular pela página Catraca.
 * Os demais usuários do leitor (ex.: de um sistema antigo) ficam intocados. Modo completo: controla todos os cadastros ativos.
 */
function idface_test_mode(): bool
{
    return (idface_cfg()['mode'] ?? 'teste') !== 'completo';
}

function idface_reconcile(?string $include = null): array
{
    $pdo = db();
    $test = idface_test_mode();
    $group = idface_ensure_setup();
    $device = [];
    foreach (idface_load('users') as $u) $device[(int)$u['id']] = $u;

    $people = idface_people();
    $used = [];
    foreach ($people as $p) if ($p['face_id']) $used[$p['face_id']] = true;

    // Rostos cadastrados direto no leitor com o mesmo nome do cadastro: vincula sozinho (sem criar duplicado).
    $freeByName = []; $peopleByName = [];
    foreach ($device as $id => $u) if (!isset($used[$id])) $freeByName[name_key((string)$u['name'])][] = $id;
    foreach ($people as $p) $peopleByName[name_key($p['name'])][] = $p['id'];

    $created = 0; $renamed = 0; $matched = 0;
    $toCreate = [];
    foreach ($people as &$p) {
        if (!$p['face_id']) {
            if (!$p['active']) continue;             // cadastro inativo e nunca enviado: não precisa ir para o leitor
            if ($test && $p['id'] !== $include) continue;   // modo teste: só quem foi pedido pela recepção
            $key = name_key($p['name']);
            $table = $p['type'] === 'student' ? 'students' : 'employees';
            if (count($freeByName[$key] ?? []) === 1 && count($peopleByName[$key]) === 1) {
                $p['face_id'] = $freeByName[$key][0];
                $used[$p['face_id']] = true;
                $pdo->prepare("UPDATE `$table` SET face_id = ? WHERE id = ? AND face_id IS NULL")->execute([$p['face_id'], $p['id']]);
                $matched++;
                continue;
            }
            $bump = 0;
            do { $fid = face_id_candidate($p['id'], $bump++); } while (isset($used[$fid]) || isset($device[$fid]));
            $used[$fid] = true;
            $p['face_id'] = $fid;
            $pdo->prepare("UPDATE `$table` SET face_id = ? WHERE id = ? AND face_id IS NULL")->execute([$fid, $p['id']]);
        }
        $name = mb_substr($p['name'], 0, 60);
        if (!isset($device[$p['face_id']])) {
            $toCreate[] = ['id' => $p['face_id'], 'name' => $name, 'registration' => preg_replace('/\D/', '', $p['cpf'])];
        } elseif ((string)$device[$p['face_id']]['name'] !== $name) {
            idface_call('modify_objects.fcgi', ['object' => 'users', 'values' => ['name' => $name], 'where' => ['users' => ['id' => $p['face_id']]]]);
            $renamed++;
        }
    }
    unset($p);
    foreach (array_chunk($toCreate, 50) as $chunk) {
        idface_create('users', $chunk);
        $created += count($chunk);
        foreach ($chunk as $u) $device[$u['id']] = $u + ['image_timestamp' => 0];
    }

    // Bloqueios: entra no grupo quem não está em dia; sai quem regularizou.
    $blockedNow = [];
    foreach (idface_load('user_groups', ['group_id' => $group]) as $ug) $blockedNow[(int)$ug['user_id']] = true;
    $add = []; $removed = 0;
    $linked = [];
    foreach ($people as $p) {
        if (!$p['face_id']) continue;
        $linked[$p['face_id']] = $p;
        $mustBlock = !$p['allowed'];
        if ($mustBlock && !isset($blockedNow[$p['face_id']])) $add[] = ['user_id' => $p['face_id'], 'group_id' => $group];
        if (!$mustBlock && isset($blockedNow[$p['face_id']])) {
            idface_destroy('user_groups', ['user_id' => $p['face_id'], 'group_id' => $group]);
            $removed++;
        }
    }
    foreach (array_chunk($add, 50) as $chunk) idface_create('user_groups', $chunk);

    // Retrato do leitor para o painel (nuvem e recepção).
    $snap = [];
    foreach ($device as $id => $u) {
        $l = $linked[$id] ?? null;
        $snap[] = ['id' => $id, 'name' => (string)$u['name'], 'reg' => (string)($u['registration'] ?? ''),
                   'face' => array_key_exists('image_timestamp', $u) ? (int)$u['image_timestamp'] > 0 : null,
                   'link' => $l ? $l['type'] . ':' . $l['id'] : null,
                   'blocked' => $l ? !$l['allowed'] : isset($blockedNow[$id])];
    }
    usort($snap, fn($a, $b) => strcmp($a['name'], $b['name']));
    $json = json_encode($snap, JSON_UNESCAPED_UNICODE);
    if ($json !== setting_get('idface_users')) setting_set('idface_users', $json);

    return ['users' => count($device), 'created' => $created, 'matched' => $matched, 'renamed' => $renamed, 'blocked' => count($add), 'unblocked' => $removed];
}

/** Traz as passagens novas do leitor para o sistema. */
function idface_pull_logs(): int
{
    $pdo = db();
    $last = (int)setting_get('idface_last_log', '0');
    $logs = idface_load('access_logs', ['id' => ['>' => $last]], ['order' => ['id'], 'limit' => 200]);
    if (!$logs && $last > 0) {
        // Leitor reiniciado/zerado: os ids recomeçam do 1.
        $top = idface_load('access_logs', [], ['order' => ['descending', 'id'], 'limit' => 1]);
        if ($top && (int)$top[0]['id'] < $last) setting_set('idface_last_log', '0');
        return 0;
    }
    $byFace = [];
    foreach ($pdo->query('SELECT id, name, face_id FROM students WHERE face_id IS NOT NULL') as $r) $byFace[(int)$r['face_id']] = ['student', $r['id'], $r['name']];
    foreach ($pdo->query('SELECT id, name, face_id FROM employees WHERE face_id IS NOT NULL') as $r) $byFace[(int)$r['face_id']] = ['employee', $r['id'], $r['name']];
    $deviceNames = [];
    foreach (json_decode((string)setting_get('idface_users', '[]'), true) ?: [] as $u) $deviceNames[(int)$u['id']] = $u['name'];

    $ins = $pdo->prepare('INSERT IGNORE INTO access_events (id, device_id, device_event_id, student_id, employee_id, person_name, occurred_at, granted, reason, direction, event_code)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $n = 0;
    foreach ($logs as $l) {
        $event = (int)$l['event'];
        $uid = (int)($l['user_id'] ?? 0);
        $who = $byFace[$uid] ?? null;
        if (in_array($event, [9, 14], true)) { $last = max($last, (int)$l['id']); continue; }   // menu / sem resposta: não é passagem
        if (!$who && idface_test_mode()) { $last = max($last, (int)$l['id']); continue; }      // modo teste: só passagens de quem está vinculado
        $granted = in_array($event, IDFACE_GRANTED, true);
        $ins->execute([
            uuid(), 'idface', $l['id'] . '-' . $l['time'],
            $who && $who[0] === 'student' ? $who[1] : null,
            $who && $who[0] === 'employee' ? $who[1] : null,
            $who ? $who[2] : ($uid ? ($deviceNames[$uid] ?? "Usuário $uid do leitor") : null),
            date('Y-m-d H:i:s', (int)$l['time']), $granted ? 1 : 0,
            $event === 7 ? null : (IDFACE_EVENTS[$event] ?? "Evento $event"),
            $event === 13 ? null : 'entrada', $event,
        ]);
        $n += $ins->rowCount();
        $last = max($last, (int)$l['id']);
    }
    setting_set('idface_last_log', (string)$last);
    return $n;
}

/** Executa os pedidos feitos pelo painel (nuvem ou recepção). */
function idface_run_commands(): int
{
    $pdo = db();
    $rows = $pdo->query("SELECT * FROM device_commands WHERE status = 'pendente' ORDER BY created_at LIMIT 5")->fetchAll();
    $done = $pdo->prepare('UPDATE device_commands SET status = ?, result = ?, done_at = ? WHERE id = ?');
    foreach ($rows as $c) {
        if (strtotime($c['created_at']) < time() - 600) {
            $done->execute(['expirado', 'Pedido com mais de 10 minutos: não foi executado.', now(), $c['id']]);
            continue;
        }
        $done->execute(['executando', null, null, $c['id']]);
        try {
            $msg = match ($c['kind']) {
                'enroll_face' => idface_enroll($c),
                'open' => idface_open(),
                'sync' => (function () { idface_reconcile(); return 'Leitor atualizado.'; })(),
                'delete_user' => idface_delete_empty_user((int)$c['payload']),
                default => throw new IdFaceError('Pedido desconhecido.'),
            };
            $done->execute(['feito', mb_substr($msg, 0, 250), now(), $c['id']]);
        } catch (Throwable $e) {
            $done->execute(['erro', mb_substr($e->getMessage(), 0, 250), now(), $c['id']]);
        }
    }
    return count($rows);
}

/** Apaga do leitor um usuário criado pelo sistema que ficou sem uso (sem rosto e sem vínculo). */
function idface_delete_empty_user(int $faceId): string
{
    if ($faceId <= 0) return 'Nada a remover.';
    foreach (['students', 'employees'] as $t) {
        $c = db()->prepare("SELECT COUNT(*) FROM `$t` WHERE face_id = ?");
        $c->execute([$faceId]);
        if ($c->fetchColumn()) return 'Mantido: ainda vinculado a alguém.';
    }
    $u = idface_load('users', ['id' => $faceId]);
    if (!$u) return 'Já não existia no leitor.';
    if ((int)($u[0]['image_timestamp'] ?? 1) > 0) return 'Mantido: tem rosto cadastrado.';
    idface_destroy('user_groups', ['user_id' => $faceId]);
    idface_destroy('users', ['id' => $faceId]);
    return 'Usuário vazio removido do leitor.';
}

function idface_open(): string
{
    $c = idface_cfg();
    idface_call('execute_actions.fcgi', ['actions' => [['action' => $c['open_action'], 'parameters' => $c['open_param']]]]);
    return 'Catraca liberada.';
}

function idface_enroll(array $cmd): string
{
    $table = $cmd['person_type'] === 'employee' ? 'employees' : 'students';
    idface_reconcile((string)$cmd['person_id']);   // garante que a pessoa já existe no leitor
    $s = db()->prepare("SELECT face_id, name FROM `$table` WHERE id = ?");
    $s->execute([$cmd['person_id']]);
    $p = $s->fetch();
    if (!$p || !$p['face_id']) throw new IdFaceError('Pessoa não encontrada no leitor (cadastro inativo?).');
    $r = idface_call('remote_enroll.fcgi', ['type' => 'face', 'user_id' => (int)$p['face_id'], 'save' => true, 'sync' => true,
        'auto' => true, 'countdown' => 3, 'message' => 'Olhe para a câmera, ' . strtok((string)$p['name'], ' ')], 90);
    if (isset($r['success']) && !$r['success']) {
        $e = (string)($r['error'] ?? 'falhou');
        throw new IdFaceError($e === 'FACE_EXISTS' ? 'Esse rosto já está cadastrado para outra pessoa no leitor.' : "Cadastro não concluído ($e).");
    }
    idface_reconcile();
    return 'Rosto cadastrado no leitor.';
}

/** Pedido para o PC da recepção executar no leitor. */
function device_command(string $kind, ?string $personType = null, ?string $personId = null, ?string $payload = null): string
{
    $id = uuid();
    db()->prepare('INSERT INTO device_commands (id, kind, person_type, person_id, payload, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$id, $kind, $personType, $personId, $payload, auth_user()['id'] ?? null, now()]);
    return $id;
}

/** Liberação manual pela recepção: se o leitor estiver ligado ao sistema, libera um giro. */
function open_turnstile_if_configured(): string
{
    $c = idface_cfg();
    if (!$c['enabled'] || $c['ip'] === '') return '';
    device_command('open');
    return ' A catraca libera um giro em instantes.';
}

/** Situação de uma pessoa no leitor, pelo retrato enviado pelo PC da recepção. */
function face_info(?int $faceId): ?array
{
    if (!$faceId) return null;
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (json_decode((string)setting_get('idface_users', '[]'), true) ?: [] as $u) $map[(int)$u['id']] = $u;
    }
    return $map[$faceId] ?? null;
}

/** Quadro "Leitor facial" da ficha do aluno/funcionário. */
function face_panel(string $type, array $person, bool $allowed): string
{
    $info = face_info($person['face_id'] ? (int)$person['face_id'] : null);
    $cfg = idface_cfg();
    $back = h($_SERVER['REQUEST_URI'] ?? '/admin/');
    if (!$cfg['enabled'] || $cfg['ip'] === '') {
        $state = '<span class="badge badge-muted">Leitor não configurado</span>';
        $text = 'Configure o leitor em Catraca para enviar esta pessoa e cadastrar o rosto pelo sistema.';
    } elseif (!$info) {
        $state = '<span class="badge badge-muted">Aguardando o PC da recepção</span>';
        $text = 'Assim que o PC da recepção sincronizar, a pessoa é criada no leitor.';
    } elseif ($info['face'] === false) {
        $state = '<span class="badge badge-warn">Sem rosto</span>';
        $text = 'Já está no leitor com o nome “' . h($info['name']) . '”. Falta cadastrar o rosto.';
    } else {
        $state = $info['blocked'] ? '<span class="badge badge-bad">Barrado no leitor</span>' : '<span class="badge badge-ok">Liberado no leitor</span>';
        $text = 'Rosto cadastrado' . ($info['face'] === null ? ' (versão do leitor não informa a foto)' : '') . '. ' . ($allowed ? 'Passa na catraca.' : 'Fica barrado até regularizar.');
    }
    $btn = can('alunos') && $cfg['enabled'] && $cfg['ip'] !== ''
        ? '<form method="post" action="/admin/catraca.php" class="form-actions">' . csrf_field()
          . '<input type="hidden" name="action" value="enroll"><input type="hidden" name="type" value="' . h($type) . '">'
          . '<input type="hidden" name="person_id" value="' . h($person['id']) . '"><input type="hidden" name="back" value="' . $back . '">'
          . '<button class="btn btn-sm btn-ghost" type="submit">' . icon('camera') . ' ' . ($info && $info['face'] ? 'Recadastrar rosto' : 'Cadastrar rosto no leitor') . '</button></form>'
        : '';
    return '<section class="panel"><div class="panel-head"><h2>Leitor facial</h2>' . $state . '</div>'
        . '<p class="muted" style="margin:0">' . $text . '</p>' . $btn . '</section>';
}

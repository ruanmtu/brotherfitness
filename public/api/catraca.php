<?php
/**
 * Integração com catraca / leitor facial.
 * Autenticação: cabeçalho "Authorization: Bearer <chave>" (gerada em Gestão → Recepção).
 *
 *   GET  ?acao=consultar&cpf=...  (ou &aluno=<id>)  → o aluno pode entrar agora?
 *   POST ?acao=registrar  JSON {aluno|cpf, evento, quando?, liberado?} → registra a passagem e devolve a decisão
 *   GET  ?acao=sincronizar  → lista de alunos com a liberação atual (para catracas que decidem offline)
 */
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/membership.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
$token = preg_match('/Bearer\s+(\S+)/i', $auth, $m) ? $m[1] : (string)($_GET['chave'] ?? '');
if ($token === '') reply(401, ['erro' => 'Chave de acesso ausente.']);

$dev = db()->prepare('SELECT * FROM access_devices WHERE token_hash = ? AND active = 1');
$dev->execute([hash('sha256', $token)]);
$dev = $dev->fetch();
if (!$dev) reply(401, ['erro' => 'Chave inválida ou dispositivo desativado.']);
db()->prepare('UPDATE access_devices SET last_seen_at = ? WHERE id = ?')->execute([now(), $dev['id']]);

$body = json_decode((string)file_get_contents('php://input'), true) ?: [];
$in = fn(string $k) => trim((string)($body[$k] ?? $_POST[$k] ?? $_GET[$k] ?? ''));

/** Acha o aluno pelo id ou pelo CPF (com ou sem pontuação). */
function find_student(string $id, string $cpf): ?array
{
    if ($id !== '') {
        $s = db()->prepare('SELECT id, name, cpf FROM students WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }
    $digits = preg_replace('/\D/', '', $cpf);
    if (strlen($digits) !== 11) return null;
    $s = db()->prepare("SELECT id, name, cpf FROM students WHERE REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?");
    $s->execute([$digits]);
    return $s->fetch() ?: null;
}

$acao = $in('acao') ?: 'consultar';

if ($acao === 'sincronizar') {
    $out = [];
    foreach (students_overview() as $r) {
        $out[] = ['aluno' => $r['id'], 'nome' => $r['name'], 'cpf' => $r['cpf'], 'liberado' => $r['granted'], 'situacao' => $r['status']];
    }
    reply(200, ['gerado_em' => date('c'), 'alunos' => $out]);
}

$student = find_student($in('aluno'), $in('cpf'));

if ($acao === 'consultar') {
    if (!$student) reply(404, ['liberado' => false, 'motivo' => 'Aluno não encontrado.']);
    $a = student_access($student['id']);
    reply(200, ['liberado' => $a['granted'], 'situacao' => $a['status'], 'motivo' => $a['label'], 'aluno' => $student['id'], 'nome' => $student['name']]);
}

if ($acao === 'registrar') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['erro' => 'Use POST.']);
    $eventId = $in('evento') ?: uuid();
    $when = $in('quando');
    $when = $when !== '' && strtotime($when) ? date('Y-m-d H:i:s', strtotime($when)) : now();
    $a = $student ? student_access($student['id']) : null;
    $granted = $in('liberado') !== '' ? in_array(strtolower($in('liberado')), ['1', 'true', 'sim'], true) : (bool)($a['granted'] ?? false);
    try {
        db()->prepare('INSERT INTO access_events (id, device_id, device_event_id, student_id, occurred_at, granted, reason)
                       VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([uuid(), 'dev:' . $dev['id'], mb_substr($eventId, 0, 64), $student['id'] ?? null, $when, $granted ? 1 : 0,
                       $student ? ($granted ? null : $a['label']) : 'Não identificado']);
    } catch (PDOException $e) {
        if (!str_contains($e->getMessage(), 'Duplicate')) reply(500, ['erro' => 'Falha ao registrar.']);
        // Evento já recebido antes (reenvio da catraca): responde igual, sem duplicar.
    }
    reply(200, ['liberado' => $granted, 'motivo' => $a['label'] ?? 'Aluno não encontrado.', 'aluno' => $student['id'] ?? null, 'nome' => $student['name'] ?? null]);
}

reply(400, ['erro' => 'Ação desconhecida. Use consultar, registrar ou sincronizar.']);

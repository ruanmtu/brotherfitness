<?php
declare(strict_types=1);

/**
 * Regras de matrícula e acesso. Espelha src/domain/membership.js do back-end,
 * para que o painel e a catraca usem exatamente o mesmo critério.
 */

const STATUS_LABEL = [
    'active'    => 'Em dia',
    'overdue'   => 'Inadimplente',
    'blocked'   => 'Bloqueado',
    'expired'   => 'Vencido',
    'pending'   => 'Não iniciado',
    'cancelled' => 'Cancelado',
    'sem_matricula' => 'Sem matrícula',
];

const STATUS_CLASS = [
    'active'    => 'ok',
    'overdue'   => 'bad',
    'blocked'   => 'bad',
    'expired'   => 'warn',
    'pending'   => 'muted',
    'cancelled' => 'muted',
    'sem_matricula' => 'muted',
];

/** Situação da matrícula num dia. Só 'active' libera a catraca. */
function membership_status(array $m, array $payments, string $today, int $graceDays): string
{
    if ((int)$m['cancelled'] === 1) return 'cancelled';
    if ((int)$m['manual_block'] === 1) return 'blocked';
    if ($today < $m['start_date']) return 'pending';
    if ($today > $m['end_date']) return 'expired';

    $limit = add_days($today, -$graceDays);
    foreach ($payments as $p) {
        if ($p['paid_at'] === null && $p['due_date'] < $limit) return 'overdue';
    }
    return 'active';
}

/** Matrícula que vale hoje (ou, se não houver, a mais recente), com o plano. Renovações futuras não tomam o lugar da atual. */
function latest_membership(int|string $studentId): ?array
{
    $stmt = db()->prepare(
        'SELECT m.*, p.name AS plan_name, p.price_cents
         FROM memberships m JOIN plans p ON p.id = m.plan_id
         WHERE m.student_id = ? AND m.cancelled = 0
         ORDER BY (m.start_date <= ? AND m.end_date >= ?) DESC, m.end_date DESC LIMIT 1'
    );
    $t = today();
    $stmt->execute([$studentId, $t, $t]);
    return $stmt->fetch() ?: null;
}

function membership_payments(string $membershipId): array
{
    $stmt = db()->prepare('SELECT * FROM payments WHERE membership_id = ? ORDER BY due_date DESC');
    $stmt->execute([$membershipId]);
    return $stmt->fetchAll();
}

/**
 * Situação completa do aluno agora.
 * @return array{status:string,label:string,granted:bool,membership:?array,payments:array}
 */
function student_access(string $studentId): array
{
    $stmt = db()->prepare('SELECT active FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    $membership = latest_membership($studentId);
    $payments = $membership ? membership_payments($membership['id']) : [];

    if (!$student) {
        $status = 'sem_matricula';
    } elseif (!(int)$student['active']) {
        $status = 'inactive';
    } elseif (!$membership) {
        $status = 'sem_matricula';
    } else {
        $status = membership_status($membership, $payments, today(), (int)config()['grace_days']);
    }

    return [
        'status' => $status,
        'label' => $status === 'inactive' ? 'Cadastro inativo' : (STATUS_LABEL[$status] ?? $status),
        'granted' => $status === 'active' && (int)($student['active'] ?? 0) === 1,
        'membership' => $membership,
        'payments' => $payments,
    ];
}

function status_badge(string $status): string
{
    $label = STATUS_LABEL[$status] ?? $status;
    $cls = STATUS_CLASS[$status] ?? 'muted';
    if ($status === 'inactive') {
        $label = 'Cadastro inativo';
        $cls = 'bad';
    }
    return '<span class="badge badge-' . $cls . '">' . h($label) . '</span>';
}

/**
 * Todos os alunos com a situação calculada, em poucas consultas (para listas e painel).
 * Mesma regra de membership_status().
 */
function students_overview(bool $fresh = false): array
{
    static $rows = null;
    if ($rows !== null && !$fresh) return $rows;
    $pdo = db();
    $list = $pdo->prepare(
        'SELECT s.id, s.name, s.cpf, s.email, s.phone, s.active, s.created_at, s.face_id,
                m.id AS mid, m.start_date, m.end_date, m.manual_block, p.name AS plan_name,
                (SELECT 1 FROM users u WHERE u.student_id = s.id LIMIT 1) AS has_login
         FROM students s
         LEFT JOIN memberships m ON m.id = (
             SELECT m2.id FROM memberships m2 WHERE m2.student_id = s.id AND m2.cancelled = 0
             ORDER BY (m2.start_date <= :t1 AND m2.end_date >= :t2) DESC, m2.end_date DESC LIMIT 1)
         LEFT JOIN plans p ON p.id = m.plan_id
         ORDER BY s.name'
    );
    $list->execute(['t1' => today(), 't2' => today()]);
    $list = $list->fetchAll();

    $limit = add_days(today(), -(int)config()['grace_days']);
    $st = $pdo->prepare('SELECT DISTINCT membership_id FROM payments WHERE paid_at IS NULL AND due_date < ?');
    $st->execute([$limit]);
    $overdue = array_flip($st->fetchAll(PDO::FETCH_COLUMN));

    $today = today();
    $rows = [];
    foreach ($list as $r) {
        if (!(int)$r['active']) $status = 'inactive';
        elseif (!$r['mid']) $status = 'sem_matricula';
        elseif ((int)$r['manual_block']) $status = 'blocked';
        elseif ($today < $r['start_date']) $status = 'pending';
        elseif ($today > $r['end_date']) $status = 'expired';
        elseif (isset($overdue[$r['mid']])) $status = 'overdue';
        else $status = 'active';
        $r['status'] = $status;
        $r['granted'] = $status === 'active';
        $rows[] = $r;
    }
    return $rows;
}

/** Registra uma passagem pela recepção ou catraca. */
function record_access(string $studentId, bool $granted, string $device, ?string $reason = null, ?string $by = null, ?string $eventId = null, ?string $when = null): void
{
    db()->prepare('INSERT INTO access_events (id, device_id, device_event_id, student_id, occurred_at, granted, reason, registered_by)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([uuid(), $device, $eventId ?? uuid(), $studentId, $when ?? now(), $granted ? 1 : 0, $reason, $by]);
}

const PAYMENT_METHODS = ['dinheiro' => 'Dinheiro', 'pix' => 'Pix', 'debito' => 'Cartão de débito', 'credito' => 'Cartão de crédito',
                         'online' => 'Pagamento online', 'manual' => 'Manual'];

function method_label(?string $m): string
{
    return PAYMENT_METHODS[$m ?? ''] ?? ($m ?: '—');
}

/** Cria matrícula + primeira mensalidade. Devolve a data de término. */
function create_membership(string $studentId, array $plan, string $start): string
{
    $pdo = db();
    $end = add_days($start, (int)$plan['duration_days'] - 1);
    $mid = uuid();
    $now = now();
    $pdo->prepare('INSERT INTO memberships (id, student_id, plan_id, start_date, end_date, cancelled, manual_block, created_at, updated_at)
                   VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?)')
        ->execute([$mid, $studentId, $plan['id'], $start, $end, $now, $now]);
    $pdo->prepare('INSERT INTO payments (id, membership_id, amount_cents, due_date, paid_at, method, updated_at)
                   VALUES (?, ?, ?, ?, NULL, NULL, ?)')
        ->execute([uuid(), $mid, $plan['price_cents'], $start, $now]);
    return $end;
}

function find_plan(string $id, bool $onlyActive = true): ?array
{
    $s = db()->prepare('SELECT * FROM plans WHERE id = ?' . ($onlyActive ? ' AND active = 1' : ''));
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Data em que uma renovação começaria: dia seguinte ao fim da matrícula atual (ou hoje). */
function renewal_start(string $studentId): string
{
    $s = db()->prepare('SELECT MAX(end_date) FROM memberships WHERE student_id = ? AND cancelled = 0');
    $s->execute([$studentId]);
    $last = $s->fetchColumn();
    return $last && $last >= today() ? add_days($last, 1) : today();
}

/** Aluno logado na área do aluno (com os dados do cadastro). */
function student_me(): array
{
    $u = auth_user();
    if (!$u || $u['role'] !== 'student') redirect('/login.php');
    if (empty($u['student_id'])) {
        $_SESSION = [];
        back_with('error', 'Esta conta não está vinculada a um aluno.', '/login.php');
    }
    $s = db()->prepare('SELECT * FROM students WHERE id = ?');
    $s->execute([$u['student_id']]);
    $st = $s->fetch();
    if (!$st) redirect('/logout.php');
    return [$u, $st];
}

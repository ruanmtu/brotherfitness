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

/** Matrícula mais recente e não cancelada, com plano. */
function latest_membership(int|string $studentId): ?array
{
    $stmt = db()->prepare(
        'SELECT m.*, p.name AS plan_name, p.price_cents
         FROM memberships m JOIN plans p ON p.id = m.plan_id
         WHERE m.student_id = ? AND m.cancelled = 0
         ORDER BY m.end_date DESC LIMIT 1'
    );
    $stmt->execute([$studentId]);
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

<?php
/**
 * Recebe todas as ações de escrita da gestão (POST). Valida, grava e volta para a tela de origem.
 */
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/membership.php';

require_role('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/admin/');
csrf_check();

$back = (string)($_POST['back'] ?? '/admin/');
if (!str_starts_with($back, '/admin/')) $back = '/admin/';   // evita redirecionamento para fora

function fail(string $back, string $message): void
{
    flash_set('error', $message);
    redirect($back);
}

function ok(string $back, string $message): void
{
    flash_set('ok', $message);
    redirect($back);
}

$action = (string)($_POST['action'] ?? '');
$pdo = db();

switch ($action) {

    case 'create_student': {
        $name = trim((string)($_POST['name'] ?? ''));
        $cpf = trim((string)($_POST['cpf'] ?? '')) ?: null;
        $email = strtolower(trim((string)($_POST['email'] ?? ''))) ?: null;
        $phone = trim((string)($_POST['phone'] ?? '')) ?: null;
        $password = (string)($_POST['password'] ?? '');

        if (mb_strlen($name) < 2) fail($back, 'Informe o nome do aluno.');
        if ($password !== '' && mb_strlen($password) < 6) fail($back, 'A senha precisa ter pelo menos 6 caracteres.');
        if ($password !== '' && !$email) fail($back, 'Informe o e-mail para criar o acesso do aluno.');
        if ($email) {
            $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetch()) fail($back, 'Este e-mail já está em uso.');
        }

        $id = uuid();
        $now = now();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO students (id, name, cpf, email, phone, active, created_at, updated_at)
                           VALUES (?, ?, ?, ?, ?, 1, ?, ?)')
                ->execute([$id, $name, $cpf, $email, $phone, $now, $now]);
            if ($password !== '') {
                $pdo->prepare('INSERT INTO users (id, email, password_hash, role, student_id, active, created_at)
                               VALUES (?, ?, ?, "student", ?, 1, ?)')
                    ->execute([uuid(), $email, password_hash($password, PASSWORD_DEFAULT), $id, $now]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            fail($back, str_contains($e->getMessage(), 'Duplicate') ? 'CPF já cadastrado.' : 'Não foi possível cadastrar.');
        }
        ok('/admin/aluno.php?id=' . urlencode($id), 'Aluno cadastrado.');
    }

    case 'create_plan': {
        $name = trim((string)($_POST['name'] ?? ''));
        $price = parse_money((string)($_POST['price'] ?? ''));
        $days = (int)($_POST['duration_days'] ?? 0);
        if ($name === '' || $price === null) fail($back, 'Informe nome e valor válidos.');
        if ($days < 1) fail($back, 'A duração precisa ser de pelo menos 1 dia.');
        $pdo->prepare('INSERT INTO plans (id, name, price_cents, duration_days, active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([uuid(), $name, $price, $days, now()]);
        ok($back, 'Plano criado.');
    }

    case 'new_membership': {
        $studentId = (string)($_POST['student_id'] ?? '');
        $planId = (string)($_POST['plan_id'] ?? '');
        $start = (string)($_POST['start_date'] ?? '');
        if (!valid_date($start)) fail($back, 'Data de início inválida.');

        $plan = $pdo->prepare('SELECT * FROM plans WHERE id = ? AND active = 1');
        $plan->execute([$planId]);
        $plan = $plan->fetch();
        if (!$plan) fail($back, 'Plano não encontrado.');

        $end = add_days($start, (int)$plan['duration_days'] - 1);
        $mid = uuid();
        $now = now();
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO memberships (id, student_id, plan_id, start_date, end_date, cancelled, manual_block, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, 0, 0, ?, ?)')
            ->execute([$mid, $studentId, $planId, $start, $end, $now, $now]);
        // Primeira mensalidade gerada automaticamente, vencendo no início da vigência.
        $pdo->prepare('INSERT INTO payments (id, membership_id, amount_cents, due_date, paid_at, method, updated_at)
                       VALUES (?, ?, ?, ?, NULL, NULL, ?)')
            ->execute([uuid(), $mid, $plan['price_cents'], $start, $now]);
        $pdo->commit();
        ok($back, 'Matrícula criada até ' . date_br($end) . '.');
    }

    case 'add_payment': {
        $mid = (string)($_POST['membership_id'] ?? '');
        $amount = parse_money((string)($_POST['amount'] ?? ''));
        $due = (string)($_POST['due_date'] ?? '');
        if ($amount === null) fail($back, 'Valor inválido.');
        if (!valid_date($due)) fail($back, 'Vencimento inválido.');
        $pdo->prepare('INSERT INTO payments (id, membership_id, amount_cents, due_date, paid_at, method, updated_at)
                       VALUES (?, ?, ?, ?, NULL, NULL, ?)')
            ->execute([uuid(), $mid, $amount, $due, now()]);
        ok($back, 'Mensalidade lançada.');
    }

    case 'pay': {
        $stmt = $pdo->prepare('UPDATE payments SET paid_at = ?, method = ?, updated_at = ? WHERE id = ? AND paid_at IS NULL');
        $stmt->execute([now(), 'manual', now(), (string)($_POST['payment_id'] ?? '')]);
        if ($stmt->rowCount() === 0) fail($back, 'Pagamento não encontrado ou já quitado.');
        ok($back, 'Pagamento registrado.');
    }

    case 'block':
    case 'unblock': {
        $blocked = $action === 'block' ? 1 : 0;
        $m = latest_membership((string)($_POST['student_id'] ?? ''));
        if (!$m) fail($back, 'Aluno sem matrícula ativa.');
        $pdo->prepare('UPDATE memberships SET manual_block = ?, updated_at = ? WHERE id = ?')
            ->execute([$blocked, now(), $m['id']]);
        ok($back, $blocked ? 'Acesso bloqueado.' : 'Acesso liberado.');
    }

    case 'cancel_membership': {
        $pdo->prepare('UPDATE memberships SET cancelled = 1, updated_at = ? WHERE id = ?')
            ->execute([now(), (string)($_POST['membership_id'] ?? '')]);
        ok($back, 'Matrícula cancelada.');
    }

    default:
        fail($back, 'Ação desconhecida.');
}

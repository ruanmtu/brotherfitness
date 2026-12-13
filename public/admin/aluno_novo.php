<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

require_perm('alunos');
$pdo = db();
$plans = $pdo->query('SELECT * FROM plans WHERE active = 1 ORDER BY sort_order, price_cents')->fetchAll();

if (post_action() === 'create') {
    $name = post('name');
    $cpf = post('cpf') ?: null;
    $email = strtolower(post('email')) ?: null;
    $password = (string)($_POST['password'] ?? '');
    $birth = post('birth_date');
    if (mb_strlen($name) < 2) back_with('error', 'Informe o nome do aluno.');
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'E-mail inválido.');
    if ($password !== '' && mb_strlen($password) < 6) back_with('error', 'A senha precisa ter pelo menos 6 caracteres.');
    if ($password !== '' && !$email) back_with('error', 'Informe o e-mail para criar o acesso do aluno.');
    if ($birth !== '' && !valid_date($birth)) back_with('error', 'Data de nascimento inválida.');
    if ($email && $password !== '') {
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $chk->execute([$email]);
        if ($chk->fetch()) back_with('error', 'Este e-mail já é usado por outro acesso.');
    }
    $plan = post('plan_id') !== '' ? find_plan(post('plan_id')) : null;
    $start = post('start_date') ?: today();
    if ($plan && !valid_date($start)) back_with('error', 'Data de início inválida.');

    $id = uuid();
    $now = now();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO students (id, name, cpf, email, phone, birth_date, address, emergency_contact, notes, active, created_at, updated_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)')
            ->execute([$id, $name, $cpf, $email, post('phone') ?: null, $birth ?: null, post('address') ?: null,
                       post('emergency_contact') ?: null, post('notes') ?: null, $now, $now]);
        if ($password !== '') {
            $pdo->prepare('INSERT INTO users (id, email, password_hash, role, student_id, active, created_at) VALUES (?, ?, ?, "student", ?, 1, ?)')
                ->execute([uuid(), $email, password_hash($password, PASSWORD_DEFAULT), $id, $now]);
        }
        if ($plan) create_membership($id, $plan, $start);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        back_with('error', str_contains($e->getMessage(), 'Duplicate') ? 'CPF já cadastrado.' : 'Não foi possível cadastrar.');
    }
    back_with('ok', 'Aluno cadastrado.', '/admin/aluno.php?id=' . urlencode($id));
}

$GLOBALS['bf_nav'] = '/admin/alunos.php';
page_start('Novo aluno', 'admin');
?>
<div class="page-head">
  <div><a class="back" href="/admin/alunos.php">← Alunos</a><h1>Novo aluno</h1><p>Com e-mail e senha, o aluno também acessa a área do aluno.</p></div>
</div>
<form method="post" class="cols">
  <?= csrf_field() ?><input type="hidden" name="action" value="create">
  <section class="panel">
    <h2>Dados pessoais</h2>
    <div class="form-grid">
      <label class="full">Nome completo <input name="name" required minlength="2" autofocus></label>
      <label>CPF <input name="cpf" placeholder="000.000.000-00" inputmode="numeric"></label>
      <label>Nascimento <input type="date" name="birth_date"></label>
      <label>Telefone / WhatsApp <input name="phone" inputmode="tel"></label>
      <label>E-mail <input type="email" name="email"></label>
      <label class="full">Endereço <input name="address"></label>
      <label class="full">Contato de emergência <input name="emergency_contact" placeholder="Nome e telefone"></label>
      <label class="full">Observações <textarea name="notes" placeholder="Restrições, objetivos, informações de saúde..."></textarea></label>
    </div>
  </section>
  <div>
    <section class="panel">
      <h2>Matrícula</h2>
      <div class="form-grid">
        <label class="full">Plano
          <select name="plan_id">
            <option value="">Matricular depois</option>
            <?php foreach ($plans as $p): ?><option value="<?= h($p['id']) ?>"><?= h($p['name']) ?> · <?= money((int)$p['price_cents']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="full">Início <input type="date" name="start_date" value="<?= today() ?>"></label>
      </div>
      <p class="hint" style="margin-top:10px">A primeira mensalidade é lançada automaticamente, vencendo no início.</p>
    </section>
    <section class="panel">
      <h2>Acesso à área do aluno</h2>
      <label>Senha (opcional) <input type="password" name="password" minlength="6" placeholder="mínimo 6 caracteres" autocomplete="new-password"></label>
      <p class="hint" style="margin-top:10px">O login é o e-mail informado ao lado.</p>
    </section>
    <div class="form-actions"><button class="btn btn-lg btn-block" type="submit"><?= icon('check') ?> Cadastrar aluno</button></div>
  </div>
</form>
<?php page_end();

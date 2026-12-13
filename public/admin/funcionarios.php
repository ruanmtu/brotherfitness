<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/employees.php';

require_perm('funcionarios');
$pdo = db();
$owner = is_owner();

if (post_action() === 'create') {
    $d = employee_input($owner);
    $id = uuid();
    $d += ['salary_cents' => null, 'permissions' => implode(',', POSITIONS[$d['position']][1])];
    $pdo->prepare('INSERT INTO employees (id, name, position, job_title, cpf, email, phone, birth_date, hired_at, salary_cents, address, notes, permissions, active, created_at, updated_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)')
        ->execute([$id, $d['name'], $d['position'], $d['job_title'], $d['cpf'], $d['email'], $d['phone'], $d['birth_date'], $d['hired_at'],
                   $d['salary_cents'], $d['address'], $d['notes'], $d['permissions'], now(), now()]);
    back_with('ok', 'Funcionário cadastrado. Agora crie o login e a escala.', '/admin/funcionario.php?id=' . urlencode($id));
}

$show = get_param('f', 'ativos');
$list = $pdo->query('SELECT e.*, u.id AS uid, u.active AS uactive, u.last_login_at,
                            (SELECT COUNT(*) FROM employee_shifts s WHERE s.employee_id = e.id) AS shifts
                     FROM employees e LEFT JOIN users u ON u.employee_id = e.id
                     ORDER BY e.active DESC, e.name')->fetchAll();
$rows = array_filter($list, fn($e) => $show === 'todos' || ($show === 'ativos') === (bool)(int)$e['active']);
$payroll = array_sum(array_map(fn($e) => (int)$e['active'] ? (int)$e['salary_cents'] : 0, $list));

page_start('Funcionários', 'admin');
?>
<div class="page-head">
  <div><h1>Funcionários</h1><p>Equipe, cargos, acessos ao sistema e escala.</p></div>
  <div class="head-actions"><a class="btn btn-outline" href="/admin/escala.php"><?= icon('calendar') ?> Ver escala</a></div>
</div>

<div class="kpis">
  <div class="kpi"><div class="k-ico"><?= icon('briefcase') ?></div><div class="k-num"><?= count(array_filter($list, fn($e) => (int)$e['active'])) ?></div><div class="k-lbl">Funcionários ativos</div></div>
  <div class="kpi"><div class="k-ico"><?= icon('key') ?></div><div class="k-num"><?= count(array_filter($list, fn($e) => $e['uid'] && (int)$e['uactive'] && (int)$e['active'])) ?></div><div class="k-lbl">Com acesso ao sistema</div></div>
  <?php if ($owner): ?><div class="kpi"><div class="k-ico"><?= icon('money') ?></div><div class="k-num"><?= money($payroll) ?></div><div class="k-lbl">Folha mensal (salários)</div></div><?php endif; ?>
</div>

<div class="cols">
  <section class="panel">
    <div class="tabs">
      <a href="?f=ativos" class="<?= $show === 'ativos' ? 'on' : '' ?>">Ativos</a>
      <a href="?f=inativos" class="<?= $show === 'inativos' ? 'on' : '' ?>">Desligados</a>
      <a href="?f=todos" class="<?= $show === 'todos' ? 'on' : '' ?>">Todos</a>
    </div>
    <?php if (!$rows): ?>
      <div class="empty"><?= icon('briefcase') ?><div>Nenhum funcionário aqui.</div></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Nome</th><th>Cargo</th><th>Acesso ao sistema</th><th>Escala</th></tr></thead>
        <tbody><?php foreach ($rows as $e): ?>
          <tr>
            <td><a class="row-link" href="/admin/funcionario.php?id=<?= h($e['id']) ?>"><?= h($e['name']) ?></a><span class="sub"><?= h($e['phone'] ?: ($e['email'] ?: '—')) ?></span></td>
            <td><?= h(position_label($e['position'])) ?><?= $e['job_title'] ? '<span class="sub">' . h($e['job_title']) . '</span>' : '' ?></td>
            <td><?= $e['uid'] ? ((int)$e['uactive'] ? '<span class="badge badge-ok">Ativo</span>' : '<span class="badge badge-muted">Desativado</span>') : '<span class="badge badge-muted">Sem login</span>' ?></td>
            <td><?= (int)$e['shifts'] ? (int)$e['shifts'] . ' turno(s)' : '<span class="muted">—</span>' ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>Novo funcionário</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <?php employee_form(null, $owner); ?>
      <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?> Cadastrar</button></div>
    </form>
  </section>
</div>
<?php page_end();

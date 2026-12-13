<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

require_perm('alunos');
$q = mb_strtolower(get_param('q'));
$f = get_param('f', 'todos');
$filters = ['todos' => 'Todos', 'active' => 'Em dia', 'overdue' => 'Inadimplentes', 'blocked' => 'Bloqueados',
            'expired' => 'Vencidos', 'sem_matricula' => 'Sem matrícula', 'inactive' => 'Inativos'];
if (!isset($filters[$f])) $f = 'todos';

$all = students_overview();
$counts = array_count_values(array_column($all, 'status'));
$digits = preg_replace('/\D/', '', $q);
$rows = array_filter($all, function ($r) use ($q, $f, $digits) {
    if ($f !== 'todos' && $r['status'] !== $f) return false;
    if ($q === '') return true;
    return str_contains(mb_strtolower($r['name']), $q)
        || ($digits !== '' && str_contains(preg_replace('/\D/', '', (string)$r['cpf']), $digits))
        || str_contains(mb_strtolower((string)$r['email']), $q);
});

page_start('Alunos', 'admin');
?>
<div class="page-head">
  <div><h1>Alunos</h1><p><?= count($all) ?> cadastrados.</p></div>
  <a class="btn" href="/admin/aluno_novo.php"><?= icon('plus') ?> Novo aluno</a>
</div>

<div class="tabs">
  <?php foreach ($filters as $k => $label): ?>
    <a href="?f=<?= h($k) ?>&q=<?= h(urlencode($q)) ?>" class="<?= $f === $k ? 'on' : '' ?>"><?= h($label) ?><span class="count"><?= $k === 'todos' ? count($all) : ($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<section class="panel">
  <form class="toolbar" method="get">
    <input type="hidden" name="f" value="<?= h($f) ?>">
    <div class="search-box"><?= icon('search') ?><input type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar por nome, CPF ou e-mail"></div>
    <button class="btn btn-sm" type="submit">Buscar</button>
  </form>
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('users') ?><div>Nenhum aluno encontrado.</div></div>
  <?php else: ?>
    <div class="table-wrap"><table>
      <thead><tr><th>Aluno</th><th>Plano</th><th>Vence</th><th>Situação</th><th>Catraca</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="row-link" href="/admin/aluno.php?id=<?= h($r['id']) ?>"><?= h($r['name']) ?></a><span class="sub"><?= h($r['cpf'] ?: ($r['phone'] ?: ($r['email'] ?: '—'))) ?></span></td>
          <td><?= h($r['plan_name'] ?? '—') ?></td>
          <td><?= date_br($r['end_date']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td><?= $r['granted'] ? '<span class="badge badge-ok">Liberada</span>' : '<span class="badge badge-bad">Bloqueada</span>' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php page_end();

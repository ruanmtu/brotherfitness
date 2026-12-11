<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

require_role('admin');
$q = trim((string)($_GET['q'] ?? ''));

$stmt = db()->prepare(
    "SELECT s.id, s.name, s.cpf, s.email, s.active FROM students s
     WHERE s.name LIKE ? OR s.cpf LIKE ? ORDER BY s.name LIMIT 300"
);
$like = "%$q%";
$stmt->execute([$like, $like]);
$students = $stmt->fetchAll();

$counts = ['total' => 0, 'active' => 0, 'overdue' => 0, 'blocked' => 0];
$rows = [];
$all = db()->query('SELECT id, active FROM students')->fetchAll();
foreach ($all as $s) {
    $counts['total']++;
    $st = student_access($s['id'])['status'];
    if ($st === 'active') $counts['active']++;
    if ($st === 'overdue') $counts['overdue']++;
    if ($st === 'blocked') $counts['blocked']++;
}
foreach ($students as $s) {
    $rows[] = ['s' => $s, 'access' => student_access($s['id'])];
}

page_start('Painel', 'admin');
?>
<div class="page-head">
  <div><h1>Painel</h1><p class="muted">Visão geral da academia.</p></div>
  <a class="btn" href="/admin/alunos.php">+ Novo aluno</a>
</div>

<div class="stats">
  <div class="stat"><div class="num"><?= $counts['total'] ?></div><div class="lbl">Alunos</div></div>
  <div class="stat accent"><div class="num"><?= $counts['active'] ?></div><div class="lbl">Em dia</div></div>
  <div class="stat"><div class="num"><?= $counts['overdue'] ?></div><div class="lbl">Inadimplentes</div></div>
  <div class="stat"><div class="num"><?= $counts['blocked'] ?></div><div class="lbl">Bloqueados</div></div>
</div>

<form class="search" method="get">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Buscar por nome ou CPF">
  <button class="btn btn-sm" type="submit">Buscar</button>
</form>

<div class="table-wrap"><table>
  <thead><tr><th>Aluno</th><th>CPF</th><th>Situação</th><th>Catraca</th><th></th></tr></thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="5" class="muted">Nenhum aluno encontrado.</td></tr>
  <?php endif; ?>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= h($r['s']['name']) ?></td>
      <td><?= h($r['s']['cpf'] ?? '—') ?></td>
      <td><?= status_badge($r['access']['status']) ?></td>
      <td><?= $r['access']['granted'] ? '<span class="badge badge-ok">Liberada</span>' : '<span class="badge badge-bad">Bloqueada</span>' ?></td>
      <td><a href="/admin/aluno.php?id=<?= h($r['s']['id']) ?>">Abrir</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php page_end();

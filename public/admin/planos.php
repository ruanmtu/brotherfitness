<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_role('admin');
$plans = db()->query('SELECT * FROM plans ORDER BY active DESC, price_cents')->fetchAll();

page_start('Planos', 'admin');
?>
<div class="page-head"><div><h1>Planos</h1><p class="muted">Os planos ativos aparecem no site.</p></div></div>
<div class="table-wrap"><table>
  <thead><tr><th>Plano</th><th>Valor</th><th>Duração</th><th>Situação</th></tr></thead>
  <tbody>
  <?php foreach ($plans as $p): ?>
    <tr>
      <td><?= h($p['name']) ?></td>
      <td><?= money((int)$p['price_cents']) ?></td>
      <td><?= (int)$p['duration_days'] ?> dias</td>
      <td><?= (int)$p['active'] ? '<span class="badge badge-ok">Ativo</span>' : '<span class="badge badge-muted">Inativo</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>

<div class="card form-card section-gap">
  <h3>Novo plano</h3>
  <form method="post" action="/admin/acao.php" class="stack">
    <?= csrf_field() ?><input type="hidden" name="action" value="create_plan"><input type="hidden" name="back" value="/admin/planos.php">
    <label>Nome <input name="name" required placeholder="Mensal, Trimestral..."></label>
    <div class="row">
      <label>Valor (R$) <input name="price" placeholder="119,90" required></label>
      <label>Duração (dias) <input type="number" name="duration_days" min="1" value="30" required></label>
    </div>
    <button class="btn" type="submit">Criar plano</button>
  </form>
</div>
<?php page_end();

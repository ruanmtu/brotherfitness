<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_perm('planos');
$pdo = db();

$read = function (): array {
    $name = post('name');
    $price = parse_money(post('price'));
    $days = (int)post('duration_days');
    if ($name === '' || $price === null) back_with('error', 'Informe nome e valor válidos.');
    if ($days < 1) back_with('error', 'A duração precisa ser de pelo menos 1 dia.');
    $features = implode("\n", array_filter(array_map('trim', explode("\n", str_replace("\r", '', (string)($_POST['features'] ?? ''))))));
    return [$name, $price, $days, post('description') ?: null, $features ?: null, isset($_POST['featured']) ? 1 : 0, (int)post('sort_order')];
};

switch (post_action()) {
    case null:
        break;
    case 'create':
        [$n, $p, $d, $desc, $f, $feat, $sort] = $read();
        if ($feat) $pdo->exec('UPDATE plans SET featured = 0');
        $pdo->prepare('INSERT INTO plans (id, name, price_cents, duration_days, description, features, featured, sort_order, active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)')
            ->execute([uuid(), $n, $p, $d, $desc, $f, $feat, $sort, now()]);
        back_with('ok', 'Plano criado.');
    case 'update':
        [$n, $p, $d, $desc, $f, $feat, $sort] = $read();
        if ($feat) $pdo->exec('UPDATE plans SET featured = 0');
        $pdo->prepare('UPDATE plans SET name=?, price_cents=?, duration_days=?, description=?, features=?, featured=?, sort_order=? WHERE id=?')
            ->execute([$n, $p, $d, $desc, $f, $feat, $sort, post('id')]);
        back_with('ok', 'Plano atualizado. Matrículas já feitas mantêm o valor lançado.');
    case 'toggle':
        $pdo->prepare('UPDATE plans SET active = 1 - active WHERE id = ?')->execute([post('id')]);
        back_with('ok', 'Plano atualizado.');
    default:
        back_with('error', 'Ação desconhecida.');
}

$plans = $pdo->query('SELECT p.*, (SELECT COUNT(*) FROM memberships m WHERE m.plan_id = p.id AND m.cancelled = 0 AND m.end_date >= ' . $pdo->quote(today()) . ') AS students
                      FROM plans p ORDER BY p.active DESC, p.sort_order, p.price_cents')->fetchAll();
$default = site_content()['plans']['features'];

$form = function (?array $p) use ($default): void { ?>
  <div class="form-grid">
    <label>Nome <input name="name" value="<?= h($p['name'] ?? '') ?>" required placeholder="Mensal, Trimestral..."></label>
    <label>Valor (R$) <input name="price" value="<?= $p ? h(number_format((int)$p['price_cents'] / 100, 2, ',', '')) : '' ?>" required placeholder="119,90"></label>
    <label>Duração (dias) <input type="number" name="duration_days" min="1" value="<?= h($p['duration_days'] ?? 30) ?>" required></label>
    <label>Ordem no site <input type="number" name="sort_order" value="<?= h($p['sort_order'] ?? 0) ?>"></label>
    <label class="full">Descrição curta <input name="description" value="<?= h($p['description'] ?? '') ?>" placeholder="Ideal para quem está começando"></label>
    <label class="full">Itens do plano (um por linha) <textarea name="features" placeholder="<?= h($default) ?>"><?= h($p['features'] ?? '') ?></textarea><span class="hint">Em branco, o site usa a lista padrão.</span></label>
    <label class="check full"><input type="checkbox" name="featured" <?= !empty($p['featured']) ? 'checked' : '' ?>> Destacar como “Mais escolhido”</label>
  </div>
<?php };

page_start('Planos', 'admin');
?>
<div class="page-head"><div><h1>Planos</h1><p>Os planos ativos aparecem no site e na área do aluno.</p></div></div>

<div class="plan-admin">
  <?php foreach ($plans as $p): ?>
    <section class="panel <?= (int)$p['active'] ? '' : 'off' ?>">
      <div class="panel-head">
        <div><h2 style="margin:0"><?= h($p['name']) ?></h2><span class="sub"><?= (int)$p['duration_days'] ?> dias<?= $p['description'] ? ' · ' . h($p['description']) : '' ?></span></div>
        <?= (int)$p['active'] ? ((int)$p['featured'] ? '<span class="badge badge-ok">Destaque</span>' : '<span class="badge badge-ok">Ativo</span>') : '<span class="badge badge-muted">Inativo</span>' ?>
      </div>
      <div class="price-big"><?= money((int)$p['price_cents']) ?></div>
      <p class="hint" style="margin:8px 0 16px"><?= (int)$p['students'] ?> aluno(s) com este plano vigente</p>
      <details class="edit">
        <summary class="btn btn-sm btn-ghost"><?= icon('edit') ?> Editar</summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= h($p['id']) ?>">
          <?php $form($p); ?>
          <div class="form-actions"><button class="btn btn-sm" type="submit">Salvar</button></div>
        </form>
      </details>
      <form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= h($p['id']) ?>">
        <button class="btn btn-sm btn-ghost" type="submit"><?= (int)$p['active'] ? 'Desativar (sai do site)' : 'Reativar' ?></button></form>
    </section>
  <?php endforeach; ?>

  <section class="panel">
    <h2>Novo plano</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <?php $form(null); ?>
      <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?> Criar plano</button></div>
    </form>
  </section>
</div>
<?php page_end();

<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_perm('funcionarios');
$rows = db()->query('SELECT s.*, e.id AS eid, e.name, e.position FROM employee_shifts s JOIN employees e ON e.id = s.employee_id
                     WHERE e.active = 1 ORDER BY s.start_time, e.name')->fetchAll();
$week = array_fill(0, 7, []);
foreach ($rows as $r) $week[(int)$r['weekday']][] = $r;
$today = (int)date('w');

page_start('Escala', 'admin');
?>
<div class="page-head">
  <div><h1>Escala da semana</h1><p>Turnos da equipe ativa. Para alterar, abra a ficha do funcionário.</p></div>
  <a class="btn btn-outline" href="/admin/funcionarios.php"><?= icon('briefcase') ?> Funcionários</a>
</div>
<section class="panel">
  <?php if (!$rows): ?>
    <div class="empty"><?= icon('calendar') ?><div>Nenhum turno cadastrado. Abra um funcionário e adicione a escala dele.</div></div>
  <?php else: ?>
    <div class="week">
      <?php foreach ([1, 2, 3, 4, 5, 6, 0] as $d): ?>
        <div class="day <?= $d === $today ? 'today' : '' ?>">
          <h3><?= h(weekday_name($d)) ?><?= $d === $today ? ' · hoje' : '' ?></h3>
          <?php foreach ($week[$d] as $s): ?>
            <a class="shift" href="/admin/funcionario.php?id=<?= h($s['eid']) ?>" style="display:block">
              <b><?= h($s['name']) ?></b>
              <span><?= h(substr($s['start_time'], 0, 5)) ?>–<?= h(substr($s['end_time'], 0, 5)) ?> · <?= h(position_label($s['position'])) ?></span>
              <?= $s['label'] ? '<span class="sub">' . h($s['label']) . '</span>' : '' ?>
            </a>
          <?php endforeach; ?>
          <?php if (!$week[$d]): ?><span class="muted" style="font-size:.82rem">Ninguém escalado</span><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php page_end();

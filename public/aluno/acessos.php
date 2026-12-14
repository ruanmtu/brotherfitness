<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

[$u, $student] = student_me();
$s = db()->prepare('SELECT occurred_at, granted, reason FROM access_events WHERE student_id = ? ORDER BY occurred_at DESC LIMIT 60');
$s->execute([$student['id']]);
$events = $s->fetchAll();
$s = db()->prepare("SELECT DATE_FORMAT(occurred_at, '%Y-%m') ym, COUNT(DISTINCT DATE(occurred_at)) d FROM access_events
                    WHERE student_id = ? AND granted = 1 AND occurred_at >= ? GROUP BY ym ORDER BY ym");
$s->execute([$student['id'], date('Y-m-01', strtotime('-5 months')) . ' 00:00:00']);
$byMonth = array_column($s->fetchAll(), 'd', 'ym');
$names = ['', 'Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
$maxD = max(1, ...array_values($byMonth ?: [0]));

page_start('Meus acessos', 'aluno');
?>
<div class="page-head"><div><h1>Meus acessos</h1><p>Seus treinos registrados na catraca e na recepção.</p></div></div>
<div class="cols">
  <section class="panel">
    <h2>Histórico</h2>
    <?php if (!$events): ?>
      <div class="empty"><?= icon('door') ?><div>Nenhum acesso registrado ainda.</div></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Data</th><th>Hora</th><th>Resultado</th></tr></thead>
        <tbody><?php foreach ($events as $e): ?>
          <tr><td><?= h(weekday_name((int)date('w', strtotime($e['occurred_at'])), true)) ?>, <?= h(date('d/m/Y', strtotime($e['occurred_at']))) ?></td><td><?= h(date('H:i', strtotime($e['occurred_at']))) ?></td>
              <td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Entrada liberada</span>' : '<span class="badge badge-bad">Negado</span>' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>
  <section class="panel">
    <h2>Dias de treino por mês</h2>
    <div style="display:flex;align-items:flex-end;gap:12px;height:180px;margin-top:10px">
      <?php for ($i = 5; $i >= 0; $i--): $ym = date('Y-m', strtotime(date('Y-m-01') . " -$i months")); $d = (int)($byMonth[$ym] ?? 0); ?>
        <div style="flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;height:100%;justify-content:flex-end">
          <b style="color:var(--strong);font-size:.9rem"><?= $d ?></b>
          <div style="width:100%;max-width:42px;border-radius:8px 8px 3px 3px;height:<?= max(4, round($d / $maxD * 130)) ?>px;background:<?= $i === 0 ? 'linear-gradient(180deg,var(--blue-hi),var(--blue-dark))' : 'rgba(86,168,242,.28)' ?>"></div>
          <span class="muted" style="font-size:.78rem"><?= $names[(int)substr($ym, 5)] ?></span>
        </div>
      <?php endfor; ?>
    </div>
  </section>
</div>
<?php page_end();

<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

$me = require_perm('painel');
$pdo = db();

$all = students_overview();
$count = fn(string $st) => count(array_filter($all, fn($r) => $r['status'] === $st));
$activeStudents = count(array_filter($all, fn($r) => (int)$r['active'] === 1));

$monthStart = date('Y-m-01');
$showMoney = can('financeiro');
if ($showMoney) {
    $s = $pdo->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM payments WHERE paid_at >= ?');
    $s->execute([$monthStart . ' 00:00:00']);
    $received = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT COALESCE(SUM(amount_cents),0), COUNT(*) FROM payments WHERE paid_at IS NULL AND due_date < ?');
    $s->execute([today()]);
    [$overdueSum, $overdueCount] = $s->fetch(PDO::FETCH_NUM);
}

$s = $pdo->prepare('SELECT COUNT(*) FROM access_events WHERE occurred_at >= ? AND granted = 1');
$s->execute([today() . ' 00:00:00']);
$entriesToday = (int)$s->fetchColumn();

$s = $pdo->prepare('SELECT e.occurred_at, e.granted, e.reason, s.id, COALESCE(s.name, em.name, e.person_name) AS name FROM access_events e
                    LEFT JOIN students s ON s.id = e.student_id LEFT JOIN employees em ON em.id = e.employee_id ORDER BY e.occurred_at DESC LIMIT 8');
$s->execute();
$lastEntries = $s->fetchAll();

$s = $pdo->prepare('SELECT m.end_date, s.id, s.name, p.name AS plan_name FROM memberships m
                    JOIN students s ON s.id = m.student_id JOIN plans p ON p.id = m.plan_id
                    WHERE m.cancelled = 0 AND s.active = 1 AND m.end_date BETWEEN ? AND ?
                    AND NOT EXISTS (SELECT 1 FROM memberships m3 WHERE m3.student_id = m.student_id AND m3.cancelled = 0 AND m3.end_date > m.end_date)
                    ORDER BY m.end_date LIMIT 8');
$s->execute([today(), add_days(today(), 7)]);
$expiring = $s->fetchAll();

$pending = (int)$pdo->query("SELECT COUNT(*) FROM plan_requests WHERE status = 'pendente'")->fetchColumn();

$hello = ($hour >= 5 && $hour < 12) ? 'Bom dia' : (($hour >= 12 && $hour < 18) ? 'Boa tarde' : 'Boa noite');   // madrugada (0h–4h) também é "boa noite"
$hello = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
$first = explode(' ', (string)$me['display_name'])[0];

page_start('Painel', 'admin');
?>
<div class="page-head">
  <div><h1><?= h($hello) ?>, <?= h($first) ?></h1><p>Resumo da academia em <?= date('d/m/Y') ?>.</p></div>
  <div class="head-actions">
    <?php if (can('acesso')): ?><a class="btn btn-outline" href="/admin/acesso.php"><?= icon('door') ?> Recepção</a><?php endif; ?>
    <?php if (can('alunos')): ?><a class="btn" href="/admin/aluno_novo.php"><?= icon('plus') ?> Novo aluno</a><?php endif; ?>
  </div>
</div>

<?php if ($pending && can('financeiro')): ?>
  <a class="status-hero" href="/admin/financeiro.php?tab=solicitacoes" style="display:flex">
    <span class="s-ico" style="background:rgba(47,127,209,.16);color:var(--blue-hi)"><?= icon('alert') ?></span>
    <span class="grow"><strong><?= $pending ?> solicitação(ões) de plano aguardando</strong><span>Alunos pediram renovação ou troca de plano pela área do aluno.</span></span>
    <span class="btn btn-sm">Ver</span>
  </a>
<?php endif; ?>

<div class="kpis">
  <div class="kpi"><div class="k-ico"><?= icon('users') ?></div><div class="k-num"><?= $activeStudents ?></div><div class="k-lbl">Alunos cadastrados ativos</div></div>
  <div class="kpi ok"><div class="k-ico"><?= icon('check') ?></div><div class="k-num"><?= $count('active') ?></div><div class="k-lbl">Em dia (catraca liberada)</div></div>
  <div class="kpi bad"><div class="k-ico"><?= icon('alert') ?></div><div class="k-num"><?= $count('overdue') ?></div><div class="k-lbl">Inadimplentes</div></div>
  <div class="kpi"><div class="k-ico"><?= icon('door') ?></div><div class="k-num"><?= $entriesToday ?></div><div class="k-lbl">Entradas hoje</div></div>
  <?php if ($showMoney): ?>
    <div class="kpi ok"><div class="k-ico"><?= icon('money') ?></div><div class="k-num"><?= money($received) ?></div><div class="k-lbl">Recebido em <?= ['','janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'][(int)date('n')] ?></div></div>
    <div class="kpi warn"><div class="k-ico"><?= icon('wallet') ?></div><div class="k-num"><?= money((int)$overdueSum) ?></div><div class="k-lbl"><?= (int)$overdueCount ?> mensalidade(s) vencida(s)</div></div>
  <?php endif; ?>
</div>

<div class="cols-2">
  <section class="panel">
    <div class="panel-head"><h2>Últimas entradas</h2><?php if (can('acesso')): ?><a href="/admin/acesso.php" class="muted">Abrir recepção →</a><?php endif; ?></div>
    <?php if (!$lastEntries): ?>
      <div class="empty"><?= icon('door') ?><div>Nenhuma entrada registrada ainda.</div></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Aluno</th><th>Quando</th><th>Resultado</th></tr></thead>
        <tbody>
        <?php foreach ($lastEntries as $e): ?>
          <tr>
            <td><?= $e['id'] && can('alunos') ? '<a class="row-link" href="/admin/aluno.php?id=' . h($e['id']) . '">' . h($e['name']) . '</a>' : h($e['name'] ?? 'Não identificado') ?></td>
            <td><?= h(date('d/m H:i', strtotime($e['occurred_at']))) ?></td>
            <td><?= (int)$e['granted'] ? '<span class="badge badge-ok">Liberado</span>' : '<span class="badge badge-bad">Negado</span>' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Vencendo nos próximos 7 dias</h2></div>
    <?php if (!$expiring): ?>
      <div class="empty"><?= icon('calendar') ?><div>Nenhum plano vencendo nesta semana.</div></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>Aluno</th><th>Plano</th><th>Vence</th></tr></thead>
        <tbody>
        <?php foreach ($expiring as $x): ?>
          <tr>
            <td><?= can('alunos') ? '<a class="row-link" href="/admin/aluno.php?id=' . h($x['id']) . '">' . h($x['name']) . '</a>' : h($x['name']) ?></td>
            <td><?= h($x['plan_name']) ?></td>
            <td><?= date_br($x['end_date']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
</div>

<div class="kpis panel-gap" style="margin-bottom:0">
  <div class="kpi bad"><div class="k-ico"><?= icon('lock') ?></div><div class="k-num"><?= $count('blocked') ?></div><div class="k-lbl">Bloqueados manualmente</div></div>
  <div class="kpi warn"><div class="k-ico"><?= icon('calendar') ?></div><div class="k-num"><?= $count('expired') ?></div><div class="k-lbl">Planos vencidos</div></div>
  <div class="kpi"><div class="k-ico"><?= icon('user') ?></div><div class="k-num"><?= $count('sem_matricula') ?></div><div class="k-lbl">Sem matrícula</div></div>
</div>
<?php page_end();

<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_perm('site');

$periods = [7 => '7 dias', 30 => '30 dias', 90 => '90 dias', 365 => '12 meses'];
$p = (int)get_param('p', '30');
if (!isset($periods[$p])) $p = 30;
$from = add_days(today(), -($p - 1));
$prevFrom = add_days($from, -$p);
$prevTo = add_days($from, -1);

$one = function (string $sql, array $args) {
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s->fetchColumn();
};
$all = function (string $sql, array $args) {
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s->fetchAll();
};

$range = fn(string $a, string $b) => [
    'views'    => (int)$one('SELECT COUNT(*) FROM site_visits WHERE day BETWEEN ? AND ?', [$a, $b]),
    'visitors' => (int)$one('SELECT COUNT(DISTINCT day, visitor) FROM site_visits WHERE day BETWEEN ? AND ?', [$a, $b]),
    'contacts' => (int)$one("SELECT COUNT(DISTINCT day, visitor) FROM site_events WHERE day BETWEEN ? AND ? AND event IN ('whatsapp','telefone','email','plano')", [$a, $b]),
];
$cur = $range($from, today());
$prev = $range($prevFrom, $prevTo);
$online = (int)$one('SELECT COUNT(DISTINCT visitor) FROM site_visits WHERE created_at >= ?', [date('Y-m-d H:i:s', time() - 1800)]);
$todayVisitors = (int)$one('SELECT COUNT(DISTINCT visitor) FROM site_visits WHERE day = ?', [today()]);
$mobile = (int)$one("SELECT COUNT(DISTINCT day, visitor) FROM site_visits WHERE day >= ? AND device = 'celular'", [$from]);
$rate = fn(array $r) => $r['visitors'] ? $r['contacts'] / $r['visitors'] * 100 : 0.0;

/** Variação em relação ao período anterior. */
$delta = function (float $now, float $before, bool $points = false): string {
    if ($before == 0 && $now == 0) return '<span class="delta">sem dados antes</span>';
    if ($before == 0) return '<span class="delta up">' . icon('up') . 'novo</span>';
    $d = $points ? $now - $before : ($now - $before) / $before * 100;
    $cls = $d > 0.05 ? 'up' : ($d < -0.05 ? 'down' : '');
    $txt = ($d > 0 ? '+' : '') . number_format($d, $points || abs($d) < 10 ? 1 : 0, ',', '.') . ($points ? ' p.p.' : '%');
    return '<span class="delta ' . $cls . '">' . ($cls ? icon('up') : '') . $txt . '</span>';
};

// Série do gráfico: por dia (7 e 30), por semana (90) ou por mês (12 meses).
$series = [];
$months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
if ($p <= 30) {
    $rows = $all('SELECT day k, COUNT(*) v, COUNT(DISTINCT visitor) u FROM site_visits WHERE day >= ? GROUP BY day', [$from]);
    $by = array_column($rows, null, 'k');
    for ($d = $from; $d <= today(); $d = add_days($d, 1)) {
        $t = strtotime($d);
        $series[] = ['label' => date('d/m', $t), 'long' => weekday_name((int)date('w', $t)) . ', ' . date('d/m', $t),
                     'u' => (int)($by[$d]['u'] ?? 0), 'v' => (int)($by[$d]['v'] ?? 0)];
    }
    $bucketName = 'dia';
} elseif ($p === 90) {
    $rows = $all('SELECT FLOOR(DATEDIFF(day, ?) / 7) k, COUNT(*) v, COUNT(DISTINCT day, visitor) u FROM site_visits WHERE day >= ? GROUP BY k', [$from, $from]);
    $by = array_column($rows, null, 'k');
    for ($w = 0; $w * 7 < $p; $w++) {
        $a = add_days($from, $w * 7); $b = min(add_days($a, 6), today());
        $series[] = ['label' => date('d/m', strtotime($a)), 'long' => 'Semana de ' . date('d/m', strtotime($a)) . ' a ' . date('d/m', strtotime($b)),
                     'u' => (int)($by[$w]['u'] ?? 0), 'v' => (int)($by[$w]['v'] ?? 0)];
    }
    $bucketName = 'semana';
} else {
    $rows = $all("SELECT DATE_FORMAT(day, '%Y-%m') k, COUNT(*) v, COUNT(DISTINCT day, visitor) u FROM site_visits WHERE day >= ? GROUP BY k", [$from]);
    $by = array_column($rows, null, 'k');
    for ($i = 11; $i >= 0; $i--) {
        $t = strtotime(date('Y-m-01') . " -$i month");
        $k = date('Y-m', $t);
        $series[] = ['label' => $months[(int)date('n', $t) - 1], 'long' => ucfirst($months[(int)date('n', $t) - 1]) . ' de ' . date('Y', $t),
                     'u' => (int)($by[$k]['u'] ?? 0), 'v' => (int)($by[$k]['v'] ?? 0)];
    }
    $bucketName = 'mês';
}
$max = max(1, ...array_column($series, 'u'));
// Escala "redonda" no eixo (1, 2, 5, 10, 20, 50...).
$raw = $max / 4;
$mag = 10 ** floor(log10(max(1, $raw)));
$step = (int)max(1, (($raw / $mag) <= 1 ? 1 : (($raw / $mag) <= 2 ? 2 : (($raw / $mag) <= 5 ? 5 : 10))) * $mag);
$top = $step * (int)ceil($max / $step);

$sources = $all("SELECT source k, COUNT(DISTINCT day, visitor) n FROM site_visits WHERE day >= ? AND source <> 'Interno' GROUP BY source ORDER BY n DESC LIMIT 8", [$from]);
$refs = $all("SELECT referrer_host k, COUNT(DISTINCT day, visitor) n FROM site_visits WHERE day >= ? AND source = 'Outros sites' GROUP BY referrer_host ORDER BY n DESC LIMIT 6", [$from]);
$pages = $all('SELECT path k, COUNT(*) n, COUNT(DISTINCT day, visitor) u FROM site_visits WHERE day >= ? GROUP BY path ORDER BY n DESC LIMIT 8', [$from]);
$devices = $all('SELECT device k, COUNT(DISTINCT day, visitor) n FROM site_visits WHERE day >= ? GROUP BY device ORDER BY n DESC', [$from]);
$browsers = $all('SELECT browser k, COUNT(DISTINCT day, visitor) n FROM site_visits WHERE day >= ? GROUP BY browser ORDER BY n DESC LIMIT 6', [$from]);
$events = $all('SELECT event k, COUNT(*) n, COUNT(DISTINCT day, visitor) u FROM site_events WHERE day >= ? GROUP BY event ORDER BY n DESC', [$from]);
$planClicks = $all("SELECT label k, COUNT(*) n FROM site_events WHERE day >= ? AND event = 'plano' GROUP BY label ORDER BY n DESC LIMIT 6", [$from]);
$hours = array_fill(0, 24, 0);
foreach ($all('SELECT HOUR(created_at) h, COUNT(*) n FROM site_visits WHERE day >= ? GROUP BY h', [$from]) as $r) $hours[(int)$r['h']] = (int)$r['n'];
$week = array_fill(0, 7, 0);
foreach ($all('SELECT DAYOFWEEK(day) - 1 w, COUNT(*) n FROM site_visits WHERE day >= ? GROUP BY w', [$from]) as $r) $week[(int)$r['w']] = (int)$r['n'];

$pageNames = ['/' => 'Página inicial', '/index.php' => 'Página inicial', '/login.php' => 'Entrar (login)'];
$deviceIcons = ['celular' => 'phone', 'computador' => 'layout', 'tablet' => 'layout'];

/** Lista com barras horizontais (uma cor: magnitude). */
$barList = function (array $rows, int $total, ?callable $label = null, string $unit = 'visitantes'): string {
    if (!$rows) return '<div class="empty small">' . icon('chart') . '<p>Sem dados no período.</p></div>';
    $max = max(1, ...array_map(fn($r) => (int)$r['n'], $rows));
    $out = '<ul class="hbars">';
    foreach ($rows as $r) {
        $n = (int)$r['n'];
        $pct = $total ? round($n / $total * 100) : 0;
        $name = $label ? $label($r['k']) : h((string)($r['k'] ?? '—'));
        $out .= '<li title="' . strip_tags($name) . ': ' . $n . ' ' . $unit . '"><div class="hb-top"><span class="hb-name">' . $name . '</span>'
            . '<span class="hb-val"><b>' . number_format($n, 0, ',', '.') . '</b>' . ($total ? ' <small>' . $pct . '%</small>' : '') . '</span></div>'
            . '<div class="hb-track"><i style="width:' . max(2, round($n / $max * 100)) . '%"></i></div></li>';
    }
    return $out . '</ul>';
};
$fmt = fn(int $n) => number_format($n, 0, ',', '.');

page_start('Estatísticas do site', 'admin');
?>
<div class="page-head">
  <div><h1>Estatísticas do site</h1><p>Quem visita o site, de onde vem e o que faz por lá. Visitas da equipe logada não contam.</p></div>
  <div class="tabs period">
    <?php foreach ($periods as $k => $lbl): ?><a href="?p=<?= $k ?>"<?= $k === $p ? ' class="on"' : '' ?>><?= $lbl ?></a><?php endforeach; ?>
  </div>
</div>

<div class="kpis">
  <div class="kpi live"><div class="k-ico"><span class="pulse"></span></div><div class="k-num"><?= $online ?></div><div class="k-lbl">No site agora <small>(últimos 30 min)</small></div><div class="k-sub"><?= $todayVisitors ?> visitante(s) hoje</div></div>
  <div class="kpi"><div class="k-ico"><?= icon('users') ?></div><div class="k-num"><?= $fmt($cur['visitors']) ?></div><div class="k-lbl">Visitantes</div><?= $delta($cur['visitors'], $prev['visitors']) ?></div>
  <div class="kpi"><div class="k-ico"><?= icon('eye') ?></div><div class="k-num"><?= $fmt($cur['views']) ?></div><div class="k-lbl">Páginas vistas</div><?= $delta($cur['views'], $prev['views']) ?></div>
  <div class="kpi ok"><div class="k-ico"><?= icon('chat') ?></div><div class="k-num"><?= $fmt($cur['contacts']) ?></div><div class="k-lbl">Visitantes que chamaram</div><?= $delta($cur['contacts'], $prev['contacts']) ?></div>
  <div class="kpi"><div class="k-ico"><?= icon('check') ?></div><div class="k-num"><?= number_format($rate($cur), 1, ',', '.') ?>%</div><div class="k-lbl">Taxa de contato</div><?= $delta($rate($cur), $rate($prev), true) ?></div>
  <div class="kpi"><div class="k-ico"><?= icon('phone') ?></div><div class="k-num"><?= $cur['visitors'] ? round($mobile / $cur['visitors'] * 100) : 0 ?>%</div><div class="k-lbl">Pelo celular</div></div>
</div>

<section class="panel">
  <div class="panel-head"><h2>Visitantes por <?= $bucketName ?></h2><span class="muted">Comparação com os <?= $periods[$p] ?> anteriores nos cartões acima</span></div>
  <?php if (!$cur['views']): ?>
    <div class="empty"><?= icon('chart') ?><p>Ainda não há visitas registradas neste período. Os números aparecem assim que o site receber visitantes.</p></div>
  <?php else: ?>
  <div class="vchart" style="--n:<?= count($series) ?>">
    <div class="vc-grid">
      <?php for ($g = $top; $g >= 0; $g -= $step): ?><div class="vc-line" style="bottom:<?= $g / $top * 100 ?>%"><span><?= $g ?></span></div><?php endfor; ?>
    </div>
    <div class="vc-bars">
      <?php foreach ($series as $i => $s): ?>
        <div class="vc-col" tabindex="0">
          <i style="height:<?= $s['u'] ? max(1.5, $s['u'] / $top * 100) : 0 ?>%"></i>
          <div class="vc-tip"><b><?= h($s['long']) ?></b><span><?= $s['u'] ?> visitante(s)</span><span><?= $s['v'] ?> página(s) vista(s)</span></div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="vc-axis">
      <?php $every = max(1, (int)ceil(count($series) / 10)); foreach ($series as $i => $s): ?>
        <span><?= ($i % $every === 0 || $i === count($series) - 1) ? h($s['label']) : '' ?></span>
      <?php endforeach; ?>
    </div>
  </div>
  <details class="table-toggle"><summary>Ver em tabela</summary>
    <div class="table-wrap"><table><thead><tr><th><?= ucfirst($bucketName) ?></th><th>Visitantes</th><th>Páginas vistas</th></tr></thead><tbody>
      <?php foreach (array_reverse($series) as $s): ?><tr><td><?= h($s['long']) ?></td><td><?= $s['u'] ?></td><td><?= $s['v'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </details>
  <?php endif; ?>
</section>

<div class="cols-2 stack-gap">
  <section class="panel">
    <div class="panel-head"><h2>De onde vêm</h2><span class="muted">visitantes por origem</span></div>
    <?= $barList($sources, array_sum(array_column($sources, 'n')), fn($k) => h($k === 'Direto' ? 'Direto (digitou o endereço ou app)' : $k)) ?>
    <?php if ($refs): ?>
      <h3 class="sub-h">Outros sites</h3>
      <?= $barList($refs, 0) ?>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>O que fizeram</h2><span class="muted">cliques no site</span></div>
    <?= $barList($events, 0, fn($k) => h(STATS_EVENTS[$k] ?? $k), 'cliques') ?>
    <?php if ($planClicks): ?>
      <h3 class="sub-h">Planos que mais chamaram atenção</h3>
      <?= $barList($planClicks, 0, null, 'cliques') ?>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Páginas mais vistas</h2></div>
    <?= $barList($pages, array_sum(array_column($pages, 'n')), fn($k) => h($pageNames[$k] ?? $k), 'visualizações') ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Aparelhos e navegadores</h2></div>
    <?php $dt = array_sum(array_column($devices, 'n')); ?>
    <?= $barList($devices, $dt, fn($k) => icon($deviceIcons[$k] ?? 'layout') . ' ' . h(ucfirst((string)$k))) ?>
    <h3 class="sub-h">Navegadores</h3>
    <?= $barList($browsers, array_sum(array_column($browsers, 'n'))) ?>
  </section>
</div>

<div class="cols-2 stack-gap">
  <section class="panel">
    <div class="panel-head"><h2>Horários de pico</h2><span class="muted">páginas vistas por hora</span></div>
    <?php $hm = max(1, ...$hours); ?>
    <div class="mini-bars">
      <?php foreach ($hours as $h => $n): ?>
        <div class="mb" title="<?= sprintf('%02d', $h) ?>h: <?= $n ?> visualização(ões)"><i style="height:<?= $n ? max(4, $n / $hm * 100) : 0 ?>%"></i><span><?= $h % 3 === 0 ? sprintf('%02d', $h) . 'h' : '' ?></span></div>
      <?php endforeach; ?>
    </div>
  </section>
  <section class="panel">
    <div class="panel-head"><h2>Dias da semana</h2><span class="muted">páginas vistas</span></div>
    <?php $wm = max(1, ...$week); ?>
    <div class="mini-bars">
      <?php foreach ([1, 2, 3, 4, 5, 6, 0] as $w): ?>
        <div class="mb" title="<?= weekday_name($w) ?>: <?= $week[$w] ?> visualização(ões)"><i style="height:<?= $week[$w] ? max(4, $week[$w] / $wm * 100) : 0 ?>%"></i><span><?= weekday_name($w, true) ?></span></div>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<p class="muted small-note"><?= icon('shield') ?><span>Privacidade: o sistema não usa cookies de rastreamento nem guarda IP. Cada visitante vira um código anônimo que muda todo dia, por isso "visitantes" conta pessoas únicas por dia. Para medir campanhas, use links com <code>?utm_source=instagram</code> (ou facebook, google, whatsapp).</span></p>
<?php page_end();

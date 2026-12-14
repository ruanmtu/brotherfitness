<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/stats.php';

// Recebe cliques do site público (navigator.sendBeacon). Sempre responde 204.
http_response_code(204);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !stats_should_track()) exit;
$event = (string)($_POST['e'] ?? '');
if (!isset(STATS_EVENTS[$event])) exit;
$label = mb_substr(trim(strip_tags((string)($_POST['l'] ?? ''))), 0, 120) ?: null;
try {
    $visitor = stats_visitor();
    // Evita registros repetidos do mesmo clique em sequência (10 s).
    $s = db()->prepare('SELECT COUNT(*) FROM site_events WHERE visitor = ? AND event = ? AND created_at > ?');
    $s->execute([$visitor, $event, date('Y-m-d H:i:s', time() - 10)]);
    if ((int)$s->fetchColumn() > 0) exit;
    db()->prepare('INSERT INTO site_events (created_at, day, visitor, event, label) VALUES (?, ?, ?, ?, ?)')
        ->execute([now(), today(), $visitor, $event, $label]);
} catch (Throwable $e) {
    error_log('evento: ' . $e->getMessage());
}

<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_perm('videos');
$pdo = db();
const VIDEO_CATS = ['Peito', 'Costas', 'Pernas', 'Glúteos', 'Ombros', 'Bíceps', 'Tríceps', 'Abdômen', 'Cardio', 'Funcional', 'Alongamento'];

$read = function (): array {
    $title = post('title');
    $yt = youtube_id(post('url'));
    if ($title === '') back_with('error', 'Informe o título da videoaula.');
    if (!$yt) back_with('error', 'Link do YouTube inválido. Cole o link do vídeo (ex.: https://youtu.be/...).');
    return [$title, post('equipment') ?: null, post('category') ?: null, $yt, post('description') ?: null, (int)post('sort_order')];
};

switch (post_action()) {
    case null:
        break;
    case 'create':
        [$t, $e, $c, $y, $d, $o] = $read();
        $pdo->prepare('INSERT INTO videos (id, title, equipment, category, youtube_id, description, sort_order, active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)')
            ->execute([uuid(), $t, $e, $c, $y, $d, $o, now(), now()]);
        back_with('ok', 'Videoaula adicionada.');
    case 'update':
        [$t, $e, $c, $y, $d, $o] = $read();
        $pdo->prepare('UPDATE videos SET title=?, equipment=?, category=?, youtube_id=?, description=?, sort_order=?, updated_at=? WHERE id=?')
            ->execute([$t, $e, $c, $y, $d, $o, now(), post('id')]);
        back_with('ok', 'Videoaula atualizada.');
    case 'toggle':
        $pdo->prepare('UPDATE videos SET active = 1 - active, updated_at = ? WHERE id = ?')->execute([now(), post('id')]);
        back_with('ok', 'Videoaula atualizada.');
    case 'delete':
        $pdo->prepare('DELETE FROM videos WHERE id = ?')->execute([post('id')]);
        back_with('ok', 'Videoaula removida.');
    default:
        back_with('error', 'Ação desconhecida.');
}

$videos = $pdo->query('SELECT * FROM videos ORDER BY active DESC, category, sort_order, title')->fetchAll();
$cats = array_values(array_unique(array_merge(VIDEO_CATS, array_filter(array_column($videos, 'category')))));

$form = function (?array $v) use ($cats): void { ?>
  <div class="form-grid">
    <label class="full">Título <input name="title" value="<?= h($v['title'] ?? '') ?>" required placeholder="Supino reto com barra"></label>
    <label class="full">Link do YouTube <input name="url" value="<?= $v ? 'https://youtu.be/' . h($v['youtube_id']) : '' ?>" required placeholder="https://youtu.be/..."><span class="hint">Use vídeos “Não listados” para só quem tem o link assistir.</span></label>
    <label>Aparelho <input name="equipment" value="<?= h($v['equipment'] ?? '') ?>" placeholder="Banco de supino"></label>
    <label>Grupo muscular <input name="category" list="cats" value="<?= h($v['category'] ?? '') ?>" placeholder="Peito"></label>
    <label class="full">Instruções <textarea name="description" placeholder="Postura, respiração, erros comuns..."><?= h($v['description'] ?? '') ?></textarea></label>
    <label>Ordem <input type="number" name="sort_order" value="<?= h($v['sort_order'] ?? 0) ?>"></label>
  </div>
<?php };

page_start('Videoaulas', 'admin');
?>
<datalist id="cats"><?php foreach ($cats as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist>
<div class="page-head"><div><h1>Videoaulas</h1><p>Vídeos dos aparelhos que os alunos assistem na área do aluno.</p></div></div>

<div class="cols">
  <section class="panel">
    <div class="panel-head"><h2><?= count($videos) ?> videoaula(s)</h2></div>
    <?php if (!$videos): ?>
      <div class="empty"><?= icon('play') ?><div>Nenhuma videoaula ainda. Adicione a primeira ao lado.</div></div>
    <?php else: ?>
      <div class="result-list">
        <?php foreach ($videos as $v): ?>
          <div class="result" style="<?= (int)$v['active'] ? '' : 'opacity:.55' ?>">
            <button type="button" class="video-thumb" data-video="<?= h($v['youtube_id']) ?>" data-title="<?= h($v['title']) ?>" data-desc="<?= h($v['description']) ?>" style="width:140px;border-radius:10px;background-image:url('https://i.ytimg.com/vi/<?= h($v['youtube_id']) ?>/mqdefault.jpg')"><span class="play" style="width:36px;height:36px"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg></span></button>
            <div class="grow">
              <b><?= h($v['title']) ?></b>
              <span class="sub"><?= h(implode(' · ', array_filter([$v['category'], $v['equipment']]))) ?: 'Sem categoria' ?><?= (int)$v['active'] ? '' : ' · oculta' ?></span>
              <details class="edit" style="margin-top:10px">
                <summary class="btn btn-sm btn-ghost"><?= icon('edit') ?> Editar</summary>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= h($v['id']) ?>">
                  <?php $form($v); ?>
                  <div class="form-actions"><button class="btn btn-sm" type="submit">Salvar</button></div>
                </form>
              </details>
            </div>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= h($v['id']) ?>"><button class="btn btn-sm btn-ghost" type="submit"><?= (int)$v['active'] ? 'Ocultar' : 'Mostrar' ?></button></form>
            <form method="post" class="inline-form" data-confirm="Remover esta videoaula?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= h($v['id']) ?>"><button class="btn btn-sm btn-ghost btn-icon" type="submit" title="Remover"><?= icon('trash') ?></button></form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <h2>Adicionar videoaula</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <?php $form(null); ?>
      <div class="form-actions"><button class="btn" type="submit"><?= icon('plus') ?> Adicionar</button></div>
    </form>
  </section>
</div>

<div class="video-modal" id="video-modal" role="dialog" aria-modal="true">
  <div class="box"><div class="frame"></div><div class="meta"><div><h3></h3><p></p></div><button class="btn btn-sm btn-ghost close" type="button"><?= icon('x') ?> Fechar</button></div></div>
</div>
<?php page_end();

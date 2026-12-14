<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_perm('site');

/** Campos editáveis da página inicial, por seção. t = texto, a = texto longo, c = liga/desliga */
$schema = [
    'gym' => ['Dados da academia', 'Aparecem no rodapé, na seção de contato e nos botões de WhatsApp.', [
        'address' => ['Endereço', 't'], 'phone' => ['Telefone', 't'], 'whatsapp' => ['WhatsApp (com DDD)', 't'],
        'email' => ['E-mail', 't'], 'hours' => ['Horário de funcionamento', 't'], 'instagram' => ['Instagram (link)', 't']]],
    'hero' => ['Topo da página', 'Primeira coisa que o visitante vê.', [
        'eyebrow' => ['Etiqueta acima do título', 't'], 'title' => ['Título (parte branca)', 't'], 'title_hl' => ['Título (parte em azul)', 't'],
        'lead' => ['Texto de apresentação', 'a'], 'btn1' => ['Botão principal', 't'], 'btn2' => ['Botão secundário', 't'],
        'stat1_v' => ['Número 1', 't'], 'stat1_l' => ['Legenda 1', 't'], 'stat2_v' => ['Número 2', 't'], 'stat2_l' => ['Legenda 2', 't'],
        'stat3_v' => ['Número 3', 't'], 'stat3_l' => ['Legenda 3', 't'],
        'chip1_t' => ['Selo 1 – título', 't'], 'chip1_s' => ['Selo 1 – texto', 't'], 'chip2_t' => ['Selo 2 – título', 't'], 'chip2_s' => ['Selo 2 – texto', 't']]],
    'ticker' => ['Faixa animada', 'Palavras que passam na faixa azul, separadas por vírgula.', [
        'show' => ['Mostrar a faixa', 'c'], 'words' => ['Palavras', 'a']]],
    'about' => ['A academia', 'Seção com os quatro destaques.', [
        'kicker' => ['Etiqueta', 't'], 'title' => ['Título', 't'], 'text' => ['Texto', 'a'],
        'f1_t' => ['Destaque 1 – título', 't'], 'f1_p' => ['Destaque 1 – texto', 'a'], 'f2_t' => ['Destaque 2 – título', 't'], 'f2_p' => ['Destaque 2 – texto', 'a'],
        'f3_t' => ['Destaque 3 – título', 't'], 'f3_p' => ['Destaque 3 – texto', 'a'], 'f4_t' => ['Destaque 4 – título', 't'], 'f4_p' => ['Destaque 4 – texto', 'a']]],
    'steps' => ['Como começar', 'Os três passos.', [
        'show' => ['Mostrar esta seção', 'c'], 'kicker' => ['Etiqueta', 't'], 'title' => ['Título', 't'], 'text' => ['Texto', 'a'], 'btn' => ['Botão', 't'],
        's1_t' => ['Passo 1 – título', 't'], 's1_p' => ['Passo 1 – texto', 't'], 's2_t' => ['Passo 2 – título', 't'], 's2_p' => ['Passo 2 – texto', 't'],
        's3_t' => ['Passo 3 – título', 't'], 's3_p' => ['Passo 3 – texto', 't']]],
    'plans' => ['Planos', 'Os planos em si (nomes e valores) ficam em Planos.', [
        'kicker' => ['Etiqueta', 't'], 'title' => ['Título', 't'], 'text' => ['Texto', 'a'], 'btn' => ['Texto do botão', 't'],
        'features' => ['Itens padrão de cada plano (um por linha)', 'a']]],
    'hours' => ['Horários', '', ['note' => ['Observação abaixo do horário', 'a']]],
    'cta' => ['Chamada final', 'Faixa azul no fim da página.', [
        'show' => ['Mostrar esta seção', 'c'], 'title' => ['Título (parte branca)', 't'], 'title_hl' => ['Título (destaque)', 't'],
        'text' => ['Texto', 'a'], 'btn1' => ['Botão 1', 't'], 'btn2' => ['Botão 2', 't']]],
    'footer' => ['Rodapé', '', ['text' => ['Texto ao lado da logo', 'a']]],
];

switch (post_action()) {
    case null:
        break;
    case 'save': {
        $in = (array)($_POST['c'] ?? []);
        $out = [];
        foreach ($schema as $sec => [, , $fields]) {
            foreach ($fields as $k => [, $type]) {
                $v = $type === 'c' ? (isset($in[$sec][$k]) ? '1' : '0') : trim(str_replace("\r", '', (string)($in[$sec][$k] ?? '')));
                $out[$sec][$k] = mb_substr($v, 0, 2000);
            }
        }
        setting_set('site_content', json_encode($out, JSON_UNESCAPED_UNICODE));
        back_with('ok', 'Site atualizado. As mudanças já estão no ar.');
    }
    case 'reset':
        setting_set('site_content', '{}');
        back_with('ok', 'Textos do site restaurados para o padrão.');
    default:
        back_with('error', 'Ação desconhecida.');
}

$c = site_content();
page_start('Site', 'admin');
?>
<div class="page-head">
  <div><h1>Site</h1><p>Edite os textos e informações da página inicial. Salvou, já está no ar.</p></div>
  <div class="head-actions"><a class="btn btn-outline" href="/" target="_blank" rel="noopener"><?= icon('external') ?> Ver site</a></div>
</div>

<form method="post" id="site-form"><?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="cols-2">
    <?php foreach ($schema as $sec => [$title, $help, $fields]): ?>
      <section class="panel" style="margin-top:0">
        <div class="panel-head"><h2><?= h($title) ?></h2></div>
        <?php if ($help): ?><p class="hint" style="margin:-8px 0 14px"><?= h($help) ?></p><?php endif; ?>
        <div class="form-grid">
          <?php foreach ($fields as $k => [$label, $type]): $v = $c[$sec][$k] ?? ''; $n = 'c[' . $sec . '][' . $k . ']'; ?>
            <?php if ($type === 'c'): ?>
              <label class="check full"><input type="checkbox" name="<?= h($n) ?>" <?= $v === '1' ? 'checked' : '' ?>> <?= h($label) ?></label>
            <?php elseif ($type === 'a'): ?>
              <label class="full"><?= h($label) ?> <textarea name="<?= h($n) ?>" rows="3"><?= h($v) ?></textarea></label>
            <?php else: ?>
              <label><?= h($label) ?> <input name="<?= h($n) ?>" value="<?= h($v) ?>"></label>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="form-actions" style="position:sticky;bottom:0;padding:16px 0;background:linear-gradient(180deg,transparent,var(--bg) 35%);z-index:5">
    <button class="btn btn-lg" type="submit"><?= icon('check') ?> Salvar alterações</button>
  </div>
</form>
<form method="post" data-confirm="Voltar todos os textos do site para o padrão original?"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
  <button class="btn btn-sm btn-ghost" type="submit">Restaurar textos padrão</button>
</form>
<?php page_end();

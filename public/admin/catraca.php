<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/idface.php';

$me = require_perm('acesso');
$pdo = db();
$local = is_local_node();
$cloudUrl = (!$local ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') : '');

// Instalador do PC da recepção (só o gestor, só na nuvem).
if (($_GET['baixar'] ?? '') === 'instalador') {
    require_owner();
    if ($local) redirect('/admin/catraca.php');
    $token = (string)setting_get('sync_token', '');
    if ($token === '') {
        $token = bin2hex(random_bytes(24));
        setting_set('sync_token', $token);
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="Instalar-Brother-Fitness-Recepcao.bat"');
    echo installer_bat($cloudUrl, $token);
    exit;
}

switch (post_action()) {
    case null:
        break;
    case 'open':
        device_command('open');
        back_with('ok', 'Pedido enviado: a catraca libera um giro em alguns segundos.');
    case 'refresh':
        device_command('sync');
        back_with('ok', 'Pedido enviado: o leitor será atualizado em alguns segundos.');
    case 'enroll': {
        if (!can('alunos')) back_with('error', 'Sem permissão.');
        $type = post('type') === 'employee' ? 'employee' : 'student';
        device_command('enroll_face', $type, post('person_id'));
        $back = post('back');
        back_with('ok', 'Pedido enviado: peça para a pessoa ficar em frente ao leitor e olhar para a câmera. O cadastro começa em alguns segundos.',
            str_starts_with($back, '/admin/') ? $back : null);
    }
    case 'link': {
        if (!can('alunos')) back_with('error', 'Sem permissão.');
        $faceId = (int)post('face_id');
        [$type, $pid] = array_pad(explode(':', post('person'), 2), 2, '');
        $table = $type === 'employee' ? 'employees' : ($type === 'student' ? 'students' : '');
        if (!$faceId || $table === '' || $pid === '') back_with('error', 'Escolha a pessoa para vincular.');
        foreach (['students', 'employees'] as $t) {
            $c = $pdo->prepare("SELECT COUNT(*) FROM `$t` WHERE face_id = ?");
            $c->execute([$faceId]);
            if ($c->fetchColumn()) back_with('error', 'Esse rosto do leitor já está vinculado a outra pessoa.');
        }
        $old = $pdo->prepare("SELECT face_id FROM `$table` WHERE id = ?");
        $old->execute([$pid]);
        $old = (int)$old->fetchColumn();
        $pdo->prepare("UPDATE `$table` SET face_id = ?, updated_at = ? WHERE id = ?")->execute([$faceId, now(), $pid]);
        if ($old && $old !== $faceId) device_command('delete_user', null, null, (string)$old);   // usuário vazio criado antes pelo sistema
        device_command('sync');
        back_with('ok', 'Vinculado. Em alguns segundos o leitor passa a seguir a mensalidade dessa pessoa.');
    }
    case 'config': {
        require_owner();
        $c = idface_cfg();
        $ip = trim(post('ip'));
        if ($ip !== '' && !preg_match('/^[a-z0-9.-]+$/i', $ip)) back_with('error', 'IP inválido. Exemplo: 192.168.0.129');
        $open = post('open');
        $opens = ['door' => 'door=1', 'sec_box' => 'id=65793, reason=3', 'catra' => 'allow=both'];
        $new = ['ip' => $ip, 'port' => max(1, (int)post('port', '80')), 'login' => post('login') ?: 'admin',
                'password' => post('password') !== '' ? post('password') : $c['password'],
                'open_action' => isset($opens[$open]) ? $open : 'sec_box', 'open_param' => $opens[$open] ?? 'id=65793, reason=3',
                'enabled' => post('enabled') === '1', 'mode' => post('mode') === 'completo' ? 'completo' : 'teste'];
        setting_set('idface_config', json_encode($new, JSON_UNESCAPED_UNICODE));
        back_with('ok', 'Configuração do leitor salva. O PC da recepção aplica em alguns segundos.');
    }
    case 'new_token': {
        require_owner();
        if ($local) back_with('error', 'Faça isso pelo painel da nuvem.');
        setting_set('sync_token', bin2hex(random_bytes(24)));
        back_with('ok', 'Chave trocada. O PC da recepção para de sincronizar até ser reinstalado com o novo instalador.');
    }
    default:
        back_with('error', 'Ação desconhecida.');
}

$st = local_status();
$cfg = idface_cfg();
$snap = json_decode((string)setting_get('idface_users', '[]'), true) ?: [];
$unlinked = array_values(array_filter($snap, fn($u) => !$u['link']));
$noFace = array_values(array_filter($snap, fn($u) => $u['link'] && $u['face'] === false && !$u['blocked']));
$blocked = count(array_filter($snap, fn($u) => $u['blocked']));
$withFace = count(array_filter($snap, fn($u) => $u['face']));
$cmds = $pdo->query('SELECT c.*, COALESCE(s.name, e.name) AS who FROM device_commands c
                     LEFT JOIN students s ON c.person_type = "student" AND s.id = c.person_id
                     LEFT JOIN employees e ON c.person_type = "employee" AND e.id = c.person_id
                     ORDER BY c.created_at DESC LIMIT 8')->fetchAll();
// Quem pode receber um rosto do leitor: ainda não está no leitor ou está lá sem rosto.
$hasFace = [];
foreach ($snap as $u) if ($u['face']) $hasFace[(int)$u['id']] = true;
$candidates = array_values(array_filter(
    $pdo->query('SELECT "student" t, id, name, face_id FROM students WHERE active = 1
                 UNION ALL SELECT "employee" t, id, name, face_id FROM employees WHERE active = 1 ORDER BY name')->fetchAll(),
    fn($c) => !$c['face_id'] || !isset($hasFace[(int)$c['face_id']])));
$lastContact = json_decode((string)setting_get('sync_last_contact', '{}'), true) ?: [];
$hasToken = setting_get('sync_token', '') !== '';
$kinds = ['open' => 'Liberar catraca', 'enroll_face' => 'Cadastrar rosto', 'sync' => 'Atualizar leitor', 'delete_user' => 'Limpar usuário vazio'];
$cmdBadge = ['pendente' => 'muted', 'executando' => 'warn', 'feito' => 'ok', 'erro' => 'bad', 'expirado' => 'muted'];

$devOk = !empty($st['device']['ok']);
$devTxt = !$cfg['enabled'] || $cfg['ip'] === '' ? 'Não configurado' : (!$st['online'] ? 'Sem notícias' : ($devOk ? 'Conectado' : 'Sem resposta'));

page_start('Catraca', 'admin');
?>
<div class="page-head">
  <div><h1>Catraca e leitor facial</h1><p>O leitor iDFace decide a passagem sozinho, mesmo sem internet. O PC da recepção mantém o leitor igual ao sistema: quem está em dia passa, quem não está é barrado.</p></div>
  <div class="head-actions">
    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="refresh"><button class="btn btn-sm btn-ghost" type="submit"><?= icon('cpu') ?> Atualizar leitor</button></form>
    <form method="post" class="inline-form" data-confirm="Liberar um giro da catraca agora?"><?= csrf_field() ?><input type="hidden" name="action" value="open"><button class="btn btn-sm" type="submit"><?= icon('door') ?> Liberar catraca</button></form>
  </div>
</div>

<div class="kpis">
  <div class="kpi <?= $st['online'] ? 'ok' : 'bad' ?>"><div class="k-ico"><?= icon('layout') ?></div>
    <div class="k-num k-txt"><?= $local ? 'Este PC' : ($st['online'] ? 'Online' : 'Offline') ?></div>
    <div class="k-lbl">PC da recepção</div>
    <div class="k-sub"><?= $local ? 'Sistema local da recepção' : 'Último contato ' . h(ago_text($st['ago'])) ?><?= !empty($st['host']) ? ' · ' . h($st['host']) : '' ?></div></div>
  <div class="kpi <?= $devOk && $st['online'] ? 'ok' : ($devTxt === 'Não configurado' ? 'warn' : 'bad') ?>"><div class="k-ico"><?= icon('face') ?></div>
    <div class="k-num k-txt"><?= h($devTxt) ?></div><div class="k-lbl">Leitor iDFace<?= $cfg['ip'] ? ' · ' . h($cfg['ip']) : '' ?><?= ($cfg['mode'] ?? 'teste') !== 'completo' ? ' · <b>modo teste</b>' : '' ?></div>
    <div class="k-sub"><?= !empty($st['device']['error']) ? h($st['device']['error']) : (isset($st['device']['users']) ? (int)$st['device']['users'] . ' pessoa(s) no leitor' : '—') ?></div></div>
  <div class="kpi <?= !empty($st['sync']['ok']) ? 'ok' : 'warn' ?>"><div class="k-ico"><?= icon('trend') ?></div>
    <div class="k-num k-txt"><?= !empty($st['sync']['ok']) ? 'Em dia' : 'Pendente' ?></div><div class="k-lbl">Sincronização nuvem ↔ recepção</div>
    <div class="k-sub"><?= !empty($st['sync']['error']) ? h($st['sync']['error']) : 'Última: ' . h(ago_text(!empty($st['sync']['ok_at']) ? time() - strtotime($st['sync']['ok_at'] . ' UTC') : null)) ?>
      <?= isset($st['sync']['skew']) && abs((int)$st['sync']['skew']) > 60 ? '<br><b class="txt-bad">Relógio do PC ' . (int)$st['sync']['skew'] . 's diferente da nuvem: acerte a hora do Windows.</b>' : '' ?></div></div>
  <div class="kpi"><div class="k-ico"><?= icon('lock') ?></div><div class="k-num"><?= $blocked ?></div><div class="k-lbl">Barrados no leitor</div><div class="k-sub"><?= $withFace ?> com rosto cadastrado</div></div>
</div>

<div class="cols-2">
  <section class="panel">
    <div class="panel-head"><h2>Rostos no leitor sem vínculo</h2><span class="muted"><?= count($unlinked) ?></span></div>
    <p class="hint">Pessoas cadastradas direto no leitor. Vincule cada uma ao aluno ou funcionário para o leitor seguir a mensalidade dela. Enquanto não vincular, o leitor libera essa pessoa como antes.</p>
    <?php if (!$unlinked): ?>
      <div class="empty small"><?= icon('check') ?><p>Nenhum rosto sem vínculo.</p></div>
    <?php else: ?>
      <div class="table-wrap"><table>
        <thead><tr><th>No leitor</th><th>Vincular a</th></tr></thead>
        <tbody><?php foreach ($unlinked as $u): ?>
          <tr>
            <td><b><?= h($u['name']) ?></b><span class="sub">ID <?= (int)$u['id'] ?><?= $u['reg'] ? ' · matrícula ' . h($u['reg']) : '' ?><?= $u['face'] ? ' · com rosto' : '' ?></span></td>
            <td><?php if (can('alunos')): ?>
              <form method="post" class="link-form"><?= csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="face_id" value="<?= (int)$u['id'] ?>">
                <select name="person" required><option value="">Escolha…</option>
                  <?php foreach ($candidates as $c): ?><option value="<?= h($c['t'] . ':' . $c['id']) ?>"<?= mb_strtolower($c['name']) === mb_strtolower($u['name']) ? ' selected' : '' ?>><?= h($c['name']) ?><?= $c['t'] === 'employee' ? ' (funcionário)' : '' ?></option><?php endforeach; ?>
                </select><button class="btn btn-sm" type="submit">Vincular</button></form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?></tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Em dia, mas sem rosto no leitor</h2><span class="muted"><?= count($noFace) ?></span></div>
    <p class="hint">Já estão no leitor, falta cadastrar o rosto. Cadastre aqui (a pessoa fica em frente ao leitor) ou direto no menu do leitor, escolhendo o nome dela.</p>
    <?php if (!$noFace): ?>
      <div class="empty small"><?= icon('check') ?><p>Todos em dia têm rosto cadastrado.</p></div>
    <?php else: ?>
      <ul class="plain-list"><?php foreach (array_slice($noFace, 0, 30) as $u): [$t, $pid] = explode(':', $u['link'], 2); ?>
        <li><span><?= h($u['name']) ?><?= $t === 'employee' ? ' <small class="muted">(funcionário)</small>' : '' ?></span>
          <?php if (can('alunos')): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="enroll"><input type="hidden" name="type" value="<?= h($t) ?>"><input type="hidden" name="person_id" value="<?= h($pid) ?>"><button class="btn btn-sm btn-ghost" type="submit"><?= icon('camera') ?> Cadastrar rosto</button></form><?php endif; ?></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>

    <h3 class="sub-h">Últimos pedidos ao leitor</h3>
    <?php if (!$cmds): ?><p class="muted">Nenhum pedido ainda.</p><?php else: ?>
      <ul class="plain-list"><?php foreach ($cmds as $c): ?>
        <li><span><?= h($kinds[$c['kind']] ?? $c['kind']) ?><?= $c['who'] ? ' · ' . h($c['who']) : '' ?><small class="muted"> · <?= h(date('d/m H:i', strtotime($c['created_at']))) ?></small><?= $c['result'] ? '<span class="sub">' . h($c['result']) . '</span>' : '' ?></span>
          <span class="badge badge-<?= $cmdBadge[$c['status']] ?? 'muted' ?>"><?= h(ucfirst($c['status'])) ?></span></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>

<?php if (is_owner()): ?>
<div class="cols-2 stack-gap">
  <section class="panel" id="config">
    <h2><?= icon('cpu') ?> Configuração do leitor</h2>
    <p class="hint">Dados do iDFace na rede da academia. O IP aparece no leitor em Menu › Configurações › Rede.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="config">
      <div class="form-grid">
        <label>IP do leitor <input name="ip" value="<?= h($cfg['ip']) ?>" placeholder="192.168.0.129"></label>
        <label>Porta <input name="port" type="number" value="<?= (int)$cfg['port'] ?>" min="1" max="65535"></label>
        <label>Usuário do leitor <input name="login" value="<?= h($cfg['login']) ?>" autocomplete="off"></label>
        <label>Senha do leitor <input name="password" type="password" placeholder="<?= $cfg['password'] !== '' ? '•••••• (mantida)' : 'admin' ?>" autocomplete="new-password"></label>
        <label class="full">Como liberar a catraca pelo sistema
          <select name="open">
            <option value="sec_box"<?= $cfg['open_action'] === 'sec_box' ? ' selected' : '' ?>>iDFace com módulo de acionamento (SecBox) — padrão</option>
            <option value="door"<?= $cfg['open_action'] === 'door' ? ' selected' : '' ?>>Relé interno (porta 1) — outros leitores</option>
            <option value="catra"<?= $cfg['open_action'] === 'catra' ? ' selected' : '' ?>>Catraca Control iD (os dois sentidos)</option>
          </select></label>
        <label class="full">Modo
          <select name="mode">
            <option value="teste"<?= ($cfg['mode'] ?? 'teste') !== 'completo' ? ' selected' : '' ?>>Teste — só mexe em quem você cadastrar o rosto ou vincular aqui</option>
            <option value="completo"<?= ($cfg['mode'] ?? '') === 'completo' ? ' selected' : '' ?>>Completo — controla todos os alunos e funcionários</option>
          </select>
          <span class="hint">No modo teste os outros usuários do leitor (ex.: do sistema antigo) não são alterados, vinculados nem bloqueados.</span></label>
        <label class="check full"><input type="checkbox" name="enabled" value="1"<?= $cfg['enabled'] ? ' checked' : '' ?>> Integração com o leitor ligada</label>
      </div>
      <div class="form-actions"><button class="btn btn-sm" type="submit"><?= icon('check') ?> Salvar</button></div>
    </form>
  </section>

  <section class="panel" id="programa">
    <h2><?= icon('layout') ?> Programa da recepção</h2>
    <?php if ($local): ?>
      <p>Você está usando o <b>sistema local</b>, instalado neste PC. Ele funciona sem internet e sincroniza sozinho com o site quando a conexão volta.</p>
      <dl class="kv"><dt>Versão</dt><dd><?= h(app_version()) ?></dd><dt>Nuvem</dt><dd><?= h((string)(config()['sync']['url'] ?? '—')) ?></dd></dl>
    <?php else: ?>
      <p>Instale no computador da recepção (Windows 10 ou 11, ligado na mesma rede do leitor). Ele instala o banco local, o painel em <code>http://localhost:8080</code> e a sincronização com o site e com o leitor.</p>
      <ol class="steps-list">
        <li>No PC da recepção, entre neste painel e baixe o instalador.</li>
        <li>Dê dois cliques no arquivo e aceite a permissão de administrador. Leva alguns minutos.</li>
        <li>Pronto: o atalho <b>Brother Fitness - Recepção</b> aparece na área de trabalho e tudo inicia sozinho com o Windows.</li>
      </ol>
      <div class="form-actions">
        <a class="btn btn-sm" href="/admin/catraca.php?baixar=instalador"><?= icon('login') ?> Baixar instalador</a>
        <?php if ($hasToken): ?><form method="post" class="inline-form" data-confirm="Trocar a chave? O PC da recepção para de sincronizar até ser reinstalado."><?= csrf_field() ?><input type="hidden" name="action" value="new_token"><button class="btn btn-sm btn-ghost" type="submit"><?= icon('key') ?> Trocar chave</button></form><?php endif; ?>
      </div>
      <p class="muted small-note"><?= icon('shield') ?><span>O instalador contém a chave secreta de sincronização. Não compartilhe o arquivo. <?= $lastContact ? 'Último contato do PC: ' . h(ago_text(time() - strtotime($lastContact['at'] . ' UTC'))) . ' · versão ' . h($lastContact['version'] ?? '') : 'O PC ainda não se conectou.' ?></span></p>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
<?php page_end();

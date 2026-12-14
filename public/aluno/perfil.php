<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';
require __DIR__ . '/../../src/membership.php';

[$u, $student] = student_me();
switch (post_action()) {
    case null:
        break;
    case 'contact': {
        $phone = post('phone');
        db()->prepare('UPDATE students SET phone = ?, address = ?, emergency_contact = ?, updated_at = ? WHERE id = ?')
            ->execute([$phone ?: null, post('address') ?: null, post('emergency_contact') ?: null, now(), $student['id']]);
        back_with('ok', 'Dados atualizados.');
    }
    default:
        back_with('error', 'Ação desconhecida.');
}

page_start('Meus dados', 'aluno');
?>
<div class="page-head"><div><h1>Meus dados</h1><p>Nome, e-mail, foto e senha ficam em <a href="/conta.php">Minha conta</a>. Para corrigir o CPF, fale com a recepção.</p></div></div>
<div class="cols-2">
  <section class="panel">
    <h2>Cadastro</h2>
    <dl class="kv">
      <dt>Nome</dt><dd><?= h($student['name']) ?></dd>
      <dt>CPF</dt><dd><?= h($student['cpf'] ?: '—') ?></dd>
      <dt>Nascimento</dt><dd><?= date_br($student['birth_date']) ?></dd>
      <dt>Login</dt><dd><?= h($u['email']) ?></dd>
      <dt>Aluno desde</dt><dd><?= date_br($student['created_at']) ?></dd>
    </dl>
    <h3 style="margin-top:24px">Contato</h3>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="contact">
      <div class="form-grid">
        <label>Telefone / WhatsApp <input name="phone" value="<?= h($student['phone']) ?>"></label>
        <label>Contato de emergência <input name="emergency_contact" value="<?= h($student['emergency_contact']) ?>"></label>
        <label class="full">Endereço <input name="address" value="<?= h($student['address']) ?>"></label>
      </div>
      <div class="form-actions"><button class="btn btn-sm" type="submit">Salvar</button></div>
    </form>
  </section>
  <section class="panel account-link">
    <?= avatar_html($u, 'avatar avatar-lg') ?>
    <h2>Minha conta</h2>
    <p class="muted">Troque sua foto de perfil, nome, e-mail, usuário de login e senha.</p>
    <a class="btn btn-sm" href="/conta.php"><?= icon('user') ?> Abrir minha conta</a>
  </section>
</div>
<?php page_end();

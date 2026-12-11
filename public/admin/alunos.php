<?php
require __DIR__ . '/../../src/bootstrap.php';
require __DIR__ . '/../../src/layout.php';

require_role('admin');
page_start('Novo aluno', 'admin');
?>
<div class="page-head"><div><h1>Novo aluno</h1><p class="muted">Cadastre o aluno. Com senha, ele também acessa a área do aluno.</p></div></div>
<div class="card form-card">
  <form method="post" action="/admin/acao.php" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create_student">
    <input type="hidden" name="back" value="/admin/alunos.php">
    <label>Nome completo <input name="name" required minlength="2"></label>
    <div class="row">
      <label>CPF <input name="cpf" placeholder="000.000.000-00"></label>
      <label>Telefone <input name="phone"></label>
    </div>
    <label>E-mail <input type="email" name="email"></label>
    <label>Senha de acesso (opcional) <input type="password" name="password" minlength="6" placeholder="mínimo 6 caracteres"></label>
    <button class="btn" type="submit">Cadastrar aluno</button>
  </form>
</div>
<?php page_end();

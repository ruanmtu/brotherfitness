<?php
declare(strict_types=1);

/** Lê os campos da ficha do funcionário enviados pelo formulário. */
function employee_input(bool $owner): array
{
    $name = post('name');
    $position = post('position', 'recepcao');
    if (mb_strlen($name) < 2) back_with('error', 'Informe o nome do funcionário.');
    if (!isset(POSITIONS[$position])) $position = 'outro';
    foreach (['birth_date', 'hired_at'] as $d) {
        if (post($d) !== '' && !valid_date(post($d))) back_with('error', 'Data inválida.');
    }
    $email = strtolower(post('email'));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) back_with('error', 'E-mail inválido.');
    $data = [
        'name' => $name, 'position' => $position, 'job_title' => post('job_title') ?: null, 'cpf' => post('cpf') ?: null,
        'email' => $email ?: null, 'phone' => post('phone') ?: null, 'birth_date' => post('birth_date') ?: null,
        'hired_at' => post('hired_at') ?: null, 'address' => post('address') ?: null, 'notes' => post('notes') ?: null,
    ];
    if ($owner) {
        $sal = post('salary');
        $data['salary_cents'] = $sal === '' ? null : parse_money($sal);
        if ($sal !== '' && $data['salary_cents'] === null) back_with('error', 'Salário inválido.');
        $perms = array_values(array_intersect(array_keys(MODULES), (array)($_POST['perms'] ?? [])));
        $data['permissions'] = implode(',', $perms);
    }
    return $data;
}

function employee_form(?array $e, bool $owner): void
{
    $presets = array_map(fn($p) => $p[1], POSITIONS);
    $perms = $e ? array_filter(explode(',', (string)$e['permissions'])) : POSITIONS['recepcao'][1];
    ?>
    <div class="form-grid">
      <label class="full">Nome completo <input name="name" value="<?= h($e['name'] ?? '') ?>" required minlength="2"></label>
      <label>Cargo
        <select name="position" data-positions='<?= h(json_encode($presets)) ?>'>
          <?php foreach (POSITIONS as $k => [$label]): ?><option value="<?= h($k) ?>" <?= ($e['position'] ?? 'recepcao') === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Função / descrição <input name="job_title" value="<?= h($e['job_title'] ?? '') ?>" placeholder="Personal, recepcionista da manhã..."></label>
      <label>CPF <input name="cpf" value="<?= h($e['cpf'] ?? '') ?>"></label>
      <label>Nascimento <input type="date" name="birth_date" value="<?= h($e['birth_date'] ?? '') ?>"></label>
      <label>Telefone <input name="phone" value="<?= h($e['phone'] ?? '') ?>"></label>
      <label>E-mail <input type="email" name="email" value="<?= h($e['email'] ?? '') ?>"></label>
      <label>Admissão <input type="date" name="hired_at" value="<?= h($e['hired_at'] ?? '') ?>"></label>
      <?php if ($owner): ?>
        <label>Salário (R$) <input name="salary" value="<?= isset($e['salary_cents']) && $e['salary_cents'] !== null ? h(number_format((int)$e['salary_cents'] / 100, 2, ',', '')) : '' ?>" placeholder="0,00"></label>
      <?php endif; ?>
      <label class="full">Endereço <input name="address" value="<?= h($e['address'] ?? '') ?>"></label>
      <label class="full">Observações <textarea name="notes"><?= h($e['notes'] ?? '') ?></textarea></label>
    </div>
    <?php if ($owner): ?>
      <fieldset class="group" style="margin-top:18px">
        <legend>O que pode acessar no sistema</legend>
        <div class="checks">
          <?php foreach (MODULES as $k => $label): ?>
            <label class="check"><input type="checkbox" name="perms[]" value="<?= h($k) ?>" <?= in_array($k, $perms, true) ? 'checked' : '' ?>> <?= h($label) ?></label>
          <?php endforeach; ?>
        </div>
        <p class="hint" style="margin:10px 0 0">Ao escolher o cargo, as permissões padrão dele são marcadas. Você pode ajustar.</p>
      </fieldset>
    <?php endif;
}

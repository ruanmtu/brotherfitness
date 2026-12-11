<?php
/**
 * Primeiro acesso. Uso (no terminal):
 *   php bin/setup.php gestor@academia.com.br "senha-forte"
 * Cria o usuário gestor. Rodar de novo com outro e-mail cria outro gestor.
 */
require __DIR__ . '/../src/bootstrap.php';

if (PHP_SAPI !== 'cli') exit("Execute pelo terminal.\n");
[$script, $email, $password] = array_pad($argv, 3, null);
if (!$email || !$password || strlen($password) < 6) {
    exit("Uso: php bin/setup.php <email> <senha com 6+ caracteres>\n");
}

$pdo = db();
$pdo->prepare('INSERT INTO users (id, email, password_hash, role, student_id, active, created_at)
               VALUES (?, ?, ?, "admin", NULL, 1, ?)')
    ->execute([uuid(), strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT), now()]);

$count = (int)$pdo->query('SELECT COUNT(*) FROM plans')->fetchColumn();
if ($count === 0) {
    foreach ([['Mensal', 9900, 30], ['Trimestral', 26900, 90], ['Anual', 89900, 365]] as [$name, $cents, $days]) {
        $pdo->prepare('INSERT INTO plans (id, name, price_cents, duration_days, active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute([uuid(), $name, $cents, $days, now()]);
    }
    echo "Planos de exemplo criados (ajuste em Planos).\n";
}
echo "Gestor criado: $email\n";

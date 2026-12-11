<?php
/**
 * Configuração padrão. As credenciais reais ficam em config.local.php (no servidor),
 * que NÃO vai no pacote de envio e sobrescreve os valores daqui.
 */
$config = [
    'app_name'   => 'Brother Fitness',
    'timezone'   => 'America/Sao_Paulo',
    'grace_days' => 3,
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=CHANGE_ME;charset=utf8mb4',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],
    // Dados da academia usados no site. Preencha com os dados reais em config.local.php.
    'gym' => [
        'address'  => 'Endereço a informar',
        'phone'    => '(00) 00000-0000',
        'whatsapp' => '',
        'email'    => 'contato@brotherfitness.com.br',
        'hours'    => 'Seg a Sex: 06h às 22h · Sáb e Dom: 08h às 14h',
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}
return $config;

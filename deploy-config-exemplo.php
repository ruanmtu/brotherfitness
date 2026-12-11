<?php
// PASSO ÚNICO NO SERVIDOR: copie este arquivo para "config.local.php" (na pasta app/)
// e troque os valores pelos do banco criado no hPanel. Não deixe este EXEMPLO com senha real.
return [
    'db' => [
        'dsn'  => 'mysql:host=localhost;dbname=SEU_BANCO;charset=utf8mb4',
        'user' => 'SEU_USUARIO_DO_BANCO',
        'pass' => 'SUA_SENHA_DO_BANCO',
    ],
    'gym' => [
        'address'  => 'Rua ..., nº ... - Bairro - Cidade/UF',
        'phone'    => '(xx) xxxxx-xxxx',
        'whatsapp' => '',
        'email'    => 'contato@brotherfitness.com.br',
        'hours'    => 'Seg a Sex: 06h às 22h · Sáb e Dom: 08h às 14h',
    ],
];

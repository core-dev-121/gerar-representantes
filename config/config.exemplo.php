<?php
// Modelo de configuração. O instalador (instalar.php) gera o config/config.php automaticamente.
// Para configurar à mão: copie este arquivo para config/config.php e preencha os dados do banco.
// Nunca envie o config.php real para repositórios ou por e-mail.
return [
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'NOME_DO_BANCO',
        'user' => 'USUARIO_DO_BANCO',
        'pass' => 'SENHA_DO_BANCO',
    ],
    'timezone' => 'America/Sao_Paulo',
    'debug'    => false, // true só em desenvolvimento: mostra os erros reais nas respostas da API
];

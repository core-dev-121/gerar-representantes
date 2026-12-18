<?php
/**
 * Rotina diária de manutenção (LGPD + limpeza), para agendar no cPanel › Cron Jobs.
 * É opcional: sem cron, a rotina roda sozinha no primeiro acesso do dia ao painel.
 *
 *   php /home/USUARIO/app.gerarinvitro.com.br/app/cron.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/bootstrap.php';

use App\Manutencao;
use App\Settings;

try {
    $r = Manutencao::executar();
    Settings::set(['ultima_manutencao' => date('Y-m-d')]);
    echo date('Y-m-d H:i:s') . ' manutenção concluída: ' . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Falha na manutenção: ' . $e->getMessage() . "\n");
    exit(1);
}

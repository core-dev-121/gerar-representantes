<?php
/**
 * Dados de EXEMPLO pela linha de comando, para desenvolvimento local (no servidor da clínica,
 * use Administração › Sistema › Dados de exemplo).
 *
 *   php database/demo.php            (recusa se já houver médicos ou visitas)
 *   php database/demo.php --forcar   (apaga TODOS os médicos, visitas, encaminhamentos e metas e gera de novo)
 *
 * Aqui os usuários de exemplo têm login, com a senha Demo12345: gestor@, recepcao@, ana@, ricardo@,
 * marcos@ e juliana@demo.local. Por isso NÃO rode este arquivo no servidor de produção.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Execute pela linha de comando.\n");
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Db;
use App\Demo;

if (in_array('--forcar', $argv, true)) {
    Db::exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['visitas', 'encaminhamentos', 'metas', 'roteiro', 'medico_status_hist', 'medicos'] as $t) {
        Db::exec("TRUNCATE {$t}");
    }
    Db::exec('SET FOREIGN_KEY_CHECKS = 1');
    Demo::apagar();
}
if (!Demo::podeGerar()) {
    exit("Já existem médicos, visitas ou dados de exemplo no banco. Use --forcar para apagar e gerar novamente.\n");
}
$r = Demo::gerar('Demo12345');
printf("Exemplo gerado: %d médicos, %d visitas, %d encaminhamentos. Senha dos usuários: Demo12345\n", $r['medicos'], $r['visitas'], $r['encaminhamentos']);

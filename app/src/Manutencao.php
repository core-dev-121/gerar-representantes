<?php
declare(strict_types=1);

namespace App;

/**
 * Rotina diária (executada automaticamente no primeiro acesso do dia, ou por cron):
 *  - LGPD: apaga as coordenadas detalhadas do representante após o prazo de retenção,
 *    mantendo apenas os totais (km, tempos) e a posição do consultório;
 *  - remove sessões expiradas, tentativas de login antigas e cache de mapas antigo.
 */
final class Manutencao
{
    public static function talvezExecutar(): void
    {
        $hoje = date('Y-m-d');
        if (Settings::get('ultima_manutencao') === $hoje) {
            return;
        }
        Settings::set(['ultima_manutencao' => $hoje]);
        try {
            self::executar();
        } catch (\Throwable $e) {
            error_log('Manutenção falhou: ' . $e->getMessage());
        }
    }

    public static function executar(): array
    {
        $meses = max(1, (int) Settings::get('retencao_gps_meses'));
        $limite = date('Y-m-d 00:00:00', strtotime("-{$meses} months"));
        $gps = Db::exec(
            "UPDATE visitas v JOIN medicos m ON m.id = v.medico_id
                SET v.checkin_lat = COALESCE(m.lat, ROUND(v.checkin_lat, 2)),
                    v.checkin_lng = COALESCE(m.lng, ROUND(v.checkin_lng, 2)),
                    v.checkout_lat = NULL, v.checkout_lng = NULL,
                    v.trecho_origem_lat = NULL, v.trecho_origem_lng = NULL, v.trecho_geometria = NULL
              WHERE v.checkin_em < ? AND (v.checkout_lat IS NOT NULL OR v.trecho_geometria IS NOT NULL)",
            [$limite]
        );
        $sess = Db::exec('DELETE FROM sessoes WHERE expira_em < NOW()');
        $tent = Db::exec('DELETE FROM login_tentativas WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)');
        $cache = Db::exec('DELETE FROM geo_cache WHERE created_at < DATE_SUB(NOW(), INTERVAL 180 DAY)');
        $res = ['visitas_anonimizadas' => $gps, 'sessoes' => $sess, 'tentativas' => $tent, 'cache' => $cache];
        if ($gps > 0) {
            Audit::log('lgpd_retencao', 'visita', null, $res);
        }
        return $res;
    }
}

<?php
declare(strict_types=1);

namespace App;

/**
 * Quilometragem: para cada visita, calcula o trecho percorrido desde a visita anterior
 * do mesmo dia (do ponto de check-out anterior até o check-in atual), pela rota real.
 * Recalcula o dia inteiro porque visitas enviadas offline podem chegar fora de ordem.
 */
final class Trechos
{
    public static function recalcularDia(int $repId, string $data): void
    {
        $visitas = Db::all(
            "SELECT id, checkin_em, checkin_lat, checkin_lng, checkout_em, checkout_lat, checkout_lng,
                    trecho_km, trecho_min, trecho_origem_lat, trecho_origem_lng
               FROM visitas
              WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em BETWEEN ? AND ?
              ORDER BY checkin_em, id",
            [$repId, $data . ' 00:00:00', $data . ' 23:59:59']
        );
        $anterior = null;
        foreach ($visitas as $v) {
            if ($anterior === null) {
                if ($v['trecho_km'] !== null || $v['trecho_origem_lat'] !== null) {
                    Db::exec(
                        'UPDATE visitas SET trecho_km = NULL, trecho_min = NULL, trecho_origem_lat = NULL,
                                trecho_origem_lng = NULL, trecho_geometria = NULL, trecho_fonte = NULL WHERE id = ?',
                        [$v['id']]
                    );
                }
                $anterior = $v;
                continue;
            }
            $oLat = (float) ($anterior['checkout_lat'] ?? $anterior['checkin_lat']);
            $oLng = (float) ($anterior['checkout_lng'] ?? $anterior['checkin_lng']);
            $oHora = strtotime((string) ($anterior['checkout_em'] ?? $anterior['checkin_em']));
            $min = max(0, (int) round((strtotime((string) $v['checkin_em']) - $oHora) / 60));
            $min = min($min, 65535);

            $mesmaOrigem = $v['trecho_origem_lat'] !== null
                && abs((float) $v['trecho_origem_lat'] - $oLat) < 0.000001
                && abs((float) $v['trecho_origem_lng'] - $oLng) < 0.000001
                && $v['trecho_km'] !== null;

            if ($mesmaOrigem) {
                if ((int) $v['trecho_min'] !== $min) {
                    Db::exec('UPDATE visitas SET trecho_min = ? WHERE id = ?', [$min, $v['id']]);
                }
            } else {
                $r = Geo::rota($oLat, $oLng, (float) $v['checkin_lat'], (float) $v['checkin_lng']);
                Db::update('visitas', [
                    'trecho_km'         => $r['km'],
                    'trecho_min'        => $min,
                    'trecho_origem_lat' => $oLat,
                    'trecho_origem_lng' => $oLng,
                    'trecho_geometria'  => $r['geometria'],
                    'trecho_fonte'      => $r['fonte'],
                ], 'id = ?', [$v['id']]);
            }
            $anterior = $v;
        }
    }
}

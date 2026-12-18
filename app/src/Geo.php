<?php
declare(strict_types=1);

namespace App;

/**
 * Distâncias, rotas reais entre visitas e geocodificação de endereços.
 *
 * Serviços gratuitos usados (sem mensalidade):
 *  - Rotas: OSRM público (padrão) ou OpenRouteService (chave gratuita). Se o serviço
 *    não responder, usa a distância em linha reta × fator configurável.
 *  - Endereços: Nominatim/OpenStreetMap (limite de 1 consulta por segundo).
 * Os resultados ficam em cache na tabela geo_cache.
 */
final class Geo
{
    /** Distância em metros entre duas coordenadas (fórmula de haversine). */
    public static function distancia(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    public static function coordValida($lat, $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng)
            && abs((float) $lat) <= 90 && abs((float) $lng) <= 180
            && !((float) $lat == 0.0 && (float) $lng == 0.0);
    }

    /**
     * Rota de carro entre dois pontos.
     * @return array{km: float, min: int, geometria: string, fonte: string}
     */
    public static function rota(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        $reta = self::distancia($lat1, $lng1, $lat2, $lng2);
        if ($reta < 30) {
            return ['km' => 0.0, 'min' => 0, 'geometria' => self::encodePolyline([[$lat1, $lng1], [$lat2, $lng2]]), 'fonte' => 'linha'];
        }
        $provedor = (string) Settings::get('roteamento');
        $chave = sha1(sprintf('rota|%s|%.5f,%.5f|%.5f,%.5f', $provedor, $lat1, $lng1, $lat2, $lng2));
        $cache = self::cacheGet($chave);
        if ($cache) {
            return $cache;
        }
        $res = null;
        try {
            if ($provedor === 'osrm') {
                $res = self::rotaOsrm($lat1, $lng1, $lat2, $lng2);
            } elseif ($provedor === 'ors' && Settings::get('ors_api_key') !== '') {
                $res = self::rotaOrs($lat1, $lng1, $lat2, $lng2);
            }
        } catch (\Throwable $e) {
            error_log('Rota indisponível: ' . $e->getMessage());
            $res = null;
        }
        if ($res) {
            self::cachePut($chave, $res);
            return $res;
        }
        $fator = (float) Settings::get('fator_linha_reta');
        return [
            'km'        => round($reta * $fator / 1000, 2),
            'min'       => (int) round(($reta * $fator / 1000) / 30 * 60), // ~30 km/h urbano
            'geometria' => self::encodePolyline([[$lat1, $lng1], [$lat2, $lng2]]),
            'fonte'     => 'linha',
        ];
    }

    private static function rotaOsrm(float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        $base = rtrim((string) Settings::get('osrm_url'), '/');
        $url = sprintf(
            '%s/route/v1/driving/%.6f,%.6f;%.6f,%.6f?overview=simplified&geometries=polyline',
            $base, $lng1, $lat1, $lng2, $lat2
        );
        $json = self::httpGet($url);
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data) || ($data['code'] ?? '') !== 'Ok' || empty($data['routes'][0])) {
            return null;
        }
        $r = $data['routes'][0];
        return [
            'km'        => round(((float) $r['distance']) / 1000, 2),
            'min'       => (int) round(((float) $r['duration']) / 60),
            'geometria' => (string) $r['geometry'],
            'fonte'     => 'osrm',
        ];
    }

    private static function rotaOrs(float $lat1, float $lng1, float $lat2, float $lng2): ?array
    {
        $body = json_encode(['coordinates' => [[$lng1, $lat1], [$lng2, $lat2]], 'instructions' => false]);
        $json = self::httpPost(
            'https://api.openrouteservice.org/v2/directions/driving-car',
            $body,
            ['Authorization: ' . Settings::get('ors_api_key'), 'Content-Type: application/json']
        );
        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data) || empty($data['routes'][0])) {
            return null;
        }
        $r = $data['routes'][0];
        return [
            'km'        => round(((float) ($r['summary']['distance'] ?? 0)) / 1000, 2),
            'min'       => (int) round(((float) ($r['summary']['duration'] ?? 0)) / 60),
            'geometria' => (string) $r['geometry'],
            'fonte'     => 'ors',
        ];
    }

    /**
     * Converte endereço em coordenadas (Nominatim). Retorna null se não encontrar.
     * @return array{lat: float, lng: float}|null
     */
    public static function geocodificar(?string $endereco, ?string $bairro, ?string $cidade, ?string $uf, ?string $cep = null): ?array
    {
        if (Settings::get('geocodificacao') !== 'nominatim' || trim((string) $endereco) === '' || trim((string) $cidade) === '') {
            return null;
        }
        $partes = array_filter([trim((string) $endereco), trim((string) $bairro), trim((string) $cidade), trim((string) $uf), 'Brasil']);
        $q = implode(', ', $partes);
        $chave = sha1('geo|' . mb_strtolower($q));
        $cache = self::cacheGet($chave);
        if ($cache !== null) {
            return $cache['lat'] !== null ? $cache : null;
        }
        $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query([
            'q' => $q, 'format' => 'jsonv2', 'limit' => 1, 'countrycodes' => 'br',
        ]);
        $res = ['lat' => null, 'lng' => null];
        try {
            $json = self::httpGet($url);
            $data = $json ? json_decode($json, true) : null;
            if (is_array($data) && !empty($data[0]['lat'])) {
                $res = ['lat' => (float) $data[0]['lat'], 'lng' => (float) $data[0]['lon']];
            }
        } catch (\Throwable $e) {
            error_log('Geocodificação indisponível: ' . $e->getMessage());
            return null; // não grava cache em caso de falha de rede
        }
        self::cachePut($chave, $res);
        return $res['lat'] !== null ? $res : null;
    }

    /** Codifica pontos [[lat,lng],...] no formato polyline (precisão 5). */
    public static function encodePolyline(array $points): string
    {
        $out = '';
        $pLat = 0;
        $pLng = 0;
        foreach ($points as [$lat, $lng]) {
            $iLat = (int) round($lat * 1e5);
            $iLng = (int) round($lng * 1e5);
            $out .= self::encodeValue($iLat - $pLat) . self::encodeValue($iLng - $pLng);
            $pLat = $iLat;
            $pLng = $iLng;
        }
        return $out;
    }

    private static function encodeValue(int $v): string
    {
        $v = $v < 0 ? ~($v << 1) : ($v << 1);
        $s = '';
        while ($v >= 0x20) {
            $s .= chr((0x20 | ($v & 0x1f)) + 63);
            $v >>= 5;
        }
        return $s . chr($v + 63);
    }

    private static function userAgent(): string
    {
        $contato = trim((string) Settings::get('contato_tecnico'));
        return 'GerarInVitro-Representantes/' . APP_VERSION . ($contato !== '' ? ' (' . $contato . ')' : '');
    }

    private static function httpGet(string $url): ?string
    {
        return self::request($url, null, []);
    }

    private static function httpPost(string $url, string $body, array $headers): ?string
    {
        return self::request($url, $body, $headers);
    }

    private static function request(string $url, ?string $body, array $headers): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 7,
                CURLOPT_USERAGENT      => self::userAgent(),
                CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json', 'Accept-Language: pt-BR'], $headers),
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $out = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($out !== false && $code >= 200 && $code < 300) ? (string) $out : null;
        }
        $ctx = stream_context_create(['http' => [
            'method'        => $body !== null ? 'POST' : 'GET',
            'header'        => implode("\r\n", array_merge(['User-Agent: ' . self::userAgent(), 'Accept: application/json'], $headers)),
            'content'       => $body ?? '',
            'timeout'       => 7,
            'ignore_errors' => false,
        ]]);
        $out = @file_get_contents($url, false, $ctx);
        return $out === false ? null : $out;
    }

    private static function cacheGet(string $chave): ?array
    {
        $v = Db::value('SELECT valor FROM geo_cache WHERE chave = ?', [$chave]);
        if ($v === null) {
            return null;
        }
        $d = json_decode((string) $v, true);
        return is_array($d) ? $d : null;
    }

    private static function cachePut(string $chave, array $valor): void
    {
        Db::exec(
            'INSERT INTO geo_cache (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor), created_at = NOW()',
            [$chave, json_encode($valor)]
        );
    }
}

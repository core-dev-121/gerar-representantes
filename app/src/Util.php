<?php
declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

/** Funções auxiliares de validação e formatação. */
final class Util
{
    /** Texto limpo (ou null se vazio), limitado a $max caracteres. */
    public static function str($v, int $max = 255): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    /** Texto longo preservando quebras de linha. */
    public static function texto($v, int $max = 5000): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim(str_replace("\r\n", "\n", (string) $v));
        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    public static function obrigatorio($v, string $campo, int $max = 255): string
    {
        $s = self::str($v, $max);
        if ($s === null) {
            throw new HttpError("Preencha o campo {$campo}.", 422, ['campo' => $campo]);
        }
        return $s;
    }

    public static function intOuNull($v): ?int
    {
        if ($v === null || $v === '' || !is_numeric($v)) {
            return null;
        }
        return (int) $v;
    }

    public static function enum($v, array $opcoes, ?string $default = null): ?string
    {
        return in_array($v, $opcoes, true) ? $v : $default;
    }

    public static function email($v): ?string
    {
        $s = self::str($v, 191);
        if ($s === null) {
            return null;
        }
        $s = mb_strtolower($s);
        if (!filter_var($s, FILTER_VALIDATE_EMAIL)) {
            throw new HttpError('E-mail inválido.', 422, ['campo' => 'email']);
        }
        return $s;
    }

    public static function uuid($v): string
    {
        if (!is_string($v) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $v)) {
            throw new HttpError('Identificador da visita inválido.', 422);
        }
        return strtolower($v);
    }

    /** Converte data/hora ISO 8601 enviada pelo celular para o fuso local. */
    public static function dataHora($v): ?DateTimeImmutable
    {
        if (!is_string($v) || $v === '') {
            return null;
        }
        try {
            $d = new DateTimeImmutable($v);
        } catch (\Exception $e) {
            return null;
        }
        return $d->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }

    public static function data($v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $v));
        return checkdate($m, $d, $y) ? $v : null;
    }

    public static function anoMes($v): ?string
    {
        return (is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v)) ? $v : null;
    }

    /** Normaliza nomes para detectar duplicidade (sem acentos, sem "Dr./Dra."). */
    public static function normalizar(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);
        $s = preg_replace('/^(dr|dra|doutor|doutora)\.?\s+/', '', $s) ?? $s;
        $s = preg_replace('/[^a-z0-9 ]/', '', $s) ?? $s;
        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }

    /** @return array{0:int,1:int} [limite, deslocamento] */
    public static function paginacao(int $padrao = 50, int $max = 500): array
    {
        $lim = Http::queryInt('limite') ?? $padrao;
        $lim = max(1, min($max, $lim));
        $pag = max(1, Http::queryInt('pagina') ?? 1);
        return [$lim, ($pag - 1) * $lim];
    }

    /** Converte valores numéricos vindos do banco (string) em números para o JSON. */
    public static function nums(array $row, array $ints = [], array $floats = []): array
    {
        foreach ($ints as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null) {
                $row[$k] = (int) $row[$k];
            }
        }
        foreach ($floats as $k) {
            if (array_key_exists($k, $row) && $row[$k] !== null) {
                $row[$k] = (float) $row[$k];
            }
        }
        return $row;
    }

    public static function numsAll(array $rows, array $ints = [], array $floats = []): array
    {
        return array_map(static fn(array $r) => self::nums($r, $ints, $floats), $rows);
    }
}

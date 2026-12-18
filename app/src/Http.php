<?php
declare(strict_types=1);

namespace App;

/** Leitura da requisição e envio de respostas. */
final class Http
{
    private static ?array $body = null;

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    /** Corpo JSON da requisição. */
    public static function body(): array
    {
        if (self::$body === null) {
            $raw = file_get_contents('php://input') ?: '';
            if (strlen($raw) > 2_000_000) {
                throw new HttpError('Requisição muito grande.', 413);
            }
            $data = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($data)) {
                $data = $_POST ?: [];
            }
            self::$body = $data;
        }
        return self::$body;
    }

    /** @return mixed */
    public static function input(string $key, $default = null)
    {
        $b = self::body();
        return array_key_exists($key, $b) ? $b[$key] : $default;
    }

    /** @return mixed */
    public static function query(string $key, $default = null)
    {
        $v = $_GET[$key] ?? null;
        return ($v === null || $v === '') ? $default : $v;
    }

    public static function queryInt(string $key): ?int
    {
        $v = self::query($key);
        return ($v !== null && ctype_digit((string) $v)) ? (int) $v : null;
    }

    public static function ip(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    public static function userAgent(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public static function json($data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        return rtrim($dir, '/') . '/';
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
    }
}

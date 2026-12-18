<?php
/**
 * Inicialização da aplicação: configuração, fuso horário, autoload e tratamento de erros.
 * Requer PHP 8.0+ com as extensões pdo_mysql, mbstring, json e (recomendado) curl e zip.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.1.0');

spl_autoload_register(static function (string $class): void {
    $prefixes = [
        'App\\Controllers\\' => APP_ROOT . '/app/controllers/',
        'App\\'              => APP_ROOT . '/app/src/',
    ];
    foreach ($prefixes as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
            return;
        }
    }
});

/** Configuração local (gerada pelo instalador em config/config.php). */
function app_config(?string $key = null, $default = null)
{
    static $config = null;
    if ($config === null) {
        $file = APP_ROOT . '/config/config.php';
        $config = is_file($file) ? (require $file) : [];
    }
    if ($key === null) {
        return $config;
    }
    return $config[$key] ?? $default;
}

function app_instalado(): bool
{
    return is_file(APP_ROOT . '/config/config.php');
}

date_default_timezone_set((string) app_config('timezone', 'America/Sao_Paulo'));
mb_internal_encoding('UTF-8');

if (app_config('debug', false)) {
    error_reporting(E_ALL);
    ini_set('display_errors', '0'); // erros vão para o JSON da API, nunca para o HTML
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
$logDir = APP_ROOT . '/storage/logs';
if (is_dir($logDir) || @mkdir($logDir, 0750, true)) {
    ini_set('error_log', $logDir . '/php-' . date('Y-m') . '.log');
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

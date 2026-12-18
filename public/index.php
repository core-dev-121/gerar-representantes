<?php
/**
 * Ponto de entrada único: API (/api/...), service worker (/sw.js) e a página do aplicativo.
 */
declare(strict_types=1);

// Servidor embutido do PHP (desenvolvimento): entrega arquivos estáticos diretamente.
if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($f) && basename($f) !== 'index.php') {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Auth;
use App\Http;
use App\HttpError;
use App\Router;
use App\Controllers\AdminController as Adm;
use App\Controllers\AuthController as Aut;
use App\Controllers\DashboardController as Dash;
use App\Controllers\EncaminhamentosController as Enc;
use App\Controllers\MedicosController as Med;
use App\Controllers\RelatoriosController as Rel;
use App\Controllers\RepController as Rep;
use App\Controllers\VisitasController as Vis;

$base = Http::basePath();
$path = '/' . ltrim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), strlen($base) - 1), '/');

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');

if (!app_instalado()) {
    if (strpos($path, '/api/') === 0) {
        Http::json(['erro' => 'Sistema ainda não instalado.'], 503);
    } else {
        header('Location: ' . $base . 'instalar.php');
    }
    exit;
}

// ---------------------------------------------------------------------------------------------
// API
// ---------------------------------------------------------------------------------------------
if (strpos($path, '/api/') === 0) {
    $r = new Router();
    $r->post('/api/login', [Aut::class, 'login']);
    $r->post('/api/logout', [Aut::class, 'logout']);
    $r->get('/api/me', [Aut::class, 'me']);
    $r->post('/api/me/consentimento', [Aut::class, 'consentimento']);
    $r->post('/api/me/senha', [Aut::class, 'trocarSenha']);
    $r->get('/api/me/dados', [Aut::class, 'meusDados']);
    $r->get('/api/lookups', [Aut::class, 'lookups']);

    $r->get('/api/medicos', [Med::class, 'listar']);
    $r->get('/api/medicos/sync', [Med::class, 'sync']);
    $r->post('/api/medicos', [Med::class, 'criar']);
    $r->post('/api/medicos/importar', [Med::class, 'importar']);
    $r->post('/api/medicos/geocodificar', [Med::class, 'geocodificarPendentes']);
    $r->get('/api/medicos/{id}', [Med::class, 'detalhe']);
    $r->put('/api/medicos/{id}', [Med::class, 'atualizar']);
    $r->delete('/api/medicos/{id}', [Med::class, 'excluir']);

    $r->post('/api/visitas/checkin', [Vis::class, 'checkin']);
    $r->post('/api/visitas/{uuid}/checkout', [Vis::class, 'checkout']);
    $r->post('/api/visitas/{uuid}/cancelar', [Vis::class, 'cancelar']);
    $r->get('/api/visitas', [Vis::class, 'listar']);
    $r->get('/api/visitas/{id}', [Vis::class, 'detalhe']);
    $r->post('/api/visitas/{id}/revisar', [Vis::class, 'revisar']);
    $r->post('/api/visitas/{id}/encerrar', [Vis::class, 'encerrar']);

    $r->get('/api/rep/inicio', [Rep::class, 'inicio']);
    $r->get('/api/rep/rota', [Rep::class, 'rota']);
    $r->get('/api/rep/resultados', [Rep::class, 'resultados']);
    $r->post('/api/roteiro', [Rep::class, 'roteiroAdicionar']);
    $r->post('/api/roteiro/ordem', [Rep::class, 'roteiroOrdenar']);
    $r->delete('/api/roteiro/{id}', [Rep::class, 'roteiroRemover']);

    $r->get('/api/dashboard', [Dash::class, 'dashboard']);
    $r->get('/api/mapa', [Dash::class, 'mapa']);
    $r->get('/api/relatorios/{tipo}', [Rel::class, 'gerar']);

    $r->get('/api/encaminhamentos', [Enc::class, 'listar']);
    $r->post('/api/encaminhamentos', [Enc::class, 'criar']);
    $r->delete('/api/encaminhamentos/{id}', [Enc::class, 'excluir']);

    $r->get('/api/admin/usuarios', [Adm::class, 'usuarios']);
    $r->post('/api/admin/usuarios', [Adm::class, 'usuarioSalvar']);
    $r->put('/api/admin/usuarios/{id}', [Adm::class, 'usuarioSalvar']);
    $r->post('/api/admin/usuarios/{id}/anonimizar', [Adm::class, 'usuarioAnonimizar']);
    $r->get('/api/admin/unidades', [Adm::class, 'unidades']);
    $r->post('/api/admin/unidades', [Adm::class, 'unidadeSalvar']);
    $r->put('/api/admin/unidades/{id}', [Adm::class, 'unidadeSalvar']);
    $r->get('/api/admin/especialidades', [Adm::class, 'especialidades']);
    $r->post('/api/admin/especialidades', [Adm::class, 'especialidadeSalvar']);
    $r->put('/api/admin/especialidades/{id}', [Adm::class, 'especialidadeSalvar']);
    $r->get('/api/admin/metas', [Adm::class, 'metas']);
    $r->post('/api/admin/metas', [Adm::class, 'metasSalvar']);
    $r->get('/api/admin/config', [Adm::class, 'config']);
    $r->put('/api/admin/config', [Adm::class, 'configSalvar']);
    $r->get('/api/admin/auditoria', [Adm::class, 'auditoria']);
    $r->post('/api/admin/manutencao', [Adm::class, 'manutencao']);
    $r->get('/api/admin/sistema', [Adm::class, 'sistema']);
    $r->post('/api/admin/demo', [Adm::class, 'demoGerar']);
    $r->delete('/api/admin/demo', [Adm::class, 'demoApagar']);

    try {
        if ($path !== '/api/login') {
            Auth::verifyCsrf();
        }
        $r->dispatch(Http::method(), rtrim($path, '/'));
    } catch (HttpError $e) {
        Http::json(['erro' => $e->getMessage()] + $e->extra, $e->status);
    } catch (Throwable $e) {
        error_log((string) $e);
        $msg = app_config('debug', false) ? $e->getMessage() : 'Erro interno. Tente novamente em instantes.';
        Http::json(['erro' => $msg], 500);
    }
    exit;
}

// ---------------------------------------------------------------------------------------------
// Service worker (gerado: a versão muda sozinha a cada atualização dos arquivos)
// ---------------------------------------------------------------------------------------------
if ($path === '/sw.js') {
    $arquivos = [];
    $hash = APP_VERSION;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/assets', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        $rel = 'assets/' . str_replace('\\', '/', substr($file->getPathname(), strlen(__DIR__ . '/assets/')));
        if (preg_match('/\.(js|css|svg|png|webp|woff2)$/', $rel) && strpos($rel, '.map') === false) {
            $arquivos[] = $rel;
            $hash .= $rel . $file->getMTime();
        }
    }
    sort($arquivos);
    $versao = substr(sha1($hash), 0, 12);
    header('Content-Type: application/javascript; charset=utf-8');
    header('Cache-Control: no-cache');
    header('Service-Worker-Allowed: ' . $base);
    $tpl = (string) file_get_contents(APP_ROOT . '/app/views/sw.js');
    echo strtr($tpl, [
        '__VERSAO__'   => $versao,
        '__ARQUIVOS__' => json_encode(array_merge(['./', 'manifest.webmanifest'], $arquivos), JSON_UNESCAPED_SLASHES),
    ]);
    exit;
}

// ---------------------------------------------------------------------------------------------
// Página do aplicativo (SPA)
// ---------------------------------------------------------------------------------------------
if ($path !== '/' && $path !== '/index.php' && $path !== '/index.html') {
    // rotas desconhecidas voltam para a página inicial (o app usa #/rota)
    header('Location: ' . $base);
    exit;
}
$v = static fn(string $f): string => $f . '?v=' . substr(md5((string) @filemtime(__DIR__ . '/' . $f)), 0, 8);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https://tile.openstreetmap.org https://*.tile.openstreetmap.org; "
    . "style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; font-src 'self'; frame-ancestors 'self'; "
    . "base-uri 'self'; form-action 'self'");
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <base href="<?= htmlspecialchars($base) ?>">
  <title>Gerar in Vitro · Representantes</title>
  <meta name="description" content="Gestão de representantes comerciais da Gerar in Vitro">
  <meta name="theme-color" content="#6a3d9a">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="Gerar Reps">
  <link rel="manifest" href="manifest.webmanifest">
  <link rel="icon" href="assets/img/icone.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png">
  <link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css">
  <link rel="stylesheet" href="<?= $v('assets/css/app.css') ?>">
</head>
<body>
  <div id="app"><div class="splash"><img src="assets/img/logo.png" alt="Gerar in Vitro" width="200"></div></div>
  <noscript>Ative o JavaScript para usar o aplicativo.</noscript>
  <script src="assets/vendor/leaflet/leaflet.js" defer></script>
  <script src="assets/vendor/chartjs/chart.umd.min.js" defer></script>
  <script type="module" src="<?= $v('assets/js/app.js') ?>"></script>
</body>
</html>

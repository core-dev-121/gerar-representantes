<?php
declare(strict_types=1);

namespace App;

/** Roteador mínimo: método + caminho com parâmetros {id}, {uuid}, {nome}. */
final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler): void    { $this->add('GET', $path, $handler); }
    public function post(string $path, array $handler): void   { $this->add('POST', $path, $handler); }
    public function put(string $path, array $handler): void    { $this->add('PUT', $path, $handler); }
    public function delete(string $path, array $handler): void { $this->add('DELETE', $path, $handler); }

    private function add(string $method, string $path, array $handler): void
    {
        $regex = preg_replace_callback('/\{(\w+)\}/', static function (array $m): string {
            switch ($m[1]) {
                case 'id':   return '(?P<id>\d+)';
                case 'uuid': return '(?P<uuid>[0-9a-fA-F-]{36})';
                default:     return '(?P<' . $m[1] . '>[a-z0-9_\-]+)';
            }
        }, $path);
        $this->routes[] = [$method, '#^' . $regex . '$#', $handler];
    }

    public function dispatch(string $method, string $path): void
    {
        $allowed = false;
        foreach ($this->routes as [$m, $regex, $handler]) {
            if (!preg_match($regex, $path, $match)) {
                continue;
            }
            $allowed = true;
            if ($m !== $method) {
                continue;
            }
            $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
            if (isset($params['id'])) {
                $params['id'] = (int) $params['id'];
            }
            [$class, $action] = $handler;
            $result = (new $class())->$action($params);
            if ($result !== null) {
                Http::json($result);
            }
            return;
        }
        throw new HttpError($allowed ? 'Método não permitido.' : 'Recurso não encontrado.', $allowed ? 405 : 404);
    }
}

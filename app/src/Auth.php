<?php
declare(strict_types=1);

namespace App;

/**
 * Autenticação por sessão própria (tabela `sessoes`), cookie HttpOnly + token CSRF.
 * Sessões longas (padrão 30 dias de inatividade) para o representante não precisar
 * fazer login a cada visita; desativar o usuário encerra todas as sessões dele.
 */
final class Auth
{
    public const COOKIE = 'gv_sessao';
    public const PAPEIS = ['admin', 'gestor', 'representante', 'recepcao'];

    private static ?array $user = null;
    private static ?array $session = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = Db::one(
            'SELECT s.id AS sessao_id, s.csrf, s.ultimo_uso, u.id, u.nome, u.email, u.papel, u.unidade_id,
                    u.telefone, u.trocar_senha, u.consentimento_em
               FROM sessoes s JOIN usuarios u ON u.id = s.usuario_id
              WHERE s.id = ? AND s.expira_em > NOW() AND u.ativo = 1',
            [hash('sha256', $token)]
        );
        if (!$row) {
            self::clearCookie();
            return null;
        }
        // Renovação deslizante, no máximo uma escrita por hora.
        if (strtotime((string) $row['ultimo_uso']) < time() - 3600) {
            $dias = (int) Settings::get('sessao_dias');
            Db::exec(
                'UPDATE sessoes SET ultimo_uso = NOW(), expira_em = DATE_ADD(NOW(), INTERVAL ? DAY) WHERE id = ?',
                [$dias, $row['sessao_id']]
            );
            self::setCookie($token, $dias);
        }
        self::$session = ['id' => $row['sessao_id'], 'csrf' => $row['csrf']];
        unset($row['sessao_id'], $row['csrf'], $row['ultimo_uso']);
        $row['id'] = (int) $row['id'];
        $row['unidade_id'] = $row['unidade_id'] !== null ? (int) $row['unidade_id'] : null;
        $row['trocar_senha'] = (int) $row['trocar_senha'] === 1;
        self::$user = $row;
        return self::$user;
    }

    public static function csrf(): ?string
    {
        self::user();
        return self::$session['csrf'] ?? null;
    }

    public static function require(string ...$papeis): array
    {
        $u = self::user();
        if (!$u) {
            throw new HttpError('Sua sessão expirou. Entre novamente.', 401);
        }
        if ($papeis && !in_array($u['papel'], $papeis, true)) {
            throw new HttpError('Você não tem permissão para esta ação.', 403);
        }
        return $u;
    }

    /** Requisições que alteram dados precisam do cabeçalho X-CSRF-Token. */
    public static function verifyCsrf(): void
    {
        if (in_array(Http::method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $sent = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $csrf = self::csrf();
        if ($csrf !== null && !hash_equals($csrf, $sent)) {
            throw new HttpError('Token de segurança inválido. Recarregue a página.', 419);
        }
    }

    public static function login(string $email, string $senha): array
    {
        $email = mb_strtolower(trim($email));
        $ip = Http::ip();
        $porIp = (int) Db::value(
            'SELECT COUNT(*) FROM login_tentativas WHERE ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$ip]
        );
        $porEmail = (int) Db::value(
            'SELECT COUNT(*) FROM login_tentativas WHERE email = ? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$email]
        );
        if ($porIp >= 30 || $porEmail >= 8) {
            throw new HttpError('Muitas tentativas. Aguarde 15 minutos e tente novamente.', 429);
        }

        $u = Db::one('SELECT id, senha_hash, ativo FROM usuarios WHERE email = ?', [$email]);
        // Sempre roda password_verify para não revelar, pelo tempo de resposta, se o e-mail existe.
        $hash = $u['senha_hash'] ?? '$2y$10$m7iGTEbHBSNH.PHccY44J.7vIErBeLgH5oVo0iFTc1..k3a4.MEfu';
        $ok = password_verify($senha, $hash) && $u && (int) $u['ativo'] === 1;
        if (!$ok) {
            Db::insert('login_tentativas', ['ip' => $ip, 'email' => $email]);
            throw new HttpError('E-mail ou senha incorretos.', 401);
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            Db::update('usuarios', ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        }
        Db::exec('DELETE FROM login_tentativas WHERE email = ?', [$email]);

        $token = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $dias = (int) Settings::get('sessao_dias');
        Db::exec(
            'INSERT INTO sessoes (id, usuario_id, csrf, ip, user_agent, expira_em, ultimo_uso)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), NOW())',
            [hash('sha256', $token), $u['id'], $csrf, $ip, Http::userAgent(), $dias]
        );
        Db::exec('UPDATE usuarios SET ultimo_login = NOW() WHERE id = ?', [$u['id']]);
        self::setCookie($token, $dias);
        $_COOKIE[self::COOKIE] = $token;
        self::$loaded = false;
        $user = self::user();
        Audit::log('login', 'usuario', (int) $u['id']);
        return $user;
    }

    public static function logout(): void
    {
        $token = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($token) && $token !== '') {
            Db::exec('DELETE FROM sessoes WHERE id = ?', [hash('sha256', $token)]);
        }
        self::clearCookie();
        self::$user = null;
        self::$session = null;
    }

    public static function encerrarSessoesDe(int $usuarioId, bool $excetoAtual = false): void
    {
        if ($excetoAtual && self::$session) {
            Db::exec('DELETE FROM sessoes WHERE usuario_id = ? AND id <> ?', [$usuarioId, self::$session['id']]);
        } else {
            Db::exec('DELETE FROM sessoes WHERE usuario_id = ?', [$usuarioId]);
        }
    }

    public static function validarSenhaForte(string $senha): void
    {
        if (mb_strlen($senha) < 8 || !preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
            throw new HttpError('A senha precisa ter pelo menos 8 caracteres, com letras e números.', 422);
        }
    }

    private static function setCookie(string $token, int $dias): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + $dias * 86400,
            'path'     => Http::basePath(),
            'secure'   => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function clearCookie(): void
    {
        if (headers_sent() || !isset($_COOKIE[self::COOKIE])) {
            return;
        }
        setcookie(self::COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => Http::basePath(),
            'secure'   => Http::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

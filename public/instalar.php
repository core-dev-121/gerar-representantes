<?php
/**
 * Instalador web: cria as tabelas, o primeiro administrador e o arquivo config/config.php.
 * Depois de instalado, este arquivo se recusa a rodar de novo (pode ser apagado do servidor).
 */
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');
$raiz = dirname(__DIR__);
$configFile = $raiz . '/config/config.php';
session_start();
if (empty($_SESSION['inst_csrf'])) {
    $_SESSION['inst_csrf'] = bin2hex(random_bytes(16));
}
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

$requisitos = [
    'PHP 8.0 ou superior'            => version_compare(PHP_VERSION, '8.0.0', '>='),
    'Extensão pdo_mysql'             => extension_loaded('pdo_mysql'),
    'Extensão mbstring'              => extension_loaded('mbstring'),
    'Extensão json'                  => function_exists('json_encode'),
    'Extensão curl (mapas e rotas)'  => function_exists('curl_init'),
    'Extensão zip (planilhas Excel)' => class_exists('ZipArchive'),
    'Pasta config/ com permissão de escrita' => is_writable($raiz . '/config'),
];
$obrigatorios = ['PHP 8.0 ou superior', 'Extensão pdo_mysql', 'Extensão mbstring', 'Extensão json', 'Pasta config/ com permissão de escrita'];

$unidades = require $raiz . '/database/unidades.php';
$erro = null;
$ok = false;
$jaInstalado = is_file($configFile);

if (!$jaInstalado && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($_SESSION['inst_csrf'], (string) ($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Sessão expirada. Recarregue a página.');
        }
        foreach ($obrigatorios as $req) {
            if (!$requisitos[$req]) {
                throw new RuntimeException('Requisito não atendido: ' . $req);
            }
        }
        $db = [
            'host' => trim((string) ($_POST['db_host'] ?? 'localhost')),
            'port' => (int) ($_POST['db_port'] ?? 3306),
            'name' => trim((string) ($_POST['db_name'] ?? '')),
            'user' => trim((string) ($_POST['db_user'] ?? '')),
            'pass' => (string) ($_POST['db_pass'] ?? ''),
        ];
        $nome = trim((string) ($_POST['admin_nome'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['admin_email'] ?? '')));
        $senha = (string) ($_POST['admin_senha'] ?? '');
        if ($db['name'] === '' || $db['user'] === '') {
            throw new RuntimeException('Informe o nome do banco e o usuário do MySQL.');
        }
        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Informe nome e e-mail válidos para o administrador.');
        }
        if (strlen($senha) < 8 || !preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
            throw new RuntimeException('A senha do administrador precisa ter 8+ caracteres, com letras e números.');
        }
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
            $db['user'], $db['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $pdo->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('P') . "'");
        $sql = (string) file_get_contents($raiz . '/database/schema.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) ?: [] as $stmt) {
            if (trim($stmt) !== '') {
                $pdo->exec($stmt);
            }
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0) {
            throw new RuntimeException('Este banco já tem usuários cadastrados. Use um banco vazio ou restaure o config.php original.');
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM unidades')->fetchColumn() === 0) {
            $ins = $pdo->prepare('INSERT INTO unidades (nome, cidade, uf) VALUES (?, ?, ?)');
            foreach ($unidades as [$cidade, $uf]) {
                $ins->execute(['Gerar in Vitro ' . $cidade, $cidade, $uf]);
            }
        }
        $pdo->prepare("INSERT INTO usuarios (nome, email, senha_hash, papel, consentimento_em) VALUES (?, ?, ?, 'admin', NOW())")
            ->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);

        $config = [
            'db'       => $db,
            'timezone' => 'America/Sao_Paulo',
            'debug'    => false,
        ];
        $php = "<?php\n// Gerado pelo instalador em " . date('d/m/Y H:i') . ". Não compartilhe este arquivo.\nreturn " . var_export($config, true) . ";\n";
        if (file_put_contents($configFile, $php, LOCK_EX) === false) {
            throw new RuntimeException('Não foi possível gravar config/config.php.');
        }
        @chmod($configFile, 0640);
        $ok = true;
        $jaInstalado = true;
    } catch (Throwable $e) {
        $erro = $e instanceof PDOException ? 'Erro no banco de dados: ' . $e->getMessage() : $e->getMessage();
    }
}
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalação · Gerar in Vitro Representantes</title>
<style>
  body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f4f0fa;color:#2d1b4e;margin:0;padding:24px}
  .box{max-width:640px;margin:0 auto;background:#fff;border-radius:16px;padding:28px;box-shadow:0 8px 30px rgba(74,42,122,.12)}
  h1{color:#6a3d9a;font-size:22px;margin:0 0 4px} h2{font-size:16px;margin:24px 0 8px;color:#4a2a7a}
  label{display:block;font-size:13px;font-weight:600;margin:10px 0 4px}
  input{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #d9cfe8;border-radius:10px;font-size:15px}
  .row{display:grid;grid-template-columns:2fr 1fr;gap:12px}
  button{margin-top:20px;width:100%;padding:14px;border:0;border-radius:12px;background:#6a3d9a;color:#fff;font-size:16px;font-weight:700;cursor:pointer}
  .req{list-style:none;padding:0;margin:0;font-size:14px} .req li{padding:3px 0}
  .s{color:#2fa85a;font-weight:700} .n{color:#c0392b;font-weight:700}
  .erro{background:#fdecea;color:#8a1f11;padding:12px;border-radius:10px;margin:12px 0}
  .ok{background:#e8f6ee;color:#1d6b3a;padding:16px;border-radius:10px;margin:12px 0}
  small{color:#6b5a85}
</style>
</head>
<body>
<div class="box">
  <h1>Instalação do sistema</h1>
  <small>Gerar in Vitro · Gestão de Representantes</small>

  <?php if ($ok): ?>
    <div class="ok"><strong>Instalação concluída!</strong><br>Entre com o e-mail e a senha do administrador.<br><br>
      Por segurança, apague o arquivo <code>public/instalar.php</code> do servidor.</div>
    <a href="./"><button type="button">Abrir o aplicativo</button></a>
  <?php elseif ($jaInstalado): ?>
    <div class="ok">O sistema já está instalado. Para reinstalar, remova o arquivo <code>config/config.php</code> do servidor.</div>
    <a href="./"><button type="button">Abrir o aplicativo</button></a>
  <?php else: ?>
    <h2>Requisitos do servidor</h2>
    <ul class="req">
      <?php foreach ($requisitos as $nome => $passou): ?>
        <li><span class="<?= $passou ? 's' : 'n' ?>"><?= $passou ? '✓' : '✗' ?></span> <?= h($nome) ?>
          <?= !$passou && !in_array($nome, $obrigatorios, true) ? ' <small>(opcional, recomendado)</small>' : '' ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($erro): ?><div class="erro"><?= h($erro) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['inst_csrf']) ?>">
      <h2>Banco de dados MySQL <small>(crie no cPanel › Bancos de dados MySQL)</small></h2>
      <div class="row">
        <div><label>Servidor</label><input name="db_host" value="<?= h($_POST['db_host'] ?? 'localhost') ?>" required></div>
        <div><label>Porta</label><input name="db_port" value="<?= h($_POST['db_port'] ?? '3306') ?>" required></div>
      </div>
      <label>Nome do banco</label><input name="db_name" value="<?= h($_POST['db_name'] ?? '') ?>" required>
      <label>Usuário</label><input name="db_user" value="<?= h($_POST['db_user'] ?? '') ?>" required>
      <label>Senha</label><input name="db_pass" type="password">
      <h2>Unidades</h2>
      <small>Serão criadas: <?= h(implode(', ', array_map(static fn($u) => "{$u[0]} ({$u[1]})", $unidades))) ?>.
        Depois você pode editar ou incluir outras em Administração › Unidades.</small>
      <h2>Administrador</h2>
      <label>Nome</label><input name="admin_nome" value="<?= h($_POST['admin_nome'] ?? '') ?>" required>
      <label>E-mail (será o login)</label><input name="admin_email" type="email" value="<?= h($_POST['admin_email'] ?? '') ?>" required>
      <label>Senha <small>(mínimo 8 caracteres, com letras e números)</small></label><input name="admin_senha" type="password" required minlength="8">
      <button type="submit">Instalar</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>

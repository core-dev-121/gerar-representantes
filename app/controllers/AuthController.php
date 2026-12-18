<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Http;
use App\HttpError;
use App\Settings;
use App\Util;

final class AuthController
{
    public function login(): array
    {
        $email = (string) Http::input('email', '');
        $senha = (string) Http::input('senha', '');
        if ($email === '' || $senha === '') {
            throw new HttpError('Informe e-mail e senha.', 422);
        }
        Auth::login($email, $senha);
        return $this->me();
    }

    public function logout(): array
    {
        Auth::logout();
        return ['ok' => true];
    }

    public function me(): array
    {
        $u = Auth::require();
        $unidade = $u['unidade_id'] ? Db::value('SELECT nome FROM unidades WHERE id = ?', [$u['unidade_id']]) : null;
        return [
            'usuario' => $u + ['unidade_nome' => $unidade],
            'csrf'    => Auth::csrf(),
            'config'  => Settings::publicas(),
            'aviso_privacidade' => Settings::get('aviso_privacidade'),
            'versao'  => APP_VERSION,
        ];
    }

    public function consentimento(): array
    {
        $u = Auth::require();
        Db::exec('UPDATE usuarios SET consentimento_em = NOW() WHERE id = ?', [$u['id']]);
        Audit::log('ciencia_privacidade', 'usuario', $u['id']);
        return ['ok' => true];
    }

    public function trocarSenha(): array
    {
        $u = Auth::require();
        $atual = (string) Http::input('atual', '');
        $nova = (string) Http::input('nova', '');
        $hash = (string) Db::value('SELECT senha_hash FROM usuarios WHERE id = ?', [$u['id']]);
        if (!password_verify($atual, $hash)) {
            throw new HttpError('A senha atual não confere.', 422, ['campo' => 'atual']);
        }
        Auth::validarSenhaForte($nova);
        if (password_verify($nova, $hash)) {
            throw new HttpError('A nova senha precisa ser diferente da atual.', 422, ['campo' => 'nova']);
        }
        Db::update('usuarios', ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT), 'trocar_senha' => 0], 'id = ?', [$u['id']]);
        Auth::encerrarSessoesDe($u['id'], true);
        Audit::log('troca_senha', 'usuario', $u['id']);
        return ['ok' => true];
    }

    /** LGPD (art. 18): cópia dos dados pessoais do próprio usuário. */
    public function meusDados(): void
    {
        $u = Auth::require();
        $dados = [
            'gerado_em' => date('c'),
            'usuario'   => Db::one(
                'SELECT id, nome, email, papel, telefone, unidade_id, consentimento_em, ultimo_login, created_at FROM usuarios WHERE id = ?',
                [$u['id']]
            ),
            'visitas'   => Db::all(
                'SELECT v.uuid, m.nome AS medico, v.status, v.checkin_em, v.checkin_lat, v.checkin_lng, v.checkin_precisao,
                        v.checkout_em, v.checkout_lat, v.checkout_lng, v.duracao_min, v.trecho_km, v.observacoes, v.alertas
                   FROM visitas v JOIN medicos m ON m.id = v.medico_id
                  WHERE v.representante_id = ? ORDER BY v.checkin_em',
                [$u['id']]
            ),
            'sessoes'   => Db::all(
                'SELECT ip, user_agent, created_at, ultimo_uso, expira_em FROM sessoes WHERE usuario_id = ?',
                [$u['id']]
            ),
            'auditoria' => Db::all(
                'SELECT acao, entidade, entidade_id, ip, created_at FROM auditoria WHERE usuario_id = ? ORDER BY id DESC LIMIT 1000',
                [$u['id']]
            ),
        ];
        Audit::log('exportacao_dados_pessoais', 'usuario', $u['id']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="meus-dados-' . date('Y-m-d') . '.json"');
        echo json_encode($dados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Listas usadas nos formulários e filtros. */
    public function lookups(): array
    {
        $u = Auth::require();
        $unidades = Db::all('SELECT id, nome, cidade, uf FROM unidades WHERE ativo = 1 ORDER BY nome');
        $esp = Db::all('SELECT id, nome FROM especialidades WHERE ativo = 1 ORDER BY nome');
        $cidades = Db::column("SELECT DISTINCT cidade FROM medicos WHERE ativo = 1 AND cidade IS NOT NULL AND cidade <> '' ORDER BY cidade");
        $out = [
            'unidades'       => Util::numsAll($unidades, ['id']),
            'especialidades' => Util::numsAll($esp, ['id']),
            'cidades'        => $cidades,
        ];
        if ($u['papel'] !== 'representante') {
            $w = "papel = 'representante' AND anonimizado_em IS NULL";
            $p = [];
            if ($u['papel'] === 'gestor' && $u['unidade_id']) {
                $w .= ' AND unidade_id = ?';
                $p[] = $u['unidade_id'];
            }
            $out['representantes'] = Util::numsAll(
                Db::all("SELECT id, nome, ativo, unidade_id FROM usuarios WHERE {$w} ORDER BY ativo DESC, nome", $p),
                ['id', 'ativo', 'unidade_id']
            );
        }
        return $out;
    }
}

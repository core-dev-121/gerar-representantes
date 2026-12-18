<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Demo;
use App\Http;
use App\HttpError;
use App\Manutencao;
use App\Settings;
use App\Util;

/** Painel administrativo: usuários, unidades, especialidades, metas, configurações e auditoria. */
final class AdminController
{
    // --- Usuários ------------------------------------------------------------------------------

    public function usuarios(): array
    {
        $u = Auth::require('admin', 'gestor');
        $w = 'u.anonimizado_em IS NULL';
        $p = [];
        if ($u['papel'] === 'gestor') {
            $w .= " AND u.papel = 'representante'";
            if ($u['unidade_id']) {
                $w .= ' AND u.unidade_id = ?';
                $p[] = $u['unidade_id'];
            }
        }
        $rows = Db::all(
            "SELECT u.id, u.nome, u.email, u.papel, u.unidade_id, un.nome unidade, u.telefone, u.ativo, u.trocar_senha,
                    u.consentimento_em, u.ultimo_login, u.created_at
               FROM usuarios u LEFT JOIN unidades un ON un.id = u.unidade_id
              WHERE {$w} ORDER BY u.ativo DESC, FIELD(u.papel, 'admin', 'gestor', 'representante', 'recepcao'), u.nome",
            $p
        );
        return ['itens' => Util::numsAll($rows, ['id', 'unidade_id', 'ativo', 'trocar_senha'])];
    }

    public function usuarioSalvar(array $a = []): array
    {
        $eu = Auth::require('admin', 'gestor');
        $id = $a['id'] ?? null;
        $in = Http::body();
        $atual = $id ? Db::one('SELECT * FROM usuarios WHERE id = ? AND anonimizado_em IS NULL', [$id]) : null;
        if ($id && !$atual) {
            throw new HttpError('Usuário não encontrado.', 404);
        }
        // Gestor só cadastra/edita representantes (da sua unidade, se tiver uma).
        if ($eu['papel'] === 'gestor') {
            if ($atual && $atual['papel'] !== 'representante') {
                throw new HttpError('Gestores só podem editar representantes.', 403);
            }
            $in['papel'] = 'representante';
            if ($eu['unidade_id']) {
                $in['unidade_id'] = $eu['unidade_id'];
            }
        }
        $d = [
            'nome'       => Util::obrigatorio($in['nome'] ?? null, 'nome', 120),
            'email'      => Util::email($in['email'] ?? null) ?? throw new HttpError('Informe o e-mail.', 422, ['campo' => 'email']),
            'papel'      => Util::enum($in['papel'] ?? null, Auth::PAPEIS) ?? throw new HttpError('Perfil inválido.', 422, ['campo' => 'papel']),
            'telefone'   => Util::str($in['telefone'] ?? null, 30),
            'unidade_id' => Util::intOuNull($in['unidade_id'] ?? null),
            'ativo'      => array_key_exists('ativo', $in) ? (!empty($in['ativo']) ? 1 : 0) : ($atual['ativo'] ?? 1),
        ];
        if ($d['unidade_id'] && !Db::value('SELECT 1 FROM unidades WHERE id = ?', [$d['unidade_id']])) {
            $d['unidade_id'] = null;
        }
        if (Db::value('SELECT 1 FROM usuarios WHERE email = ? AND id <> ?', [$d['email'], $id ?? 0])) {
            throw new HttpError('Já existe um usuário com este e-mail.', 409, ['campo' => 'email']);
        }
        if ($id === $eu['id'] && ($d['papel'] !== $eu['papel'] || !$d['ativo'])) {
            throw new HttpError('Você não pode alterar o próprio perfil de acesso nem se desativar.', 422);
        }
        $senha = (string) ($in['senha'] ?? '');
        if ($senha !== '') {
            Auth::validarSenhaForte($senha);
            $d['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);
            $d['trocar_senha'] = !empty($in['trocar_senha']) ? 1 : 0;
        } elseif (!$id) {
            throw new HttpError('Defina uma senha inicial.', 422, ['campo' => 'senha']);
        }
        if ($id) {
            Db::update('usuarios', $d, 'id = ?', [$id]);
            if (!$d['ativo'] || isset($d['senha_hash'])) {
                Auth::encerrarSessoesDe((int) $id, $id === $eu['id']);
            }
            Audit::log('usuario_editado', 'usuario', $id, ['campos' => array_keys(array_diff_key($d, ['senha_hash' => 1])), 'senha_redefinida' => isset($d['senha_hash'])]);
        } else {
            $id = Db::insert('usuarios', $d);
            Audit::log('usuario_criado', 'usuario', $id, ['papel' => $d['papel']]);
        }
        return ['ok' => true, 'id' => $id];
    }

    /**
     * LGPD: remove os dados pessoais do usuário (nome, e-mail, telefone) e as coordenadas de GPS
     * detalhadas, mantendo os totais das visitas para as estatísticas da clínica.
     */
    public function usuarioAnonimizar(array $a): array
    {
        $eu = Auth::require('admin');
        if ($a['id'] === $eu['id']) {
            throw new HttpError('Você não pode anonimizar o próprio usuário.', 422);
        }
        $u = Db::one('SELECT id FROM usuarios WHERE id = ? AND anonimizado_em IS NULL', [$a['id']]);
        if (!$u) {
            throw new HttpError('Usuário não encontrado.', 404);
        }
        Db::tx(function () use ($a) {
            Db::update('usuarios', [
                'nome' => 'Usuário removido #' . $a['id'], 'email' => 'removido-' . $a['id'] . '@anonimizado.invalid',
                'telefone' => null, 'ativo' => 0, 'senha_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'anonimizado_em' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$a['id']]);
            Db::exec(
                'UPDATE visitas v JOIN medicos m ON m.id = v.medico_id
                    SET v.checkin_lat = COALESCE(m.lat, ROUND(v.checkin_lat, 2)), v.checkin_lng = COALESCE(m.lng, ROUND(v.checkin_lng, 2)),
                        v.checkout_lat = NULL, v.checkout_lng = NULL, v.trecho_origem_lat = NULL, v.trecho_origem_lng = NULL,
                        v.trecho_geometria = NULL
                  WHERE v.representante_id = ?',
                [$a['id']]
            );
            Db::exec('DELETE FROM sessoes WHERE usuario_id = ?', [$a['id']]);
            Db::exec('DELETE FROM roteiro WHERE representante_id = ?', [$a['id']]);
        });
        Audit::log('usuario_anonimizado', 'usuario', $a['id']);
        return ['ok' => true];
    }

    // --- Unidades e especialidades -------------------------------------------------------------

    public function unidades(): array
    {
        Auth::require('admin', 'gestor');
        $rows = Db::all(
            "SELECT un.*, (SELECT COUNT(*) FROM usuarios u WHERE u.unidade_id = un.id AND u.ativo = 1) usuarios,
                    (SELECT COUNT(*) FROM medicos m WHERE m.unidade_id = un.id AND m.ativo = 1) medicos
               FROM unidades un ORDER BY un.ativo DESC, un.nome"
        );
        return ['itens' => Util::numsAll($rows, ['id', 'ativo', 'usuarios', 'medicos'])];
    }

    public function unidadeSalvar(array $a = []): array
    {
        Auth::require('admin');
        $in = Http::body();
        $d = [
            'nome'     => Util::obrigatorio($in['nome'] ?? null, 'nome', 120),
            'cidade'   => Util::str($in['cidade'] ?? null, 120),
            'uf'       => preg_match('/^[A-Z]{2}$/', (string) ($in['uf'] ?? '')) ? $in['uf'] : null,
            'endereco' => Util::str($in['endereco'] ?? null, 255),
            'ativo'    => array_key_exists('ativo', $in) ? (!empty($in['ativo']) ? 1 : 0) : 1,
        ];
        if (!empty($a['id'])) {
            Db::update('unidades', $d, 'id = ?', [$a['id']]);
            $id = $a['id'];
        } else {
            $id = Db::insert('unidades', $d);
        }
        Audit::log('unidade_salva', 'unidade', $id);
        return ['ok' => true, 'id' => $id];
    }

    public function especialidades(): array
    {
        Auth::require('admin', 'gestor');
        $rows = Db::all(
            'SELECT e.id, e.nome, e.ativo, (SELECT COUNT(*) FROM medicos m WHERE m.especialidade_id = e.id) medicos
               FROM especialidades e ORDER BY e.ativo DESC, e.nome'
        );
        return ['itens' => Util::numsAll($rows, ['id', 'ativo', 'medicos'])];
    }

    public function especialidadeSalvar(array $a = []): array
    {
        Auth::require('admin', 'gestor');
        $in = Http::body();
        $nome = Util::obrigatorio($in['nome'] ?? null, 'nome', 120);
        if (Db::value('SELECT 1 FROM especialidades WHERE nome = ? AND id <> ?', [$nome, $a['id'] ?? 0])) {
            throw new HttpError('Esta especialidade já existe.', 409);
        }
        $d = ['nome' => $nome, 'ativo' => array_key_exists('ativo', $in) ? (!empty($in['ativo']) ? 1 : 0) : 1];
        if (!empty($a['id'])) {
            Db::update('especialidades', $d, 'id = ?', [$a['id']]);
            $id = $a['id'];
        } else {
            $id = Db::insert('especialidades', $d);
        }
        Audit::log('especialidade_salva', 'especialidade', $id);
        return ['ok' => true, 'id' => $id];
    }

    // --- Metas ---------------------------------------------------------------------------------

    public function metas(): array
    {
        $u = Auth::require('admin', 'gestor');
        $mes = Util::anoMes(Http::query('mes')) ?? date('Y-m');
        $w = "u.papel = 'representante' AND u.ativo = 1";
        $p = [$mes];
        if ($u['papel'] === 'gestor' && $u['unidade_id']) {
            $w .= ' AND u.unidade_id = ?';
            $p[] = $u['unidade_id'];
        }
        $rows = Db::all(
            "SELECT u.id representante_id, u.nome, mt.visitas, mt.novos_medicos, mt.novos_parceiros, mt.encaminhamentos
               FROM usuarios u LEFT JOIN metas mt ON mt.representante_id = u.id AND mt.ano_mes = ?
              WHERE {$w} ORDER BY u.nome",
            $p
        );
        foreach ($rows as &$r) {
            $r['realizado'] = RepController::metas((int) $r['representante_id'], $mes)['realizado'];
        }
        unset($r);
        return ['mes' => $mes, 'itens' => Util::numsAll($rows, ['representante_id', 'visitas', 'novos_medicos', 'novos_parceiros', 'encaminhamentos'])];
    }

    public function metasSalvar(): array
    {
        $u = Auth::require('admin', 'gestor');
        $mes = Util::anoMes(Http::input('mes')) ?? throw new HttpError('Mês inválido.', 422);
        $itens = (array) Http::input('itens', []);
        foreach ($itens as $it) {
            $rep = Util::intOuNull($it['representante_id'] ?? null);
            if (!$rep) {
                continue;
            }
            $w = "id = ? AND papel = 'representante'";
            $p = [$rep];
            if ($u['papel'] === 'gestor' && $u['unidade_id']) {
                $w .= ' AND unidade_id = ?';
                $p[] = $u['unidade_id'];
            }
            if (!Db::value("SELECT 1 FROM usuarios WHERE {$w}", $p)) {
                continue;
            }
            $v = static fn($k) => max(0, min(65535, (int) ($it[$k] ?? 0)));
            Db::exec(
                'INSERT INTO metas (representante_id, ano_mes, visitas, novos_medicos, novos_parceiros, encaminhamentos)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE visitas = VALUES(visitas), novos_medicos = VALUES(novos_medicos),
                     novos_parceiros = VALUES(novos_parceiros), encaminhamentos = VALUES(encaminhamentos)',
                [$rep, $mes, $v('visitas'), $v('novos_medicos'), $v('novos_parceiros'), $v('encaminhamentos')]
            );
        }
        Audit::log('metas_salvas', 'metas', null, ['mes' => $mes, 'qtd' => count($itens)]);
        return ['ok' => true];
    }

    // --- Configurações -------------------------------------------------------------------------

    public function config(): array
    {
        Auth::require('admin');
        $c = Settings::all();
        $c['ors_api_key'] = $c['ors_api_key'] !== '' ? '••••••••' : '';
        unset($c['ultima_manutencao']);
        return ['config' => $c];
    }

    public function configSalvar(): array
    {
        Auth::require('admin');
        $in = Http::body();
        $out = [];
        $ints = ['raio_checkin_m' => [20, 5000], 'raio_endereco_m' => [100, 20000], 'precisao_max_m' => [10, 2000],
                 'velocidade_max_kmh' => [30, 300], 'pontos_visita' => [0, 1000], 'pontos_novo_medico' => [0, 1000],
                 'pontos_parceiro' => [0, 1000], 'pontos_encaminhamento' => [0, 1000], 'sessao_dias' => [1, 365],
                 'retencao_gps_meses' => [1, 120]];
        foreach ($ints as $k => [$min, $max]) {
            if (isset($in[$k]) && is_numeric($in[$k])) {
                $out[$k] = max($min, min($max, (int) $in[$k]));
            }
        }
        if (isset($in['fator_linha_reta']) && is_numeric($in['fator_linha_reta'])) {
            $out['fator_linha_reta'] = max(1.0, min(3.0, (float) $in['fator_linha_reta']));
        }
        $enums = ['politica_fora_raio' => ['bloquear', 'sinalizar'], 'roteamento' => ['osrm', 'ors', 'linha'],
                  'geocodificacao' => ['nominatim', 'desligado']];
        foreach ($enums as $k => $ops) {
            if (isset($in[$k]) && in_array($in[$k], $ops, true)) {
                $out[$k] = $in[$k];
            }
        }
        foreach (['empresa_nome' => 120, 'encarregado_lgpd' => 200, 'contato_tecnico' => 191] as $k => $max) {
            if (array_key_exists($k, $in)) {
                $out[$k] = (string) Util::str($in[$k], $max);
            }
        }
        if (isset($in['osrm_url']) && preg_match('#^https?://#', (string) $in['osrm_url'])) {
            $out['osrm_url'] = rtrim((string) Util::str($in['osrm_url'], 255), '/');
        }
        if (isset($in['ors_api_key']) && $in['ors_api_key'] !== '••••••••') {
            $out['ors_api_key'] = (string) Util::str($in['ors_api_key'], 255);
        }
        if (isset($in['aviso_privacidade'])) {
            $out['aviso_privacidade'] = (string) Util::texto($in['aviso_privacidade'], 8000);
        }
        Settings::set($out);
        Audit::log('configuracoes_salvas', 'configuracoes', null, array_keys($out));
        return $this->config();
    }

    // --- Auditoria e manutenção ----------------------------------------------------------------

    public function auditoria(): array
    {
        Auth::require('admin');
        [$lim, $off] = Util::paginacao(100, 500);
        $w = '1=1';
        $p = [];
        if ($usr = Http::queryInt('usuario')) {
            $w .= ' AND a.usuario_id = ?';
            $p[] = $usr;
        }
        if ($acao = Util::str(Http::query('acao'), 60)) {
            $w .= ' AND a.acao = ?';
            $p[] = $acao;
        }
        $total = (int) Db::value("SELECT COUNT(*) FROM auditoria a WHERE {$w}", $p);
        $rows = Db::all(
            "SELECT a.id, a.created_at, a.acao, a.entidade, a.entidade_id, a.detalhes, a.ip, u.nome usuario
               FROM auditoria a LEFT JOIN usuarios u ON u.id = a.usuario_id
              WHERE {$w} ORDER BY a.id DESC LIMIT {$lim} OFFSET {$off}",
            $p
        );
        $acoes = Db::column('SELECT DISTINCT acao FROM auditoria ORDER BY acao');
        return ['itens' => Util::numsAll($rows, ['id', 'entidade_id']), 'total' => $total, 'acoes' => $acoes];
    }

    public function manutencao(): array
    {
        Auth::require('admin');
        return ['resultado' => Manutencao::executar()];
    }

    /** Carrega os dados de exemplo (nomes fictícios) para apresentação e treinamento. */
    public function demoGerar(): array
    {
        Auth::require('admin');
        if (!Demo::podeGerar()) {
            throw new HttpError('Os dados de exemplo só podem ser carregados enquanto não houver médicos nem visitas cadastrados.', 409);
        }
        @set_time_limit(300);
        $r = Demo::gerar();
        Audit::log('demo_carregada', null, null, $r);
        return ['resultado' => $r];
    }

    public function demoApagar(): array
    {
        Auth::require('admin');
        $r = Demo::apagar();
        Audit::log('demo_apagada', null, null, $r);
        return ['resultado' => $r];
    }

    public function sistema(): array
    {
        Auth::require('admin');
        return [
            'versao'   => APP_VERSION,
            'php'      => PHP_VERSION,
            'mysql'    => Db::value('SELECT VERSION()'),
            'curl'     => function_exists('curl_init'),
            'zip'      => class_exists(\ZipArchive::class),
            'https'    => Http::isHttps(),
            'demo'     => Demo::existe(),
            'pode_demo' => Demo::podeGerar(),
            'contagem' => [
                'usuarios' => (int) Db::value('SELECT COUNT(*) FROM usuarios WHERE anonimizado_em IS NULL'),
                'medicos'  => (int) Db::value('SELECT COUNT(*) FROM medicos WHERE ativo = 1'),
                'visitas'  => (int) Db::value('SELECT COUNT(*) FROM visitas'),
                'encaminhamentos' => (int) Db::value('SELECT COUNT(*) FROM encaminhamentos'),
            ],
        ];
    }
}

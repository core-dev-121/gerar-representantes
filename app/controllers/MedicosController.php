<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Geo;
use App\Http;
use App\HttpError;
use App\Medicos;
use App\Util;

final class MedicosController
{
    private const LISTA_INTS = ['id', 'especialidade_id', 'representante_id', 'unidade_id', 'whatsapp', 'visitas', 'encaminhamentos', 'ativo'];

    /** Restrição de unidade para gestor vinculado a uma unidade. */
    private function escopo(array $u, string $alias = 'm'): array
    {
        if ($u['papel'] === 'gestor' && $u['unidade_id']) {
            return ["{$alias}.unidade_id = ?", [$u['unidade_id']]];
        }
        return ['1=1', []];
    }

    public function listar(): array
    {
        $u = Auth::require();
        [$we, $pe] = $this->escopo($u);
        $w = [$we, Http::query('inativos') && $u['papel'] !== 'representante' ? '1=1' : 'm.ativo = 1'];
        $p = $pe;
        if ($q = Util::str(Http::query('q'), 100)) {
            $w[] = '(m.nome LIKE ? OR m.clinica LIKE ? OR m.cidade LIKE ? OR m.bairro LIKE ? OR e.nome LIKE ? OR m.crm LIKE ?)';
            array_push($p, ...array_fill(0, 6, '%' . $q . '%'));
        }
        if ($c = Util::str(Http::query('cidade'), 120)) {
            $w[] = 'm.cidade = ?';
            $p[] = $c;
        }
        if ($r = Http::queryInt('rep')) {
            $w[] = 'm.representante_id = ?';
            $p[] = $r;
        }
        if (Http::query('meus') && $u['papel'] === 'representante') {
            $w[] = 'm.representante_id = ?';
            $p[] = $u['id'];
        }
        if ($e = Http::queryInt('especialidade')) {
            $w[] = 'm.especialidade_id = ?';
            $p[] = $e;
        }
        if ($un = Http::queryInt('unidade')) {
            $w[] = 'm.unidade_id = ?';
            $p[] = $un;
        }
        $whereSemStatus = implode(' AND ', $w);
        $pSemStatus = $p;

        // Contagem por status (para os filtros rápidos "Todos / Parceiros / Negociação ...")
        $cont = ['todos' => 0, 'prospectado' => 0, 'negociacao' => 0, 'parceiro' => 0];
        foreach (Db::all(
            "SELECT m.status, COUNT(*) qtd FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE {$whereSemStatus} GROUP BY m.status",
            $pSemStatus
        ) as $row) {
            $cont[$row['status']] = (int) $row['qtd'];
            $cont['todos'] += (int) $row['qtd'];
        }

        $cont['retorno'] = (int) Db::value(
            "SELECT COUNT(*) FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE {$whereSemStatus} AND m.retorno_em IS NOT NULL",
            $pSemStatus
        );

        if ($s = Util::enum(Http::query('status'), Medicos::STATUS)) {
            $w[] = 'm.status = ?';
            $p[] = $s;
        }
        $retorno = (bool) Http::query('retorno');
        if ($retorno) {
            $w[] = 'm.retorno_em IS NOT NULL';
        }
        $where = implode(' AND ', $w);
        $ordens = [
            'nome'     => 'm.nome',
            'recentes' => 'm.created_at DESC',
            'visita'   => 'vv.ultima IS NULL, vv.ultima DESC',
            'sem_visita' => 'vv.ultima IS NOT NULL, vv.ultima ASC, m.nome',
            'encaminhamentos' => 'COALESCE(ee.qtd,0) DESC, m.nome',
            'cidade'   => 'm.cidade, m.nome',
        ];
        $ordem = $retorno ? 'm.retorno_em, m.nome' : ($ordens[Http::query('ordem', 'nome')] ?? 'm.nome');
        [$lim, $off] = Util::paginacao(50, 1000);
        $total = (int) Db::value(
            "SELECT COUNT(*) FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id WHERE {$where}",
            $p
        );
        $itens = Db::all(
            "SELECT m.id, m.nome, m.crm, m.especialidade_id, e.nome AS especialidade, m.clinica, m.telefone, m.whatsapp,
                    m.email, m.endereco, m.bairro, m.cidade, m.uf, m.status, m.lat, m.lng, m.geo_fonte, m.representante_id,
                    r.nome AS representante, m.unidade_id, m.ativo, m.retorno_em, m.retorno_motivo,
                    COALESCE(vv.qtd, 0) AS visitas, vv.ultima AS ultima_visita, COALESCE(ee.qtd, 0) AS encaminhamentos
               FROM medicos m
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
               LEFT JOIN usuarios r ON r.id = m.representante_id
               LEFT JOIN (SELECT medico_id, COUNT(*) qtd, MAX(checkin_em) ultima FROM visitas
                           WHERE status <> 'cancelada' GROUP BY medico_id) vv ON vv.medico_id = m.id
               LEFT JOIN (SELECT medico_id, COUNT(*) qtd FROM encaminhamentos GROUP BY medico_id) ee ON ee.medico_id = m.id
              WHERE {$where}
              ORDER BY {$ordem}
              LIMIT {$lim} OFFSET {$off}",
            $p
        );
        return [
            'itens'    => Util::numsAll($itens, self::LISTA_INTS, ['lat', 'lng']),
            'total'    => $total,
            'contagem' => $cont,
        ];
    }

    /** Lista compacta de todos os médicos ativos, para busca offline no celular. */
    public function sync(): array
    {
        $u = Auth::require();
        [$we, $pe] = $this->escopo($u);
        $rows = Db::all(
            "SELECT m.id, m.nome, m.especialidade_id, e.nome AS especialidade, m.clinica, m.telefone, m.whatsapp,
                    m.endereco, m.bairro, m.cidade, m.uf, m.status, m.lat, m.lng, m.geo_fonte, m.representante_id,
                    m.retorno_em, m.retorno_motivo
               FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE m.ativo = 1 AND {$we} ORDER BY m.nome",
            $pe
        );
        return ['itens' => Util::numsAll($rows, ['id', 'especialidade_id', 'whatsapp', 'representante_id'], ['lat', 'lng']), 'em' => date('c')];
    }

    public function detalhe(array $a): array
    {
        $u = Auth::require();
        $m = Db::one(
            'SELECT m.*, e.nome AS especialidade, r.nome AS representante, un.nome AS unidade, c.nome AS criado_por_nome
               FROM medicos m
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
               LEFT JOIN usuarios r ON r.id = m.representante_id
               LEFT JOIN unidades un ON un.id = m.unidade_id
               LEFT JOIN usuarios c ON c.id = m.criado_por
              WHERE m.id = ?',
            [$a['id']]
        );
        if (!$m || ($u['papel'] === 'gestor' && $u['unidade_id'] && (int) $m['unidade_id'] !== $u['unidade_id'])) {
            throw new HttpError('Médico não encontrado.', 404);
        }
        $visitas = Db::all(
            "SELECT v.id, v.uuid, v.status, v.checkin_em, v.checkout_em, v.duracao_min, v.observacoes, v.alertas,
                    v.checkin_distancia, u.nome AS representante, v.representante_id
               FROM visitas v JOIN usuarios u ON u.id = v.representante_id
              WHERE v.medico_id = ? AND v.status <> 'cancelada'
              ORDER BY v.checkin_em DESC LIMIT 100",
            [$a['id']]
        );
        $enc = Db::one(
            'SELECT COUNT(*) total, SUM(data >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) ult30,
                    SUM(data >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)) ult12m, MAX(data) ultimo
               FROM encaminhamentos WHERE medico_id = ?',
            [$a['id']]
        );
        $hist = Db::all(
            'SELECT h.status_anterior, h.status_novo, h.created_at, u.nome AS usuario
               FROM medico_status_hist h LEFT JOIN usuarios u ON u.id = h.usuario_id
              WHERE h.medico_id = ? ORDER BY h.created_at DESC, h.id DESC',
            [$a['id']]
        );
        $m = Util::nums($m, array_merge(self::LISTA_INTS, ['criado_por']), ['lat', 'lng']);
        return [
            'medico'          => $m,
            'visitas'         => Util::numsAll($visitas, ['id', 'duracao_min', 'checkin_distancia', 'representante_id']),
            'encaminhamentos' => [
                'total'  => (int) ($enc['total'] ?? 0),
                'ult30'  => (int) ($enc['ult30'] ?? 0),
                'ult12m' => (int) ($enc['ult12m'] ?? 0),
                'ultimo' => $enc['ultimo'] ?? null,
            ],
            'historico_status' => $hist,
        ];
    }

    public function criar(): array
    {
        $u = Auth::require('admin', 'gestor', 'representante');
        $in = Http::body();
        $nome = Util::obrigatorio($in['nome'] ?? null, 'nome', 150);
        if (empty($in['ignorar_duplicado'])) {
            $dup = Medicos::duplicado($nome, Util::str($in['cidade'] ?? null, 120));
            if ($dup) {
                throw new HttpError(
                    'Já existe um médico com este nome' . ($dup['cidade'] ? ' em ' . $dup['cidade'] : '') . '.',
                    409,
                    ['duplicado' => $dup]
                );
            }
        }
        $id = Medicos::criar($in, $u);
        return $this->detalhe(['id' => $id]);
    }

    public function atualizar(array $a): array
    {
        $u = Auth::require('admin', 'gestor', 'representante');
        $this->detalhe($a); // valida acesso
        Medicos::atualizar($a['id'], Http::body(), $u);
        return $this->detalhe($a);
    }

    public function excluir(array $a): array
    {
        $u = Auth::require('admin', 'gestor');
        $this->detalhe($a);
        $usos = (int) Db::value('SELECT COUNT(*) FROM visitas WHERE medico_id = ?', [$a['id']])
              + (int) Db::value('SELECT COUNT(*) FROM encaminhamentos WHERE medico_id = ?', [$a['id']]);
        if ($usos > 0) {
            Db::exec('UPDATE medicos SET ativo = 0 WHERE id = ?', [$a['id']]);
            Audit::log('medico_inativado', 'medico', $a['id']);
            return ['ok' => true, 'inativado' => true];
        }
        Db::exec('DELETE FROM medicos WHERE id = ?', [$a['id']]);
        Audit::log('medico_excluido', 'medico', $a['id']);
        return ['ok' => true, 'excluido' => true];
    }

    /**
     * Importação de planilha CSV (separador ; ou ,). Primeira linha = cabeçalho.
     * Colunas reconhecidas: nome, crm, especialidade, clinica, telefone, whatsapp, email, endereco,
     * bairro, cidade, uf, cep, status, representante (e-mail), observacoes.
     */
    public function importar(): array
    {
        $u = Auth::require('admin', 'gestor');
        $csv = (string) Http::input('csv', '');
        if (trim($csv) === '') {
            throw new HttpError('Arquivo vazio.', 422);
        }
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $linhas = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $sep = substr_count($linhas[0] ?? '', ';') >= substr_count($linhas[0] ?? '', ',') ? ';' : ',';
        $cab = array_map(static fn($h) => Util::normalizar((string) $h), str_getcsv((string) array_shift($linhas), $sep));
        $alias = ['clinica' => ['clinica', 'consultorio', 'consultorio clinica'], 'especialidade' => ['especialidade'],
                  'telefone' => ['telefone', 'celular', 'fone'], 'endereco' => ['endereco', 'logradouro'],
                  'representante' => ['representante', 'email representante', 'responsavel']];
        $idx = [];
        foreach ($cab as $i => $h) {
            $chave = $h;
            foreach ($alias as $k => $nomes) {
                if (in_array($h, $nomes, true)) {
                    $chave = $k;
                }
            }
            $idx[$chave] = $i;
        }
        if (!isset($idx['nome'])) {
            throw new HttpError('A planilha precisa ter uma coluna "nome".', 422);
        }
        $esp = [];
        foreach (Db::all('SELECT id, nome FROM especialidades') as $e) {
            $esp[Util::normalizar($e['nome'])] = (int) $e['id'];
        }
        $reps = [];
        foreach (Db::all("SELECT id, email FROM usuarios WHERE papel = 'representante'") as $r) {
            $reps[mb_strtolower($r['email'])] = (int) $r['id'];
        }
        $statusMap = ['prospectado' => 'prospectado', 'prospeccao' => 'prospectado', 'negociacao' => 'negociacao',
                      'em negociacao' => 'negociacao', 'parceiro' => 'parceiro'];
        $criados = 0;
        $duplicados = 0;
        $erros = [];
        $obter = static fn(array $c, string $k) => isset($idx[$k]) ? trim((string) ($c[$idx[$k]] ?? '')) : '';
        Db::tx(function () use ($linhas, $sep, $obter, $esp, $reps, $statusMap, $u, &$criados, &$duplicados, &$erros) {
            foreach ($linhas as $n => $linha) {
                if (trim($linha) === '') {
                    continue;
                }
                $c = str_getcsv($linha, $sep);
                $nome = $obter($c, 'nome');
                if ($nome === '') {
                    $erros[] = 'Linha ' . ($n + 2) . ': sem nome.';
                    continue;
                }
                $cidade = $obter($c, 'cidade') ?: null;
                if (Medicos::duplicado($nome, $cidade)) {
                    $duplicados++;
                    continue;
                }
                $espNome = Util::normalizar($obter($c, 'especialidade'));
                $espId = $esp[$espNome] ?? null;
                if ($espNome !== '' && $espId === null) {
                    $espId = Db::insert('especialidades', ['nome' => mb_substr($obter($c, 'especialidade'), 0, 120)]);
                    $esp[$espNome] = $espId;
                }
                $wa = Util::normalizar($obter($c, 'whatsapp'));
                $in = [
                    'nome' => $nome, 'crm' => $obter($c, 'crm'), 'clinica' => $obter($c, 'clinica'),
                    'telefone' => $obter($c, 'telefone'), 'email' => null, 'endereco' => $obter($c, 'endereco'),
                    'bairro' => $obter($c, 'bairro'), 'cidade' => $cidade, 'uf' => $obter($c, 'uf'), 'cep' => $obter($c, 'cep'),
                    'whatsapp' => in_array($wa, ['sim', 's', '1', 'x', 'yes'], true),
                    'especialidade_id' => $espId,
                    'status' => $statusMap[Util::normalizar($obter($c, 'status'))] ?? 'prospectado',
                    'observacoes' => $obter($c, 'observacoes'),
                    'representante_id' => $reps[mb_strtolower($obter($c, 'representante'))] ?? null,
                    'unidade_id' => $u['unidade_id'],
                ];
                $email = $obter($c, 'email');
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $in['email'] = $email;
                }
                $d = Medicos::dados($in, $u, true);
                $d['criado_por'] = $u['id'];
                $id = Db::insert('medicos', $d);
                Db::insert('medico_status_hist', ['medico_id' => $id, 'status_novo' => $d['status'], 'usuario_id' => $u['id']]);
                $criados++;
            }
        });
        Audit::log('medicos_importados', 'medico', null, ['criados' => $criados, 'duplicados' => $duplicados]);
        return ['criados' => $criados, 'duplicados' => $duplicados, 'erros' => array_slice($erros, 0, 50)];
    }

    /** Localiza pelo endereço até 10 médicos ainda sem coordenadas (respeita o limite do Nominatim). */
    public function geocodificarPendentes(): array
    {
        Auth::require('admin', 'gestor');
        $apos = (int) Http::input('apos', 0);
        $pend = Db::all(
            "SELECT id, endereco, bairro, cidade, uf, cep FROM medicos
              WHERE ativo = 1 AND lat IS NULL AND endereco IS NOT NULL AND endereco <> '' AND cidade IS NOT NULL AND id > ?
              ORDER BY id LIMIT 10",
            [$apos]
        );
        $ok = 0;
        $ultimo = $apos;
        foreach ($pend as $i => $m) {
            $ultimo = (int) $m['id'];
            if ($i > 0) {
                usleep(1_100_000);
            }
            $g = Geo::geocodificar($m['endereco'], $m['bairro'], $m['cidade'], $m['uf'], $m['cep']);
            if ($g) {
                Db::update('medicos', ['lat' => $g['lat'], 'lng' => $g['lng'], 'geo_fonte' => 'endereco'], 'id = ?', [$m['id']]);
                $ok++;
            }
        }
        $restantes = (int) Db::value(
            "SELECT COUNT(*) FROM medicos WHERE ativo = 1 AND lat IS NULL AND endereco IS NOT NULL AND endereco <> '' AND cidade IS NOT NULL AND id > ?",
            [$ultimo]
        );
        return ['processados' => count($pend), 'localizados' => $ok, 'restantes' => $restantes, 'ultimo_id' => $ultimo];
    }
}

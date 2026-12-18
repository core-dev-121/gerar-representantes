<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Db;
use App\Http;
use App\HttpError;
use App\Util;

/** Telas do aplicativo do representante: Início, Minha Rota, Resultados e roteiro planejado. */
final class RepController
{
    public function inicio(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $id = $u['id'];
        $ini = date('Y-m-01 00:00:00');
        $fim = date('Y-m-d 23:59:59');
        $mes = date('Y-m');

        $visitas = (int) Db::value(
            "SELECT COUNT(*) FROM visitas WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em BETWEEN ? AND ?",
            [$id, $ini, $fim]
        );
        $novos = (int) Db::value('SELECT COUNT(*) FROM medicos WHERE criado_por = ? AND created_at BETWEEN ? AND ?', [$id, $ini, $fim]);
        $carteira = Db::one(
            "SELECT COUNT(*) total, SUM(status = 'parceiro') parceiros FROM medicos WHERE representante_id = ? AND ativo = 1",
            [$id]
        );
        $total = (int) ($carteira['total'] ?? 0);
        $parceiros = (int) ($carteira['parceiros'] ?? 0);
        $jornada = Db::one(
            "SELECT COALESCE(SUM(trecho_km), 0) km, AVG(CASE WHEN status = 'concluida' THEN duracao_min END) tempo_medio,
                    COALESCE(SUM(trecho_min), 0) deslocamento_min
               FROM visitas WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em BETWEEN ? AND ?",
            [$id, $ini, $fim]
        );
        $ativa = Db::one(
            "SELECT v.uuid, v.checkin_em, v.checkin_distancia, v.medico_id, m.nome AS medico, m.clinica, m.status AS medico_status,
                    m.lat AS medico_lat, m.lng AS medico_lng, m.retorno_em, m.retorno_motivo, v.observacoes
               FROM visitas v JOIN medicos m ON m.id = v.medico_id
              WHERE v.representante_id = ? AND v.status = 'em_andamento' ORDER BY v.checkin_em DESC LIMIT 1",
            [$id]
        );
        $hojeVisitas = (int) Db::value(
            "SELECT COUNT(*) FROM visitas WHERE representante_id = ? AND status <> 'cancelada' AND DATE(checkin_em) = CURDATE()",
            [$id]
        );
        $retornos = Db::all(
            'SELECT m.id, m.nome, m.cidade, m.status, m.retorno_em, m.retorno_motivo, e.nome AS especialidade
               FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE m.representante_id = ? AND m.ativo = 1 AND m.retorno_em IS NOT NULL ORDER BY m.retorno_em, m.nome',
            [$id]
        );

        return [
            'mes'        => $mes,
            'indicadores' => [
                'visitas'      => $visitas,
                'novos_medicos' => $novos,
                'parceiros'    => $parceiros,
                'carteira'     => $total,
                'conversao'    => $total > 0 ? round($parceiros / $total * 100, 1) : 0,
                'km'           => round((float) $jornada['km'], 1),
                'tempo_medio'  => $jornada['tempo_medio'] !== null ? (int) round((float) $jornada['tempo_medio']) : null,
                'deslocamento_min' => (int) $jornada['deslocamento_min'],
                'visitas_hoje' => $hojeVisitas,
            ],
            'metas'      => $this->metas($id, $mes),
            'ativa'      => $ativa ? Util::nums($ativa, ['medico_id', 'checkin_distancia'], ['medico_lat', 'medico_lng']) : null,
            'proximas'   => $this->roteiroDia($id, date('Y-m-d'), true),
            'retornos'   => ['total' => count($retornos), 'itens' => Util::numsAll(array_slice($retornos, 0, 5), ['id'])],
        ];
    }

    public function rota(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $data = Util::data(Http::query('data')) ?? date('Y-m-d');
        $repId = $u['id'];
        if ($u['papel'] !== 'representante' && ($r = Http::queryInt('rep'))) {
            $repId = $r;
        }
        $visitas = Db::all(
            "SELECT v.id, v.uuid, v.status, v.checkin_em, v.checkout_em, v.duracao_min, v.checkin_lat, v.checkin_lng,
                    v.checkout_lat, v.checkout_lng, v.checkin_distancia, v.trecho_km, v.trecho_min, v.trecho_geometria,
                    v.trecho_fonte, v.alertas, v.medico_id, m.nome AS medico, m.clinica, m.bairro, m.cidade, e.nome AS especialidade,
                    m.lat AS medico_lat, m.lng AS medico_lng
               FROM visitas v JOIN medicos m ON m.id = v.medico_id LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE v.representante_id = ? AND v.status <> 'cancelada' AND v.checkin_em BETWEEN ? AND ?
              ORDER BY v.checkin_em",
            [$repId, $data . ' 00:00:00', $data . ' 23:59:59']
        );
        $visitas = Util::numsAll($visitas, ['id', 'duracao_min', 'checkin_distancia', 'trecho_min', 'medico_id'],
            ['checkin_lat', 'checkin_lng', 'checkout_lat', 'checkout_lng', 'trecho_km', 'medico_lat', 'medico_lng']);
        $km = 0.0;
        $visitaMin = 0;
        $deslocMin = 0;
        foreach ($visitas as $v) {
            $km += (float) ($v['trecho_km'] ?? 0);
            $visitaMin += (int) ($v['duracao_min'] ?? 0);
            $deslocMin += (int) ($v['trecho_min'] ?? 0);
        }
        $campo = 0;
        if ($visitas) {
            $primeiro = strtotime($visitas[0]['checkin_em']);
            $ult = end($visitas);
            $ultimo = strtotime($ult['checkout_em'] ?? $ult['checkin_em']);
            $campo = max(0, (int) round(($ultimo - $primeiro) / 60));
        }
        return [
            'data'     => $data,
            'visitas'  => $visitas,
            'roteiro'  => $this->roteiroDia($repId, $data, false),
            'totais'   => [
                'visitas' => count($visitas), 'km' => round($km, 1), 'visita_min' => $visitaMin,
                'deslocamento_min' => $deslocMin, 'campo_min' => $campo,
            ],
        ];
    }

    public function resultados(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $mes = Util::anoMes(Http::query('mes')) ?? date('Y-m');
        $id = $u['id'];
        $ini = $mes . '-01';
        $fim = date('Y-m-t', strtotime($ini));
        $porDia = Db::all(
            "SELECT DATE(checkin_em) dia, COUNT(*) visitas, COALESCE(SUM(trecho_km), 0) km, COALESCE(SUM(duracao_min), 0) minutos
               FROM visitas WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em BETWEEN ? AND ?
              GROUP BY DATE(checkin_em) ORDER BY dia",
            [$id, $ini . ' 00:00:00', $fim . ' 23:59:59']
        );
        $porStatus = Db::all(
            "SELECT status, COUNT(*) qtd FROM medicos WHERE representante_id = ? AND ativo = 1 GROUP BY status",
            [$id]
        );
        $historico = Db::all(
            "SELECT v.id, v.uuid, v.status, v.checkin_em, v.checkout_em, v.duracao_min, v.trecho_km, v.alertas,
                    m.id AS medico_id, m.nome AS medico, m.cidade, e.nome AS especialidade
               FROM visitas v JOIN medicos m ON m.id = v.medico_id LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE v.representante_id = ? AND v.status <> 'cancelada' AND v.checkin_em BETWEEN ? AND ?
              ORDER BY v.checkin_em DESC",
            [$id, $ini . ' 00:00:00', $fim . ' 23:59:59']
        );
        $mesesComMeta = Db::column('SELECT ano_mes FROM metas WHERE representante_id = ? ORDER BY ano_mes DESC LIMIT 12', [$id]);
        return [
            'mes'       => $mes,
            'metas'     => $this->metas($id, $mes),
            'por_dia'   => Util::numsAll($porDia, ['visitas', 'minutos'], ['km']),
            'carteira'  => Util::numsAll($porStatus, ['qtd']),
            'historico' => Util::numsAll($historico, ['id', 'duracao_min', 'medico_id'], ['trecho_km']),
            'meses_meta' => $mesesComMeta,
        ];
    }

    // --- Roteiro planejado -----------------------------------------------------------------

    public function roteiroAdicionar(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $medico = Util::intOuNull(Http::input('medico_id'));
        $data = Util::data(Http::input('data')) ?? date('Y-m-d');
        if (!$medico || !Db::value('SELECT 1 FROM medicos WHERE id = ? AND ativo = 1', [$medico])) {
            throw new HttpError('Médico não encontrado.', 404);
        }
        $ordem = (int) Db::value('SELECT COALESCE(MAX(ordem), 0) + 1 FROM roteiro WHERE representante_id = ? AND data = ?', [$u['id'], $data]);
        Db::exec(
            'INSERT IGNORE INTO roteiro (representante_id, medico_id, data, ordem) VALUES (?, ?, ?, ?)',
            [$u['id'], $medico, $data, $ordem]
        );
        return ['roteiro' => $this->roteiroDia($u['id'], $data, false)];
    }

    public function roteiroRemover(array $a): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $data = Db::value('SELECT data FROM roteiro WHERE id = ? AND representante_id = ?', [$a['id'], $u['id']]);
        if ($data === null) {
            throw new HttpError('Item não encontrado.', 404);
        }
        Db::exec('DELETE FROM roteiro WHERE id = ? AND representante_id = ?', [$a['id'], $u['id']]);
        return ['roteiro' => $this->roteiroDia($u['id'], (string) $data, false)];
    }

    public function roteiroOrdenar(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $ids = array_values(array_filter(array_map('intval', (array) Http::input('ids', []))));
        foreach ($ids as $i => $rid) {
            Db::exec('UPDATE roteiro SET ordem = ? WHERE id = ? AND representante_id = ?', [$i + 1, $rid, $u['id']]);
        }
        return ['ok' => true];
    }

    private function roteiroDia(int $repId, string $data, bool $somentePendentes): array
    {
        $rows = Db::all(
            "SELECT r.id, r.ordem, r.medico_id, m.nome AS medico, m.clinica, m.endereco, m.bairro, m.cidade, m.telefone, m.whatsapp,
                    m.lat, m.lng, m.status, e.nome AS especialidade,
                    (SELECT COUNT(*) FROM visitas v WHERE v.medico_id = r.medico_id AND v.representante_id = r.representante_id
                        AND v.status <> 'cancelada' AND DATE(v.checkin_em) = r.data) AS visitado
               FROM roteiro r JOIN medicos m ON m.id = r.medico_id LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE r.representante_id = ? AND r.data = ?
              ORDER BY r.ordem, r.id",
            [$repId, $data]
        );
        $rows = Util::numsAll($rows, ['id', 'ordem', 'medico_id', 'whatsapp', 'visitado'], ['lat', 'lng']);
        if ($somentePendentes) {
            $rows = array_values(array_filter($rows, static fn($r) => $r['visitado'] === 0));
        }
        return $rows;
    }

    /** Meta do mês e realizado. */
    public static function metas(int $repId, string $mes): ?array
    {
        $meta = Db::one('SELECT visitas, novos_medicos, novos_parceiros, encaminhamentos FROM metas WHERE representante_id = ? AND ano_mes = ?', [$repId, $mes]);
        $ini = $mes . '-01 00:00:00';
        $fim = date('Y-m-t 23:59:59', strtotime($mes . '-01'));
        $real = [
            'visitas' => (int) Db::value(
                "SELECT COUNT(*) FROM visitas WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em BETWEEN ? AND ?",
                [$repId, $ini, $fim]
            ),
            'novos_medicos' => (int) Db::value('SELECT COUNT(*) FROM medicos WHERE criado_por = ? AND created_at BETWEEN ? AND ?', [$repId, $ini, $fim]),
            'novos_parceiros' => (int) Db::value(
                "SELECT COUNT(DISTINCT h.medico_id) FROM medico_status_hist h JOIN medicos m ON m.id = h.medico_id
                  WHERE m.representante_id = ? AND h.status_novo = 'parceiro' AND h.created_at BETWEEN ? AND ?",
                [$repId, $ini, $fim]
            ),
            'encaminhamentos' => (int) Db::value(
                'SELECT COUNT(*) FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id
                  WHERE m.representante_id = ? AND e.data BETWEEN ? AND ?',
                [$repId, substr($ini, 0, 10), substr($fim, 0, 10)]
            ),
        ];
        return [
            'meta'      => $meta ? array_map('intval', $meta) : null,
            'realizado' => $real,
        ];
    }
}

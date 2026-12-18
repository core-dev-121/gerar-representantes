<?php
declare(strict_types=1);

namespace App;

/**
 * Cálculo dos indicadores do painel do gestor e dos relatórios.
 *
 * Definições:
 *  - Conversão = médicos parceiros ÷ médicos cadastrados (ativos), na data final do período.
 *  - Novos parceiros = médicos que passaram para "parceiro" dentro do período.
 *  - Encaminhamentos = pacientes indicados, registrados pela recepção.
 *  - Km = soma dos trechos entre visitas consecutivas do mesmo dia (rota real).
 *  - Pontuação do ranking = visitas × p1 + novos médicos × p2 + novos parceiros × p3 + encaminhamentos × p4
 *    (pesos configuráveis).
 */
final class Indicadores
{
    public static function kpis(Filtro $f): array
    {
        $ant = $f->anterior();
        $atual = self::resumoPeriodo($f);
        $anterior = self::resumoPeriodo($ant);
        $convAtual = self::conversaoEm($f, $f->fim());
        $convAnt = self::conversaoEm($f, $ant->fim());
        return [
            'visitas'         => ['atual' => $atual['visitas'], 'anterior' => $anterior['visitas']],
            'medicos'         => ['total' => $convAtual['total'], 'anterior' => $convAnt['total'],
                                  'novos' => $atual['novos_medicos'], 'novos_anterior' => $anterior['novos_medicos']],
            'parceiros'       => ['total' => $convAtual['parceiros'], 'anterior' => $convAnt['parceiros'],
                                  'novos' => $atual['novos_parceiros'], 'novos_anterior' => $anterior['novos_parceiros']],
            'conversao'       => ['atual' => $convAtual['taxa'], 'anterior' => $convAnt['taxa']],
            'encaminhamentos' => ['atual' => $atual['encaminhamentos'], 'anterior' => $anterior['encaminhamentos'],
                                  'medicos' => $atual['medicos_encaminharam']],
            'km'              => ['atual' => $atual['km'], 'anterior' => $anterior['km']],
            'tempo_medio'     => ['atual' => $atual['tempo_medio'], 'anterior' => $anterior['tempo_medio']],
            'deslocamento_min' => ['atual' => $atual['deslocamento_min'], 'anterior' => $anterior['deslocamento_min']],
            'medicos_visitados' => ['atual' => $atual['medicos_visitados'], 'anterior' => $anterior['medicos_visitados']],
            'alertas'         => self::alertasPendentes($f),
            'em_andamento'    => self::emAndamento($f),
        ];
    }

    private static function resumoPeriodo(Filtro $f): array
    {
        [$wv, $pv] = $f->visitas();
        $v = Db::one(
            "SELECT COUNT(*) visitas, COUNT(DISTINCT v.medico_id) medicos_visitados, COALESCE(SUM(v.trecho_km), 0) km,
                    AVG(CASE WHEN v.status = 'concluida' THEN v.duracao_min END) tempo_medio,
                    COALESCE(SUM(v.trecho_min), 0) deslocamento_min
               FROM visitas v JOIN medicos m ON m.id = v.medico_id WHERE {$wv}",
            $pv
        );
        [$wm, $pm] = $f->medicos();
        // novos médicos: o filtro de representante considera quem cadastrou
        $wmNovos = str_replace('m.representante_id = ?', 'm.criado_por = ?', $wm);
        $novos = (int) Db::value("SELECT COUNT(*) FROM medicos m WHERE {$wmNovos} AND m.created_at BETWEEN ? AND ?",
            array_merge($pm, [$f->inicio(), $f->fim()]));
        $novosParc = (int) Db::value(
            "SELECT COUNT(DISTINCT h.medico_id) FROM medico_status_hist h JOIN medicos m ON m.id = h.medico_id
              WHERE {$wm} AND h.status_novo = 'parceiro' AND h.created_at BETWEEN ? AND ?",
            array_merge($pm, [$f->inicio(), $f->fim()])
        );
        [$we, $pe] = $f->encaminhamentos();
        $enc = Db::one(
            "SELECT COUNT(*) qtd, COUNT(DISTINCT e.medico_id) medicos FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id WHERE {$we}",
            $pe
        );
        return [
            'visitas'           => (int) $v['visitas'],
            'medicos_visitados' => (int) $v['medicos_visitados'],
            'km'                => round((float) $v['km'], 1),
            'tempo_medio'       => $v['tempo_medio'] !== null ? (int) round((float) $v['tempo_medio']) : null,
            'deslocamento_min'  => (int) $v['deslocamento_min'],
            'novos_medicos'     => $novos,
            'novos_parceiros'   => $novosParc,
            'encaminhamentos'   => (int) $enc['qtd'],
            'medicos_encaminharam' => (int) $enc['medicos'],
        ];
    }

    /** Situação da carteira de médicos em uma data (usa o histórico de status). */
    public static function conversaoEm(Filtro $f, string $dataHora): array
    {
        [$wm, $pm] = $f->medicos();
        $r = Db::one(
            "SELECT COUNT(*) total, COALESCE(SUM(x.st = 'parceiro'), 0) parceiros FROM (
                SELECT (SELECT h.status_novo FROM medico_status_hist h
                         WHERE h.medico_id = m.id AND h.created_at <= ? ORDER BY h.created_at DESC, h.id DESC LIMIT 1) st
                  FROM medicos m WHERE {$wm} AND m.created_at <= ?
             ) x",
            array_merge([$dataHora], $pm, [$dataHora])
        );
        $total = (int) $r['total'];
        $parc = (int) $r['parceiros'];
        return ['total' => $total, 'parceiros' => $parc, 'taxa' => $total > 0 ? round($parc / $total * 100, 1) : 0.0];
    }

    public static function alertasPendentes(Filtro $f): int
    {
        [$wv, $pv] = $f->visitas();
        return (int) Db::value(
            "SELECT COUNT(*) FROM visitas v JOIN medicos m ON m.id = v.medico_id
              WHERE {$wv} AND v.alertas IS NOT NULL AND v.alertas <> '' AND v.alerta_revisado_em IS NULL",
            $pv
        );
    }

    public static function emAndamento(Filtro $f): int
    {
        [$wv, $pv] = $f->visitas('v', 'm', false);
        return (int) Db::value("SELECT COUNT(*) FROM visitas v JOIN medicos m ON m.id = v.medico_id WHERE {$wv} AND v.status = 'em_andamento'", $pv);
    }

    /** Desempenho por representante (ranking). */
    public static function porRepresentante(Filtro $f): array
    {
        $cfg = Settings::all();
        $w = "u.papel = 'representante' AND u.anonimizado_em IS NULL";
        $p = [];
        if ($f->rep) {
            $w .= ' AND u.id = ?';
            $p[] = $f->rep;
        }
        if ($f->unidade) {
            $w .= ' AND u.unidade_id = ?';
            $p[] = $f->unidade;
        }
        $reps = Db::all("SELECT u.id, u.nome, u.ativo, u.unidade_id FROM usuarios u WHERE {$w} ORDER BY u.nome", $p);
        $out = [];
        foreach ($reps as $r) {
            $out[(int) $r['id']] = [
                'id' => (int) $r['id'], 'nome' => $r['nome'], 'ativo' => (int) $r['ativo'],
                'visitas' => 0, 'medicos_visitados' => 0, 'novos_medicos' => 0, 'novos_parceiros' => 0, 'encaminhamentos' => 0,
                'km' => 0.0, 'deslocamento_min' => 0, 'visita_min' => 0, 'tempo_medio' => null, 'dias_campo' => 0,
                'alertas' => 0, 'meta_visitas' => 0, 'pontos' => 0,
            ];
        }
        if (!$out) {
            return [];
        }
        [$wv, $pv] = $f->visitas();
        foreach (Db::all(
            "SELECT v.representante_id id, COUNT(*) visitas, COUNT(DISTINCT v.medico_id) medicos_visitados,
                    COALESCE(SUM(v.trecho_km), 0) km, COALESCE(SUM(v.trecho_min), 0) desloc, COALESCE(SUM(v.duracao_min), 0) visita_min,
                    AVG(CASE WHEN v.status = 'concluida' THEN v.duracao_min END) tempo_medio, COUNT(DISTINCT DATE(v.checkin_em)) dias,
                    SUM(v.alertas IS NOT NULL AND v.alertas <> '' AND v.alerta_revisado_em IS NULL) alertas
               FROM visitas v JOIN medicos m ON m.id = v.medico_id WHERE {$wv} GROUP BY v.representante_id",
            $pv
        ) as $row) {
            $id = (int) $row['id'];
            if (!isset($out[$id])) {
                continue;
            }
            $out[$id]['visitas'] = (int) $row['visitas'];
            $out[$id]['medicos_visitados'] = (int) $row['medicos_visitados'];
            $out[$id]['km'] = round((float) $row['km'], 1);
            $out[$id]['deslocamento_min'] = (int) $row['desloc'];
            $out[$id]['visita_min'] = (int) $row['visita_min'];
            $out[$id]['tempo_medio'] = $row['tempo_medio'] !== null ? (int) round((float) $row['tempo_medio']) : null;
            $out[$id]['dias_campo'] = (int) $row['dias'];
            $out[$id]['alertas'] = (int) $row['alertas'];
        }
        [$wm, $pm] = $f->medicos();
        $wmSemRep = str_replace(' AND m.representante_id = ?', '', $wm);
        $pmSemRep = $f->rep ? array_values(array_slice($pm, 1)) : $pm;
        foreach (Db::all(
            "SELECT m.criado_por id, COUNT(*) qtd FROM medicos m WHERE {$wmSemRep} AND m.created_at BETWEEN ? AND ? GROUP BY m.criado_por",
            array_merge($pmSemRep, [$f->inicio(), $f->fim()])
        ) as $row) {
            if (isset($out[(int) $row['id']])) {
                $out[(int) $row['id']]['novos_medicos'] = (int) $row['qtd'];
            }
        }
        foreach (Db::all(
            "SELECT m.representante_id id, COUNT(DISTINCT h.medico_id) qtd FROM medico_status_hist h JOIN medicos m ON m.id = h.medico_id
              WHERE {$wm} AND h.status_novo = 'parceiro' AND h.created_at BETWEEN ? AND ? GROUP BY m.representante_id",
            array_merge($pm, [$f->inicio(), $f->fim()])
        ) as $row) {
            if (isset($out[(int) $row['id']])) {
                $out[(int) $row['id']]['novos_parceiros'] = (int) $row['qtd'];
            }
        }
        [$we, $pe] = $f->encaminhamentos();
        foreach (Db::all(
            "SELECT m.representante_id id, COUNT(*) qtd FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id WHERE {$we} GROUP BY m.representante_id",
            $pe
        ) as $row) {
            if (isset($out[(int) $row['id']])) {
                $out[(int) $row['id']]['encaminhamentos'] = (int) $row['qtd'];
            }
        }
        $mesIni = substr($f->de, 0, 7);
        $mesFim = substr($f->ate, 0, 7);
        foreach (Db::all(
            'SELECT representante_id id, SUM(visitas) visitas FROM metas WHERE ano_mes BETWEEN ? AND ? GROUP BY representante_id',
            [$mesIni, $mesFim]
        ) as $row) {
            if (isset($out[(int) $row['id']])) {
                $out[(int) $row['id']]['meta_visitas'] = (int) $row['visitas'];
            }
        }
        foreach ($out as &$r) {
            $r['pontos'] = $r['visitas'] * (int) $cfg['pontos_visita']
                + $r['novos_medicos'] * (int) $cfg['pontos_novo_medico']
                + $r['novos_parceiros'] * (int) $cfg['pontos_parceiro']
                + $r['encaminhamentos'] * (int) $cfg['pontos_encaminhamento'];
            $r['meta_pct'] = $r['meta_visitas'] > 0 ? round($r['visitas'] / $r['meta_visitas'] * 100) : null;
        }
        unset($r);
        $lista = array_values($out);
        // Representantes inativos sem movimento no período não aparecem.
        $lista = array_values(array_filter($lista, static fn($r) => $r['ativo'] === 1 || $r['visitas'] > 0));
        usort($lista, static fn($a, $b) => [$b['pontos'], $b['visitas']] <=> [$a['pontos'], $a['visitas']]);
        foreach ($lista as $i => &$r) {
            $r['posicao'] = $i + 1;
        }
        return $lista;
    }

    /** Série temporal de visitas por representante (dia, semana ou mês conforme o período). */
    public static function serie(Filtro $f): array
    {
        $dias = $f->dias();
        if ($dias <= 45) {
            $gran = 'dia';
            $expr = 'DATE(v.checkin_em)';
        } elseif ($dias <= 200) {
            $gran = 'semana';
            $expr = 'DATE_SUB(DATE(v.checkin_em), INTERVAL WEEKDAY(v.checkin_em) DAY)';
        } else {
            $gran = 'mes';
            $expr = "DATE_FORMAT(v.checkin_em, '%Y-%m-01')";
        }
        [$wv, $pv] = $f->visitas();
        $rows = Db::all(
            "SELECT {$expr} AS p, v.representante_id rep, u.nome, COUNT(*) qtd
               FROM visitas v JOIN medicos m ON m.id = v.medico_id JOIN usuarios u ON u.id = v.representante_id
              WHERE {$wv} GROUP BY {$expr}, v.representante_id, u.nome ORDER BY p",
            $pv
        );
        $labels = [];
        $t = strtotime($f->de);
        if ($gran === 'semana') {
            $t = strtotime('monday this week', $t);
        } elseif ($gran === 'mes') {
            $t = strtotime(date('Y-m-01', $t));
        }
        $fim = strtotime($f->ate);
        while ($t <= $fim) {
            $labels[] = date('Y-m-d', $t);
            $t = strtotime($gran === 'dia' ? '+1 day' : ($gran === 'semana' ? '+1 week' : '+1 month'), $t);
        }
        $idx = array_flip($labels);
        $series = [];
        foreach ($rows as $r) {
            $rep = (int) $r['rep'];
            if (!isset($series[$rep])) {
                $series[$rep] = ['rep_id' => $rep, 'nome' => $r['nome'], 'dados' => array_fill(0, count($labels), 0)];
            }
            if (isset($idx[$r['p']])) {
                $series[$rep]['dados'][$idx[$r['p']]] += (int) $r['qtd'];
            }
        }
        return ['granularidade' => $gran, 'labels' => $labels, 'series' => array_values($series)];
    }

    public static function funil(Filtro $f): array
    {
        [$wm, $pm] = $f->medicos();
        $out = ['prospectado' => 0, 'negociacao' => 0, 'parceiro' => 0];
        foreach (Db::all("SELECT m.status, COUNT(*) qtd FROM medicos m WHERE {$wm} GROUP BY m.status", $pm) as $r) {
            $out[$r['status']] = (int) $r['qtd'];
        }
        return $out;
    }

    public static function cidades(Filtro $f, int $limite = 15): array
    {
        [$wm, $pm] = $f->medicos();
        $rows = Db::all(
            "SELECT COALESCE(NULLIF(m.cidade, ''), '(sem cidade)') cidade, COUNT(*) medicos, SUM(m.status = 'parceiro') parceiros,
                    SUM(EXISTS(SELECT 1 FROM visitas v WHERE v.medico_id = m.id AND v.status <> 'cancelada'
                               AND v.checkin_em BETWEEN ? AND ?)) visitados,
                    (SELECT COUNT(*) FROM encaminhamentos e JOIN medicos m2 ON m2.id = e.medico_id
                      WHERE m2.cidade <=> m.cidade AND e.data BETWEEN ? AND ?) encaminhamentos
               FROM medicos m WHERE {$wm}
              GROUP BY m.cidade ORDER BY medicos DESC LIMIT {$limite}",
            array_merge([$f->inicio(), $f->fim(), $f->de, $f->ate], $pm)
        );
        return Util::numsAll($rows, ['medicos', 'parceiros', 'visitados', 'encaminhamentos']);
    }

    public static function topEncaminhadores(Filtro $f, int $limite = 10): array
    {
        [$we, $pe] = $f->encaminhamentos();
        $rows = Db::all(
            "SELECT m.id, m.nome, m.cidade, m.status, es.nome especialidade, r.nome representante, COUNT(*) qtd
               FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id
               LEFT JOIN especialidades es ON es.id = m.especialidade_id LEFT JOIN usuarios r ON r.id = m.representante_id
              WHERE {$we} GROUP BY m.id, m.nome, m.cidade, m.status, es.nome, r.nome ORDER BY qtd DESC, m.nome LIMIT {$limite}",
            $pe
        );
        return Util::numsAll($rows, ['id', 'qtd']);
    }

    /** Quilometragem e tempos por representante e por dia. */
    public static function quilometragemDiaria(Filtro $f): array
    {
        [$wv, $pv] = $f->visitas();
        $rows = Db::all(
            "SELECT DATE(v.checkin_em) dia, v.representante_id, u.nome representante, COUNT(*) visitas,
                    COALESCE(SUM(v.trecho_km), 0) km, COALESCE(SUM(v.trecho_min), 0) deslocamento_min,
                    COALESCE(SUM(v.duracao_min), 0) visita_min, MIN(v.checkin_em) inicio, MAX(COALESCE(v.checkout_em, v.checkin_em)) fim,
                    SUM(v.trecho_fonte = 'linha') trechos_estimados
               FROM visitas v JOIN medicos m ON m.id = v.medico_id JOIN usuarios u ON u.id = v.representante_id
              WHERE {$wv}
              GROUP BY DATE(v.checkin_em), v.representante_id, u.nome
              ORDER BY dia, representante",
            $pv
        );
        foreach ($rows as &$r) {
            $r['campo_min'] = max(0, (int) round((strtotime($r['fim']) - strtotime($r['inicio'])) / 60));
        }
        unset($r);
        return Util::numsAll($rows, ['representante_id', 'visitas', 'deslocamento_min', 'visita_min', 'trechos_estimados'], ['km']);
    }
}

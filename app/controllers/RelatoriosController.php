<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Filtro;
use App\Http;
use App\HttpError;
use App\Indicadores;
use App\Pdf;
use App\Xlsx;

/**
 * Relatórios em PDF e Excel: visitas, médicos, desempenho, quilometragem e encaminhamentos.
 * GET /api/relatorios/{tipo}?formato=pdf|xlsx&de=&ate=&rep=&cidade=&unidade=
 */
final class RelatoriosController
{
    public const STATUS = ['prospectado' => 'Prospectado', 'negociacao' => 'Em negociação', 'parceiro' => 'Parceiro'];
    public const ALERTAS = [
        'gps_impreciso' => 'GPS impreciso', 'fora_raio' => 'Fora do raio', 'checkout_fora_raio' => 'Check-out fora do raio',
        'deslocamento_impossivel' => 'Deslocamento impossível', 'coord_definida_checkin' => 'Local definido no check-in',
        'coord_ajustada' => 'Local ajustado', 'longe_do_endereco' => 'Longe do endereço', 'horario_ajustado' => 'Horário ajustado',
        'envio_tardio' => 'Enviado offline', 'sobreposicao' => 'Sobreposição', 'duracao_longa' => 'Duração longa',
        'encerrada_pelo_gestor' => 'Encerrada pelo gestor',
    ];

    public function gerar(array $a): void
    {
        $u = Auth::require('admin', 'gestor');
        $f = Filtro::fromRequest($u);
        $tipo = $a['tipo'] ?? '';
        $formato = Http::query('formato', 'pdf') === 'xlsx' ? 'xlsx' : 'pdf';
        switch ($tipo) {
            case 'visitas':         $rel = $this->visitas($f); break;
            case 'medicos':         $rel = $this->medicos($f); break;
            case 'desempenho':      $rel = $this->desempenho($f); break;
            case 'quilometragem':   $rel = $this->quilometragem($f); break;
            case 'encaminhamentos': $rel = $this->encaminhamentos($f); break;
            default: throw new HttpError('Relatório desconhecido.', 404);
        }
        Audit::log('relatorio_gerado', 'relatorio', null, ['tipo' => $tipo, 'formato' => $formato, 'filtro' => $f->toArray()]);
        $arquivo = 'relatorio-' . $tipo . '-' . $f->de . '-a-' . $f->ate;

        if ($formato === 'xlsx' && Xlsx::disponivel()) {
            $abas = [];
            foreach ($rel['secoes'] as $s) {
                $abas[] = [
                    'nome'    => $s['aba'] ?? $s['titulo'],
                    'colunas' => array_map(static fn($c) => [
                        'titulo' => $c['titulo'], 'largura' => $c['xlsx'] ?? 16, 'tipo' => self::tipoXlsx($c['tipo'] ?? 'texto'),
                    ], $s['colunas']),
                    'linhas'  => array_map(static function ($l) use ($s) {
                        $out = [];
                        foreach (array_values($l) as $i => $v) {
                            $t = $s['colunas'][$i]['tipo'] ?? 'texto';
                            $out[] = $t === 'percentual' && $v !== null ? $v / 100 : $v;
                        }
                        return $out;
                    }, $s['linhas']),
                ];
            }
            $bin = Xlsx::gerar($abas, $rel['titulo']);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $arquivo . '.xlsx"');
            header('Content-Length: ' . strlen($bin));
            header('Cache-Control: no-store');
            echo $bin;
            return;
        }
        if ($formato === 'xlsx') {
            $this->csv($rel, $arquivo);
            return;
        }
        $pdf = new Pdf($rel['titulo'], $f->descricao(), 'L');
        if (!empty($rel['indicadores'])) {
            $pdf->indicadores($rel['indicadores']);
        }
        foreach ($rel['secoes'] as $s) {
            $pdf->secao($s['titulo']);
            $cols = array_map(static fn($c) => array_filter([
                'titulo' => $c['titulo'], 'largura' => $c['pdf'] ?? null,
                'alinhar' => in_array($c['tipo'] ?? 'texto', ['numero', 'decimal', 'minutos', 'percentual', 'metros'], true) ? 'R' : 'L',
            ], static fn($v) => $v !== null), $s['colunas']);
            $linhas = array_map(static function ($l) use ($s) {
                $out = [];
                foreach (array_values($l) as $i => $v) {
                    $out[] = self::fmt($v, $s['colunas'][$i]['tipo'] ?? 'texto');
                }
                return $out;
            }, $s['linhas']);
            $pdf->tabela($cols, $linhas);
        }
        $pdf->enviar($arquivo . '.pdf');
    }

    // --- Definições dos relatórios -------------------------------------------------------------

    private function visitas(Filtro $f): array
    {
        [$w, $p] = $f->visitas();
        $rows = Db::all(
            "SELECT v.checkin_em, v.checkout_em, u.nome rep, m.nome medico, e.nome esp, m.cidade, v.duracao_min,
                    v.checkin_distancia, v.trecho_km, v.alertas, v.observacoes, v.status, v.medico_id
               FROM visitas v JOIN medicos m ON m.id = v.medico_id JOIN usuarios u ON u.id = v.representante_id
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE {$w} ORDER BY v.checkin_em",
            $p
        );
        $km = 0.0;
        $dur = [];
        $meds = [];
        $linhas = [];
        foreach ($rows as $r) {
            $km += (float) $r['trecho_km'];
            if ($r['duracao_min'] !== null) {
                $dur[] = (int) $r['duracao_min'];
            }
            $meds[$r['medico_id']] = true;
            $linhas[] = [
                $r['checkin_em'], $r['checkout_em'] ? substr($r['checkout_em'], 11, 5) : ($r['status'] === 'em_andamento' ? 'em andamento' : ''),
                $r['rep'], $r['medico'], $r['esp'], $r['cidade'], $r['duracao_min'], $r['checkin_distancia'],
                $r['trecho_km'] !== null ? (float) $r['trecho_km'] : null, self::alertas($r['alertas']),
                trim(preg_replace('/\s+/', ' ', (string) $r['observacoes']) ?? ''),
            ];
        }
        return [
            'titulo' => 'Relatório de visitas',
            'indicadores' => [
                'Visitas' => count($rows), 'Médicos visitados' => count($meds),
                'Km entre visitas' => self::fmt(round($km, 1), 'decimal'),
                'Tempo médio de visita' => $dur ? self::fmt((int) round(array_sum($dur) / count($dur)), 'minutos') : '—',
            ],
            'secoes' => [[
                'titulo' => 'Visitas no período', 'aba' => 'Visitas',
                'colunas' => [
                    ['titulo' => 'Check-in', 'tipo' => 'datahora', 'pdf' => 25, 'xlsx' => 17],
                    ['titulo' => 'Saída', 'tipo' => 'texto', 'pdf' => 13, 'xlsx' => 10],
                    ['titulo' => 'Representante', 'pdf' => 30, 'xlsx' => 22],
                    ['titulo' => 'Médico', 'pdf' => 40, 'xlsx' => 28],
                    ['titulo' => 'Especialidade', 'pdf' => 26, 'xlsx' => 18],
                    ['titulo' => 'Cidade', 'pdf' => 24, 'xlsx' => 16],
                    ['titulo' => 'Minutos', 'tipo' => 'numero', 'pdf' => 16, 'xlsx' => 12],
                    ['titulo' => 'Dist. (m)', 'tipo' => 'metros', 'pdf' => 14, 'xlsx' => 10],
                    ['titulo' => 'Km', 'tipo' => 'decimal', 'pdf' => 14, 'xlsx' => 10],
                    ['titulo' => 'Alertas', 'pdf' => 34, 'xlsx' => 28],
                    ['titulo' => 'Observações', 'xlsx' => 50],
                ],
                'linhas' => $linhas,
            ]],
        ];
    }

    private function medicos(Filtro $f): array
    {
        [$w, $p] = $f->medicos();
        $rows = Db::all(
            "SELECT m.nome, e.nome esp, m.clinica, m.cidade, m.bairro, m.telefone, m.status, r.nome rep, m.retorno_em,
                    (SELECT COUNT(*) FROM visitas v WHERE v.medico_id = m.id AND v.status <> 'cancelada' AND v.checkin_em BETWEEN ? AND ?) visitas,
                    (SELECT MAX(v.checkin_em) FROM visitas v WHERE v.medico_id = m.id AND v.status <> 'cancelada') ultima,
                    (SELECT COUNT(*) FROM encaminhamentos en WHERE en.medico_id = m.id AND en.data BETWEEN ? AND ?) enc,
                    m.created_at
               FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id LEFT JOIN usuarios r ON r.id = m.representante_id
              WHERE {$w} ORDER BY m.nome",
            array_merge([$f->inicio(), $f->fim(), $f->de, $f->ate], $p)
        );
        $cont = ['prospectado' => 0, 'negociacao' => 0, 'parceiro' => 0];
        $linhas = [];
        foreach ($rows as $r) {
            $cont[$r['status']]++;
            $linhas[] = [$r['nome'], $r['esp'], $r['clinica'], $r['cidade'], $r['bairro'], $r['telefone'],
                self::STATUS[$r['status']] ?? $r['status'], $r['rep'], (int) $r['visitas'], $r['ultima'] ? substr($r['ultima'], 0, 10) : null, $r['retorno_em'],
                (int) $r['enc'], substr((string) $r['created_at'], 0, 10)];
        }
        $total = count($rows);
        return [
            'titulo' => 'Cadastro de médicos',
            'indicadores' => [
                'Médicos cadastrados' => $total, 'Parceiros' => $cont['parceiro'], 'Em negociação' => $cont['negociacao'],
                'Prospectados' => $cont['prospectado'],
                'Conversão' => self::fmt($total ? round($cont['parceiro'] / $total * 100, 1) : 0, 'percentual'),
            ],
            'secoes' => [[
                'titulo' => 'Médicos (visitas e encaminhamentos no período)', 'aba' => 'Médicos',
                'colunas' => [
                    ['titulo' => 'Médico', 'pdf' => 38, 'xlsx' => 30], ['titulo' => 'Especialidade', 'pdf' => 25, 'xlsx' => 20],
                    ['titulo' => 'Clínica', 'pdf' => 28, 'xlsx' => 24], ['titulo' => 'Cidade', 'pdf' => 23, 'xlsx' => 16],
                    ['titulo' => 'Bairro', 'pdf' => 19, 'xlsx' => 16], ['titulo' => 'Telefone', 'pdf' => 22, 'xlsx' => 15],
                    ['titulo' => 'Classificação', 'pdf' => 21, 'xlsx' => 15], ['titulo' => 'Responsável', 'pdf' => 23, 'xlsx' => 20],
                    ['titulo' => 'Visitas', 'tipo' => 'numero', 'pdf' => 12, 'xlsx' => 9],
                    ['titulo' => 'Últ. visita', 'tipo' => 'data', 'pdf' => 17, 'xlsx' => 13],
                    ['titulo' => 'Próx. visita', 'tipo' => 'data', 'pdf' => 17, 'xlsx' => 13],
                    ['titulo' => 'Encam.', 'tipo' => 'numero', 'pdf' => 12, 'xlsx' => 9],
                    ['titulo' => 'Cadastro', 'tipo' => 'data', 'pdf' => 16, 'xlsx' => 12],
                ],
                'linhas' => $linhas,
            ]],
        ];
    }

    private function desempenho(Filtro $f): array
    {
        $k = Indicadores::kpis($f);
        $reps = Indicadores::porRepresentante($f);
        $linhas = array_map(static fn($r) => [
            $r['posicao'], $r['nome'], $r['visitas'], $r['medicos_visitados'], $r['novos_medicos'], $r['novos_parceiros'],
            $r['encaminhamentos'], $r['km'], $r['tempo_medio'], $r['dias_campo'], $r['meta_visitas'] ?: null, $r['meta_pct'], $r['pontos'],
        ], $reps);
        $cidades = array_map(static fn($c) => [
            $c['cidade'], $c['medicos'], $c['visitados'], $c['parceiros'],
            $c['medicos'] ? round($c['parceiros'] / $c['medicos'] * 100, 1) : 0, $c['encaminhamentos'],
        ], Indicadores::cidades($f, 50));
        $top = array_map(static fn($t) => [$t['nome'], $t['especialidade'], $t['cidade'], self::STATUS[$t['status']] ?? '', $t['representante'], $t['qtd']],
            Indicadores::topEncaminhadores($f, 30));
        $cfg = \App\Settings::all();
        return [
            'titulo' => 'Desempenho dos representantes',
            'indicadores' => [
                'Visitas' => $k['visitas']['atual'], 'Médicos cadastrados' => $k['medicos']['total'],
                'Parceiros' => $k['parceiros']['total'], 'Conversão' => self::fmt($k['conversao']['atual'], 'percentual'),
                'Encaminhamentos' => $k['encaminhamentos']['atual'], 'Km' => self::fmt($k['km']['atual'], 'decimal'),
            ],
            'secoes' => [
                [
                    'titulo' => sprintf('Ranking (pontos: visita %d · novo médico %d · novo parceiro %d · encaminhamento %d)',
                        $cfg['pontos_visita'], $cfg['pontos_novo_medico'], $cfg['pontos_parceiro'], $cfg['pontos_encaminhamento']),
                    'aba' => 'Ranking',
                    'colunas' => [
                        ['titulo' => '#', 'tipo' => 'numero', 'pdf' => 8, 'xlsx' => 5], ['titulo' => 'Representante', 'pdf' => 46, 'xlsx' => 26],
                        ['titulo' => 'Visitas', 'tipo' => 'numero', 'xlsx' => 10], ['titulo' => 'Méd. visitados', 'tipo' => 'numero', 'xlsx' => 12],
                        ['titulo' => 'Novos méd.', 'tipo' => 'numero', 'xlsx' => 12], ['titulo' => 'Novos parc.', 'tipo' => 'numero', 'xlsx' => 12],
                        ['titulo' => 'Encaminham.', 'tipo' => 'numero', 'xlsx' => 12], ['titulo' => 'Km', 'tipo' => 'decimal', 'xlsx' => 10],
                        ['titulo' => 'Tempo médio', 'tipo' => 'minutos', 'xlsx' => 12], ['titulo' => 'Dias campo', 'tipo' => 'numero', 'xlsx' => 11],
                        ['titulo' => 'Meta visitas', 'tipo' => 'numero', 'xlsx' => 11], ['titulo' => '% meta', 'tipo' => 'percentual', 'xlsx' => 9],
                        ['titulo' => 'Pontos', 'tipo' => 'numero', 'xlsx' => 9],
                    ],
                    'linhas' => $linhas,
                ],
                [
                    'titulo' => 'Por cidade', 'aba' => 'Cidades',
                    'colunas' => [
                        ['titulo' => 'Cidade', 'pdf' => 60, 'xlsx' => 24], ['titulo' => 'Médicos', 'tipo' => 'numero', 'xlsx' => 10],
                        ['titulo' => 'Visitados no período', 'tipo' => 'numero', 'xlsx' => 14], ['titulo' => 'Parceiros', 'tipo' => 'numero', 'xlsx' => 10],
                        ['titulo' => 'Conversão', 'tipo' => 'percentual', 'xlsx' => 11], ['titulo' => 'Encaminhamentos', 'tipo' => 'numero', 'xlsx' => 14],
                    ],
                    'linhas' => $cidades,
                ],
                [
                    'titulo' => 'Médicos que mais encaminharam', 'aba' => 'Encaminhadores',
                    'colunas' => [
                        ['titulo' => 'Médico', 'pdf' => 60, 'xlsx' => 30], ['titulo' => 'Especialidade', 'xlsx' => 20], ['titulo' => 'Cidade', 'xlsx' => 16],
                        ['titulo' => 'Classificação', 'xlsx' => 15], ['titulo' => 'Responsável', 'xlsx' => 20],
                        ['titulo' => 'Encaminhamentos', 'tipo' => 'numero', 'pdf' => 26, 'xlsx' => 14],
                    ],
                    'linhas' => $top,
                ],
            ],
        ];
    }

    private function quilometragem(Filtro $f): array
    {
        $dias = Indicadores::quilometragemDiaria($f);
        $porRep = [];
        $linhas = [];
        foreach ($dias as $d) {
            $linhas[] = [$d['dia'], $d['representante'], $d['visitas'], $d['km'], $d['deslocamento_min'], $d['visita_min'],
                $d['campo_min'], substr($d['inicio'], 11, 5), substr($d['fim'], 11, 5), $d['trechos_estimados'] ?: null];
            $r = &$porRep[$d['representante_id']];
            $r = $r ?? ['nome' => $d['representante'], 'dias' => 0, 'visitas' => 0, 'km' => 0.0, 'desloc' => 0, 'visita' => 0, 'campo' => 0];
            $r['dias']++;
            $r['visitas'] += $d['visitas'];
            $r['km'] += $d['km'];
            $r['desloc'] += $d['deslocamento_min'];
            $r['visita'] += $d['visita_min'];
            $r['campo'] += $d['campo_min'];
            unset($r);
        }
        $tot = ['km' => 0.0, 'desloc' => 0, 'campo' => 0];
        $resumo = [];
        foreach ($porRep as $r) {
            $tot['km'] += $r['km'];
            $tot['desloc'] += $r['desloc'];
            $tot['campo'] += $r['campo'];
            $resumo[] = [$r['nome'], $r['dias'], $r['visitas'], round($r['km'], 1), $r['dias'] ? round($r['km'] / $r['dias'], 1) : 0,
                $r['desloc'], $r['visita'], $r['campo']];
        }
        return [
            'titulo' => 'Quilometragem e tempo de deslocamento',
            'indicadores' => [
                'Km entre visitas' => self::fmt(round($tot['km'], 1), 'decimal'),
                'Tempo em deslocamento' => self::fmt($tot['desloc'], 'minutos'),
                'Tempo em campo' => self::fmt($tot['campo'], 'minutos'),
                'Dias trabalhados' => count($dias),
            ],
            'secoes' => [
                [
                    'titulo' => 'Resumo por representante', 'aba' => 'Resumo',
                    'colunas' => [
                        ['titulo' => 'Representante', 'pdf' => 60, 'xlsx' => 26], ['titulo' => 'Dias', 'tipo' => 'numero', 'xlsx' => 8],
                        ['titulo' => 'Visitas', 'tipo' => 'numero', 'xlsx' => 9], ['titulo' => 'Km', 'tipo' => 'decimal', 'xlsx' => 10],
                        ['titulo' => 'Km por dia', 'tipo' => 'decimal', 'xlsx' => 10], ['titulo' => 'Deslocamento (min)', 'tipo' => 'minutos', 'xlsx' => 15],
                        ['titulo' => 'Em visitas (min)', 'tipo' => 'minutos', 'xlsx' => 14], ['titulo' => 'Em campo (min)', 'tipo' => 'minutos', 'xlsx' => 14],
                    ],
                    'linhas' => $resumo,
                ],
                [
                    'titulo' => 'Detalhe por dia', 'aba' => 'Por dia',
                    'colunas' => [
                        ['titulo' => 'Data', 'tipo' => 'data', 'pdf' => 22, 'xlsx' => 12], ['titulo' => 'Representante', 'pdf' => 50, 'xlsx' => 26],
                        ['titulo' => 'Visitas', 'tipo' => 'numero', 'xlsx' => 9], ['titulo' => 'Km', 'tipo' => 'decimal', 'xlsx' => 10],
                        ['titulo' => 'Deslocamento (min)', 'tipo' => 'minutos', 'xlsx' => 15], ['titulo' => 'Em visitas (min)', 'tipo' => 'minutos', 'xlsx' => 14],
                        ['titulo' => 'Em campo (min)', 'tipo' => 'minutos', 'xlsx' => 14], ['titulo' => '1º check-in', 'xlsx' => 11],
                        ['titulo' => 'Último check-out', 'xlsx' => 14], ['titulo' => 'Trechos estimados', 'tipo' => 'numero', 'xlsx' => 14],
                    ],
                    'linhas' => $linhas,
                ],
            ],
        ];
    }

    private function encaminhamentos(Filtro $f): array
    {
        [$w, $p] = $f->encaminhamentos();
        $rows = Db::all(
            "SELECT e.data, m.nome medico, es.nome esp, m.cidade, rep.nome rep, un.nome unidade, e.paciente_ref, reg.nome registrado
               FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id
               LEFT JOIN especialidades es ON es.id = m.especialidade_id LEFT JOIN usuarios rep ON rep.id = m.representante_id
               LEFT JOIN unidades un ON un.id = e.unidade_id LEFT JOIN usuarios reg ON reg.id = e.registrado_por
              WHERE {$w} ORDER BY e.data, m.nome",
            $p
        );
        $top = array_map(static fn($t) => [$t['nome'], $t['especialidade'], $t['cidade'], $t['representante'], $t['qtd']],
            Indicadores::topEncaminhadores($f, 100));
        return [
            'titulo' => 'Encaminhamentos de pacientes',
            'indicadores' => ['Encaminhamentos' => count($rows), 'Médicos que encaminharam' => count($top)],
            'secoes' => [
                [
                    'titulo' => 'Por médico', 'aba' => 'Por médico',
                    'colunas' => [
                        ['titulo' => 'Médico', 'pdf' => 70, 'xlsx' => 30], ['titulo' => 'Especialidade', 'xlsx' => 20],
                        ['titulo' => 'Cidade', 'xlsx' => 16], ['titulo' => 'Representante', 'xlsx' => 22],
                        ['titulo' => 'Encaminhamentos', 'tipo' => 'numero', 'pdf' => 28, 'xlsx' => 14],
                    ],
                    'linhas' => $top,
                ],
                [
                    'titulo' => 'Lançamentos', 'aba' => 'Lançamentos',
                    'colunas' => [
                        ['titulo' => 'Data', 'tipo' => 'data', 'pdf' => 22, 'xlsx' => 12], ['titulo' => 'Médico', 'pdf' => 55, 'xlsx' => 30],
                        ['titulo' => 'Especialidade', 'xlsx' => 20], ['titulo' => 'Cidade', 'xlsx' => 16], ['titulo' => 'Representante', 'xlsx' => 22],
                        ['titulo' => 'Unidade', 'xlsx' => 18], ['titulo' => 'Código', 'xlsx' => 12], ['titulo' => 'Registrado por', 'xlsx' => 20],
                    ],
                    'linhas' => array_map('array_values', $rows),
                ],
            ],
        ];
    }

    // --- Formatação ----------------------------------------------------------------------------

    private static function tipoXlsx(string $t): string
    {
        return ['minutos' => 'numero', 'metros' => 'numero'][$t] ?? $t;
    }

    public static function fmt($v, string $tipo): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        switch ($tipo) {
            case 'datahora':   return date('d/m/Y H:i', strtotime((string) $v));
            case 'data':       return date('d/m/Y', strtotime((string) $v));
            case 'numero':
            case 'metros':     return number_format((float) $v, 0, ',', '.');
            case 'decimal':    return number_format((float) $v, 1, ',', '.');
            case 'percentual': return number_format((float) $v, 1, ',', '.') . '%';
            case 'minutos':
                $m = (int) $v;
                return $m >= 60 ? intdiv($m, 60) . 'h' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT) : $m . ' min';
            default:           return (string) $v;
        }
    }

    private static function alertas(?string $s): string
    {
        if (!$s) {
            return '';
        }
        return implode(', ', array_map(static fn($a) => self::ALERTAS[$a] ?? $a, explode(',', $s)));
    }

    private function csv(array $rel, string $arquivo): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $arquivo . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rel['secoes'] as $s) {
            fputcsv($out, [$s['titulo']], ';');
            fputcsv($out, array_column($s['colunas'], 'titulo'), ';');
            foreach ($s['linhas'] as $l) {
                fputcsv($out, array_values($l), ';');
            }
            fputcsv($out, [], ';');
        }
        fclose($out);
    }
}

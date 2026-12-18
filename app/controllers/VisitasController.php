<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Filtro;
use App\Geo;
use App\Http;
use App\HttpError;
use App\Medicos;
use App\Settings;
use App\Trechos;
use App\Util;
use DateTimeImmutable;

/**
 * Check-in / check-out com validação por GPS.
 *
 * Regras (parâmetros editáveis em Administração > Configurações):
 *  - precisão do GPS pior que "precisao_max_m" → recusado;
 *  - distância até o consultório maior que "raio_checkin_m" → recusado (ou só sinalizado);
 *  - se a posição do consultório veio apenas do endereço (aproximada), aceita até "raio_endereco_m"
 *    e passa a usar a posição confirmada em campo;
 *  - deslocamento acima de "velocidade_max_kmh" desde a visita anterior → sinalizado ao gestor;
 *  - visitas feitas sem internet chegam depois com "offline": em vez de recusar, sinaliza.
 */
final class VisitasController
{
    private const INTS = ['id', 'representante_id', 'medico_id', 'unidade_id', 'checkin_precisao', 'checkin_distancia',
        'checkout_precisao', 'checkout_distancia', 'duracao_min', 'trecho_min', 'especialidade_id', 'alerta_revisado_por'];
    private const FLOATS = ['checkin_lat', 'checkin_lng', 'checkout_lat', 'checkout_lng', 'trecho_km', 'medico_lat', 'medico_lng',
        'trecho_origem_lat', 'trecho_origem_lng'];

    public function checkin(): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $in = Http::body();
        $uuid = Util::uuid($in['uuid'] ?? null);

        $existente = Db::one('SELECT id, representante_id FROM visitas WHERE uuid = ?', [$uuid]);
        if ($existente) {
            if ((int) $existente['representante_id'] !== $u['id']) {
                throw new HttpError('Identificador de visita já utilizado.', 409);
            }
            return ['visita' => $this->resumo((int) $existente['id']), 'duplicada' => true];
        }

        $offline = !empty($in['offline']);
        [$lat, $lng, $prec] = $this->posicao($in);
        $cfg = Settings::all();
        $agora = new DateTimeImmutable();
        $em = Util::dataHora($in['em'] ?? null) ?? $agora;
        $alertas = [];
        if ($em > $agora->modify('+5 minutes')) {
            $em = $agora;
            $alertas[] = 'horario_ajustado';
        }
        if ($em < $agora->modify('-15 days')) {
            throw new HttpError('Registro com data muito antiga. Fale com o gestor.', 422);
        }
        if ($em < $agora->modify('-30 minutes')) {
            $alertas[] = 'envio_tardio';
        }

        $gpsRuim = $prec > (int) $cfg['precisao_max_m'];
        if ($gpsRuim) {
            if (!$offline) {
                throw new HttpError(
                    "Sinal de GPS impreciso (±{$prec} m). Aguarde alguns segundos, de preferência perto de uma janela ou ao ar livre, e tente de novo.",
                    422,
                    ['codigo' => 'gps_impreciso', 'precisao' => $prec, 'limite' => (int) $cfg['precisao_max_m']]
                );
            }
            $alertas[] = 'gps_impreciso';
        }

        $ativa = Db::one(
            "SELECT v.uuid, m.nome AS medico FROM visitas v JOIN medicos m ON m.id = v.medico_id
              WHERE v.representante_id = ? AND v.status = 'em_andamento' ORDER BY v.checkin_em DESC LIMIT 1",
            [$u['id']]
        );
        if ($ativa) {
            if (!$offline) {
                throw new HttpError(
                    'Você ainda tem uma visita em andamento com ' . $ativa['medico'] . '. Faça o check-out dela antes.',
                    409,
                    ['codigo' => 'visita_ativa', 'visita' => $ativa]
                );
            }
            $alertas[] = 'sobreposicao';
        }

        $id = Db::tx(function () use ($u, $in, $uuid, $lat, $lng, $prec, $em, $offline, $gpsRuim, &$alertas) {
            $medicoNovo = false;
            if (!empty($in['medico_id'])) {
                $med = Db::one('SELECT * FROM medicos WHERE id = ? AND ativo = 1', [(int) $in['medico_id']]);
                if (!$med) {
                    throw new HttpError('Médico não encontrado.', 404);
                }
            } elseif (!empty($in['novo_medico']) && is_array($in['novo_medico'])) {
                $nm = $in['novo_medico'];
                $nome = Util::obrigatorio($nm['nome'] ?? null, 'nome do médico', 150);
                $dup = Medicos::duplicado($nome, Util::str($nm['cidade'] ?? null, 120));
                if ($dup) {
                    $medId = (int) $dup['id'];
                } else {
                    $medId = Medicos::criar($nm, $u);
                    $medicoNovo = true;
                }
                $med = Db::one('SELECT * FROM medicos WHERE id = ?', [$medId]);
            } else {
                throw new HttpError('Selecione o médico ou preencha os dados de um novo médico.', 422);
            }

            [$dist, $alertasGeo, $fixarPosicao] = $this->validarLocal($med, $lat, $lng, $offline, $medicoNovo);
            $alertas = array_merge($alertas, $alertasGeo);
            $alertas = array_merge($alertas, $this->deslocamento((int) $u['id'], $em, $lat, $lng));

            $id = Db::insert('visitas', [
                'uuid'              => $uuid,
                'representante_id'  => $u['id'],
                'medico_id'         => (int) $med['id'],
                'unidade_id'        => $med['unidade_id'] ?? $u['unidade_id'],
                'status'            => 'em_andamento',
                'checkin_em'        => $em->format('Y-m-d H:i:s'),
                'checkin_lat'       => $lat,
                'checkin_lng'       => $lng,
                'checkin_precisao'  => min($prec, 65535),
                'checkin_distancia' => $dist,
                'observacoes'       => Util::texto($in['observacoes'] ?? null, 4000),
                'alertas'           => $this->juntarAlertas(null, $alertas),
            ]);
            if ($fixarPosicao && !$gpsRuim) {
                Db::update('medicos', ['lat' => $lat, 'lng' => $lng, 'geo_fonte' => 'checkin'], 'id = ?', [(int) $med['id']]);
            }
            if (!$med['representante_id'] && $u['papel'] === 'representante') {
                Db::exec('UPDATE medicos SET representante_id = ? WHERE id = ? AND representante_id IS NULL', [$u['id'], $med['id']]);
            }
            return $id;
        });

        $this->recalcular((int) $u['id'], $em->format('Y-m-d'));
        $visita = $this->resumo($id);
        return [
            'visita'   => $visita,
            'mensagem' => $visita['checkin_distancia'] !== null
                ? 'Check-in registrado a ' . $this->fmtDist((int) $visita['checkin_distancia']) . ' do consultório.'
                : 'Check-in registrado. A localização do consultório foi definida por esta visita.',
        ];
    }

    public function checkout(array $a): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $uuid = Util::uuid($a['uuid'] ?? null);
        $in = Http::body();
        $v = Db::one(
            'SELECT v.*, m.lat AS mlat, m.lng AS mlng FROM visitas v JOIN medicos m ON m.id = v.medico_id WHERE v.uuid = ?',
            [$uuid]
        );
        if (!$v || (int) $v['representante_id'] !== $u['id']) {
            throw new HttpError('Visita não encontrada.', 404);
        }
        if ($v['status'] === 'concluida') {
            return ['visita' => $this->resumo((int) $v['id']), 'duplicada' => true];
        }
        if ($v['status'] === 'cancelada') {
            throw new HttpError('Esta visita foi cancelada.', 409);
        }
        $offline = !empty($in['offline']);
        $forcar = !empty($in['forcar']);
        [$lat, $lng, $prec] = $this->posicao($in);
        $cfg = Settings::all();
        $alertas = [];
        $agora = new DateTimeImmutable();
        $checkin = new DateTimeImmutable((string) $v['checkin_em']);
        $em = Util::dataHora($in['em'] ?? null) ?? $agora;
        if ($em > $agora->modify('+5 minutes')) {
            $em = $agora;
            $alertas[] = 'horario_ajustado';
        }
        if ($em < $checkin) {
            $em = $checkin;
            $alertas[] = 'horario_ajustado';
        }

        if ($prec > (int) $cfg['precisao_max_m']) {
            if (!$offline && !$forcar) {
                throw new HttpError(
                    "Sinal de GPS impreciso (±{$prec} m). Aguarde alguns segundos e tente de novo.",
                    422,
                    ['codigo' => 'gps_impreciso', 'precisao' => $prec, 'pode_forcar' => true]
                );
            }
            $alertas[] = 'gps_impreciso';
        }
        $refLat = $v['mlat'] !== null ? (float) $v['mlat'] : (float) $v['checkin_lat'];
        $refLng = $v['mlng'] !== null ? (float) $v['mlng'] : (float) $v['checkin_lng'];
        $dist = (int) round(Geo::distancia($refLat, $refLng, $lat, $lng));
        $raio = (int) $cfg['raio_checkin_m'];
        if ($dist > $raio) {
            if (!$offline && !$forcar) {
                throw new HttpError(
                    'Você está a ' . $this->fmtDist($dist) . " do consultório (máximo {$raio} m). Faça o check-out ainda no local da visita.",
                    422,
                    ['codigo' => 'fora_raio', 'distancia' => $dist, 'raio' => $raio, 'pode_forcar' => true]
                );
            }
            $alertas[] = 'checkout_fora_raio';
        }
        $dur = (int) round(($em->getTimestamp() - $checkin->getTimestamp()) / 60);
        if ($dur > 240) {
            $alertas[] = 'duracao_longa';
        }
        $obs = Util::texto($in['observacoes'] ?? null, 4000);
        Db::update('visitas', [
            'status'             => 'concluida',
            'checkout_em'        => $em->format('Y-m-d H:i:s'),
            'checkout_lat'       => $lat,
            'checkout_lng'       => $lng,
            'checkout_precisao'  => min($prec, 65535),
            'checkout_distancia' => $dist,
            'duracao_min'        => min(max(0, $dur), 65535),
            'observacoes'        => $obs ?? $v['observacoes'],
            'alertas'            => $this->juntarAlertas($v['alertas'], $alertas),
        ], 'id = ?', [$v['id']]);
        if ($status = Util::enum($in['status_medico'] ?? null, Medicos::STATUS)) {
            Medicos::mudarStatus((int) $v['medico_id'], $status, $u['id']);
        }
        Medicos::baixarRetorno((int) $v['medico_id'], $em->format('Y-m-d'));
        if (array_key_exists('retorno', $in)) { // o representante informou se o médico precisa de nova visita
            Db::update('medicos', Medicos::retorno((array) $in['retorno']), 'id = ?', [(int) $v['medico_id']]);
        }
        $this->recalcular((int) $u['id'], substr((string) $v['checkin_em'], 0, 10));
        return ['visita' => $this->resumo((int) $v['id']), 'mensagem' => "Visita encerrada ({$dur} min)."];
    }

    public function cancelar(array $a): array
    {
        $u = Auth::require('representante', 'admin', 'gestor');
        $uuid = Util::uuid($a['uuid'] ?? null);
        $v = Db::one('SELECT id, representante_id, status, checkin_em FROM visitas WHERE uuid = ?', [$uuid]);
        if (!$v) {
            throw new HttpError('Visita não encontrada.', 404);
        }
        $dono = (int) $v['representante_id'] === $u['id'];
        if ($u['papel'] === 'representante') {
            if (!$dono) {
                throw new HttpError('Visita não encontrada.', 404);
            }
            if ($v['status'] === 'concluida' && strtotime((string) $v['checkin_em']) < time() - 86400) {
                throw new HttpError('Visitas concluídas há mais de 24 horas só podem ser canceladas pelo gestor.', 403);
            }
        }
        $motivo = Util::str(Http::input('motivo'), 200);
        Db::exec("UPDATE visitas SET status = 'cancelada', observacoes = CONCAT(COALESCE(observacoes, ''), ?) WHERE id = ?", [
            $motivo ? "\n[Cancelada: {$motivo}]" : "\n[Cancelada]", $v['id'],
        ]);
        Audit::log('visita_cancelada', 'visita', (int) $v['id'], $motivo);
        $this->recalcular((int) $v['representante_id'], substr((string) $v['checkin_em'], 0, 10));
        return ['ok' => true];
    }

    public function listar(): array
    {
        $u = Auth::require('admin', 'gestor', 'representante');
        $f = Filtro::fromRequest($u);
        [$w, $p] = $f->visitas('v', 'm');
        if (Http::query('alertas')) {
            $w .= " AND v.alertas IS NOT NULL AND v.alertas <> '' AND v.alerta_revisado_em IS NULL";
        }
        if ($med = Http::queryInt('medico')) {
            $w .= ' AND v.medico_id = ?';
            $p[] = $med;
        }
        if ($st = Util::enum(Http::query('status'), ['em_andamento', 'concluida'])) {
            $w .= ' AND v.status = ?';
            $p[] = $st;
        }
        [$lim, $off] = Util::paginacao(100, 2000);
        $total = (int) Db::value("SELECT COUNT(*) FROM visitas v JOIN medicos m ON m.id = v.medico_id WHERE {$w}", $p);
        $itens = Db::all(
            "SELECT v.id, v.uuid, v.status, v.representante_id, u.nome AS representante, v.medico_id, m.nome AS medico,
                    e.nome AS especialidade, m.cidade, m.bairro, m.status AS medico_status, v.checkin_em, v.checkout_em,
                    v.duracao_min, v.checkin_distancia, v.checkout_distancia, v.checkin_precisao, v.trecho_km, v.trecho_min,
                    v.alertas, v.alerta_revisado_em, v.observacoes
               FROM visitas v
               JOIN medicos m ON m.id = v.medico_id
               JOIN usuarios u ON u.id = v.representante_id
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE {$w}
              ORDER BY v.checkin_em DESC
              LIMIT {$lim} OFFSET {$off}",
            $p
        );
        return ['itens' => Util::numsAll($itens, self::INTS, self::FLOATS), 'total' => $total];
    }

    public function detalhe(array $a): array
    {
        $u = Auth::require('admin', 'gestor', 'representante');
        $v = $this->carregar($a['id']);
        if ($u['papel'] === 'representante' && $v['representante_id'] !== $u['id']) {
            throw new HttpError('Visita não encontrada.', 404);
        }
        if ($u['papel'] === 'gestor' && $u['unidade_id'] && $v['unidade_id'] !== $u['unidade_id']) {
            throw new HttpError('Visita não encontrada.', 404);
        }
        return ['visita' => $v];
    }

    public function revisar(array $a): array
    {
        $u = Auth::require('admin', 'gestor');
        $this->detalhe($a);
        Db::exec('UPDATE visitas SET alerta_revisado_por = ?, alerta_revisado_em = NOW() WHERE id = ?', [$u['id'], $a['id']]);
        Audit::log('alerta_revisado', 'visita', $a['id'], Util::str(Http::input('comentario'), 255));
        return ['visita' => $this->carregar($a['id'])];
    }

    /** Gestor encerra uma visita que ficou aberta (representante esqueceu o check-out). */
    public function encerrar(array $a): array
    {
        Auth::require('admin', 'gestor');
        $v = $this->detalhe($a)['visita'];
        if ($v['status'] !== 'em_andamento') {
            throw new HttpError('A visita não está em andamento.', 409);
        }
        $fim = Util::dataHora(Http::input('checkout_em')) ?? new DateTimeImmutable($v['checkin_em'] . ' +30 minutes');
        $ini = new DateTimeImmutable($v['checkin_em']);
        if ($fim < $ini) {
            throw new HttpError('O horário de saída precisa ser depois do check-in.', 422);
        }
        $dur = (int) round(($fim->getTimestamp() - $ini->getTimestamp()) / 60);
        Db::update('visitas', [
            'status' => 'concluida', 'checkout_em' => $fim->format('Y-m-d H:i:s'), 'duracao_min' => min($dur, 65535),
            'alertas' => $this->juntarAlertas($v['alertas'], ['encerrada_pelo_gestor']),
        ], 'id = ?', [$a['id']]);
        Medicos::baixarRetorno($v['medico_id'], substr($v['checkin_em'], 0, 10));
        Audit::log('visita_encerrada_gestor', 'visita', $a['id']);
        $this->recalcular($v['representante_id'], substr($v['checkin_em'], 0, 10));
        return ['visita' => $this->carregar($a['id'])];
    }

    // ------------------------------------------------------------------------------------------

    private function posicao(array $in): array
    {
        if (!Geo::coordValida($in['lat'] ?? null, $in['lng'] ?? null)) {
            throw new HttpError('Localização não recebida. Ative o GPS e permita o acesso à localização.', 422, ['codigo' => 'sem_gps']);
        }
        $prec = is_numeric($in['precisao'] ?? null) ? (int) round((float) $in['precisao']) : 9999;
        return [round((float) $in['lat'], 7), round((float) $in['lng'], 7), max(0, $prec)];
    }

    /** @return array{0: ?int, 1: string[], 2: bool} [distância, alertas, fixar posição do consultório] */
    private function validarLocal(array $med, float $lat, float $lng, bool $offline, bool $medicoNovo): array
    {
        $cfg = Settings::all();
        if ($med['lat'] === null || $med['lng'] === null) {
            return [null, ['coord_definida_checkin'], true];
        }
        $d = (int) round(Geo::distancia((float) $med['lat'], (float) $med['lng'], $lat, $lng));
        $raio = (int) $cfg['raio_checkin_m'];
        if ($d <= $raio) {
            return [$d, [], false];
        }
        if ($med['geo_fonte'] === 'endereco' || $med['geo_fonte'] === null) {
            if ($d <= (int) $cfg['raio_endereco_m']) {
                return [$d, ['coord_ajustada'], true];
            }
            if ($medicoNovo) {
                return [$d, ['longe_do_endereco'], true];
            }
        }
        if ($cfg['politica_fora_raio'] === 'bloquear' && !$offline) {
            throw new HttpError(
                'Você está a ' . $this->fmtDist($d) . " do consultório cadastrado (máximo {$raio} m). "
                . 'Faça o check-in no local da visita. Se o endereço do médico estiver errado, peça a correção ao gestor.',
                422,
                ['codigo' => 'fora_raio', 'distancia' => $d, 'raio' => $raio]
            );
        }
        return [$d, ['fora_raio'], false];
    }

    /** Sinaliza deslocamentos impossíveis e visitas sobrepostas no mesmo dia. */
    private function deslocamento(int $repId, DateTimeImmutable $em, float $lat, float $lng): array
    {
        $ant = Db::one(
            "SELECT checkin_em, checkin_lat, checkin_lng, checkout_em, checkout_lat, checkout_lng FROM visitas
              WHERE representante_id = ? AND status <> 'cancelada' AND checkin_em < ? AND checkin_em >= ?
              ORDER BY checkin_em DESC LIMIT 1",
            [$repId, $em->format('Y-m-d H:i:s'), $em->format('Y-m-d 00:00:00')]
        );
        if (!$ant) {
            return [];
        }
        $oLat = (float) ($ant['checkout_lat'] ?? $ant['checkin_lat']);
        $oLng = (float) ($ant['checkout_lng'] ?? $ant['checkin_lng']);
        $oT = strtotime((string) ($ant['checkout_em'] ?? $ant['checkin_em']));
        $m = Geo::distancia($oLat, $oLng, $lat, $lng);
        $h = ($em->getTimestamp() - $oT) / 3600;
        $out = [];
        if ($ant['checkout_em'] !== null && $em->getTimestamp() < strtotime((string) $ant['checkout_em'])) {
            $out[] = 'sobreposicao';
        }
        if ($m > 2000 && ($h <= 0 || ($m / 1000) / $h > (float) Settings::get('velocidade_max_kmh'))) {
            $out[] = 'deslocamento_impossivel';
        }
        return $out;
    }

    private function recalcular(int $repId, string $data): void
    {
        try {
            Trechos::recalcularDia($repId, $data);
        } catch (\Throwable $e) {
            error_log('Falha ao calcular trechos: ' . $e->getMessage());
        }
    }

    private function juntarAlertas(?string $atuais, array $novos): ?string
    {
        $lista = array_filter(array_map('trim', explode(',', (string) $atuais)));
        $lista = array_values(array_unique(array_merge($lista, $novos)));
        return $lista ? substr(implode(',', $lista), 0, 255) : null;
    }

    private function fmtDist(int $m): string
    {
        return $m >= 1000 ? number_format($m / 1000, 1, ',', '.') . ' km' : $m . ' m';
    }

    private function resumo(int $id): array
    {
        return $this->carregar($id);
    }

    private function carregar(int $id): array
    {
        $v = Db::one(
            'SELECT v.*, m.nome AS medico, m.clinica, m.cidade, m.bairro, m.endereco, m.status AS medico_status,
                    m.lat AS medico_lat, m.lng AS medico_lng, m.geo_fonte, m.especialidade_id, e.nome AS especialidade,
                    m.retorno_em, m.retorno_motivo, u.nome AS representante, r.nome AS revisado_por
               FROM visitas v
               JOIN medicos m ON m.id = v.medico_id
               JOIN usuarios u ON u.id = v.representante_id
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
               LEFT JOIN usuarios r ON r.id = v.alerta_revisado_por
              WHERE v.id = ?',
            [$id]
        );
        if (!$v) {
            throw new HttpError('Visita não encontrada.', 404);
        }
        return Util::nums($v, self::INTS, self::FLOATS);
    }
}

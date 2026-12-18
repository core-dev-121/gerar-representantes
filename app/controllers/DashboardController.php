<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Db;
use App\Filtro;
use App\Indicadores;
use App\Manutencao;
use App\Util;

/** Painel do gestor e mapa interativo. */
final class DashboardController
{
    public function dashboard(): array
    {
        $u = Auth::require('admin', 'gestor');
        Manutencao::talvezExecutar();
        $f = Filtro::fromRequest($u);
        [$wv, $pv] = $f->visitas();
        $alertas = Db::all(
            "SELECT v.id, v.checkin_em, v.alertas, v.status, u.nome representante, m.nome medico, m.cidade
               FROM visitas v JOIN medicos m ON m.id = v.medico_id JOIN usuarios u ON u.id = v.representante_id
              WHERE {$wv} AND v.alertas IS NOT NULL AND v.alertas <> '' AND v.alerta_revisado_em IS NULL
              ORDER BY v.checkin_em DESC LIMIT 8",
            $pv
        );
        return [
            'filtro'             => $f->toArray(),
            'anterior'           => $f->anterior()->toArray(),
            'kpis'               => Indicadores::kpis($f),
            'representantes'     => Indicadores::porRepresentante($f),
            'serie'              => Indicadores::serie($f),
            'funil'              => Indicadores::funil($f),
            'cidades'            => Indicadores::cidades($f),
            'top_encaminhadores' => Indicadores::topEncaminhadores($f),
            'alertas'            => Util::numsAll($alertas, ['id']),
        ];
    }

    /** Visitas com coordenadas e trajetos para o mapa (limite de 3.000 pontos). */
    public function mapa(): array
    {
        $u = Auth::require('admin', 'gestor');
        $f = Filtro::fromRequest($u);
        [$wv, $pv] = $f->visitas();
        $visitas = Db::all(
            "SELECT v.id, v.representante_id, u.nome representante, v.medico_id, m.nome medico, m.status medico_status,
                    m.cidade, m.bairro, e.nome especialidade, v.status, v.checkin_em, v.checkout_em, v.duracao_min,
                    v.checkin_lat, v.checkin_lng, v.trecho_km, v.trecho_geometria, v.alertas
               FROM visitas v JOIN medicos m ON m.id = v.medico_id JOIN usuarios u ON u.id = v.representante_id
               LEFT JOIN especialidades e ON e.id = m.especialidade_id
              WHERE {$wv} ORDER BY v.checkin_em LIMIT 3000",
            $pv
        );
        $medicos = [];
        if (!empty($_GET['medicos'])) {
            [$wm, $pm] = $f->medicos();
            $medicos = Util::numsAll(Db::all(
                "SELECT m.id, m.nome, m.status, m.cidade, m.lat, m.lng, e.nome especialidade
                   FROM medicos m LEFT JOIN especialidades e ON e.id = m.especialidade_id
                  WHERE {$wm} AND m.lat IS NOT NULL LIMIT 5000",
                $pm
            ), ['id'], ['lat', 'lng']);
        }
        return [
            'visitas' => Util::numsAll($visitas, ['id', 'representante_id', 'medico_id', 'duracao_min'], ['checkin_lat', 'checkin_lng', 'trecho_km']),
            'medicos' => $medicos,
            'limite'  => count($visitas) >= 3000,
        ];
    }
}

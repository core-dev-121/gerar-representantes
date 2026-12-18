<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Audit;
use App\Auth;
use App\Db;
use App\Filtro;
use App\Http;
use App\HttpError;
use App\Util;

/**
 * Encaminhamentos de pacientes por médico, registrados pela recepção.
 * LGPD: não guardamos nome do paciente nem dado de saúde — só um código interno opcional
 * (ex.: número do prontuário), para evitar lançamentos em duplicidade.
 */
final class EncaminhamentosController
{
    public function listar(): array
    {
        $u = Auth::require('admin', 'gestor', 'recepcao');
        $f = Filtro::fromRequest($u);
        if ($u['papel'] === 'recepcao' && $u['unidade_id']) {
            $f->unidade = $u['unidade_id'];
        }
        [$w, $p] = $f->encaminhamentos();
        if ($m = Http::queryInt('medico')) {
            $w .= ' AND e.medico_id = ?';
            $p[] = $m;
        }
        [$lim, $off] = Util::paginacao(100, 2000);
        $total = (int) Db::value("SELECT COUNT(*) FROM encaminhamentos e JOIN medicos m ON m.id = e.medico_id WHERE {$w}", $p);
        $itens = Db::all(
            "SELECT e.id, e.data, e.paciente_ref, e.observacao, e.medico_id, m.nome medico, m.cidade, m.status medico_status,
                    es.nome especialidade, un.nome unidade, e.unidade_id, r.nome registrado_por, e.registrado_por registrado_por_id,
                    e.created_at, rep.nome representante
               FROM encaminhamentos e
               JOIN medicos m ON m.id = e.medico_id
               LEFT JOIN especialidades es ON es.id = m.especialidade_id
               LEFT JOIN unidades un ON un.id = e.unidade_id
               LEFT JOIN usuarios r ON r.id = e.registrado_por
               LEFT JOIN usuarios rep ON rep.id = m.representante_id
              WHERE {$w} ORDER BY e.data DESC, e.id DESC LIMIT {$lim} OFFSET {$off}",
            $p
        );
        return ['itens' => Util::numsAll($itens, ['id', 'medico_id', 'unidade_id', 'registrado_por_id']), 'total' => $total];
    }

    public function criar(): array
    {
        $u = Auth::require('admin', 'gestor', 'recepcao');
        $medico = Util::intOuNull(Http::input('medico_id'));
        if (!$medico || !Db::value('SELECT 1 FROM medicos WHERE id = ?', [$medico])) {
            throw new HttpError('Selecione o médico que indicou o paciente.', 422, ['campo' => 'medico_id']);
        }
        $data = Util::data(Http::input('data')) ?? date('Y-m-d');
        if ($data > date('Y-m-d')) {
            throw new HttpError('A data não pode ser no futuro.', 422, ['campo' => 'data']);
        }
        $ref = Util::str(Http::input('paciente_ref'), 40);
        if ($ref !== null && Db::value('SELECT 1 FROM encaminhamentos WHERE medico_id = ? AND paciente_ref = ?', [$medico, $ref])) {
            throw new HttpError('Este código de paciente já foi registrado para este médico.', 409, ['campo' => 'paciente_ref']);
        }
        $unidade = Util::intOuNull(Http::input('unidade_id')) ?? $u['unidade_id'];
        $qtd = max(1, min(50, (int) (Http::input('quantidade', 1))));
        $ids = [];
        for ($i = 0; $i < $qtd; $i++) {
            $ids[] = Db::insert('encaminhamentos', [
                'medico_id'      => $medico,
                'unidade_id'     => $unidade,
                'data'           => $data,
                'paciente_ref'   => $i === 0 ? $ref : null,
                'observacao'     => Util::str(Http::input('observacao'), 255),
                'registrado_por' => $u['id'],
            ]);
        }
        Audit::log('encaminhamento_registrado', 'encaminhamento', $ids[0], ['medico_id' => $medico, 'quantidade' => $qtd]);
        return ['ok' => true, 'ids' => $ids];
    }

    public function excluir(array $a): array
    {
        $u = Auth::require('admin', 'gestor', 'recepcao');
        $e = Db::one('SELECT id, registrado_por, created_at FROM encaminhamentos WHERE id = ?', [$a['id']]);
        if (!$e) {
            throw new HttpError('Registro não encontrado.', 404);
        }
        if ($u['papel'] === 'recepcao'
            && ((int) $e['registrado_por'] !== $u['id'] || strtotime((string) $e['created_at']) < time() - 86400)) {
            throw new HttpError('A recepção só pode excluir os próprios lançamentos feitos nas últimas 24 horas.', 403);
        }
        Db::exec('DELETE FROM encaminhamentos WHERE id = ?', [$a['id']]);
        Audit::log('encaminhamento_excluido', 'encaminhamento', $a['id']);
        return ['ok' => true];
    }
}

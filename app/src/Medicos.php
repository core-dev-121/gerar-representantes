<?php
declare(strict_types=1);

namespace App;

/** Regras de cadastro de médicos (usadas no cadastro direto e na Nova Visita). */
final class Medicos
{
    public const STATUS = ['prospectado', 'negociacao', 'parceiro'];

    /** Valida e normaliza os campos recebidos. */
    public static function dados(array $in, array $user, bool $novo): array
    {
        $d = [];
        $campos = [
            'nome' => 150, 'crm' => 30, 'clinica' => 150, 'telefone' => 30, 'endereco' => 255,
            'bairro' => 120, 'cidade' => 120, 'cep' => 10,
        ];
        foreach ($campos as $c => $max) {
            if ($novo || array_key_exists($c, $in)) {
                $d[$c] = Util::str($in[$c] ?? null, $max);
            }
        }
        if ($novo || array_key_exists('nome', $in)) {
            $d['nome'] = Util::obrigatorio($in['nome'] ?? null, 'nome', 150);
        }
        if ($novo || array_key_exists('uf', $in)) {
            $uf = strtoupper((string) Util::str($in['uf'] ?? null, 2));
            $d['uf'] = preg_match('/^[A-Z]{2}$/', $uf) ? $uf : null;
        }
        if ($novo || array_key_exists('email', $in)) {
            $d['email'] = Util::email($in['email'] ?? null);
        }
        if ($novo || array_key_exists('whatsapp', $in)) {
            $d['whatsapp'] = !empty($in['whatsapp']) ? 1 : 0;
        }
        if ($novo || array_key_exists('observacoes', $in)) {
            $d['observacoes'] = Util::texto($in['observacoes'] ?? null, 2000);
        }
        if ($novo || array_key_exists('especialidade_id', $in)) {
            $esp = Util::intOuNull($in['especialidade_id'] ?? null);
            if ($esp !== null && !Db::value('SELECT 1 FROM especialidades WHERE id = ?', [$esp])) {
                $esp = null;
            }
            $d['especialidade_id'] = $esp;
        }
        if ($novo || array_key_exists('retorno_em', $in)) {
            $d += self::retorno($in);
        }
        if (array_key_exists('status', $in) || $novo) {
            $d['status'] = Util::enum($in['status'] ?? null, self::STATUS, 'prospectado');
        }
        // O representante também escolhe a unidade: uma pessoa pode atender médicos de várias unidades.
        if (array_key_exists('unidade_id', $in)) {
            $un = Util::intOuNull($in['unidade_id']);
            $d['unidade_id'] = ($un && Db::value('SELECT 1 FROM unidades WHERE id = ?', [$un])) ? $un : null;
        }
        $gestao = in_array($user['papel'], ['admin', 'gestor'], true);
        if ($gestao) {
            if (array_key_exists('representante_id', $in)) {
                $rep = Util::intOuNull($in['representante_id']);
                $d['representante_id'] = ($rep && Db::value("SELECT 1 FROM usuarios WHERE id = ? AND papel = 'representante'", [$rep])) ? $rep : null;
            }
            if (array_key_exists('lat', $in) && array_key_exists('lng', $in)) {
                if ($in['lat'] === null || $in['lat'] === '') {
                    $d['lat'] = $d['lng'] = $d['geo_fonte'] = null;
                } elseif (Geo::coordValida($in['lat'], $in['lng'])) {
                    $d['lat'] = round((float) $in['lat'], 7);
                    $d['lng'] = round((float) $in['lng'], 7);
                    $d['geo_fonte'] = 'manual';
                }
            }
            if (array_key_exists('ativo', $in)) {
                $d['ativo'] = !empty($in['ativo']) ? 1 : 0;
            }
        }
        if ($gestao && $user['papel'] === 'gestor' && $user['unidade_id'] && array_key_exists('unidade_id', $d)) {
            $d['unidade_id'] = $user['unidade_id'];
        }
        return $d;
    }

    /** Próxima visita necessária: data e motivo (sem data, não há visita pendente). */
    public static function retorno(array $in): array
    {
        $em = Util::data($in['retorno_em'] ?? null);
        return ['retorno_em' => $em, 'retorno_motivo' => $em ? Util::str($in['retorno_motivo'] ?? null, 160) : null];
    }

    /** Visita realizada: dá baixa na próxima visita que estava marcada até aquele dia. */
    public static function baixarRetorno(int $id, string $dia): void
    {
        Db::exec('UPDATE medicos SET retorno_em = NULL, retorno_motivo = NULL WHERE id = ? AND retorno_em <= ?', [$id, $dia]);
    }

    /** Procura médico com o mesmo nome na mesma cidade. */
    public static function duplicado(string $nome, ?string $cidade, ?int $ignorar = null): ?array
    {
        $alvo = Util::normalizar($nome);
        if ($alvo === '') {
            return null;
        }
        $primeira = explode(' ', $alvo)[0];
        $cands = Db::all(
            'SELECT id, nome, cidade, clinica FROM medicos WHERE ativo = 1 AND nome LIKE ? AND (? IS NULL OR cidade = ?) AND id <> ?',
            ['%' . $primeira . '%', $cidade, $cidade, $ignorar ?? 0]
        );
        foreach ($cands as $c) {
            if (Util::normalizar($c['nome']) === $alvo) {
                return Util::nums($c, ['id']);
            }
        }
        return null;
    }

    public static function criar(array $in, array $user): int
    {
        $d = self::dados($in, $user, true);
        if ($user['papel'] === 'representante') {
            $d['representante_id'] = $user['id'];
        } else {
            $d['representante_id'] = $d['representante_id'] ?? null;
        }
        $d['unidade_id'] = $d['unidade_id'] ?? $user['unidade_id'];
        if (empty($d['lat'])) {
            $g = Geo::geocodificar($d['endereco'], $d['bairro'], $d['cidade'], $d['uf'], $d['cep']);
            if ($g) {
                $d['lat'] = $g['lat'];
                $d['lng'] = $g['lng'];
                $d['geo_fonte'] = 'endereco';
            }
        }
        $d['criado_por'] = $user['id'];
        $id = Db::insert('medicos', $d);
        Db::insert('medico_status_hist', [
            'medico_id' => $id, 'status_anterior' => null, 'status_novo' => $d['status'], 'usuario_id' => $user['id'],
        ]);
        Audit::log('medico_criado', 'medico', $id);
        return $id;
    }

    public static function atualizar(int $id, array $in, array $user): void
    {
        $atual = Db::one('SELECT * FROM medicos WHERE id = ?', [$id]);
        if (!$atual) {
            throw new HttpError('Médico não encontrado.', 404);
        }
        $d = self::dados($in, $user, false);
        $status = $d['status'] ?? null;
        unset($d['status']);
        if (isset($d['nome']) && $d['nome'] === '') {
            unset($d['nome']);
        }
        $enderecoMudou = false;
        foreach (['endereco', 'bairro', 'cidade', 'uf', 'cep'] as $c) {
            if (array_key_exists($c, $d) && (string) $d[$c] !== (string) $atual[$c]) {
                $enderecoMudou = true;
            }
        }
        // Reposiciona pelo endereço só se a posição não foi confirmada em campo ou manualmente.
        if ($enderecoMudou && !isset($d['geo_fonte']) && !in_array($atual['geo_fonte'], ['manual', 'checkin'], true)) {
            $m = array_merge($atual, $d);
            $g = Geo::geocodificar($m['endereco'], $m['bairro'], $m['cidade'], $m['uf'], $m['cep']);
            if ($g) {
                $d['lat'] = $g['lat'];
                $d['lng'] = $g['lng'];
                $d['geo_fonte'] = 'endereco';
            }
        }
        Db::update('medicos', $d, 'id = ?', [$id]);
        if ($status !== null) {
            self::mudarStatus($id, $status, $user['id']);
        }
        Audit::log('medico_editado', 'medico', $id, array_keys($d));
    }

    public static function mudarStatus(int $id, string $novo, int $usuarioId): bool
    {
        if (!in_array($novo, self::STATUS, true)) {
            return false;
        }
        $atual = Db::value('SELECT status FROM medicos WHERE id = ?', [$id]);
        if ($atual === null || $atual === $novo) {
            return false;
        }
        Db::exec('UPDATE medicos SET status = ? WHERE id = ?', [$novo, $id]);
        Db::insert('medico_status_hist', [
            'medico_id' => $id, 'status_anterior' => $atual, 'status_novo' => $novo, 'usuario_id' => $usuarioId,
        ]);
        return true;
    }
}

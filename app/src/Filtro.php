<?php
declare(strict_types=1);

namespace App;

/**
 * Filtros do painel do gestor e dos relatórios: período, representante, cidade e unidade.
 * Um gestor vinculado a uma unidade só enxerga os dados daquela unidade.
 */
final class Filtro
{
    public string $de;
    public string $ate;
    public ?int $rep = null;
    public ?int $unidade = null;
    public ?string $cidade = null;

    public static function fromRequest(array $user): self
    {
        $f = new self();
        $de = Util::data(Http::query('de'));
        $ate = Util::data(Http::query('ate'));
        $f->de = $de ?? date('Y-m-01');
        $f->ate = $ate ?? date('Y-m-d');
        if ($f->ate < $f->de) {
            [$f->de, $f->ate] = [$f->ate, $f->de];
        }
        $f->rep = Http::queryInt('rep');
        $f->unidade = Http::queryInt('unidade');
        $f->cidade = Util::str(Http::query('cidade'), 120);
        if ($user['papel'] === 'gestor' && $user['unidade_id']) {
            $f->unidade = (int) $user['unidade_id'];
        }
        if ($user['papel'] === 'representante') {
            $f->rep = (int) $user['id'];
        }
        return $f;
    }

    /** Mesmo filtro, deslocado para o período imediatamente anterior de mesma duração. */
    public function anterior(): self
    {
        $f = clone $this;
        $dias = $this->dias();
        $f->ate = date('Y-m-d', strtotime($this->de . ' -1 day'));
        $f->de = date('Y-m-d', strtotime($f->ate . ' -' . ($dias - 1) . ' days'));
        return $f;
    }

    public function dias(): int
    {
        return (int) round((strtotime($this->ate) - strtotime($this->de)) / 86400) + 1;
    }

    public function inicio(): string { return $this->de . ' 00:00:00'; }
    public function fim(): string    { return $this->ate . ' 23:59:59'; }

    /** WHERE para visitas (alias v) com médico (alias m). */
    public function visitas(string $v = 'v', string $m = 'm', bool $periodo = true): array
    {
        $w = ["{$v}.status <> 'cancelada'"];
        $p = [];
        if ($periodo) {
            $w[] = "{$v}.checkin_em BETWEEN ? AND ?";
            $p[] = $this->inicio();
            $p[] = $this->fim();
        }
        if ($this->rep) {
            $w[] = "{$v}.representante_id = ?";
            $p[] = $this->rep;
        }
        if ($this->unidade) {
            $w[] = "{$v}.unidade_id = ?";
            $p[] = $this->unidade;
        }
        if ($this->cidade) {
            $w[] = "{$m}.cidade = ?";
            $p[] = $this->cidade;
        }
        return [implode(' AND ', $w), $p];
    }

    /** WHERE para médicos (alias m). O filtro de representante usa o responsável pelo médico. */
    public function medicos(string $m = 'm'): array
    {
        $w = ["{$m}.ativo = 1"];
        $p = [];
        if ($this->rep) {
            $w[] = "{$m}.representante_id = ?";
            $p[] = $this->rep;
        }
        if ($this->unidade) {
            $w[] = "{$m}.unidade_id = ?";
            $p[] = $this->unidade;
        }
        if ($this->cidade) {
            $w[] = "{$m}.cidade = ?";
            $p[] = $this->cidade;
        }
        return [implode(' AND ', $w), $p];
    }

    /** WHERE para encaminhamentos (alias e) com médico (alias m). */
    public function encaminhamentos(string $e = 'e', string $m = 'm'): array
    {
        [$wm, $pm] = $this->medicos($m);
        $w = "{$e}.data BETWEEN ? AND ?";
        $p = [$this->de, $this->ate];
        if ($this->unidade) {
            // a unidade do encaminhamento prevalece sobre a do médico
            $wm = str_replace("{$m}.unidade_id = ?", "COALESCE({$e}.unidade_id, {$m}.unidade_id) = ?", $wm);
        }
        return [$w . ' AND ' . $wm, array_merge($p, $pm)];
    }

    public function descricao(): string
    {
        $partes = ['Período: ' . date('d/m/Y', strtotime($this->de)) . ' a ' . date('d/m/Y', strtotime($this->ate))];
        if ($this->rep) {
            $partes[] = 'Representante: ' . (Db::value('SELECT nome FROM usuarios WHERE id = ?', [$this->rep]) ?? '#' . $this->rep);
        }
        if ($this->unidade) {
            $partes[] = 'Unidade: ' . (Db::value('SELECT nome FROM unidades WHERE id = ?', [$this->unidade]) ?? '#' . $this->unidade);
        }
        if ($this->cidade) {
            $partes[] = 'Cidade: ' . $this->cidade;
        }
        return implode('  ·  ', $partes);
    }

    public function toArray(): array
    {
        return ['de' => $this->de, 'ate' => $this->ate, 'rep' => $this->rep, 'unidade' => $this->unidade, 'cidade' => $this->cidade];
    }
}

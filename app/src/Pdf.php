<?php
declare(strict_types=1);

namespace App;

require_once APP_ROOT . '/app/vendor/fpdf/fpdf.php';

/**
 * Relatórios em PDF com a identidade visual da clínica (FPDF, licença livre).
 * As fontes padrão do PDF usam Windows-1252, por isso o texto é convertido de UTF-8.
 */
final class Pdf extends \FPDF
{
    private string $titulo = '';
    private string $subtitulo = '';
    private array $cols = [];

    public const ROXO = [106, 61, 154];
    public const ROXO_ESCURO = [59, 36, 99];
    public const LAVANDA = [244, 240, 250];

    public function __construct(string $titulo, string $subtitulo = '', string $orientacao = 'L')
    {
        parent::__construct($orientacao, 'mm', 'A4');
        $this->titulo = $titulo;
        $this->subtitulo = $subtitulo;
        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(true, 16);
        $this->AliasNbPages('{nb}');
        $this->SetTitle(self::t($titulo), false);
        $this->SetCreator('Gerar in Vitro - Representantes', false);
        $this->AddPage();
    }

    public static function t(?string $s): string
    {
        $s = (string) $s;
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        if ($out === false) {
            $out = mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        return $out;
    }

    public function Header(): void
    {
        $w = $this->GetPageWidth();
        $this->Image(APP_ROOT . '/app/views/logo-relatorio.png', 12, 5, 47);
        $this->SetFillColor(...self::ROXO);
        $this->Rect(0, 21, $w, 1.2, 'F');
        $this->SetXY(66, 6);
        $this->SetFont('Helvetica', 'B', 14);
        $this->SetTextColor(...self::ROXO);
        $this->Cell(0, 6, self::t($this->titulo), 0, 2);
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetTextColor(90, 80, 110);
        $this->Cell(0, 5, self::t($this->subtitulo), 0, 2);
        $this->SetXY(-80, 5);
        $this->SetFont('Helvetica', '', 8);
        $this->Cell(68, 6, self::t('Gerado em ' . date('d/m/Y H:i')), 0, 0, 'R');
        $this->SetTextColor(0, 0, 0);
        $this->SetY(28);
        if ($this->cols && $this->PageNo() > 1) {
            $this->cabecalhoTabela();
        }
    }

    public function Footer(): void
    {
        $this->SetY(-11);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(120, 110, 140);
        $this->Cell(0, 5, self::t('Documento confidencial — contém dados pessoais protegidos pela LGPD. Uso interno.'), 0, 0, 'L');
        $this->Cell(0, 5, self::t('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
    }

    /** Linha de indicadores (cartões) no topo do relatório. */
    public function indicadores(array $itens): void
    {
        $n = count($itens);
        if (!$n) {
            return;
        }
        $larg = ($this->GetPageWidth() - 24 - ($n - 1) * 3) / $n;
        $y = $this->GetY();
        $x = 12;
        foreach ($itens as $rotulo => $valor) {
            $this->SetFillColor(...self::LAVANDA);
            $this->Rect($x, $y, $larg, 15, 'F');
            $this->SetXY($x + 2, $y + 1.5);
            $this->SetFont('Helvetica', '', 7.5);
            $this->SetTextColor(...self::ROXO_ESCURO);
            $this->Cell($larg - 4, 4, self::t($rotulo), 0, 2);
            $this->SetFont('Helvetica', 'B', 13);
            $this->SetTextColor(...self::ROXO);
            $this->Cell($larg - 4, 7, self::t((string) $valor), 0, 0);
            $x += $larg + 3;
        }
        $this->SetTextColor(0, 0, 0);
        $this->SetY($y + 19);
    }

    public function secao(string $titulo): void
    {
        if ($this->GetY() > $this->GetPageHeight() - 40) {
            $this->AddPage();
        }
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetTextColor(...self::ROXO_ESCURO);
        $this->Cell(0, 7, self::t($titulo), 0, 1);
        $this->SetTextColor(0, 0, 0);
    }

    /**
     * Tabela com quebra de página automática.
     * $cols: [['titulo'=>..,'largura'=>mm (ou fração do espaço restante),'alinhar'=>'L|C|R']]
     */
    public function tabela(array $cols, array $linhas): void
    {
        $util = $this->GetPageWidth() - 24;
        $fixo = 0.0;
        $flex = 0;
        foreach ($cols as $c) {
            if (isset($c['largura'])) {
                $fixo += $c['largura'];
            } else {
                $flex++;
            }
        }
        $resto = $flex ? max(10, ($util - $fixo) / $flex) : 0;
        foreach ($cols as &$c) {
            $c['largura'] = $c['largura'] ?? $resto;
        }
        unset($c);
        $this->cols = $cols;
        $this->cabecalhoTabela();
        $this->SetFont('Helvetica', '', 7.5);
        $zebra = false;
        foreach ($linhas as $linha) {
            if ($this->GetY() + 6 > $this->GetPageHeight() - 16) {
                $this->AddPage();
                $this->SetFont('Helvetica', '', 7.5);
            }
            $this->SetFillColor(...($zebra ? self::LAVANDA : [255, 255, 255]));
            foreach (array_values($linha) as $i => $valor) {
                $c = $cols[$i] ?? ['largura' => 20];
                $txt = $this->caber(self::t((string) $valor), $c['largura'] - 2);
                $this->Cell($c['largura'], 5.6, $txt, 0, 0, $c['alinhar'] ?? 'L', true);
            }
            $this->Ln();
            $zebra = !$zebra;
        }
        if (!$linhas) {
            $this->SetFont('Helvetica', 'I', 8.5);
            $this->Cell(0, 8, self::t('Nenhum registro encontrado para os filtros selecionados.'), 0, 1);
        }
        $this->cols = [];
        $this->Ln(4);
    }

    private function cabecalhoTabela(): void
    {
        $this->SetFont('Helvetica', 'B', 7.5);
        $this->SetFillColor(...self::ROXO);
        $this->SetTextColor(255, 255, 255);
        foreach ($this->cols as $c) {
            $this->Cell($c['largura'], 6.5, $this->caber(self::t($c['titulo']), $c['largura'] - 2), 0, 0, $c['alinhar'] ?? 'L', true);
        }
        $this->Ln();
        $this->SetTextColor(0, 0, 0);
        $this->SetFont('Helvetica', '', 7.5);
    }

    /** Corta o texto com reticências para caber na largura. */
    private function caber(string $s, float $largura): string
    {
        if ($this->GetStringWidth($s) <= $largura) {
            return $s;
        }
        $ell = '...';
        while ($s !== '' && $this->GetStringWidth($s . $ell) > $largura) {
            $s = substr($s, 0, -1);
        }
        return $s . $ell;
    }

    public function enviar(string $arquivo): void
    {
        $bin = $this->Output('S');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $arquivo . '"');
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: no-store');
        echo $bin;
    }
}

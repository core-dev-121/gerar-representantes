<?php
declare(strict_types=1);

namespace App;

/**
 * Gerador de planilhas Excel (.xlsx) sem dependências externas (usa ZipArchive).
 * Cada aba: ['nome' => ..., 'colunas' => [['titulo'=>..,'largura'=>..,'tipo'=>'texto|numero|decimal|data|datahora|percentual']], 'linhas' => [[...]]]
 */
final class Xlsx
{
    public static function disponivel(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    public static function gerar(array $abas, string $titulo = ''): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Não foi possível criar a planilha.');
        }
        $n = count($abas);
        $zip->addFromString('[Content_Types].xml', self::contentTypes($n));
        $zip->addFromString('_rels/.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '</Relationships>');
        $zip->addFromString('docProps/core.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::x($titulo) . '</dc:title><dc:creator>' . self::x((string) Settings::get('empresa_nome')) . '</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . gmdate('Y-m-d\TH:i:s\Z') . '</dcterms:created>'
            . '</cp:coreProperties>');

        $sheets = '';
        $rels = '';
        $nomes = [];
        foreach ($abas as $i => $aba) {
            $id = $i + 1;
            $nome = self::nomeAba((string) $aba['nome'], $nomes);
            $nomes[] = $nome;
            $sheets .= '<sheet name="' . self::x($nome) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
            $rels .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $id . '.xml', self::sheet($aba));
        }
        $rels .= '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        $zip->addFromString('xl/workbook.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->addFromString('xl/styles.xml', self::styles());
        $zip->close();
        $bin = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bin;
    }

    // Estilos: 0 normal, 1 cabeçalho, 2 inteiro, 3 decimal, 4 data, 5 data/hora, 6 percentual
    private const ESTILO = ['texto' => 0, 'numero' => 2, 'decimal' => 3, 'data' => 4, 'datahora' => 5, 'percentual' => 6];

    private static function sheet(array $aba): string
    {
        $cols = $aba['colunas'];
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>';
        foreach ($cols as $i => $c) {
            $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float) ($c['largura'] ?? 16) . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData><row r="1">';
        foreach ($cols as $i => $c) {
            $xml .= '<c r="' . self::ref($i, 1) . '" t="inlineStr" s="1"><is><t>' . self::x((string) $c['titulo']) . '</t></is></c>';
        }
        $xml .= '</row>';
        $r = 1;
        foreach ($aba['linhas'] as $linha) {
            $r++;
            $xml .= '<row r="' . $r . '">';
            foreach (array_values($linha) as $i => $valor) {
                if ($valor === null || $valor === '') {
                    continue;
                }
                $tipo = $cols[$i]['tipo'] ?? 'texto';
                $ref = self::ref($i, $r);
                if ($tipo === 'data' || $tipo === 'datahora') {
                    $serial = self::serial((string) $valor);
                    if ($serial !== null) {
                        $xml .= '<c r="' . $ref . '" s="' . self::ESTILO[$tipo] . '"><v>' . $serial . '</v></c>';
                        continue;
                    }
                    $tipo = 'texto';
                }
                if ($tipo !== 'texto' && is_numeric($valor)) {
                    $xml .= '<c r="' . $ref . '" s="' . self::ESTILO[$tipo] . '"><v>' . (0 + $valor) . '</v></c>';
                } else {
                    $xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::x((string) $valor) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($r > 1) {
            $xml .= '<autoFilter ref="A1:' . self::ref(count($cols) - 1, $r) . '"/>';
        }
        return $xml . '</worksheet>';
    }

    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/><numFmt numFmtId="166" formatCode="0.0%"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF6A3D9A"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="2" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private static function contentTypes(int $n): string
    {
        $s = '';
        for ($i = 1; $i <= $n; $i++) {
            $s .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . $s . '</Types>';
    }

    /** Data "AAAA-MM-DD[ HH:MM:SS]" → número de série do Excel. */
    private static function serial(string $v): ?string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/', $v, $m)) {
            return null;
        }
        $dias = (gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]) - gmmktime(0, 0, 0, 12, 30, 1899)) / 86400;
        $frac = isset($m[4]) ? (((int) $m[4]) * 3600 + ((int) $m[5]) * 60 + (int) ($m[6] ?? 0)) / 86400 : 0;
        return rtrim(rtrim(number_format($dias + $frac, 10, '.', ''), '0'), '.');
    }

    private static function ref(int $col, int $row): string
    {
        $s = '';
        $col++;
        while ($col > 0) {
            $m = ($col - 1) % 26;
            $s = chr(65 + $m) . $s;
            $col = intdiv($col - $m - 1, 26);
        }
        return $s . $row;
    }

    private static function nomeAba(string $nome, array $usados): string
    {
        $nome = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/', ' ', $nome) ?? 'Planilha', 0, 31);
        $base = $nome;
        $i = 2;
        while (in_array($nome, $usados, true)) {
            $nome = mb_substr($base, 0, 28) . ' ' . $i++;
        }
        return $nome;
    }

    private static function x(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

<?php

namespace App\Services;

/**
 * Exports NEXUS Finance — UNIQUEMENT des données réelles du foyer (aucune démo).
 * - CSV  : séparateur « ; » + BOM UTF-8, échappement construit à la main
 *          (fputcsv est fragile : toute valeur non scalaire déclenche un avertissement PHP
 *          converti en erreur par Laravel → réponse générique 500).
 * - XLSX : vrai classeur OOXML construit via ZipArchive — zéro dépendance externe.
 * - PDF  : rapport mensuel via dompdf, aucune ressource distante (« 100 % local »).
 */
class ExportService
{
    /** Libellés français des types de transaction (cohérence UI/exports). */
    public const TYPE_LABELS_FR = [
        'income' => 'Revenu', 'expense' => 'Dépense', 'refund' => 'Remboursement', 'transfer' => 'Virement',
    ];

    /** Cellule CSV toujours guillemetée (RFC4180) : échappe " et neutralise les retours à la ligne. */
    private function csvCell($v): string
    {
        if (is_array($v)) { $v = implode(' ', array_map(static fn ($x) => (string) $x, $v)); }
        return '"' . str_replace(['"', "\r", "\n"], ['""', ' ', ' '], (string) $v) . '"';
    }

    /** CSV « ; » compatible Excel français (BOM UTF-8 en tête). */
    public function toCsv(array $rows): string
    {
        $header = ['Date', 'Type', 'Description', 'Montant €', 'Catégorie', 'Compte'];
        $out = '';
        foreach ($header as $h) { $out .= $this->csvCell($h) . ';'; }
        $out .= "\n";

        foreach ($rows as $t) {
            $line = [
                $t['date'] ?? '',
                self::TYPE_LABELS_FR[(string) ($t['type'] ?? '')] ?? (string) ($t['type'] ?? ''),
                $t['description'] ?? '',
                number_format((float) ($t['amount'] ?? 0), 2, ',', ''),
                $t['category'] ?? 'Sans catégorie',
                $t['account'] ?? '',
            ];
            foreach ($line as $v) { $out .= $this->csvCell($v) . ';'; }
            $out .= "\n";
        }

        return "\xEF\xBB\xBF" . $out;
    }

    /**
     * Vrai classeur XLSX minimal et robuste (OOXML + ZipArchive) : feuille unique,
     * en-tête puis lignes ; chaînes échappées en inlineStr, montants en cellules numérique.
     */
    public function toXlsx(string $sheetName, array $header, array $rows): string
    {
        $esc = static fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $colRef = static fn (int $i): string => chr(65 + min($i, 25));

        $sheetRows = '';
        $rowNum = 1;
        $emitRow = static function (array $vals) use (&$sheetRows, &$rowNum, $colRef, $esc): void {
            $cells = '';
            foreach (array_values($vals) as $ci => $v) {
                if (is_int($v) || is_float($v)) {
                    $cells .= '<c r="' . $colRef($ci) . $rowNum . '"><v>' . $v . '</v></c>';
                } else {
                    $cells .= '<c r="' . $colRef($ci) . $rowNum . '" t="inlineStr"><is><t xml:space="preserve">' . $esc($v) . '</t></is></c>';
                }
            }
            $sheetRows .= '<row r="' . $rowNum . '">' . $cells . '</row>';
            $rowNum++;
        };

        $emitRow($header);
        foreach ($rows as $r) { $emitRow($r); }

        $safeName = $esc(mb_substr(str_replace(['[', ']', ':', '\\', '/', '?', '*'], '-', $sheetName), 0, 31));

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>';
        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $safeName . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';
        $lastCol = $colRef(max(count($header) - 1, 0));
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<dimension ref="A1:' . $lastCol . ($rowNum - 1) . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . '<cols><col min="3" max="3" width="42"/></cols>'
            . '<sheetData>' . $sheetRows . '</sheetData></worksheet>';

        // ZipArchive via fichier temporaire propre (déterministe).
        $tmp = tempnam(sys_get_temp_dir(), 'nexus_xlsx_');
        $zip = new \ZipArchive();
        if ($zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new \RuntimeException('Impossible de générer le classeur XLSX.');
        }
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $binary = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $binary;
    }

    /**
     * Rapport PDF mensuel via dompdf : synthèse + classement par catégorie de dépenses.
     */
    public function toPdf(array $summary, array $byCategory): string
    {
        if (! class_exists(\Dompdf\Dompdf::class)) {
            throw new \RuntimeException('dompdf indisponible — exécuter « composer require dompdf/dompdf » sur le serveur.');
        }

        $rowsHtml = '';
        foreach ($byCategory as $cat => $total) {
            $rowsHtml .= '<tr><td>' . htmlspecialchars((string) $cat, ENT_QUOTES)
                . '</td><td style="text-align:right">' . number_format((float) $total, 2, ',', ' ') . ' €</td></tr>';
        }

        $html = <<<HTML
        <html><head><meta charset="utf-8"><style>
          body{font-family:DejaVu Sans,sans-serif;font-size:12px;color:#0f172a}
          h1{color:#4f46e5;font-size:18px}
          table{width:100%;border-collapse:collapse;margin-top:14px}
          th,td{padding:6px 8px;border-bottom:1px solid #cbd5e1;text-align:left}
          th{background:#f1f5f9}
          .kpi{display:inline-block;margin-right:28px}
          .kpi b{display:block;color:#475569;font-size:10px;text-transform:uppercase;letter-spacing:.04em}
          .pos{color:#059669}.neg{color:#dc2626}
        </style></head><body>
          <h1>NEXUS Finance — Rapport financier</h1>
          <p>Période : {$summary['period']}</p>
          <div style="margin-top:12px">
            <span class="kpi"><b>Solde net</b>{$summary['net']} €</span>
            <span class="kpi pos"><b>Revenus</b>{$summary['income']} €</span>
            <span class="kpi neg"><b>Dépenses</b>{$summary['expense']} €</span>
          </div>
          <table>
            <thead><tr><th>Catégorie (dépenses)</th><th style="text-align:right">Total</th></tr></thead>
            <tbody>{$rowsHtml}</tbody>
          </table>
          <p style="margin-top:18px;color:#64748b;font-size:10px">Document généré localement par NEXUS Finance — aucune donnée transmise à un service tiers.</p>
        </body></html>
        HTML;

        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}

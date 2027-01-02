<?php

namespace App\Modules\Exports\Services;

use App\Modules\Reports\Services\ReportsService;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Export des RAPPORTS (§4) — distinct de l'export brut de transactions (ExportService).
 * Produit CSV / XLSX / PDF à partir des DONNÉES RÉELLES du foyer via ReportsService (mêmes règles
 * que le Dashboard, §7 : virements exclus, décimal bcmath, isolation foyer, jamais de démo).
 *
 * Le PDF est une présentation professionnelle (dompdf, 100 % local) : en-tête avec date de
 * génération + période, tableau structuré, et visualisations en barres CSS (pas de GD requis —
 * dompdf rend du HTML/CSS). Les montants sont des décimaux string, jamais de flottant.
 */
class ReportExportService
{
    public function __construct(private readonly ReportsService $reports) {}

    /**
     * Exporte un rapport (§1) dans le format demandé. Retourne content + filename + mime.
     *
     * @param  array{account_id?: ?string, category?: ?string, type?: ?string, year?: ?int}  $filters
     * @return array{content: string, filename: string, mime: string}
     */
    public function export(string $kind, string $format, Household $household, array $filters): array
    {
        $table = $this->tableFor($kind, $household, $filters);

        return match ($format) {
            'csv' => ['content' => $this->csv($table), 'filename' => "rapport_{$kind}.csv", 'mime' => 'text/csv; charset=UTF-8'],
            'pdf' => ['content' => $this->pdf($table, $household), 'filename' => "rapport_{$kind}.pdf", 'mime' => 'application/pdf'],
            default => ['content' => $this->xlsx($table), 'filename' => "rapport_{$kind}.xlsx", 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        };
    }

    /**
     * Aplatit le rapport en tableau exportable : titre, en-têtes, lignes, résumé.
     * @return array{title: string, headers: list<string>, rows: list<list<string>>, summary: list<array{label: string, value: string}>, bars: list<array{label: string, ratio: float, value: string}>}
     */
    private function tableFor(string $kind, Household $household, array $filters): array
    {
        switch ($kind) {
            case 'monthly':
                $d = $this->reports->monthlyReport($household, $filters);
                return [
                    'title' => 'Bilan mensuel',
                    'headers' => ['Mois', 'Revenus', 'Dépenses', 'Net'],
                    'rows' => array_map(fn ($m) => [$m['month'], $m['income'], $m['expense'], $m['net']], $d['monthly_series']),
                    'summary' => [
                        ['label' => 'Revenus (période)', 'value' => $d['current']['income']],
                        ['label' => 'Dépenses (période)', 'value' => $d['current']['expense']],
                        ['label' => 'Net (période)', 'value' => $d['current']['net']],
                        ['label' => 'Capacité d\'épargne', 'value' => $d['current']['savings_capacity']],
                    ],
                    'bars' => $this->barsFromSeries($d['monthly_series'], 'expense'),
                ];

            case 'yearly':
                $d = $this->reports->yearlyReport($household, $filters);
                return [
                    'title' => 'Bilan annuel ' . $d['year'],
                    'headers' => ['Indicateur', 'Montant'],
                    'rows' => [
                        ['Revenus de l\'année', $d['income']],
                        ['Dépenses de l\'année', $d['expense']],
                        ['Net', $d['net']],
                        ['Épargne réalisée', $d['savings_realized']],
                        ['Moyenne mensuelle des revenus', $d['avg_monthly_income']],
                        ['Moyenne mensuelle des dépenses', $d['avg_monthly_expense']],
                    ],
                    'summary' => [
                        ['label' => 'Revenus', 'value' => $d['income']],
                        ['label' => 'Dépenses', 'value' => $d['expense']],
                        ['label' => 'Épargne réalisée', 'value' => $d['savings_realized']],
                    ],
                    'bars' => [],
                ];

            case 'category':
                $d = $this->reports->categoryReport($household, $filters);
                return [
                    'title' => 'Rapport par catégorie',
                    'headers' => ['Catégorie', 'Montant', 'Pourcentage', 'Période précédente', 'Évolution'],
                    'rows' => array_map(
                        fn ($c) => [$c['category'], $c['total'], $c['percent'] . ' %', $c['previous_total'], ($c['delta'] === null ? '—' : $c['delta'] . ' %')],
                        $d['categories']
                    ),
                    'summary' => [['label' => 'Total dépensé', 'value' => $d['total_all']]],
                    'bars' => $this->barsFromCategories($d['categories']),
                ];

            case 'income':
                $d = $this->reports->incomeReport($household, $filters);
                return [
                    'title' => 'Rapport des revenus',
                    'headers' => ['Source (catégorie)', 'Montant', 'Pourcentage'],
                    'rows' => array_map(
                        fn ($s) => [$s['category'], $s['total'], $s['percent'] . ' %'],
                        $d['sources']
                    ),
                    'summary' => [['label' => 'Total revenus', 'value' => $d['total_all']]],
                    'bars' => $this->barsFromCategories($d['sources']),
                ];

            case 'accounts':
                $d = $this->reports->accountsReport($household, $filters);
                return [
                    'title' => 'Rapport des comptes',
                    'headers' => ['Compte', 'Type', 'Solde', 'Entrées', 'Sorties'],
                    'rows' => array_map(
                        fn ($a) => [$a['name'], $a['type'], $a['balance'], $a['inflows'], $a['outflows']],
                        $d['accounts']
                    ),
                    'summary' => [],
                    'bars' => [],
                ];

            default:
                return ['title' => 'Rapport', 'headers' => [], 'rows' => [], 'summary' => [], 'bars' => []];
        }
    }

    private function barsFromSeries(array $series, string $field): array
    {
        $max = 0.0;
        foreach ($series as $row) {
            $max = max($max, (float) $row[$field]);
        }
        if ($max <= 0) {
            return [];
        }
        $bars = [];
        foreach ($series as $row) {
            $val = (float) $row[$field];
            $bars[] = ['label' => $row['month'], 'ratio' => $max > 0 ? $val / $max : 0, 'value' => $row[$field]];
        }
        return $bars;
    }

    private function barsFromCategories(array $cats): array
    {
        $max = 0.0;
        foreach ($cats as $c) {
            $max = max($max, (float) $c['total']);
        }
        if ($max <= 0) {
            return [];
        }
        $bars = [];
        foreach ($cats as $c) {
            $val = (float) $c['total'];
            $bars[] = ['label' => $c['category'], 'ratio' => $val / $max, 'value' => $c['total']];
        }
        return $bars;
    }

    // ---- CSV : BOM UTF-8 + séparateur ';' + échappement RFC4182 manuel (convention Excel FR). ----
    private function csv(array $table): string
    {
        $lines = ["\u{FEFF}" . $this->csvLine($table['headers'])];
        foreach ($table['rows'] as $row) {
            $lines[] = $this->csvLine($row);
        }
        return implode("\n", $lines) . "\n";
    }

    private function csvLine(array $fields): string
    {
        $escaped = array_map(function ($value): string {
            $value = (string) $value;
            if (str_contains($value, '"') || str_contains($value, ';') || str_contains($value, "\n")) {
                $value = '"' . str_replace('"', '""', $value) . '"';
            }
            return $value;
        }, $fields);

        return implode(';', $escaped);
    }

    // ---- XLSX OOXML minimal valide (cellules texte en inlineStr, montants en numérique). ----
    private function xlsx(array $table): string
    {
        $rowsXml = '';
        // En-têtes.
        $rowsXml .= '<row>' . implode('', array_map(
            fn ($h) => '<c t="inlineStr"><is><t>' . htmlspecialchars($h, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</t></is></c>',
            $table['headers']
        )) . '</row>';
        // Lignes : cellule numérique si la valeur est un décimal pur, sinon inlineStr.
        foreach ($table['rows'] as $row) {
            $cells = '';
            foreach ($row as $value) {
                $s = (string) $value;
                if (is_numeric($s) && preg_match('/^-?\d+(\.\d+)?$/', $s)) {
                    $cells .= '<c><v>' . $s . '</v></c>';
                } else {
                    $cells .= '<c t="inlineStr"><is><t>' . htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</t></is></c>';
                }
            }
            $rowsXml .= '<row>' . $cells . '</row>';
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetData>' . $rowsXml . '</sheetData></worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Rapport" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>';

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

        $tmp = tempnam(sys_get_temp_dir(), 'nexus_rapport_xlsx_');
        $zip = new \ZipArchive();
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $content = (string) file_get_contents($tmp);
        unlink($tmp);

        return $content;
    }

    // ---- PDF professionnel (dompdf, 100 % local) : en-tête + date de génération + tableau + barres CSS. ----
    private function pdf(array $table, Household $household): string
    {
        $generatedAt = Carbon::now()->format('d/m/Y H:i');
        $foyer = htmlspecialchars($household->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $headCells = implode('', array_map(
            fn ($h) => '<th>' . htmlspecialchars($h, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</th>',
            $table['headers']
        ));

        $bodyRows = '';
        foreach ($table['rows'] as $row) {
            $cells = '';
            foreach ($row as $i => $value) {
                $isNumeric = isset($table['headers'][$i]) && is_numeric((string) $value) && preg_match('/^-?\d+(\.\d+)?$/', (string) $value);
                $style = $isNumeric ? 'text-align:right' : '';
                $cells .= '<td style="' . $style . '">' . htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</td>';
            }
            $bodyRows .= '<tr>' . $cells . '</tr>';
        }

        $summaryHtml = '';
        foreach ($table['summary'] as $line) {
            $summaryHtml .= '<tr><td>' . htmlspecialchars($line['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</td>'
                . '<td style="text-align:right"><b>' . htmlspecialchars($this->fmtEur((string) $line['value']), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</b></td></tr>';
        }

        $barsHtml = '';
        foreach ($table['bars'] as $bar) {
            $width = max(2, (int) round($bar['ratio'] * 100));
            $barsHtml .= '<tr><td>' . htmlspecialchars($bar['label'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</td>'
                . '<td><div style="background:#22d3ee;height:10px;width:' . $width . '%;border-radius:3px"></div></td>'
                . '<td style="text-align:right">' . htmlspecialchars($this->fmtEur((string) $bar['value']), ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</td></tr>';
        }

        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="fr"><head><meta charset="utf-8">
        <style>
            body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #0f172a; }
            h1 { font-size: 18px; margin-bottom: 2px; }
            .meta { color: #64748b; font-size: 10px; margin-bottom: 14px; }
            h2 { font-size: 13px; margin: 16px 0 6px; }
            table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
            th, td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; }
            th { background-color: #eef2fb; }
            .bar-label { width: 30%; }
        </style></head><body>
        <h1>{$table['title']} — NEXUS Finance</h1>
        <div class="meta">Foyer : {$foyer} · Généré le {$generatedAt} · Données réelles du foyer, virements internes exclus.</div>
        HTML;

        if ($summaryHtml !== '') {
            $html .= '<h2>Synthèse</h2><table>' . $summaryHtml . '</table>';
        }
        if ($headCells !== '') {
            $html .= '<h2>Détail</h2><table><thead><tr>' . $headCells . '</tr></thead><tbody>' . $bodyRows . '</tbody></table>';
        }
        if ($barsHtml !== '') {
            $html .= '<h2>Répartition visuelle</h2><table>' . $barsHtml . '</table>';
        }

        $html .= '</body></html>';

        $options = (new \Dompdf\Options())->setIsRemoteEnabled(false); // aucune ressource externe — 100 % local
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    private function fmtEur(string $decimal): string
    {
        return number_format((float) $decimal, 2, ',', ' ') . ' €';
    }
}
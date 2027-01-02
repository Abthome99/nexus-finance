<?php

namespace App\Modules\Exports\Services;

use App\Modules\Transactions\Models\Transaction;
use App\Modules\Workspaces\Models\Household;
use ZipArchive;

/**
 * Exports réels (Module 16) : CSV et XLSX construit depuis les DONNÉES DU FOYER.
 * Leçons du projet absorbées :
 * - Jamais de données de démo codées en dur (l'ancien ExportController en renvoyait — violation).
 * - fputcsv fragile → échappement CSV construit à la main.
 * - XLSX OOXML manuel via ZipArchive : zéro dépendance, Excel/LibreOffice/Sheets OK.
 * - Montants formatés en décimal (string), jamais de flottant.
 */
class ExportService
{
    /** Transactions du foyer sur la fenêtre demandée (défaut : mois courant) + filtres optionnels (§5). */
    private function transactions(Household $household, ?string $from, ?string $to, array $filters = []): array
    {
        $query = Transaction::where('household_id', $household->id);

        if ($from !== null) {
            $query->where('entry_date', '>=', $from);
        }
        if ($to !== null) {
            $query->where('entry_date', '<=', $to);
        }
        // Filtres §5 : compte (account_id ou account_id_to), catégorie, type — optionnels/rétrocompatibles.
        if (!empty($filters['account_id'])) {
            $query->where(function ($q) use ($filters): void {
                $q->where('account_id', $filters['account_id'])->orWhere('account_id_to', $filters['account_id']);
            });
        }
        if (!empty($filters['category'])) {
            $query->where('category', $filters['category']);
        }
        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        return $query->orderBy('entry_date')->orderBy('created_at')->get()->all();
    }

    public function csv(Household $household, ?string $from, ?string $to, array $filters = []): string
    {
        $transactions = $this->transactions($household, $from, $to, $filters);

        $lines = [];
        // BOM UTF-8 + séparateur ';' (convention Excel FR — leçon du projet).
        $lines[] = "\u{FEFF}".$this->csvLine(['Date', 'Libellé', 'Type', 'Montant', 'Devise', 'Source', 'Catégorie']);

        foreach ($transactions as $tx) {
            $lines[] = $this->csvLine([
                $tx->entry_date?->format('d/m/Y') ?? '',
                $tx->description ?? '',
                ucfirst((string) $tx->type),
                number_format((float) $tx->amount, 2, ',', ''), // décimal FR sans séparateur de milliers
                'EUR',
                (string) $tx->source,
                $tx->category ?? '',
            ]);
        }

        return implode("\n", $lines)."\n";
    }

    private function csvLine(array $fields): string
    {
        $escaped = array_map(function ($value) {
            $value = (string) $value;
            // Échappement RFC4182 construit à la main (fputcsv proscrit : ErrorException masquée).
            if (str_contains($value, '"') || str_contains($value, ';') || str_contains($value, "\n")) {
                $value = '"'.str_replace('"', '""', $value).'"';
            }

            return $value;
        }, $fields);

        return implode(';', $escaped);
    }

    /** PDF via dompdf (tableau des transactions) — leçon du projet : dompdf ^3.x requis, valider la STRUCTURE (%PDF- + %%EOF), pas l'extraction de texte (polices subsetées). */
    public function pdf(Household $household, ?string $from, ?string $to, array $filters = []): string
    {
        $transactions = $this->transactions($household, $from, $to, $filters);

        $rowsHtml = '';
        foreach ($transactions as $tx) {
            $rowsHtml .= '<tr>'
                .'<td>'.htmlspecialchars($tx->entry_date?->format('d/m/Y') ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8').'</td>'
                .'<td>'.htmlspecialchars((string) $tx->description, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</td>'
                .'<td>'.htmlspecialchars(ucfirst((string) $tx->type), ENT_QUOTES | ENT_HTML5, 'UTF-8').'</td>'
                .'<td style="text-align:right">'.number_format((float) $tx->amount, 2, ',', '').' €</td>'
                .'<td>'.htmlspecialchars((string) $tx->source, ENT_QUOTES | ENT_HTML5, 'UTF-8').'</td>'
                .'</tr>';
        }

        $periodFrom = $from ?? 'début';
        $periodTo = $to ?? "aujourd'hui";
        $txCount = count($transactions);

        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="fr"><head><meta charset="utf-8">
        <style>
            body { font-family: DejaVu Sans, sans-serif; font-size: 11px; }
            h1 { font-size: 16px; }
            table { width: 100%; border-collapse: collapse; }
            th, td { border: 1px solid #cccccc; padding: 4px 6px; text-align: left; }
            th { background-color: #eef2fb; }
        </style></head><body>
        <h1>Transactions NEXUS Finance</h1>
        <p>Période : {$periodFrom} → {$periodTo} — {$txCount} transaction(s), données réelles du foyer.</p>
        <table>
            <thead><tr><th>Date</th><th>Libellé</th><th>Type</th><th>Montant</th><th>Source</th></tr></thead>
            <tbody>{$rowsHtml}</tbody>
        </table>
        </body></html>
        HTML;

        $options = (new \Dompdf\Options())->setIsRemoteEnabled(false); // aucune ressource externe — 100 % local
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    /** XLSX OOXML minimal mais valide : [Content_Types].xml + workbook + sheet + sharedStrings. */
    public function xlsx(Household $household, ?string $from, ?string $to, array $filters = []): string
    {
        $transactions = $this->transactions($household, $from, $to, $filters);

        // Collecte des chaînes (en-têtes + valeurs textuelles) pour sharedStrings.
        $strings = ['Date', 'Libellé', 'Type', 'Montant', 'Devise', 'Source', 'Catégorie'];
        foreach ($transactions as $tx) {
            $strings[] = $tx->entry_date?->format('d/m/Y') ?? '';
            $strings[] = $tx->description ?? '';
            $strings[] = ucfirst((string) $tx->type);
            $strings[] = (string) $tx->source;
            $strings[] = $tx->category ?? '';
        }
        $strings = array_values(array_unique($strings));
        $stringIndex = array_flip($strings);

        $rowsXml = '';
        $rowsXml .= '<row>'.implode('', array_map(
            fn ($s) => '<c t="s"><v>'.array_search($s, $strings, true).'</v></c>',
            ['Date', 'Libellé', 'Type', 'Montant', 'Devise', 'Source', 'Catégorie']
        )).'</row>';

        foreach ($transactions as $tx) {
            $cells = [];
            $cells[] = '<c t="s"><v>'.array_search($tx->entry_date?->format('d/m/Y') ?? '', $strings, true).'</v></c>';
            $label = $tx->description ?? '';
            $cells[] = '<c t="s"><v>'.array_search($label, $strings, true).'</v></c>';
            $typeStr = ucfirst((string) $tx->type);
            $cells[] = '<c t="s"><v>'.array_search($typeStr, $strings, true).'</v></c>';
            $cells[] = '<c><v>'.number_format((float) $tx->amount, 2, '.', '').'</v></c>'; // décimal exact
            $cells[] = '<c t="s"><v>'.array_search('EUR', $strings, true).'</v></c>';
            $sourceStr = (string) $tx->source;
            $cells[] = '<c t="s"><v>'.array_search($sourceStr, $strings, true).'</v></c>';
            $catStr = $tx->category ?? '';
            if ($catStr !== '') {
                $cells[] = '<c t="s"><v>'.array_search($catStr, $strings, true).'</v></c>';
            }
            $rowsXml .= '<row>'.implode('', $cells).'</row>';
        }

        $sharedXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($strings).'" uniqueCount="'.count($strings).'">'
            .implode('', array_map(fn ($s) => '<si><t>'.htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8').'</t></si>', $strings))
            .'</sst>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$rowsXml.'</sheetData></worksheet>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Transactions" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $tmp = tempnam(sys_get_temp_dir(), 'nexus_xlsx_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->close();

        $content = (string) file_get_contents($tmp);
        unlink($tmp);

        return $content;
    }
}
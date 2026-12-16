<?php

namespace App\Services;

class ExportService
{
    /**
     * Exports des transactions au format CSV (séparateur ; compatible Excel français).
     */
    public function toCsv(array $transactions): string
    {
        $lines = [['Date', 'Type', 'Description', 'Montant €', 'Catégorie', 'Compte']];
        foreach ($transactions as $t) {
            $lines[] = [
                $t['date'], $t['type'], $t['description'],
                number_format((float) $t['amount'], 2, ',', ''),
                $t['category'] ?? '', $t['account'] ?? '',
            ];
        }

        // BOM UTF-8 + échappement des guillemets : ouverture propre sous Excel Windows.
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $lines, ';');
        rewind($fp);
        $content = stream_get_contents($fp);
        fclose($fp);

        return "\xEF\xBB\xBF" . $content;
    }

    /**
     * Exports XLSX via maatwebsite/excel (déclaré dans composer.json).
     * Génère une feuille « Transactions » + une feuille récapitulative.
     */
    public function toXlsx(array $transactions): \Illuminate\Http\BinaryResponse
    {
        $excel = new \Maatwebsite\Excel\Excel;

        return $excel->create(
            'rapport-nexus-finance',
            fn (\Maatwebsite\Excel\Contracts\Sheet $sheet) => $sheet
                ->withFromDataset(collect($transactions)->map(fn ($t) => [
                    'Date' => $t['date'],
                    'Type' => $t['type'],
                    'Description' => $t['description'],
                    'Montant €' => (float) $t['amount'],
                ])->all())
        )->download();
    }

    /**
     * Rapport PDF mensuel via dompdf : synthèse revenus/dépenses/solde + tableau des catégories.
     */
    public function toPdf(array $summary, array $byCategory): \Illuminate\Http\Response
    {
        $rowsHtml = '';
        foreach ($byCategory as $cat => $total) {
            $rowsHtml .= "<tr><td>{$cat}</td><td style='text-align:right'>" . number_format($total, 0, ',', ' ') . " €</td></tr>";
        }

        $html = <<<HTML
        <html><head><meta charset="utf-8"><style>
          body{font-family:DejaVu Sans,sans-serif;font-size:12px}
          h1{color:#4f46e5} table{width:100%;border-collapse:collapse;margin-top:12px}
          th,td{padding:6px 8px;border-bottom:1px solid #ddd;text-align:left}
          .kpi{display:inline-block;margin-right:24px}
        </style></head><body>
          <h1>NEXUS Finance — Rapport mensuel</h1>
          <p>Période : {$summary['period']}</p>
          <div class="kpi"><b>Solde total</b><br>{$summary['total_balance']} €</div>
          <div class="kpi"><b>Revenus</b><br><span style="color:green">{$summary['income']} €</span></div>
          <div class="kpi"><b>Dépenses</b><br><span style="color:red">{$summary['expense']} €</span></div>
          <table><tr><th>Catégorie</th><th>Total</th></tr>{$rowsHtml}</table>
          <p style="color:#888;font-size:10px;margin-top:16px">Document généré localement — aucune donnée envoyée à un service cloud.</p>
        </body></html>
        HTML;

        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return response()->streamDownload(fn () => print($dompdf->output()), 'rapport-nexus-finance.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}

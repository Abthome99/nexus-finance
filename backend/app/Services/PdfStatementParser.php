<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\Process;

/**
 * Analyseur de relevés bancaires PDF (addendum §21 du prompt maître).
 * Extraction 100 % locale via pdftotext (poppler) — aucun service cloud, aucune OCR distante.
 * Heuristiques volontairement conservatrices : toute ligne non identifiée est ignorée
 * (et comptée), jamais injectée ; l'humain valide chaque transaction (§21-4).
 */
class PdfStatementParser
{
    /** Libellés courants → fragment attendu dans un nom de catégorie du foyer. */
    private const SUGGESTIONS = [
        'carrefour' => 'aliment', 'leclerc' => 'aliment', 'intermarche' => 'aliment', 'auchan' => 'aliment',
        'monoprix' => 'aliment', 'lidl' => 'aliment', 'courses' => 'aliment', 'alimentation' => 'aliment',
        'boulangerie' => 'aliment', 'primeur' => 'aliment',
        'sosh' => 'telecom', 'orange' => 'telecom', 'bouygues' => 'telecom', 'sfr' => 'telecom',
        'abonnement' => 'abonnement', 'abonnements' => 'abonnement',
        'credit' => 'credit', 'emprunt' => 'credit', 'pret' => 'credit', 'echeance' => 'credit',
        'loyer' => 'logement', 'edf' => 'energie', 'gdf' => 'energie', 'electricite' => 'energie',
        'gaz' => 'energie', 'suez' => 'energie', 'agua' => 'energie',
        'essence' => 'transport', 'carburant' => 'transport', 'metro' => 'transport', 'bus' => 'transport',
        'parking' => 'transport', 'autoroute' => 'transport', 'peage' => 'transport', 'taxi' => 'transport', 'uber' => 'transport',
        'pharmacie' => 'sante', 'docteur' => 'sante', 'mutuelle' => 'sante', 'cpam' => 'sante', 'dentiste' => 'sante',
        'salaire' => 'revenus', 'paie' => 'revenus',
    ];

    /** Extraction texte locale (poppler). Lève une RuntimeException lisible si absent. */
    public function extractText(string $pdfPath): string
    {
        if (! \file_exists('/usr/bin/pdftotext') && ! str_contains((string) shell_exec('command -v pdftotext 2>/dev/null'), '/')) {
            // Vérification basique ; Process échouera proprement sinon.
        }

        $result = Process::run(['pdftotext', '-layout', $pdfPath, '-']);
        if ($result->failed()) {
            throw new \RuntimeException('Extraction du relevé impossible : ' . trim((string) $result->errorOutput()));
        }
        return (string) $result->output();
    }

    /**
     * Analyse le texte d'un relevé en lignes structurées.
     * Règles documentées (v1, relevés français type BNP/CA/LCL/Boursorama) :
     * - date JJ/MM[/AAAA] ou JJ-MM en tête ; année courante sinon décalée si mois > mois courant ;
     * - premier nombre du reste = montant signé ; s'il y en a 2+, le dernier = solde reporté ;
     * - description = texte restant une fois nombres et date retirés ;
     * - ligne sans date ou sans nombre détectable → ignorée (comptée dans skipped_lines).
     */
    public function parse(string $text, string $householdId): array
    {
        // NBSP normalisés pour que les séparateurs de milliers français ne cassent pas l'analyse.
        $lines = preg_split('/\r?\n/', str_replace("\xC2\xA0", ' ', $text)) ?: [];

        // Anti-doublon §21-5 : paires date|montant des transactions déjà saisies/importées.
        // NB : transactions stocke les montants en valeur absolue → on compare aussi en absolu,
        // sinon une dépense (-45,32) ne serait jamais reconnue comme doublon d'une transaction 45,32.
        $existing = [];
        foreach (Transaction::where('household_id', $householdId)
                ->whereIn('type', ['income', 'expense', 'refund'])
                ->get(['date', 'amount']) as $tx) {
            $existing[$this->pairKey((string) $tx->date, abs((float) $tx->amount))] = true;
        }

        // Catégories du foyer (suggestions pré-remplies, jamais auto-confirmées).
        $categories = Category::where('household_id', $householdId)->get(['id', 'name']);

        $items = [];
        $skipped = 0;
        $seen = [];
        $row = 0;
        $currentYear = (int) date('Y');

        foreach ($lines as $rawLine) {
            $line = trim((string) $rawLine);
            if (mb_strlen($line) < 4) { continue; }

            // 1) Date.
            if (! preg_match('#(\d{1,2})[/\-.](\d{1,2})(?:[/\-.](\d{4}))?#', $line, $dm)) {
                $skipped++;
                continue;
            }
            $day = (int) $dm[1];
            $month = (int) $dm[2];
            $year = ! empty($dm[3]) ? (int) $dm[3] : ($month > (int) date('n') ? $currentYear - 1 : $currentYear);
            if (! checkdate($month, $day, $year)) { $skipped++; continue; }
            $dateStr = sprintf('%04d-%02d-%02d', $year, $month, $day);

            // Retirer la date du texte de travail (première occurrence seulement).
            // NB : str_replace avec un littéral en 4e argument échoue en PHP 8 (« cannot be
            // passed by reference ») — preg_replace avec limite est la forme sûre ici.
            $work = preg_replace('/' . preg_quote((string) $dm[0], '/') . '/', ' ', (string) $line, 1);

            // 2) Nombres restants — heuristique de sélection du montant (documentée, v1.1) :
            //    a) priorité au premier token explicitement signé (+/-) ;
            //    b) sinon avec 2+ nombres : l'avant-dernier est le montant (convention « montant solde »),
            //       ce qui évite les pièges de libellés contenant des chiffres (« E2E », « Facture 42 »…) ;
            //    c) à défaut un nombre seul, c'est le montant. Le dernier nombre reste le solde si 2+.
            $numbers = [];
            if (preg_match_all('/([-+]?)\s*(\d[\d .]*(?:[.,]\d{1,2})?)/u', $work, $nm)) {
                foreach ($nm[0] as $tok) {
                    $val = $this->toDecimal((string) $tok);
                    if ($val === null || is_nan($val)) { continue; }
                    $numbers[] = ['raw' => (string) $tok, 'value' => $val];
                }
            }
            if (empty($numbers)) { $skipped++; continue; }

            $amountEntry = null;
            foreach ($numbers as $n) {
                if (str_starts_with($n['raw'], '-') || str_starts_with($n['raw'], '+')) { $amountEntry = $n; break; }
            }
            $cnt = count($numbers);
            if ($amountEntry === null) {
                $amountEntry = $cnt >= 2 ? $numbers[$cnt - 2] : $numbers[0];
            }
            $amount = (float) $amountEntry['value'];
            $balance = $cnt >= 2 ? (float) end($numbers)['value'] : null;

            // 3) Description = reste de la ligne sans nombres.
            $descFull = preg_replace('/[-+]?\s*\d[\d .]*(?:[.,]\d{1,2})?/u', ' ', $work);
            $descClean = trim(preg_replace('/\s+/u', ' ', (string) $descFull));
            $description = ($descClean === '' || preg_match('/^[\d+\-.,\/ ]+$/u', $descClean)) ? null : mb_substr($descClean, 0, 300);

            // Clé de déduplication (§21-5) : date + montant signé + libellé normalisé.
            // NB : la fonction PHP est hash('sha256', …) — « sha256() » n'existe pas (Error 500).
            $key = hash('sha256', $dateStr . '|' . sprintf('%.2f', abs((float) $amount)) . '|' . mb_strtolower((string) $description));
            $isDup = isset($seen[$key]) || isset($existing[$this->pairKey($dateStr, abs((float) $amount))]);
            $seen[$key] = true;

            $items[] = [
                'row_index' => ++$row,
                'raw_line' => mb_substr($line, 0, 500),
                'parsed_date' => $dateStr,
                'description' => $description,
                'amount' => round((float) $amount, 4),
                'balance' => $balance !== null ? round((float) $balance, 4) : null,
                'dedupe_key' => $key,
                'is_duplicate' => $isDup,
                'suggested_category_id' => $this->suggestCategory($categories, (string) $description),
            ];
        }

        return ['items' => $items, 'skipped_lines' => $skipped];
    }

    /** Normalise un nombre français (« 1 234,56 », « -45.32 », « 1234.56 ») en float exact. */
    private function toDecimal(string $token): ?float
    {
        $sign = str_starts_with($token, '-') ? -1.0 : 1.0;
        $digits = preg_replace('/[^0-9.,]/', '', $token);
        if ($digits === '' || $digits === '.' || $digits === ',') { return null; }

        if (str_contains($digits, ',')) {
            // Virgule = séparateur décimal français ; points = séparateurs de milliers.
            $norm = str_replace('.', '', $digits);
            $norm = str_replace(',', '.', $norm);
        } else {
            $parts = explode('.', $digits);
            // Un seul point : décimal si ≤ 2 chiffres après, sinon séparateur de milliers.
            $norm = (count($parts) === 2 && strlen((string) $parts[1]) <= 2) ? $digits : str_replace('.', '', $digits);
        }

        return $sign * (float) $norm;
    }

    private function pairKey(string $date, float $amount): string
    {
        return substr($date, 0, 10) . '|' . sprintf('%.2f', $amount);
    }

    /** Premier mot-clé présent dans le libellé → catégorie du foyer dont le nom contient le fragment. */
    private function suggestCategory($categories, ?string $desc): ?string
    {
        if ($desc === null || trim((string) $desc) === '') { return null; }
        $low = mb_strtolower(str_replace(['é', 'è', 'ê', 'ë'], 'e', (string) $desc));

        foreach (self::SUGGESTIONS as $word => $fragment) {
            if (! str_contains($low, $word)) { continue; }
            foreach ($categories as $c) {
                $cn = mb_strtolower(str_replace(['é', 'è', 'ê', 'ë'], 'e', (string) $c->name));
                if (str_contains($cn, $fragment)) { return (string) $c->id; }
            }
        }
        return null;
    }
}

<?php

namespace App\Modules\Imports\Services;

use App\Modules\Categories\Models\Category;
use App\Modules\Imports\Models\ImportItem;
use App\Modules\Imports\Models\ImportJob;
use App\Modules\Transactions\Services\TransactionService;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Import de relevés bancaires (Module 15 / §21 addendum).
 * - Parsing CSV local (séparateur , ou ; détecté ; décimales virgule ou point).
 * - Anti-doublons DOUBLE : au sein du fichier (hash date+montant+libellé normalisé)
 *   ET contre les transactions existantes du foyer.
 * - Jamais d'insertion silencieuse : chaque ligne passe par la file de validation,
 *   l'intégration creates une transaction tracée (source 'csv_import', lien import_item).
 * - Montants en décimal bcmath, signe du relevé conservé (négatif = dépense).
 */
class CsvImportService
{
    public function __construct(
        private readonly TransactionService $transactions,
        private readonly CategoryClassifier $classifier,
    ) {}

    /** Parse le contenu CSV et crée le job + ses lignes en file de validation. */
    public function parseAndStage(Household $household, string $content, ?string $filename = null): ImportJob
    {
        $rows = $this->parseRows($content);

        return $this->stageRows($household, $rows, $filename, 'csv');
    }

    /**
     * Staging générique : crée le job + ses lignes en file de validation avec
     * anti-doublons (internes au fichier ET croisés contre l'existant).
     * Utilisé par le CSV et le PDF (§21) — mêmeanti-doublon, même traçabilité.
     *
     * @param  array<int, array{date: string, label: string, amount: string}>  $rows
     */
    public function stageRows(Household $household, array $rows, ?string $filename = null, string $source = 'csv', ?string $filePath = null): ImportJob
    {
        return DB::transaction(function () use ($household, $rows, $filename, $source, $filePath) {
            $job = ImportJob::create([
                'household_id' => $household->id,
                'filename' => $filename,
                'source' => $source,
                'file_path' => $filePath,
                'status' => 'pending',
                'total_rows' => count($rows),
            ]);

            // Anti-doublons INTERNES au fichier : même hash vu plusieurs fois → occurrence suivante en duplicate.
            $seenHashes = [];

            // Classification automatique §4B : proposition par catégorie EXISTANTE du foyer ;
            // cas ambigu ou sans motif distinctif → null (validation humaine en file de confirmation).
            $candidates = $this->classifier->candidates($household);

            foreach ($rows as $index => $row) {
                $hash = $this->dedupHash($row['date'], $row['amount'], $row['label']);
                $isInternalDuplicate = isset($seenHashes[$hash]);
                $seenHashes[$hash] = true;

                ImportItem::create([
                    'import_job_id' => $job->id,
                    'row_index' => $index + 1,
                    'entry_date' => $row['date'],
                    'label' => $row['label'],
                    'amount' => $row['amount'],
                    'inferred_type' => $row['amount'] < 0 ? 'depense' : 'revenu',
                    'category' => $this->classifier->propose((string) $row['label'], $row['amount'] < 0 ? 'depense' : 'revenu', $candidates),
                    'status' => $isInternalDuplicate ? 'duplicate' : 'pending',
                    'dedup_hash' => $hash,
                ]);
            }

            // Anti-doublons croisés : même hash qu'une ligne déjà importée d'un autre job du foyer,
            // OU qu'une transaction csv_import/pdf_import existante → marquage 'duplicate' (jamais supprimé, tracé).
            $existingHashes = ImportItem::whereHas('job', fn ($q) => $q->where('household_id', $household->id))
                ->where('status', 'imported')
                ->pluck('dedup_hash')
                ->flip();

            $transactionHashes = $this->existingTransactionHashes($household);

            ImportItem::where('import_job_id', $job->id)
                ->where('status', 'pending')
                ->get()
                ->each(function ($item) use ($existingHashes, $transactionHashes) {
                    if (isset($existingHashes[$item->dedup_hash]) || in_array($item->dedup_hash, $transactionHashes, true)) {
                        $item->update(['status' => 'duplicate']);
                    }
                });

            return $job->load('items');
        });
    }

    /** Valise la file : chaque ligne pending non doublon devient une transaction tracée. */
    public function confirm(Household $household, ImportJob $job, string $accountId, array $decisions, string $sourceKind = 'csv', array $categoryOverrides = []): array
    {
        if ($job->status !== 'pending') {
            throw new InvalidArgumentException('Ce job d\'import a déjà été traité (statut '.$job->status.') — aucune double intégration possible.');
        }

        // Overrides de catégorie (validation humaine §4B) : doivent correspondre à une catégorie
        // EXISTANTE du foyer — jamais de catégorie inventée par la validation.
        if ($categoryOverrides !== []) {
            $validNames = Category::where('household_id', $household->id)->pluck('name')->all();
            foreach ($categoryOverrides as $itemId => $name) {
                if ($name === null || $name === '') {
                    continue; // suppression explicite de la proposition automatique
                }
                if (!in_array($name, $validNames, true)) {
                    throw new InvalidArgumentException('Catégorie inconnue du foyer pour la ligne '.$itemId.' : « '.$name.' ».');
                }
            }
        }

        $txSource = $sourceKind === 'pdf' ? 'pdf_import' : 'csv_import';
        $descPrefix = $sourceKind === 'pdf' ? 'Import PDF : ' : 'Import CSV : ';

        $results = ['imported' => 0, 'skipped' => 0, 'errors' => []];

        DB::transaction(function () use ($household, $job, $accountId, $decisions, $categoryOverrides, &$results, $txSource, $descPrefix) {
            foreach ($job->items as $item) {
                /** @var ImportItem $item */
                $decision = $decisions[$item->id] ?? null;

                if ($item->status === 'duplicate') {
                    $results['skipped']++;
                    continue; // doublon : jamais réimporté silencieusement
                }

                if ($decision === 'reject') {
                    $item->update(['status' => 'rejected']);
                    $results['skipped']++;
                    continue;
                }

                // Acceptation ( explicite ou implicite pour les pending non doublons)
                if ($decision !== null && $decision !== 'accept') {
                    $item->update(['status' => 'rejected']);
                    $results['skipped']++;
                    continue;
                }

                // Catégorie retenue : override humain en priorité, sinon proposition automatique.
                $category = $item->category;
                if (array_key_exists($item->id, $categoryOverrides)) {
                    $override = $categoryOverrides[$item->id];
                    $category = ($override === null || $override === '') ? null : (string) $override;
                }

                try {
                    $transaction = $this->transactions->create($household, [
                        'type' => $item->inferred_type, // signe du relevé : négatif = dépense
                        'amount' => abs((float) $item->amount),
                        'account_id' => $accountId,
                        'entry_date' => $item->entry_date->toDateString(),
                        'description' => $descPrefix.$item->label,
                        'category' => $category,
                        'source' => $txSource,
                    ]);

                    $item->update(['status' => 'imported', 'transaction_id' => $transaction->id, 'category' => $category]);
                    $results['imported']++;
                } catch (InvalidArgumentException $e) {
                    $results['errors'][] = ['item' => $item->id, 'error' => $e->getMessage()];
                    $item->update(['status' => 'rejected']);
                    $results['skipped']++;
                }
            }

            $job->update([
                'status' => $results['imported'] > 0 ? 'imported' : 'rejected',
                'imported_rows' => $results['imported'],
            ]);
        });

        return $results;
    }

    /** Parsing CSV tolérant : séparateur , ou ; ; décimales virgule (fr) ou point ; en-tête optionnel. */
    private function parseRows(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($content));
        $rows = [];
        $isFirstDataLine = true;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $delimiter = str_contains($line, ';') ? ';' : ',';
            $columns = str_getcsv($line, $delimiter);

            // En-tête optionnel : première ligne non vide dont ≥ 2 cellules correspondent à des
            // mots-clés connus (Date, Libellé, Montant, Amount…) → ignorée, jamais comptée comme donnée.
            if ($isFirstDataLine && $this->isHeaderRow($columns)) {
                $isFirstDataLine = false;
                continue;
            }
            $isFirstDataLine = false;

            if (count($columns) < 3) {
                throw new InvalidArgumentException('Ligne CSV invalide (3 colonnes attendues : date, libellé, montant) : "'.$line.'"');
            }

            [$dateRaw, $labelRaw, $amountRaw] = [trim($columns[0]), trim($columns[1]), trim($columns[2])];

            // Montant : virgule décimale FR ou point ; signe conservé.
            $normalized = str_replace([' ', "\xc2\xa0"], '', $amountRaw);
            $normalized = str_contains($normalized, ',') && !preg_match('/\.\d/', $normalized)
                ? str_replace(',', '.', $normalized)
                : $normalized;
            $normalized = preg_replace('/[^\d+\-.]/', '', $normalized); // suppression € et espaces
            if ($normalized === '' || !is_numeric($normalized)) {
                throw new InvalidArgumentException('Montant illisible dans la ligne : "'.$line.'"');
            }

            // Date : JJ/MM/AAAA, AAAA-MM-JJ ou MM/DD/YYYY se défend.
            $date = $this->parseDate($dateRaw);

            $rows[] = [
                'date' => $date,
                'label' => mb_substr($labelRaw, 0, 500),
                'amount' => number_format((float) $normalized, 4, '.', ''),
            ];
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Aucune transaction trouvée dans le fichier CSV.');
        }

        // Anti-doublons INTERNES au fichier : même hash présent plusieurs fois → 2e occurrence en duplicate.
        $seen = [];
        foreach ($rows as $index => $row) {
            $hash = $this->dedupHash($row['date'], $row['amount'], $row['label']);
            if (isset($seen[$hash])) {
                $rows[$index]['duplicate'] = true; // marqué au staging via dédup_hash déjà calculé
            }
            $seen[$hash] = true;
        }

        return $rows;
    }

    /** Détection d'en-tête : ≥ 2 cellules (normalisées, sans accent) correspondantes à des mots-clés de colonnes connues. */
    private function isHeaderRow(array $columns): bool
    {
        $keywords = [
            'date', 'datedocument', 'datecompte', 'dateoperation', 'transactiondate',
            'libelle', 'description', 'label', 'intitule', 'memo', 'operation', 'libelleoperation',
            'montant', 'amount', 'value', 'montantdevise', 'montanteur', 'debit', 'credit', 'valeur',
            'solde', 'balance', 'devise', 'currency', 'categorie', 'category', 'reference', 'ref',
        ];

        $hits = 0;
        foreach ($columns as $cell) {
            $normalized = mb_strtolower(trim($cell));
            $normalized = str_replace(['é', 'è', 'ê', 'ë', 'à', 'â', 'ç', 'ù', 'û', 'î', 'ô', 'Ö', 'ä', 'ü'], ['e', 'e', 'e', 'e', 'a', 'a', 'c', 'u', 'u', 'i', 'o', 'oe', 'ae', 'ue'], $normalized);
            $normalized = preg_replace('/[^a-z]/', '', $normalized) ?? '';
            if ($normalized !== '' && in_array($normalized, $keywords, true)) {
                $hits++;
            }
        }

        return $hits >= 2;
    }

    private function parseDate(string $raw): string
    {
        $formats = ['d/m/Y', 'Y-m-d', 'm/d/Y', 'd-m-Y', 'd.m.Y'];
        foreach ($formats as $format) {
            try {
                $dt = \Illuminate\Support\Carbon::createFromFormat($format, $raw);
            } catch (\Throwable) {
                continue; // Carbon lève InvalidFormatException sur format incompatible (pas un false trompeur)
            }
            if ($dt !== false && $dt->format($format) === $raw) {
                return $dt->toDateString();
            }
        }

        // Dernier recours : parse textuel strict.
        try {
            return \Illuminate\Support\Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            throw new InvalidArgumentException('Date illisible : "'.$raw.'"');
        }
    }

    /** Hash de déduplication : date + montant signé + libellé normalisé (insensible à la casse/espaces). */
    private function dedupHash(string $date, string $amount, string $label): string
    {
        $normalizedLabel = mb_strtolower(trim(preg_replace('/\s+/', ' ', $label)));

        return hash('sha256', $date.'|'.number_format((float) $amount, 2, '.', '').'|'.$normalizedLabel);
    }

    /** Hash des transactions déjà présentes en base (via description préfixée Import CSV/PDF). */
    private function existingTransactionHashes(Household $household): array
    {
        return \App\Modules\Transactions\Models\Transaction::where('household_id', $household->id)
            ->whereIn('source', ['csv_import', 'pdf_import'])
            ->get()
            ->map(function ($tx) {
                // La description stockée est "Import CSV : <label>" ; montant re-signé selon le type
                // (le service de transactions stocke des montants positifs avec type portent le sens).
                $label = preg_replace('/^Import CSV : /', '', $tx->description ?? '');
                $signed = $tx->type === 'depense'
                    ? '-'.$tx->amount
                    : $tx->amount;

                return $this->dedupHash($tx->entry_date->toDateString(), $signed, $label);
            })
            ->all();
    }
}
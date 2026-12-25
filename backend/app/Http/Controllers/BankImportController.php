<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\BankImportFile;
use App\Models\BankImportItem;
use App\Services\PdfStatementParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BankImportController extends Controller
{
    public function __construct(private PdfStatementParser $parser)
    {
    }

    private function resolveHousehold(Request $request): string
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403,
            'Accès refusé à ce foyer.'
        );
        return (string) $hid;
    }

    /** Dépôt d'un relevé PDF : extraction locale + mise en file de validation (§21). */
    public function uploadPdf(Request $request)
    {
        $hid = $this->resolveHousehold($request);

        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'account_id' => ['required', 'uuid'],
        ], [
            'file.mimes' => 'Seuls les fichiers PDF sont acceptés.',
            'file.max' => 'Fichier trop volumineux (20 Mo maximum).',
        ]);

        $account = Account::where('id', $data['account_id'])->where('household_id', $hid)->first();
        abort_unless($account !== null, 403, 'Le compte choisi n’appartient pas à ce foyer.');

        $file = $request->file('file');
        $dir = storage_path('app/private/imports/' . $hid);
        if (! is_dir($dir)) { mkdir($dir, 0770, true); }
        $stored = 'import-' . Str::uuid()->toString() . '.pdf';
        $file->move($dir, $stored);
        $absolute = $dir . '/' . $stored;

        try {
            $text = $this->parser->extractText($absolute);
            $parsed = $this->parser->parse($text, $hid);
        } catch (\RuntimeException $e) {
            @unlink($absolute);
            return response()->json(['message' => 'Import impossible : ' . $e->getMessage()], 503);
        }

        $summary = DB::transaction(function () use ($hid, $file, $account, $parsed, $stored) {
            $importFile = BankImportFile::create([
                'household_id' => $hid,
                'filename' => mb_substr((string) $file->getClientOriginalName(), 0, 255),
                'source_type' => 'pdf',
                'storage_path' => $stored,
                'account_id' => $account->id,
                'status' => 'pending',
            ]);

            foreach ($parsed['items'] as $row) {
                BankImportItem::create($row + ['import_file_id' => $importFile->id]);
            }

            $importFile->update(['items_total' => count($parsed['items'])]);
            return $importFile;
        });

        return response()->json([
            'import_id' => (int) $summary->id,
            'filename' => $summary->filename,
            'items_detected' => (int) $summary->items_total,
            'skipped_lines' => (int) ($parsed['skipped_lines'] ?? 0),
            'duplicates_flagged' => count(array_filter($parsed['items'], fn ($i) => (bool) $i['is_duplicate'])),
            'needs_review' => count($parsed['items']),
            'message' => 'Relevé déposé : chaque opération détectée attend votre validation dans la file.',
        ], 201);
    }

    /** Liste des imports du foyer (historique + compteurs). */
    public function index(Request $request)
    {
        $hid = $this->resolveHousehold($request);
        return response()->json(['imports' => BankImportFile::where('household_id', $hid)->orderByDesc('id')->limit(20)->get()]);
    }

    /** File de validation d'un import (tri par numéro de ligne). */
    public function items(Request $request, BankImportFile $file)
    {
        $hid = $this->resolveHousehold($request);
        abort_unless((string) $file->household_id === $hid, 403);

        $catNames = \App\Models\Category::where('household_id', $hid)->pluck('name', 'id')->all();
        $items = $file->items()->orderBy('row_index')->get()->map(function (BankImportItem $i) use ($catNames) {
            return [
                'id' => (int) $i->id,
                'row_index' => (int) $i->row_index,
                'raw_line' => $i->raw_line,
                'parsed_date' => $i->parsed_date?->toDateString(),
                'description' => $i->description,
                'amount' => $i->amount !== null ? (string) $i->amount : null,
                'balance' => $i->balance !== null ? (string) $i->balance : null,
                'is_duplicate' => (bool) $i->is_duplicate,
                'direction' => $i->direction,
                'suggested_category_id' => $i->suggested_category_id,
                'suggested_category_name' => $catNames[$i->suggested_category_id] ?? null,
                'decision' => $i->decision,
            ];
        });

        return response()->json(['import' => $file, 'items' => $items]);
    }

    /** Validation humaine : accept → transaction tracée et comptabilisée ; reject → marquée. */
    public function decide(Request $request, BankImportItem $item)
    {
        $hid = $this->resolveHousehold($request);
        abort_unless((string) $item->file->household_id === $hid, 403);

        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'category_id' => ['nullable', 'uuid'],
            // Bascule manuelle du sens (§21-4) — prioritaire sur la détection.
            'direction' => ['nullable', 'in:income,expense'],
        ], [
            'decision.in' => 'Décision invalide (accepted ou rejected).',
        ]);

        if ($item->transaction_id !== null) {
            return response()->json(['message' => 'Cette opération a déjà été validée.'], 409);
        }

        if ($data['decision'] === 'rejected') {
            $item->update(['decision' => 'rejected', 'reviewed_at' => now()]);
            $this->refreshCounters((int) $item->import_file_id);
            return response()->json(['decision' => 'rejected']);
        }

        // Acceptation : préconditions strictes (§21-4 jamais d'insertion silencieuse, §21-5 anti-doublon).
        if ($item->parsed_date === null || $item->amount === null) {
            return response()->json(['message' => 'Ligne non exploitable : date ou montant illisible.'], 422);
        }
        // §21-5 (assoupli le 25/12/2026) : les doublons ne sont PLUS bloqués automatiquement.
        // L'indicateur is_duplicate reste une simple alerte visuelle ; la décision appartient
        // toujours à l'utilisateur, qui peut accepter une opération jugée similaire à une autre.
        $duplicateAcknowledged = (bool) $item->is_duplicate;

        $file = $item->file;
        $household = \App\Models\Household::findOrFail($hid);
        $account = Account::where('id', (string) $file?->account_id)->where('household_id', $hid)->first()
            ?? Account::where('household_id', $hid)->orderBy('id')->first();
        abort_unless($account !== null, 422, 'Aucun compte disponible pour rattacher cette opération.');

        $categoryId = $data['category_id'] ?? $item->suggested_category_id;
        if ($categoryId !== null) {
            abort_unless(\App\Models\Category::where('id', (string) $categoryId)->where('household_id', $hid)->exists(), 403);
        }

        $amount = (float) $item->amount;
        // Sens effectif : choix explicite de l'utilisateur > sens détecté à l'import
        // (delta de solde / mots-clés) > signe du montant (rétrocompat).
        $type = $data['direction'] ?? ($item->direction ?? null) ?? (($amount < 0) ? 'expense' : 'income');
        $date = $item->parsed_date->toDateString();
        $description = (string) ($item->description ?? 'Import bancaire');

        DB::transaction(function () use ($item, $file, $household, $account, $categoryId, $amount, $type, $date, $description) {
            // Écriture comptable via le service éprouvé (même chemin que payOccurrence).
            $journal = app(\App\Services\TransactionService::class)->record($household, [
                'type' => $type,
                'date' => $date,
                'amount' => abs($amount),
                'description' => $description,
                'account_from_id' => $type === 'expense' ? (string) $account->id : null,
                'account_to_id' => $type === 'income' ? (string) $account->id : null,
            ]);
            $firstLineId = \App\Models\JournalLine::where('journal_id', $journal->id)->orderBy('id')->value('id');

            $tx = $household->transactions()->create([
                'date' => $date,
                'type' => $type,
                'amount' => abs($amount),
                'description' => $description,
                'category_id' => $categoryId,
                'account_id_from' => $type === 'expense' ? (string) $account->id : null,
                'account_id_to' => $type === 'income' ? (string) $account->id : null,
                'journal_line_id' => $firstLineId,
                'status' => 'posted',
                'source' => 'pdf_import',
                // UNIQUE(source, external_ref) : une double acceptation est physiquement impossible.
                'external_ref' => 'import:' . $file->id . ':' . $item->id,
                'created_by' => Auth::id(),
            ]);

            $item->update([
                'decision' => 'accepted',
                'transaction_id' => (int) $tx->id,
                'direction' => $type, // traçabilité du sens retenu
                'reviewed_at' => now(),
            ]);
        });

        $this->refreshCounters((int) $file->id);
        return response()->json([
            'decision' => 'accepted',
            'transaction_created' => true,
            // Traçabilité : l'opération était-elle signalée comme similaire à une autre ?
            // (simple alerte — jamais bloquante, décision laissée à l'utilisateur)
            'flagged_as_duplicate' => $duplicateAcknowledged,
        ]);
    }

    /**
     * Suppression d'un relevé : lignes de validation + écritures comptables liées
     * (uniquement celles créées par cet import, via external_ref) + PDF physique.
     * Rien n'est supprimé hors du périmètre strict de l'import.
     */
    public function destroy(Request $request, BankImportFile $file)
    {
        $hid = $this->resolveHousehold($request);
        abort_unless((string) $file->household_id === $hid, 403, 'Relevé hors foyer.');

        // Attributs lus AVANT la suppression (le modèle sera effacé par la suite).
        $filename = (string) $file->filename;
        $storagePath = $file->storage_path;

        $result = DB::transaction(function () use ($file, $hid, $storagePath) {
            // Opérations acceptées → transactions à dissocier (journalisation comprise).
            $acceptedTxIds = BankImportItem::where('import_file_id', $file->id)
                ->where('decision', 'accepted')
                ->whereNotNull('transaction_id')
                ->pluck('transaction_id')->all();

            $removedTx = 0;
            if ($acceptedTxIds !== []) {
                // On ne supprime que les transactions issues de CET import (double garde :
                // id + préfixe external_ref) — jamais une transaction saisie à la main.
                $txs = \App\Models\Transaction::whereIn('id', $acceptedTxIds)
                    ->where('household_id', $hid)
                    ->where('source', 'pdf_import')
                    ->where('external_ref', 'like', 'import:' . $file->id . ':%')
                    ->get();

                foreach ($txs as $tx) {
                    $this->purgeJournalOf($tx);
                    $tx->delete();
                    $removedTx++;
                }
            }

            $items = BankImportItem::where('import_file_id', $file->id)->count();
            BankImportItem::where('import_file_id', $file->id)->get()->each(fn ($i) => $i->delete());
            $file->delete(); // FK items cascadeOnDelete : filet de sécurité.

            // Nettoyage du disque (au-delà de la base).
            if ($storagePath) {
                $absolute = storage_path('app/private/imports/' . $hid . '/' . basename($storagePath));
                if (is_file($absolute)) { @unlink($absolute); }
            }

            return ['removed_transactions' => $removedTx, 'removed_items' => $items];
        });

        return response()->json([
            'message' => sprintf(
                'Relevé « %s » supprimé (%d opération(s), %d écriture(s) comptable(s) annulée(s)).',
                $filename, $result['removed_items'], $result['removed_transactions']
            ),
        ]);
    }

    /**
     * Dissocie une transaction de son journal : la ligne pointée par la transaction
     * mène au journal (chaque acceptation d'import crée SON propre journal via
     * TransactionService::record, donc mapping 1:1 — pas de partage possible).
     */
    private function purgeJournalOf(\App\Models\Transaction $tx): void
    {
        if ($tx->journal_line_id === null) { return; }

        $line = \App\Models\JournalLine::find((string) $tx->journal_line_id);
        if ($line === null) { return; }

        $journalId = (int) $line->journal_id;
        \App\Models\JournalLine::where('journal_id', $journalId)->delete();
        \App\Models\Journal::where('id', $journalId)
            ->where('household_id', $tx->household_id)->delete();
    }

    /** Compteurs du fichier + statut processed quand plus rien n'attend. */
    private function refreshCounters(int $fileId): void
    {
        $f = BankImportFile::find($fileId);
        if ($f === null) { return; }

        $total = $f->items()->count();
        $pend = $f->items()->where('decision', 'pending')->count();
        $f->update([
            'items_total' => $total,
            'items_accepted' => $f->items()->where('decision', 'accepted')->count(),
            'items_rejected' => $f->items()->where('decision', 'rejected')->count(),
            'status' => ($pend === 0 && $total > 0) ? 'processed' : 'pending',
        ]);
    }
}

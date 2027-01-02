<?php

namespace App\Modules\Imports\Services;

use App\Modules\Imports\Models\ImportJob;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Extraction locale des transactions depuis un relevé bancaire PDF (§21 addendum).
 * - Traitement 100 % local via pdftotext (poppler) — aucun envoi vers service cloud.
 * - Heuristique v1 documentée : date en tête de ligne, montant en queue ;
 *   si deux nombres en queue, le DERNIER est le solde et l'AVANT-DERNIER le montant
 *   (convention relevés FR) ; les tokens signés +/- ont priorité.
 * - OCR local uniquement si le PDF est scanné : non couvert en v1 (signalé honnêtement).
 */
class PdfStatementParser
{
    private string $pdftotext;

    public function __construct()
    {
        $this->pdftotext = (string) config('imports.pdftotext', '/home/hermes/mamba/envs/nexus/bin/pdftotext');
    }

    /**
     * Extrait les lignes de transactions d'un fichier PDF.
     * @return array<int, array{date: string, label: string, amount: string}>
     */
    public function extract(string $pdfPath): array
    {
        if (!is_file($pdfPath) || !str_ends_with(strtolower($pdfPath), '.pdf')) {
            throw new InvalidArgumentException('Fichier PDF introuvable ou invalide.');
        }

        $text = @exec(escapeshellarg($this->pdftotext).' -layout '.escapeshellarg($pdfPath).' - 2>/dev/null');
        if ($text === null || $text === '' || str_starts_with($text, 'Command')) {
            // Repli : exec peut échouer silencieusement ; on retente via shell.
            $text = shell_exec(escapeshellarg($this->pdftotext).' -layout '.escapeshellarg($pdfPath).' - 2>/dev/null');
        }
        if ($text === null || trim($text) === '') {
            throw new InvalidArgumentException('PDF illisible ou scanné (OCR local non couvert en v1).');
        }

        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $row = $this->parseLine($line);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        if ($rows === []) {
            throw new InvalidArgumentException('Aucune transaction détectée dans ce PDF (structure non reconnue).');
        }

        return $rows;
    }

    /** Ligne de relevé : "JJ/MM/AAAA Libellé... montant [solde]". */
    private function parseLine(string $line): ?array
    {
        $line = trim($line);
        if ($line === '') {
            return null;
        }

        // Date en tête : JJ/MM/AAAA, JJ-MM-AAAA ou AAAA-MM-JJ.
        if (!preg_match('#^(\d{2}[/.-]\d{2}[/.-]\d{4}|\d{4}-\d{2}-\d{2})\s+(.*)$#u', $line, $m)) {
            return null;
        }

        $date = $this->normalizeDate($m[1]);
        if ($date === null) {
            return null;
        }

        $rest = trim($m[2]);

        // Nombres en queue : montants avec décimale virgule/point, signe optionnel.
        // On capture les tokens de montant (avec ou sans €) en fin de ligne.
        if (!preg_match_all('/([+-]?\d+(?:[.,]\d{2})?)\s*€?\s*$/u', $rest, $tailMatches, PREG_OFFSET_CAPTURE)) {
            // Pas de nombre en queue : ligne non transactionnelle (en-tête, pied de page).
            return null;
        }

        // Extraction généralisée : tous les nombres de la partie restante.
        preg_match_all('/[+-]?\d+(?:[.,]\d{2})?/', $rest, $allNumbers);
        $numbers = $allNumbers[0] ?? [];
        if ($numbers === []) {
            return null;
        }

        // Convention relevés FR : dernier nombre = solde, avant-dernier = montant.
        // Un token explicitement signé (- ou +) prime sur la convention.
        $amountToken = null;
        foreach (array_reverse($numbers) as $n) {
            if (str_starts_with($n, '-') || str_starts_with($n, '+')) {
                $amountToken = $n;
                break;
            }
        }
        if ($amountToken === null) {
            if (count($numbers) >= 2) {
                $amountToken = $numbers[count($numbers) - 2]; // avant-dernier (montant), dernier = solde
            } else {
                $amountToken = $numbers[0];
            }
        }

        $amountValue = $this->toDecimal($amountToken);
        if ($amountValue === null || $amountValue === 0.0) {
            return null;
        }

        // Libellé = texte entre la date et le premier nombre.
        $label = preg_replace('/[+-]?\d+(?:[.,]\d{2})?.*$/u', '', $rest);
        $label = trim(preg_replace('/\s+/', ' ', (string) $label));
        if ($label === '') {
            $label = 'Opération bancaire';
        }

        return [
            'date' => $date,
            'label' => mb_substr($label, 0, 500),
            'amount' => number_format($amountValue, 4, '.', ''),
        ];
    }

    private function normalizeDate(string $raw): ?string
    {
        $formats = ['d/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d'];
        foreach ($formats as $format) {
            $dt = \Illuminate\Support\Carbon::createFromFormat($format, $raw);
            if ($dt !== false && $dt->format($format) === $raw) {
                return $dt->toDateString();
            }
        }

        return null;
    }

    private function toDecimal(string $token): ?float
    {
        $normalized = str_replace([' ', "\xc2\xa0", '€'], '', $token);
        $normalized = str_contains($normalized, ',') && !str_contains($normalized, '.')
            ? str_replace(',', '.', $normalized)
            : $normalized;

        return is_numeric($normalized) ? (float) $normalized : null;
    }
}
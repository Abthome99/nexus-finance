<?php

namespace App\Modules\Imports\Services;

use App\Modules\Categories\Models\Category;
use App\Modules\Workspaces\Models\Household;

/**
 * Classification automatique des lignes d'import (§4B) :
 * - correspondance libellé ↔ catégories EXISTANTES du foyer (normalisation sans accent,
 *   stopwords bancaires filtrés, tolérance singulier/pluriel par préfixe) ;
 * - cas AMBIGU (égalité de scores, aucun motif distinctif) : AUCUNE proposition →
 *   validation humaine en file. Jamais de classification à l'aveugle.
 * - 100 % local : aucune donnée n'est envoyée vers un service externe.
 */
class CategoryClassifier
{
    private const STOPWORDS = [
        'de', 'du', 'des', 'un', 'une', 'et', 'pour', 'avec', 'en', 'au', 'aux', 'il', 'je',
        'cb', 'carte', 'carte', 'prelevement', 'prelevements', 'paiement', 'paiment',
        'virement', 'retrait', 'facture', 'ref', 'num', 'total', 'operation', 'oper',
    ];

    /**
     * Catégories du foyer, pré-tokenisées (une seule lecture en base par job).
     * @return array<int, array{category: Category, tokens: array<int, string>}>
     */
    public function candidates(Household $household): array
    {
        $out = [];
        foreach (Category::where('household_id', $household->id)->get() as $category) {
            $tokens = $this->tokens((string) $category->name);
            if ($tokens !== []) {
                $out[] = ['category' => $category, 'tokens' => $tokens];
            }
        }

        return $out;
    }

    /**
     * Propose une catégorie pour un libellé, ou null si ambigu/inconclusive
     * (dans ce cas : validation humaine en file de confirmation).
     *
     * @param  array<int, array{category: Category, tokens: array<int, string>}>  $candidates
     */
    public function propose(string $label, string $inferredType, array $candidates): ?string
    {
        $labelTokens = $this->tokens($label);
        if ($labelTokens === []) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        $ties = 0;

        foreach ($candidates as $candidate) {
            /** @var Category $category */
            $category = $candidate['category'];
            if ($category->type !== $inferredType) {
                continue; // signe du relevé : une dépense ne se classe pas dans un revenu (et inversement)
            }

            $score = 0;
            foreach ($candidate['tokens'] as $catToken) {
                foreach ($labelTokens as $labelToken) {
                    if ($catToken === $labelToken || (mb_strlen($catToken) >= 4 && (str_starts_with($labelToken, $catToken) || str_starts_with($catToken, $labelToken)))) {
                        $score += mb_strlen($catToken) >= 4 ? 2 : 1; // mot distinctif ≥ 4 caractères valued plus
                        break;
                    }
                }
            }

            if ($score === 0) {
                continue;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $category->name;
                $ties = 1;
            } elseif ($score === $bestScore) {
                $ties++; // ambiguïté : on ne tranche pas à l'aveugle
            }
        }

        return $ties === 1 ? $best : null;
    }

    /**
     * Normalisation : minuscules, sans accent, tokens ≥ 3 caractères hors stopwords.
     * @return array<int, string>
     */
    private function tokens(string $text): array
    {
        $normalized = mb_strtolower($text);
        $normalized = str_replace(
            ['é', 'è', 'ê', 'ë', 'à', 'â', 'ç', 'ù', 'û', 'î', 'ô', 'ü', 'ö', 'ä', 'œ'],
            ['e', 'e', 'e', 'e', 'a', 'a', 'c', 'u', 'u', 'i', 'o', 'u', 'oe', 'ae', 'ue'],
            $normalized
        );
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? '';
        $words = preg_split('/\s+/', trim($normalized)) ?: [];

        return array_values(array_filter(
            $words,
            fn (string $word) => mb_strlen($word) >= 3 && !in_array($word, self::STOPWORDS, true)
        ));
    }
}

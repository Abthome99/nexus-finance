<?php

namespace App\Modules\Projects\Services;

use App\Modules\Projects\Models\Project;
use App\Modules\Transactions\Models\Transaction;
use Carbon\Carbon;

/**
 * Prévisions projet (volet 9) — calculs HONNÊTES dérivés des données réelles uniquement :
 * - cadence de dépense observée (dépenses rattachées / jours écoulés depuis le début),
 * - coût final projeté = dépensé + cadence × jours restants jusqu'à la fin estimée,
 * - scénarios = HYPOTHÈSES de simulation (facteurs 0,75 / 1,00 / 1,25 sur la cadence),
 *   jamais présentées comme des données ; libellé explicite dans la réponse.
 * Sans dépenses ni point de départ : réponse « insuffisante », aucun chiffre inventé.
 */
class ProjectForecastService
{
    /** Facteurs de scénario — hypothèses documentées, pas des prédictions. */
    private const SCENARIO_FACTORS = ['optimiste' => '0.75', 'normal' => '1.00', 'pessimiste' => '1.25'];

    public function __construct(private readonly ProjectService $projects) {}

    /**
     * @return array{available: bool, reason: string|null, spent: string, elapsed_days: int|null, burn_per_day: string|null, estimated_end_date: string|null, days_remaining: int|null, projected_final_cost: string|null, scenarios: array<string, string|null>, hypotheses: string, transactions_count: int}
     */
    public function build(Project $project): array
    {
        $transactions = Transaction::query()
            ->where('household_id', $project->household_id)
            ->where('project_id', $project->id)
            ->where('type', 'depense')
            ->orderBy('entry_date')
            ->get(['entry_date', 'amount']);

        $spent = '0.0000';
        foreach ($transactions as $tx) {
            $spent = bcadd($spent, number_format((float) $tx->amount, 4, '.', ''), 4);
        }
        $spentFormatted = number_format((float) $spent, 4, '.', '');

        $start = $project->start_date?->toDateString() ?? $transactions->first()?->entry_date?->toDateString();
        if ($start === null || $transactions->isEmpty()) {
            return [
                'available'   => false,
                'reason'      => 'Aucune dépense rattachée ni date de début : prévision impossible sans inventer des chiffres.',
                'spent'       => $spentFormatted,
                'elapsed_days' => null,
                'burn_per_day' => null,
                'estimated_end_date' => null,
                'days_remaining' => null,
                'projected_final_cost' => null,
                'scenarios'    => ['optimiste' => null, 'normal' => null, 'pessimiste' => null],
                'hypotheses'   => self::HYPOTHESES_LABEL,
                'transactions_count' => $transactions->count(),
            ];
        }

        $today = now()->toDateString();
        $elapsed = max(1, Carbon::parse($start)->diffInDays(now()->startOfDay(), false) + 1);
        $burn = bcdiv($spent, (string) $elapsed, 6); // cadence par jour (échelle interne 6)

        // Fin estimée : la plus tardive entre end_date du projet et échéance de tâche non faite.
        $incompleteDue = $project->tasks()->where('status', '!=', 'fait')->whereNotNull('due_date')->get()->max('due_date');
        $candidates = array_filter([
            $project->end_date?->toDateString(),
            $incompleteDue !== null ? Carbon::parse($incompleteDue)->toDateString() : null,
        ]);
        $estimatedEnd = $candidates !== [] ? max($candidates) : null;

        if ($estimatedEnd === null) {
            return [
                'available'   => true,
                'reason'      => null,
                'spent'       => $spentFormatted,
                'elapsed_days' => $elapsed,
                'burn_per_day' => number_format((float) $burn, 2, '.', ''),
                'estimated_end_date' => null,
                'days_remaining' => null,
                'projected_final_cost' => null,
                'scenarios'    => ['optimiste' => null, 'normal' => null, 'pessimiste' => null],
                'hypotheses'   => self::HYPOTHESES_LABEL,
                'transactions_count' => $transactions->count(),
            ];
        }

        // Jours restants = du jour courant à la fin estimée (ordre TODAY → END : positif si futur).
        $daysLeft = max(0, now()->startOfDay()->diffInDays(Carbon::parse($estimatedEnd), false));
        $projectedValue = bcadd($spent, bcmul($burn, (string) $daysLeft, 6), 4);

        $scenarios = [];
        foreach (self::SCENARIO_FACTORS as $name => $factor) {
            $value = bcadd($spent, bcmul(bcmul($burn, $factor, 6), (string) $daysLeft, 6), 4);
            $scenarios[$name] = number_format((float) $value, 4, '.', '');
        }

        return [
            'available'   => true,
            'reason'      => null,
            'spent'       => $spentFormatted,
            'elapsed_days' => $elapsed,
            'burn_per_day' => number_format((float) $burn, 2, '.', ''),
            'estimated_end_date' => $estimatedEnd,
            'days_remaining' => $daysLeft,
            'projected_final_cost' => number_format((float) $projectedValue, 4, '.', ''),
            'scenarios'    => $scenarios,
            'hypotheses'   => self::HYPOTHESES_LABEL,
            'transactions_count' => $transactions->count(),
        ];
    }

    private const HYPOTHESES_LABEL = 'Scénarios = hypothèses de simulation (facteurs 0,75 / 1,00 / 1,25 appliqués à la cadence de dépense observée) — pas des données.';
}

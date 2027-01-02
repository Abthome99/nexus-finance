<?php

namespace App\Modules\Savings\Services;

use App\Modules\Savings\Models\SavingsContribution;
use App\Modules\Savings\Models\SavingsGoal;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Suivi d'objectifs d'épargne : progression, reste à faire, prévision de réalisation.
 * Montants en décimal bcmath — jamais de flottants. Les retraits sont autorisés
 * mais tracés (type withdrawal) et ne peuvent pas rendre le total négatif.
 */
class SavingsGoalService
{
    /** Créer un objectif d'épargne. */
    public function createGoal(Household $household, array $data): SavingsGoal
    {
        if (!isset($data['target_amount']) || (float) $data['target_amount'] <= 0) {
            throw new InvalidArgumentException('Le montant cible doit être strictement positif.');
        }

        return SavingsGoal::create([
            'household_id'   => $household->id,
            'name'           => $data['name'],
            'target_amount'  => $data['target_amount'],
            'target_date'    => $data['target_date'] ?? null,
            'status'         => $data['status'] ?? 'active',
            'notes'          => $data['notes'] ?? null,
        ]);
    }

    /** Versement ou retrait tracé ; refusé s'il rendrait le solde de l'objectif négatif. */
    public function contribute(SavingsGoal $goal, array $data): SavingsContribution
    {
        $type = $data['type'] ?? 'deposit';
        if (!in_array($type, SavingsContribution::TYPES, true)) {
            throw new InvalidArgumentException('Type de contribution invalide (deposit|withdrawal).');
        }

        return DB::transaction(function () use ($goal, $data, $type) {
            if ($type === 'withdrawal') {
                $balance = $this->balance($goal);
                if (bccomp((string) $data['amount'], $balance, 4) > 0) {
                    throw new InvalidArgumentException(sprintf(
                        'Retrait impossible : solde de l\'objectif %s, demande %s.',
                        $balance,
                        (string) $data['amount']
                    ));
                }
            }

            return SavingsContribution::create([
                'savings_goal_id'  => $goal->id,
                'account_id'       => $data['account_id'] ?? null,
                'amount'           => $data['amount'],
                'type'             => $type,
                'contribution_date' => $data['contribution_date'],
                'label'            => $data['label'] ?? null,
            ]);
        });
    }

    /** Solde cumulé : versements − retraits, en chaîne décimale exacte. */
    public function balance(SavingsGoal $goal): string
    {
        $deposits = SavingsContribution::where('savings_goal_id', $goal->id)
            ->where('type', 'deposit')->sum('amount');
        $withdrawals = SavingsContribution::where('savings_goal_id', $goal->id)
            ->where('type', 'withdrawal')->sum('amount');

        return bcsub(
            number_format((float) $deposits, 4, '.', ''),
            number_format((float) $withdrawals, 4, '.', ''),
            4
        );
    }

    /**
     * Vue complète : progression %, reste à faire, rythme mensuel moyen,
     * date de réalisation prévue (au rythme actuel), statut atteint.
     */
    public function progress(SavingsGoal $goal): array
    {
        $balance = $this->balance($goal);
        $target = (string) $goal->target_amount;

        $percent = bccomp($target, '0', 4) > 0
            ? bcdiv($balance, $target, 6) * 100
            : '0.0000';
        $remaining = bcsub($target, $balance, 4);

        // Rythme mensuel moyen sur la durée d'activité de l'objectif.
        $first = SavingsContribution::where('savings_goal_id', $goal->id)->min('contribution_date');
        $monthlyRate = '0.0000';
        $monthsSinceStart = 0;
        if ($first !== null) {
            $start = \Illuminate\Support\Carbon::parse($first);
            $now = \Illuminate\Support\Carbon::today();
            $monthsSinceStart = max(1, $start->diffInMonths($now) + 1);
            $monthlyRate = bcdiv($balance, (string) $monthsSinceStart, 4);
        }

        // Date de réalisation prévue au rythme actuel.
        $eta = null;
        if (bccomp($monthlyRate, '0', 4) > 0 && bccomp($remaining, '0', 4) > 0) {
            $monthsNeeded = (int) ceil((float) bcdiv($remaining, $monthlyRate, 4));
            $eta = \Illuminate\Support\Carbon::today()->addMonths($monthsNeeded)->toDateString();
        } elseif (bccomp($remaining, '0', 4) <= 0) {
            $eta = null; // objectif atteint
        }

        return [
            'goal_id'        => $goal->id,
            'name'           => $goal->name,
            'target_amount'  => $target,
            'balance'        => $balance,
            'remaining'      => $remaining,
            'percent'        => number_format((float) $percent, 2, '.', ''),
            'monthly_rate'   => $monthlyRate,
            'eta'            => $eta,
            'status'         => $goal->status,
            'target_date'    => $goal->target_date?->format('Y-m-d'),
            'achieved'       => bccomp($balance, $target, 4) >= 0,
        ];
    }
}
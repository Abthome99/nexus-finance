<?php

namespace App\Modules\Automation\Services;

use App\Modules\Accounts\Models\Account;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\AutomationRun;
use App\Modules\Automation\Models\Notification;
use App\Modules\Budgets\Models\Budget;
use App\Modules\Budgets\Services\BudgetTracker;
use App\Modules\Subscriptions\Models\SubscriptionOccurrence;
use App\Modules\Workspaces\Models\Household;
use Illuminate\Support\Carbon;

/**
 * Moteur d'automatisations (Module 18) — 4 déclencheurs, cooldown anti-spam
 * paramétrable, action par défaut = notification INTERNE (aucune donnée hors machine).
 * Journal complet des exécutions (déclenchées,cooldown, sans déclenchement).
 * Leçon du projet : idempotence via journal + cooldown ; jamais de doublon spam.
 */
class AutomationService
{
    public function __construct(private readonly BudgetTracker $budgets) {}

    /** Évalue toutes les règles actives d'un foyer ; renvoie le résumé des exécutions. */
    public function runFor(Household $household): array
    {
        $today = Carbon::today();
        $rules = AutomationRule::where('household_id', $household->id)->where('active', true)->get();

        $summary = ['evaluated' => 0, 'triggered' => 0, 'cooldown' => 0, 'no_trigger' => 0];

        foreach ($rules as $rule) {
            $summary['evaluated']++;

            // Cooldown anti-spam : dernière exécution déclenchée trop récente ?
            $lastRun = AutomationRun::where('automation_rule_id', $rule->id)
                ->where('status', 'triggered')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($lastRun !== null && $lastRun->created_at->gt(Carbon::now()->subMinutes((int) $rule->cooldown_minutes))) {
                AutomationRun::create([
                    'automation_rule_id' => $rule->id,
                    'run_date' => $today->toDateString(),
                    'status' => 'skipped_cooldown',
                    'details' => ['last_triggered' => $lastRun->created_at->toIso8601String()],
                ]);
                $summary['cooldown']++;
                continue;
            }

            $triggered = $this->evaluate($rule, $household);

            if ($triggered !== null) {
                Notification::create([
                    'household_id' => $household->id,
                    'title' => $rule->name,
                    'message' => $triggered['message'],
                    'level' => $triggered['level'] ?? 'warning',
                ]);

                AutomationRun::create([
                    'automation_rule_id' => $rule->id,
                    'run_date' => $today->toDateString(),
                    'status' => 'triggered',
                    'details' => $triggered,
                ]);
                $summary['triggered']++;
            } else {
                AutomationRun::create([
                    'automation_rule_id' => $rule->id,
                    'run_date' => $today->toDateString(),
                    'status' => 'no_trigger',
                ]);
                $summary['no_trigger']++;
            }
        }

        return $summary;
    }

    /** Évaluation d'une règle : null = pas de déclenchement. */
    private function evaluate(AutomationRule $rule, Household $household): ?array
    {
        $params = $rule->params ?? [];

        return match ($rule->trigger) {
            'balance_below' => $this->checkBalance($rule, $household, $params, below: true),
            'balance_above' => $this->checkBalance($rule, $household, $params, below: false),
            'budget_percent_exceeded' => $this->checkBudget($rule, $household, $params),
            'due_date_within_days' => $this->checkDueDates($rule, $household, $params),
            default => null,
        };
    }

    private function checkBalance(AutomationRule $rule, Household $household, array $params, bool $below): ?array
    {
        $threshold = (float) ($params['threshold'] ?? 0);
        $accountType = $params['account_type'] ?? null;

        $query = Account::where('household_id', $household->id);
        if ($accountType !== null) {
            $query->where('type', $accountType);
        }

        foreach ($query->get() as $account) {
            $balance = app(\App\Modules\Reports\Services\DashboardService::class)->accountBalancePublic($account);
            $thresholdStr = number_format($threshold, 4, '.', '');

            if ($below && bccomp((string) $balance, $thresholdStr, 4) < 0) {
                return [
                    'message' => sprintf('Solde du compte « %s » : %s € sous le seuil de %s €.', $account->name, $balance, $thresholdStr),
                    'level' => 'warning',
                    'account_id' => $account->id,
                ];
            }

            if (!$below && bccomp((string) $balance, $thresholdStr, 4) > 0) {
                return [
                    'message' => sprintf('Solde du compte « %s » : %s € au-dessus du seuil de %s €.', $account->name, $balance, $thresholdStr),
                    'level' => 'info',
                    'account_id' => $account->id,
                ];
            }
        }

        return null;
    }

    private function checkBudget(AutomationRule $rule, Household $household, array $params): ?array
    {
        $threshold = (float) ($params['percent'] ?? 90);
        $today = Carbon::today();

        $budgets = Budget::where('household_id', $household->id)
            ->where('period_start', '<=', $today->toDateString())
            ->where('period_end', '>=', $today->toDateString())
            ->get();

        foreach ($budgets as $budget) {
            $tracked = $this->budgets->track($budget);
            if ($tracked['alert'] !== null && $tracked['alert'] !== 'seuil_50' && $tracked['alert'] !== 'seuil_75') {
                // Seuils 90/dépassement seulement (configurables via params['min_alert']).
                $minAlert = $params['min_alert'] ?? 'seuil_90';
                if (in_array($tracked['alert'], ['depassé', 'seuil_90'], true) || $tracked['alert'] === $minAlert) {
                    return [
                        'message' => sprintf('Budget « %s » : %s%% consommé (alerte : %s).', $budget->name, $tracked['percent'], $tracked['alert']),
                        'level' => $tracked['alert'] === 'depassé' ? 'danger' : 'warning',
                        'budget_id' => $budget->id,
                    ];
                }
            }
        }

        return null;
    }

    private function checkDueDates(AutomationRule $rule, Household $household, array $params): ?array
    {
        $days = (int) ($params['days'] ?? 3);
        $until = Carbon::today()->addDays($days)->toDateString();

        $occurrence = SubscriptionOccurrence::whereHas('subscription', function ($q) use ($household) {
                $q->where('household_id', $household->id)->where('status', 'active');
            })
            ->whereIn('status', ['planned', 'overdue'])
            ->whereBetween('due_date', [Carbon::today()->toDateString(), $until])
            ->orderBy('due_date')
            ->first();

        if ($occurrence === null) {
            return null;
        }

        return [
            'message' => sprintf('Échéance « %s » de %s € prévue le %s (sous %d jours).',
                $occurrence->subscription->name,
                $occurrence->amount,
                $occurrence->due_date?->format('d/m/Y'),
                $days
            ),
            'level' => 'warning',
            'occurrence_id' => $occurrence->id,
        ];
    }
}
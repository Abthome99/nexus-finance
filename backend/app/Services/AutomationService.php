<?php

namespace App\Services;

use App\Models\AutomationRule;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;

class AutomationService
{
    /** Évalue une règle et journalise le résultat (automation_runs). */
    public function evaluateAndApply(AutomationRule $rule): array
    {
        $hid = (string) $rule->household_id;
        $trigger = is_array($rule->trigger) ? $rule->trigger : [];
        $type = (string) ($trigger['type'] ?? '');
        $params = is_array($trigger['params'] ?? null) ? $trigger['params'] : [];
        $cooldown = (int) ($params['cooldown_minutes'] ?? ($rule->cooldown_minutes ?? 60));

        // Cooldown anti-spam : on ne re-déclenche pas une règle déclenchée récemment.
        if ($rule->last_run_at && $cooldown > 0
            && $rule->last_run_at->greaterThan(now()->subMinutes($cooldown))) {
            return $this->logRun((string) $rule->id, $hid, 'skipped', ['reason' => 'cooldown'], "Règle en cooldown ($cooldown min).");
        }

        $fired = false; $message = ''; $context = [];

        switch ($type) {
            case 'balance_below':
                $amount = (float) ($params['amount'] ?? 0);
                [$minBal, $ctx] = $this->minBalance($hid, $params);
                $context = $ctx + ['threshold' => $amount];
                if (bccomp((string) $minBal, (string) $amount, 2) < 0) {
                    $fired = true;
                    $message = 'Solde minimum du foyer : ' . number_format($minBal, 2, '.', '')
                        . ' € sous le seuil de ' . number_format($amount, 2, '.', '') . ' € (' . ($ctx['min_account'] ?? '?') . ').';
                }
                break;

            case 'balance_above':
                $amount = (float) ($params['amount'] ?? 0);
                [$maxBal, $ctx] = $this->maxBalance($hid, $params);
                $context = $ctx + ['threshold' => $amount];
                if (bccomp((string) $maxBal, (string) $amount, 2) > 0) {
                    $fired = true;
                    $message = 'Solde maximum du foyer : ' . number_format($maxBal, 2, '.', '')
                        . ' € au-dessus de ' . number_format($amount, 2, '.', '') . ' € (' . ($ctx['max_account'] ?? '?') . ').';
                }
                break;

            case 'budget_percent_exceeded':
                $pct = (float) ($params['percent'] ?? 80);
                [$spent, $income] = $this->monthFlow($hid);
                $context = ['spent' => round($spent, 2), 'income' => round($income, 2), 'percent' => $pct];
                if ($income > 0 && $spent / $income * 100 >= $pct) {
                    $fired = true;
                    $message = 'Budget : ' . round($spent / $income * 100, 1) . ' % des revenus du mois déjà dépensés (seuil ' . $pct . ' %).';
                }
                break;

            case 'due_date_within_days':
                $days = max(0, (int) ($params['days'] ?? 3));
                $minCount = max(1, (int) ($params['min_count'] ?? 1));
                $horizon = now()->addDays($days)->toDateString();
                $nb = (int) DB::table('recurring_occurrences')
                    ->where('household_id', $hid)
                    ->whereIn('status', ['planned', 'overdue'])
                    ->whereDate('due_date', '<=', $horizon)
                    ->count();
                $context = ['days' => $days, 'count' => $nb];
                if ($nb >= $minCount) {
                    $fired = true;
                    $message = "Échéances à traiter dans les $days prochains jours : $nb.";
                }
                break;

            default:
                return $this->logRun((string) $rule->id, $hid, 'failed', ['type' => $type], 'Type de déclencheur inconnu.');
        }

        if (! $fired) {
            return $this->logRun((string) $rule->id, $hid, 'skipped', $context, 'Seuil non atteint — aucune action.');
        }

        // Action par défaut : notification interne (aucune donnée vers l'extérieur).
        Notification::create([
            'household_id' => $hid,
            'user_id' => null,
            'type' => $this->notificationType($type),
            'title' => '⚙️ ' . $rule->name,
            'body' => $message,
        ]);
        $rule->update(['last_run_at' => now()]);

        return $this->logRun((string) $rule->id, $hid, 'triggered', $context, $message);
    }

    /** Toutes les règles actives d'un foyer (commande planifiée + bouton « tester »). */
    public function runForHousehold(string $householdId): array
    {
        $rules = AutomationRule::where('household_id', $householdId)->where('is_active', true)->get();
        $fired = 0; $skipped = 0; $failed = 0;
        foreach ($rules as $rule) {
            try {
                match ($this->evaluateAndApply($rule)['status']) {
                    'triggered' => $fired++,
                    'failed' => $failed++,
                    default => $skipped++,
                };
            } catch (\Throwable $e) {
                $failed++;
                DB::table('automation_runs')->insert([
                    'rule_id' => (int) $rule->id, 'household_id' => $householdId,
                    'status' => 'failed',
                    'context' => json_encode(['error' => mb_substr($e->getMessage(), 0, 200)]),
                    'run_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        return compact('fired', 'skipped', 'failed');
    }

    /* ---------- Métriques (mêmes formules que le dashboard) ---------- */

    private function minBalance(string $hid, array $params): array
    {
        [$min, $name] = $this->extremeBalance($hid, $params, 'min');
        return [$min, ['min_account' => $name]];
    }

    private function maxBalance(string $hid, array $params): array
    {
        [$max, $name] = $this->extremeBalance($hid, $params, 'max');
        return [$max, ['max_account' => $name]];
    }

    /** Balance initiale + flux entrants − sortants (compte optionnel via params.account_id). */
    private function extremeBalance(string $hid, array $params, string $mode): array
    {
        $q = DB::table('accounts')->where('accounts.household_id', $hid);
        if (! empty($params['account_id'])) { $q->where('accounts.id', $params['account_id']); }
        $rows = $q->get(['accounts.id', 'accounts.name', 'accounts.initial_balance']);

        $best = null; $bestName = '';
        foreach ($rows as $a) {
            $in = DB::table('transactions')->where('household_id', $hid)->where('account_id_from', $a->id)
                ->whereIn('type', ['income', 'transfer'])->sum('amount');
            $out = DB::table('transactions')->where('household_id', $hid)->where('account_id_to', $a->id)
                ->whereIn('type', ['expense', 'transfer'])->sum('amount');
            $bal = round((float) $a->initial_balance + (float) $in - (float) $out, 2);
            if ($best === null || ($mode === 'min' ? $bal < $best : $bal > $best)) { $best = $bal; $bestName = (string) $a->name; }
        }
        return [$best ?? 0.0, $rows->isEmpty() ? 'aucun compte' : $bestName];
    }

    private function monthFlow(string $hid): array
    {
        $s = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $income = (float) DB::table('transactions')->where('household_id', $hid)->where('type', 'income')
            ->whereBetween('date', $s)->sum('amount');
        $spent = (float) DB::table('transactions')->where('household_id', $hid)->where('type', 'expense')
            ->whereBetween('date', $s)->sum('amount');
        return [$spent, $income];
    }

    private function notificationType(string $type): string
    {
        return match ($type) {
            'balance_below', 'balance_above' => 'balance_alert',
            'budget_percent_exceeded' => 'budget_warning',
            default => 'anomaly',
        };
    }

    private function logRun(int $ruleId, string $hid, string $status, array $context, ?string $message): array
    {
        $id = DB::table('automation_runs')->insertGetId([
            'rule_id' => $ruleId, 'household_id' => $hid, 'status' => $status,
            'context' => json_encode($context), 'run_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['id' => $id, 'status' => $status, 'message' => $message];
    }
}
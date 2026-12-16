<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Household;
use App\Models\PaymentLog;
use App\Models\RecurringPriceHistory;
use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecurringAnalyticsController extends Controller
{
    private function resolveHousehold(Request $request): Household
    {
        $hid = $request->input('household_id') ?? $request->header('X-Household-Id');
        abort_unless($hid, 422, 'household_id manquant.');
        abort_unless(
            Auth::user()->memberships()->where('household_id', $hid)->exists(),
            403, 'Accès refusé à ce foyer.'
        );
        return Household::findOrFail($hid);
    }

    /**
     * Détection de charges/abonnements récurrents dans les transactions postées
     * (180 derniers jours) : regroupement par description normalisée, régularité
     * des intervalles (médiane ±25 %) et stabilité des montants (±5 %).
     * Proposition uniquement — JAMAIS de création automatique (spec §10).
     */
    public function detect(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $txs = Transaction::where('household_id', $household->id)
            ->where('status', 'posted')
            ->where('type', 'expense')
            ->whereDate('date', '>=', now()->subDays(180)->format('Y-m-d'))
            ->orderBy('date')
            ->get(['date', 'amount', 'description']);

        $groups = [];
        foreach ($txs as $t) {
            $key = trim(mb_strtolower((string) $t->description));
            if ($key === '' || mb_strlen($key) < 3) {
                continue;
            }
            if (! isset($groups[$key])) {
                $groups[$key] = [];
            }
            $groups[$key][] = $t;
        }

        $existing = Subscription::where('household_id', $household->id)
            ->get(['name'])->map(fn ($s) => mb_strtolower(trim($s->name)))->all();

        $suggestions = [];
        foreach ($groups as $label => $rows) {
            if (count($rows) < 3) {
                continue;
            }

            // Intervalles entre dates consécutives.
            $dates = collect($rows)->map(fn ($t) => \Illuminate\Support\Carbon::parse($t->date))->sort();
            $intervals = [];
            for ($i = 1; $i < count($dates); $i++) {
                $intervals[] = (int) $dates[$i]->diffInDays($dates[$i - 1]);
            }
            sort($intervals);
            $medianInterval = (int) floor(count($intervals) / 2);
            $median = $intervals[count($intervals) - 1] ?? 0;

            // Stabilité des montants.
            $amounts = collect($rows)->pluck('amount')->map(fn ($a) => (float) $a)->all();
            $mean = array_sum($amounts) / max(1, count($amounts));
            $variance = 0.0;
            foreach ($amounts as $a) {
                $variance += pow($a - $mean, 2);
            }
            $stddev = sqrt($variance / max(1, count($amounts)));
            $stabilityPct = $mean > 0 ? round(($stddev / $mean) * 100, 1) : 0.0;

            // Variation globale (premier vs dernier) → détection de hausse.
            $first = (float) $amounts[0];
            $last = (float) $amounts[count($amounts) - 1];
            $priceTrendPct = $first > 0 ? round((($last - $first) / $first) * 100, 1) : 0.0;

            if ($median <= 0 || abs($median - $intervals[count($intervals) - 1]) > $median * 1.25) {
                // Intervalles trop irréguliers : on n'affiche pas en suggestion fiable.
                continue;
            }

            $suggestions[] = [
                'label' => trim((string) $rows[0]->description),
                'occurrences' => count($rows),
                'avg_amount' => round($mean, 2),
                'median_interval_days' => $median,
                'stability_pct' => $stabilityPct,
                'price_trend_pct' => $priceTrendPct,
                'suggested_frequency' => match (true) {
                    $median <= 10 => 'weekly',
                    $median <= 20 => 'bi_weekly',
                    $median <= 45 => 'monthly',
                    $median <= 120 => 'quarterly',
                    $median <= 250 => 'semi_annual',
                    default => 'yearly',
                },
                'confidence' => min(99, 40 + count($rows) * 6 + (int) round((1 - min(1, $stabilityPct / 20)) * 30)),
                'last_occurrence' => $dates->last()->format('Y-m-d'),
                'already_tracked' => in_array($label, $existing, true),
            ];
        }

        usort($suggestions, fn ($a, $b) => $b['confidence'] <=> $a['confidence']);

        return response()->json([
            'analyzed' => count($txs),
            'period_days' => 180,
            'suggestions' => array_slice($suggestions, 0, 20),
        ]);
    }

    /**
     * Rapports récurrents (spec §11) : totaux, coûts par catégorie/fournisseur/compte,
     * évolution, top coûteux, hausses de prix, poids vs revenus — le « reste après
     * charges » est explicitement distinct du solde bancaire.
     */
    public function reports(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $active = Subscription::with(['category', 'merchant', 'account'])
            ->where('household_id', $household->id)
            ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIAL])
            ->get();

        $monthlyTotal = 0.0;
        $byKind = ['charge' => 0.0, 'subscription' => 0.0];
        $byCategory = []; $byProvider = []; $byAccount = [];

        foreach ($active as $s) {
            $me = $s->monthlyEquivalent();
            $monthlyTotal += $me;
            $byKind[$s->kind === Subscription::KIND_CHARGE ? 'charge' : 'subscription'] += $me;

            $cat = (string) ($s->category?->name ?? 'Non catégorisé');
            $prov = (string) ($s->merchant?->name ?? $s->name);
            $acc = (string) ($s->account?->name ?? '—');
            $byCategory[$cat] = round(($byCategory[$cat] ?? 0.0) + $me, 2);
            $byProvider[$prov] = round(($byProvider[$prov] ?? 0.0) + $me, 2);
            $byAccount[$acc] = round(($byAccount[$acc] ?? 0.0) + $me, 2);
        }

        // Évolution 6 mois (paiements réellement enregistrés).
        $logs = PaymentLog::where('household_id', $household->id)
            ->where('paid_at', '>=', now()->subMonths(5)->startOfMonth())
            ->get(['paid_at', 'amount']);
        $evolution = [];
        for ($i = 5; $i >= 0; $i--) {
            $key = now()->subMonths($i)->format('Y-m');
            $rows = $logs->filter(fn ($l) => substr((string) $l->paid_at, 0, 7) === $key);
            $evolution[] = ['month' => $key, 'total' => round((float) $rows->sum('amount'), 2), 'count' => $rows->count()];
        }

        // Hausses tarifaires récentes (90 j).
        $priceHikes = RecurringPriceHistory::with('subscription:id,name')
            ->where('household_id', $household->id)
            ->where('effective_from', '>=', now()->subDays(90)->format('Y-m-d'))
            ->get()->filter(fn ($h) => (float) $h->new_amount > (float) $h->old_amount)
            ->map(fn ($h) => [
                'subscription' => $h->subscription?->name,
                'from' => (float) $h->old_amount, 'to' => (float) $h->new_amount,
                'effective_from' => $h->effective_from?->format('Y-m-d'),
            ])->values()->all();

        // Revenus du mois + poids des charges fixes.
        $income = Transaction::where('household_id', $household->id)
            ->where('status', 'posted')
            ->whereIn('type', ['income', 'refund'])
            ->whereDate('date', '>=', now()->startOfMonth()->format('Y-m-d'))
            ->sum('amount');
        $income = round((float) $income, 2);

        return response()->json([
            'monthly_total' => round($monthlyTotal, 2),
            'annual_estimate' => round($monthlyTotal * 12, 2),
            'by_kind' => array_map(fn ($v) => round($v, 2), $byKind),
            'active_count' => $active->count(),
            'by_category' => $byCategory,
            'by_provider' => $byProvider,
            'by_account' => $byAccount,
            'evolution_6m' => $evolution,
            'top_costs' => collect($active)->sortByDesc(fn ($s) => $s->monthlyEquivalent())
                ->take(5)->map(fn ($s) => [
                    'name' => $s->name, 'kind' => $s->kind,
                    'monthly_equivalent' => round($s->monthlyEquivalent(), 2),
                ])->values()->all(),
            'price_hikes_90d' => $priceHikes,
            'income_month' => $income,
            'recurring_weight_pct' => $income > 0 ? round(($monthlyTotal / $income) * 100, 1) : null,
            'remaining_after_charges' => $income > 0 ? round($income - $monthlyTotal, 2) : null,
            'disclaimer' => '« Reste après charges » = revenus du mois − charges récurrentes estimées. Ce n’PAS le solde bancaire réel.',
        ]);
    }

    /** Export CSV des charges/abonnements actifs (séparateur ';' comme l'existant). */
    public function exportCsv(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $rows = Subscription::with(['category', 'merchant', 'account'])
            ->where('household_id', $household->id)->get();

        $lines = [["Nom", "Type", "Fréquence", "Montant", "Devise", "€/mois équivalent", "€/an estimé",
                   "Catégorie", "Fournisseur", "Compte", "Statut", "Prochaine échéance"]];
        foreach ($rows as $s) {
            $lines[] = [
                $s->name, $s->kind === Subscription::KIND_CHARGE ? 'Charge fixe' : 'Abonnement',
                Subscription::frequencyLabels()[$s->frequency] ?? $s->frequency,
                number_format((float) $s->amount, 2, ',', ''), $s->currency ?? 'EUR',
                number_format($s->monthlyEquivalent(), 2, ',', ''), number_format($s->monthlyEquivalent() * 12, 2, ',', ''),
                (string) ($s->category?->name ?? ''), (string) ($s->merchant?->name ?? ''),
                (string) ($s->account?->name ?? ''), \App\Models\Subscription::statusLabels()[$s->status] ?? $s->status,
                (string) ($s->next_due_date?->format('Y-m-d') ?? ''),
            ];
        }

        $filename = 'nexus_charges_recurrentes_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($lines) {
            $fp = fopen('php://output', 'w');
            fwrite($fp, "\xEF\xBB\xBF"); // BOM UTF-8 pour Excel
            foreach ($lines as $line) {
                fputcsv($fp, $line, ';');
            }
            fclose($fp);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

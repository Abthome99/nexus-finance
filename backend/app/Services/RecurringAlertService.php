<?php

namespace App\Services;

use App\Models\Household;
use App\Models\Notification;
use App\Models\RecurringAlertSettings;
use App\Models\RecurringOccurrence;
use App\Models\RecurringPriceHistory;
use App\Models\Subscription;
use DateTimeImmutable;

/**
 * Phase C — génération des alertes récurrentes (spec §8).
 * Types mappés vers l'enum existant de notifications :
 * 'due_reminder' (échéances, renouvellements, fins d'essai)
 * et 'anomaly' (hausse tarifaire, double prélèvement suspecté, abonnement oublié).
 * Idempotent par jour : les alertes du jour sont régénérées à chaque exécution.
 */
class RecurringAlertService
{
    public function generateForHousehold(Household $household): int
    {
        $settings = RecurringAlertSettings::firstOrCreate(
            ['household_id' => $household->id],
            RecurringAlertSettings::defaults()
        );

        // Nettoyage des alertes récurrentes du jour (régénération idempotente).
        Notification::where('household_id', $household->id)
            ->whereIn('type', ['due_reminder', 'anomaly'])
            ->whereDate('created_at', now()->format('Y-m-d'))
            ->delete();

        $today = new DateTimeImmutable('today');
        $count = 0;

        $occurrences = RecurringOccurrence::where('household_id', $household->id)
            ->with('subscription:id,name,kind,status,frequency')
            ->whereIn('status', [
                RecurringOccurrence::STATUS_PLANNED,
                RecurringOccurrence::STATUS_OVERDUE,
                RecurringOccurrence::STATUS_PENDING,
            ])
            ->orderBy('due_date')
            ->get();

        foreach ($occurrences as $occ) {
            $sub = $occ->subscription;
            if (! $sub) {
                continue;
            }
            $due = DateTimeImmutable::createFromFormat('Y-m-d', $occ->due_date?->format('Y-m-d') ?? $today->format('Y-m-d')) ?: $today;
            $days = (int) $today->diff($due)->days * ($due < $today ? -1 : 1);

            // --- Échéances arrivant / manquées ---
            if ($settings->alert_missed && $days < 0) {
                $count += $this->notify($household, 'due_reminder',
                    sprintf('Paiement en retard — %s', $sub->name),
                    sprintf('L\u2019échéance de %s € du %s est dépassée depuis %d jour(s). Pensez à régler ou signaler un problème.',
                        number_format((float) $occ->amount, 2, ',', ' '), $due->format('Y-m-d'), abs($days)), true);
            }

            foreach ([30 => 'threshold_30', 15 => 'threshold_15', 7 => 'threshold_7', 3 => 'threshold_3'] as $d => $flag) {
                if ($settings[$flag] && $days === $d) {
                    $count += $this->notify($household, 'due_reminder',
                        sprintf('Prélèvement dans %d jours — %s', $d, $sub->name),
                        sprintf('Échéance de %s € prévue le %s.', number_format((float) $occ->amount, 2, ',', ' '), $due->format('Y-m-d')), false);
                }
            }

            if ($settings->threshold_day_of_due && $days === 0) {
                $count += $this->notify($household, 'due_reminder',
                    sprintf('Prélèvement aujourd\u2019hui — %s', $sub->name),
                    sprintf('%s € est prélevé aujourd\u2019hui.', number_format((float) $occ->amount, 2, ',', ' ')), false);
            }

            // --- Fin de période d'essai proche ---
            if ($settings->alert_trial_end && $sub->trial_end_date) {
                $trialEnd = DateTimeImmutable::createFromFormat('Y-m-d', $sub->trial_end_date->format('Y-m-d')) ?: null;
                if ($trialEnd) {
                    $tdays = (int) $today->diff($trialEnd)->days * ($trialEnd < $today ? -1 : 1);
                    if ($tdays >= 0 && $tdays <= 5 && in_array($sub->status, [Subscription::STATUS_TRIAL, Subscription::STATUS_ACTIVE], true)) {
                        $count += $this->notify($household, 'due_reminder',
                            sprintf('Fin d\u2019essai dans %d j — %s', $tdays, $sub->name),
                            'La période d\u2019essai se termine le ' . $trialEnd->format('Y-m-d') . '. Prévoyez de résilier avant le prélèvement si ce service ne vous est pas indispensable.', false);
                    }
                }
            }
        }

        // --- Hausse tarifaire récente (historique des prix, 90 derniers jours) ---
        $flags = (array) ($settings->specific_flags ?? []);
        if (($flags['price_increase'] ?? true)) {
            $histo = RecurringPriceHistory::where('household_id', $household->id)
                ->with('subscription:id,name')
                ->where('effective_from', '>=', now()->subDays(90)->format('Y-m-d'))
                ->latest('effective_from')->limit(10)->get();
            foreach ($histo as $h) {
                if ((float) $h->new_amount > (float) $h->old_amount && $h->subscription) {
                    $count += $this->notify($household, 'anomaly',
                        sprintf('Hausse tarifaire — %s', $h->subscription->name),
                        sprintf('%s € → %s € au %s.', number_format((float) $h->old_amount, 2, ',', ' '),
                            number_format((float) $h->new_amount, 2, ',', ' '), $h->effective_from?->format('Y-m-d')), false);
                }
            }
        }

        // --- Double prélèvement suspecté : deux logs payés à ≤3 jours d'écart,
        // même abonnement, même montant. ---
        if (($flags['double_debit'] ?? true)) {
            $logs = \App\Models\PaymentLog::where('household_id', $household->id)
                ->orderBy('paid_at')->get(['subscription_id', 'paid_at', 'amount']);
            $bySub = $logs->groupBy('subscription_id');
            foreach ($bySub as $rows) {
                if ($rows->count() < 2) {
                    continue;
                }
                for ($i = 1; $i < count($rows); $i++) {
                    $a = $rows[$i - 1]; $b = $rows[$i];
                    $da = DateTimeImmutable::createFromFormat('Y-m-d', substr((string) $a->paid_at, 0, 10));
                    $db = DateTimeImmutable::createFromFormat('Y-m-d', substr((string) $b->paid_at, 0, 10));
                    if (! $da || ! $db) { continue; }
                    $gapDays = (int) $da->diff($db)->days;
                    if ($gapDays <= 3 && bccomp((string) $a->amount, (string) $b->amount, 2) === 0) {
                        $sub = Subscription::find($rows->first()->subscription_id);
                        $count += $this->notify($household, 'anomaly',
                            sprintf('Double prélèvement suspecté — %s', $sub?->name ?? 'Abonnement'),
                            sprintf('Deux paiements identiques (%s €) encaissés à %d jour(s) d\u2019intervalle. Vérifiez votre relevé bancaire.',
                                number_format((float) $a->amount, 2, ',', ' '), $gapDays), false);
                        break;
                    }
                }
            }
        }

        // --- Abonnement oublié : actif, sans paiement depuis plus de 90 jours. ---
        if (($flags['forgotten'] ?? true)) {
            $subs = Subscription::where('household_id', $household->id)
                ->whereIn('status', [Subscription::STATUS_ACTIVE, Subscription::STATUS_TRIAL])
                ->get(['id', 'name', 'last_paid_at', 'created_at']);
            foreach ($subs as $s) {
                $ref = $s->last_paid_at ?? $s->created_at;
                if ($ref && $ref->lt(now()->subDays(90))) {
                    $count += $this->notify($household, 'anomaly',
                        sprintf('Abonnement oublié — %s', $s->name),
                        'Aucun paiement enregistré depuis plus de 90 jours. Est-il toujours utile ?', false);
                }
            }
        }

        return $count;
    }

    private function notify(Household $household, string $type, string $title, string $body, bool $highPriority): int
    {
        Notification::create([
            'household_id' => $household->id,
            'user_id' => null,
            'type' => $type,
            'title' => $title,
            'body' => $body,
        ]);
        return 1;
    }
}

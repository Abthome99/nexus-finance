<?php

namespace App\Http\Controllers;

use App\Models\Household;
use App\Models\Notification;
use App\Models\RecurringAlertSettings;
use App\Services\RecurringAlertService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RecurringAlertsController extends Controller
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

    /** GET /recurring/alerts-settings — réglages du foyer (défauts si inexistants). */
    public function settings(Request $request)
    {
        $household = $this->resolveHousehold($request);

        return RecurringAlertSettings::firstOrCreate(
            ['household_id' => $household->id],
            RecurringAlertSettings::defaults()
        );
    }

    /** PUT /recurring/alerts-settings — mise à jour des seuils et alertes spécifiques. */
    public function updateSettings(Request $request)
    {
        $household = $this->resolveHousehold($request);

        $data = $request->validate([
            'threshold_30' => ['nullable', 'boolean'],
            'threshold_15' => ['nullable', 'boolean'],
            'threshold_7' => ['nullable', 'boolean'],
            'threshold_3' => ['nullable', 'boolean'],
            'threshold_day_of_due' => ['nullable', 'boolean'],
            'alert_missed' => ['nullable', 'boolean'],
            'alert_trial_end' => ['nullable', 'boolean'],
            'specific_flags' => ['nullable', 'array'],
        ]);

        $settings = RecurringAlertSettings::firstOrCreate(
            ['household_id' => $household->id],
            RecurringAlertSettings::defaults()
        );
        $settings->update(array_filter($data, fn ($v) => $v !== null));

        return response()->json($settings->fresh());
    }

    /** POST /recurring/alerts/run — génère immédiatement les alertes du foyer. */
    public function run(Request $request, RecurringAlertService $service)
    {
        $household = $this->resolveHousehold($request);
        $count = $service->generateForHousehold($household);

        return response()->json([
            'generated' => $count,
            'notifications' => Notification::where('household_id', $household->id)
                ->whereIn('type', ['due_reminder', 'anomaly'])
                ->orderByDesc('created_at')->limit(30)->get(),
        ]);
    }

    /** GET /recurring/notifications — alertes récentes du foyer (cloche UI). */
    public function notifications(Request $request)
    {
        $household = $this->resolveHousehold($request);

        return Notification::where('household_id', $household->id)
            ->whereIn('type', ['due_reminder', 'anomaly'])
            ->orderByDesc('created_at')
            ->limit(min((int) $request->input('limit', 20), 100))
            ->get();
    }
}

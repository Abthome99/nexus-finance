<?php

namespace App\Modules\Automation\Http\Controllers;

use App\Models\User;
use App\Modules\Automation\Models\AutomationRule;
use App\Modules\Automation\Models\Notification;
use App\Modules\Automation\Services\AutomationService;
use App\Modules\Workspaces\Services\HouseholdResolver;
use Illuminate\Http\Request;

class AutomationController
{
    public function __construct(
        private readonly HouseholdResolver $resolver,
        private readonly AutomationService $service,
    ) {}

    /** Règles d'automatisation du foyer. */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $rules = AutomationRule::where('household_id', $household->id)->get();

        return response()->json(['data' => $rules]);
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'trigger' => ['required', 'in:'.implode(',', AutomationRule::TRIGGERS)],
            'params' => ['nullable', 'array'],
            'action' => ['nullable', 'in:notify'],
            'active' => ['nullable', 'boolean'],
            'cooldown_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
        ]);

        $rule = AutomationRule::create([
            'household_id' => $household->id,
            'name' => $validated['name'],
            'trigger' => $validated['trigger'],
            'params' => $validated['params'] ?? null,
            'action' => $validated['action'] ?? 'notify',
            'active' => $validated['active'] ?? true,
            'cooldown_minutes' => $validated['cooldown_minutes'] ?? 1440,
        ]);

        return response()->json(['data' => $rule], 201);
    }

    public function update(Request $request, string $rule): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $automationRule = AutomationRule::where('id', $rule)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'trigger' => ['sometimes', 'in:'.implode(',', AutomationRule::TRIGGERS)],
            'params' => ['nullable', 'array'],
            'active' => ['sometimes', 'boolean'],
            'cooldown_minutes' => ['sometimes', 'integer', 'min:0', 'max:525600'],
        ]);

        $automationRule->update($validated);

        return response()->json(['data' => $automationRule]);
    }

    /** Exécution immédiate (bouton « Lancer maintenant ») — journalisée. */
    public function runNow(Request $request, string $rule): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $automationRule = AutomationRule::where('id', $rule)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $summary = $this->service->runFor($household);

        return response()->json(['data' => ['rule' => $automationRule->name, 'summary' => $summary]]);
    }

    /** Notifications internes du foyer (jamais d'envoi externe — règle IA locale). */
    public function notifications(Request $request): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $notifications = Notification::where('household_id', $household->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $notifications]);
    }

    /** Marquer une notification lue. */
    public function markRead(Request $request, string $notification): \Illuminate\Http\JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $household = $this->resolver->resolveForUser($request, $user);

        $item = Notification::where('id', $notification)
            ->where('household_id', $household->id)
            ->firstOrFail();

        $item->update(['read' => true]);

        return response()->json(['message' => 'Notification marquée lue.']);
    }
}
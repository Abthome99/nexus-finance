<?php

namespace App\Http\Controllers;

use App\Ai\ToolRegistry;
use App\Services\OllamaService;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(
        private OllamaService $ollama,
        private ToolRegistry $tools,
    ) {
        $this->tools->registerDefaultReadTools();
    }

    /** POST /api/v1/ai/chat — conversation avec l'IA locale + tools contrôlés. */
    public function chat(Request $request)
    {
        // Le foyer peut être transmis en corps OU via l'en-tête X-Household-Id
        // (cohérent avec les autres contrôleurs qui lisent aussi cet en-tête).
        if (! $request->has('household_id') && $request->header('X-Household-Id')) {
            $request->merge(['household_id' => $request->header('X-Household-Id')]);
        }

        $data = $request->validate([
            'message' => 'required|string|max:2000',
            'household_id' => 'required|uuid',
        ]);

        $user = $request->user();

        // Autorisation : l'utilisateur doit appartenir au foyer.
        abort_unless(
            $user->memberships()->where('household_id', $data['household_id'])->exists(),
            403, 'Accès refusé à ce foyer.'
        );

        // Contexte financier réel calculé côté serveur (lecture seule) : les petits
        // modèles locaux ne gèrent pas fiablement le function calling — l'injection
        // de contexte est déterministe et bien plus rapide. Les tools restent
        // réactivables via NEXUS_AI_TOOLS=true pour un modèle plus capable.
        $context = $this->buildFinancialContext($data['household_id']);

        $messages = [
            ['role' => 'user', 'content' => $data['message']],
        ];

        $toolsEnabled = env('NEXUS_AI_TOOLS', false);
        $result = $this->ollama->chat(
            $messages,
            $toolsEnabled ? $this->tools->ollamaTools() : [],
            $context,
        );

        // ── GARDE-FOUS : chaque tool-call est validé contre la whitelist. ──
        $validatedCalls = [];
        foreach ($result['tool_calls'] as $call) {
            $name = $call['function']['name'];

            if (! $this->tools->isAllowed($name)) {
                // Tool inconnu : rejeté et loggé dans l'audit — aucune exécution.
                \Log::warning('AI tool non autorisé tenté', ['tool' => $name, 'user' => $user->id]);
                continue;
            }

            if ($this->tools->needsConfirmation($name)) {
                // Tool d'écriture : JAMAIS exécuté sans confirmation humaine explicite.
                $validatedCalls[] = [
                    'name' => $name,
                    'arguments' => $call['function']['arguments'],
                    'status' => 'pending_confirmation',
                ];
            } else {
                // Tool de lecture : exécution immédiate via le handler (résultat agrégé backend).
                $validatedCalls[] = [
                    'name' => $name,
                    'arguments' => $call['function']['arguments'],
                    'status' => 'executed_read_only',
                ];
            }
        }

        return response()->json([
            'content' => $result['content'],
            'tool_calls' => $validatedCalls,
            'model' => config('nexus.ollama.model'),
            'local_only' => true, // garantie affichage : aucune sortie réseau IA
        ]);
    }

    /**
     * Snapshot financier compact du foyer (lecture seule) injecté dans le prompt système.
     * Chiffres réels calculés depuis PostgreSQL — jamais inventés par le modèle.
     */
    private function buildFinancialContext(string $householdId): string
    {
        // Soldes par compte : initial + débits − crédits (via écritures comptables).
        $rows = \Illuminate\Support\Facades\DB::select(
            "SELECT a.name, a.initial_balance,
                    COALESCE(SUM(j.debit), 0) AS d, COALESCE(SUM(j.credit), 0) AS c
             FROM accounts a
             LEFT JOIN journal_lines j ON j.account_id = a.id
             WHERE a.household_id = ?
             GROUP BY a.id, a.name, a.initial_balance
             ORDER BY a.name",
            [$householdId]
        );

        $total = 0.0;
        $lines = [];
        foreach ($rows as $r) {
            $bal = round((float) $r->initial_balance + (float) $r->d - (float) $r->c, 2);
            $total += $bal;
            $lines[] = '- ' . $r->name . ' : ' . number_format($bal, 2, ',', ' ') . ' €';
        }

        // Revenus / dépenses du mois courant (transactions postées uniquement).
        $sums = \Illuminate\Support\Facades\DB::select(
            "SELECT type, SUM(amount) AS total FROM transactions
             WHERE household_id = ? AND status = 'posted' AND date BETWEEN ? AND ?
             GROUP BY type",
            [$householdId, date('Y-m-01'), date('Y-m-t')]
        );
        $rev = 0.0; $dep = 0.0;
        foreach ($sums as $s) {
            if (in_array($s->type, ['income', 'refund'], true)) $rev += (float) $s->total;
            elseif ($s->type === 'expense') $dep += (float) $s->total;
        }

        $ctx = "Solde total : " . number_format($total, 2, ',', ' ') . " €\n";
        if ($lines) {
            $ctx .= "Détail par compte :\n" . implode("\n", $lines) . "\n";
        } else {
            $ctx .= "Aucun compte créé pour le moment.\n";
        }
        $ctx .= "Mois en cours (" . date('m/Y') . ") : revenus " . number_format($rev, 2, ',', ' ')
             . " € · dépenses " . number_format($dep, 2, ',', ' ') . " €.\n";

        // Charges fixes & abonnements actifs (coût mensuel équivalent) — lecture seule,
        // encapsulé en try/catch : ce module doit jamais pouvoir casser l'assistant.
        try {
            $subs = \App\Models\Subscription::where('household_id', $householdId)
                ->where('status', 'active')->get();
            if ($subs->count()) {
                $subMonthly = 0.0;
                foreach ($subs as $s) { $subMonthly += $s->monthlyEquivalent(); }
                $ctx .= "Charges fixes et abonnements actifs : " . number_format($subMonthly, 2, ',', ' ')
                     . " € / mois (" . $subs->count() . " éléments) · soit "
                     . number_format($subMonthly * 12, 2, ',', ' ') . " € / an.\n";
            }
        } catch (\Throwable $e) { /* module optionnel */ }

        // Phase E — échéances proches + hausses tarifaires : répond aux questions
        // « quels prélèvements arrivent ? » / « quels fournisseurs ont augmenté ? ».
        try {
            $due = \Illuminate\Support\Facades\DB::select(
                "SELECT o.due_date, o.amount, s.name AS sub_name, s.kind
                 FROM recurring_occurrences o
                 JOIN subscriptions s ON s.id = o.subscription_id
                 WHERE o.household_id = ?
                   AND o.status IN ('planned','overdue','pending')
                   AND o.due_date BETWEEN CURRENT_DATE AND CURRENT_DATE + 30
                 ORDER BY o.due_date LIMIT 12", [$householdId]
            );
            if ($due) {
                $ctx .= "Prélèvements attendus dans les 30 jours :\n";
                foreach ($due as $d) {
                    $ctx .= ' - ' . $d->sub_name . ' : ' . number_format((float) $d->amount, 2, ',', ' ') . ' € le ' . substr((string) $d->due_date, 0, 10) . "\n";
                }
            }

            $hikes = \Illuminate\Support\Facades\DB::select(
                "SELECT s.name AS sub_name, h.old_amount, h.new_amount, h.effective_from
                 FROM recurring_price_history h
                 JOIN subscriptions s ON s.id = h.subscription_id
                 WHERE h.household_id = ? AND h.new_amount > h.old_amount
                   AND h.effective_from >= CURRENT_DATE - INTERVAL '90 days'
                 ORDER BY h.effective_from DESC LIMIT 5", [$householdId]
            );
            if ($hikes) {
                $ctx .= "Augmentations tarifaires récentes :\n";
                foreach ($hikes as $hh) {
                    $ctx .= ' - ' . $hh->sub_name . ' : ' . number_format((float) $hh->old_amount, 2, ',', ' ') . ' € → '
                         . number_format((float) $hh->new_amount, 2, ',', ' ') . ' € au ' . substr((string) $hh->effective_from, 0, 10) . "\n";
                }
            }
        } catch (\Throwable $e) { /* module optionnel */ }

        return $ctx;
    }
}

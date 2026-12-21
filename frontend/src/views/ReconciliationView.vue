<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Rapprochement bancaire</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Détecte automatiquement les mensualités déjà payées par vos transactions bancaires — zéro double comptabilisation.</p>
            </div>
            <div class="flex items-center gap-2">
                <label class="text-xs text-slate-500 dark:text-slate-400">Tolérance montant</label>
                <input v-model.number="tolerancePct" type="number" min="0" max="20" step="0.5"
                       class="w-20 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                <span class="text-xs">%</span>
                <button :disabled="running" @click="run" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-700 disabled:opacity-50">
                    {{ running ? 'Analyse…' : '▶ Lancer le rapprochement' }}
                </button>
            </div>
        </header>

        <!-- Légende des 3 niveaux -->
        <section class="rounded-2xl border border-slate-200 bg-white p-4 text-xs dark:border-slate-700 dark:bg-slate-800">
            <ul class="grid gap-2 sm:grid-cols-3">
                <li><span class="font-bold text-emerald-600">● Certaine</span> — montant, date et mots-clés concordent → payée automatiquement + tracée.</li>
                <li><span class="font-bold text-amber-500">● Probable</span> — indice suffisant mais pas certain → votre confirmation demandée ci-dessous.</li>
                <li><span class="font-bold text-slate-400">● Incertaine</span> — indices insuffisants → rien n'est modifié automatiquement.</li>
            </ul>
        </section>

        <!-- Résultat du dernier run -->
        <p v-if="lastResult" class="rounded-lg bg-indigo-50 px-4 py-3 text-sm font-medium text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">
            {{ lastResult }}
        </p>

        <!-- Correspondances probables à confirmer -->
        <section class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5 dark:border-amber-900">
            <h2 class="mb-3 font-bold text-amber-700">⏳ Correspondances probables à confirmer ({{ pending.length }})</h2>
            <ul v-if="pending.length" class="space-y-3">
                <li v-for="p in pending" :key="p.log_id" class="rounded-xl bg-white/80 p-4 dark:bg-slate-800/80">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-slate-900 dark:text-white">{{ p.subscription_name }}</p>
                            <p class="text-xs text-slate-500">Échéance du {{ p.occurrence_due_date }} ({{ fmtEUR(p.occurrence_amount) }})</p>
                            <p class="mt-1 text-sm text-slate-700 dark:text-slate-300">🏦 Transaction : « {{ p.transaction_description }} » — {{ p.transaction_date }}, {{ fmtEUR(p.transaction_amount) }}</p>
                            <p class="text-xs text-slate-400">Score {{ Number(p.score).toFixed(1) }}/5,5 · écart {{ fmtEUR(p.amount_diff ?? 0) }} · niveau : {{ levelLabel(p.level) }}</p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <button @click="confirmLog(p.log_id)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700">✓ Confirmer</button>
                            <button @click="rejectLog(p.log_id)" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">✕ Refuser</button>
                        </div>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-slate-500">Aucune correspondance probable en attente — lancez le rapprochement après avoir saisi vos transactions.</p>
        </section>

        <!-- Journal -->
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">📒 Journal des rapprochements</h2>
            <table v-if="history.length" class="w-full text-sm">
                <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-400 dark:border-slate-700 dark:bg-slate-900/40">
                    <tr><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Organisme / échéance</th><th class="px-4 py-3 text-left hidden sm:table-cell">Transaction</th><th class="px-4 py-3 text-center">Score</th><th class="px-4 py-3 text-center">Statut</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    <tr v-for="h in history" :key="h.log_id" class="hover:bg-slate-50 dark:hover:bg-slate-900/30">
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-400">{{ (h.created_at ?? '').slice(0, 16) }}</td>
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-800 dark:text-slate-100">{{ h.subscription_name }}</p>
                            <p v-if="h.occurrence_due_date" class="text-xs text-slate-400">Échéance {{ h.occurrence_due_date }}</p>
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <p v-if="h.transaction_description" class="text-xs text-slate-600 dark:text-slate-300">{{ h.transaction_description }}</p>
                            <p v-if="h.transaction_date" class="text-[11px] text-slate-400">{{ h.transaction_date }} · {{ fmtEUR(h.transaction_amount) }}</p>
                        </td>
                        <td class="px-4 py-3 text-center text-xs font-bold" :class="scoreClass(h.score)">{{ Number(h.score).toFixed(1) }}</td>
                        <td class="px-4 py-3 text-center"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="statusClass(h.status)">{{ statusLabel(h.status) }}</span></td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="p-12 text-center text-sm text-slate-400">Aucun rapprochement enregistré pour le moment.</p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface PendingRow {
    log_id: number; score: string | number; level?: string;
    subscription_name: string; occurrence_due_date: string; occurrence_amount: string | number;
    transaction_date: string; transaction_description: string | null; transaction_amount: string | number;
    amount_diff?: string | number | null;
}
interface HistoryRow extends PendingRow {
    status: string; created_at?: string;
}

const tolerancePct = ref(1);
const running = ref(false);
const lastResult = ref('');
const pending = ref<PendingRow[]>([]);
const history = ref<HistoryRow[]>([]);
const error = ref('');

function levelLabel(l?: string): string {
    return l === 'certain' ? 'correspondance certaine' : 'correspondance probable';
}
const statusClass = (s: string) =>
    s === 'auto_matched' || s === 'confirmed' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40'
    : s === 'rejected' ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/40'
    : s === 'pending' ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40'
    : 'bg-slate-100 text-slate-600 dark:bg-slate-700';
const statusLabel = (s: string) => ({
    auto_matched: '⚡ Auto', confirmed: '✓ Confirmé', rejected: '✕ Refusé', pending: '⏳ En attente',
}[s] ?? s);
const scoreClass = (v: string | number) => Number(v) >= 4 ? 'text-emerald-600' : Number(v) >= 2.5 ? 'text-amber-500' : 'text-slate-400';

async function load() {
    error.value = '';
    try {
        const [pRaw, hRaw] = await Promise.all([
            api<unknown>('/reconciliation/pending'),
            api<unknown>('/reconciliation/history'),
        ]);
        pending.value = ((pRaw as { pending?: PendingRow[] })?.pending ?? []) as PendingRow[];
        history.value = ((hRaw as { history?: HistoryRow[] })?.history ?? []) as HistoryRow[];
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function run() {
    running.value = true; lastResult.value = ''; error.value = '';
    try {
        const r = await api<{ auto_matched?: number; pending?: number }>('/reconciliation/run', { method: 'POST', body: { tolerance_pct: tolerancePct.value } });
        lastResult.value = `Rapprochement terminé : ${r.auto_matched ?? 0} mensualité(s) marquée(s) payée(s) automatiquement, ${r.pending ?? 0} correspondance(s) probable(s) à confirmer.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Le rapprochement a échoué.';
    } finally {
        running.value = false;
    }
}

async function confirmLog(logId: number) {
    try {
        await api(`/reconciliation/logs/${logId}/confirm`, { method: 'POST', body: {} });
        lastResult.value = 'Correspondance confirmée : échéance marquée payée et cycle avancé (pas de double comptabilisation).';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Confirmation impossible.';
    }
}

async function rejectLog(logId: number) {
    try {
        await api(`/reconciliation/logs/${logId}/reject`, { method: 'POST', body: {} });
        lastResult.value = 'Correspondance refusée : aucune échéance modifiée.';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Refus impossible.';
    }
}

onMounted(load);
</script>

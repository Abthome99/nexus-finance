<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Historique des paiements</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Registre complet de chaque « Marquer payé » — date, montant, compte et note.</p>
        </header>

        <!-- Synthèse -->
        <section v-if="summary" class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Paiements enregistrés</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ summary.count }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Total global</p>
                <p class="mt-1 text-2xl font-bold text-indigo-600">{{ fmtEUR(summary.all_time_total) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Ce mois-ci</p>
                <p class="mt-1 text-2xl font-bold text-emerald-600">{{ fmtEUR(summary.this_month_total) }}</p>
            </div>
        </section>

        <!-- Table -->
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <div class="overflow-x-auto">
                <table v-if="logs.length" class="w-full text-sm">
                    <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-400 dark:border-slate-700 dark:bg-slate-900/40">
                        <tr><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Charge / abonnement</th><th class="px-4 py-3 text-right hidden sm:table-cell">Montant</th><th class="px-4 py-3 text-left hidden md:table-cell">Compte</th><th class="px-4 py-3 text-left hidden lg:table-cell">Note</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        <tr v-for="l in logs" :key="l.id" class="hover:bg-slate-50 dark:hover:bg-slate-900/30">
                            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ frDate(l.paid_at) }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-slate-800 dark:text-slate-100">{{ l.subscription_name ?? '—' }}</p>
                                <span v-if="l.kind" class="rounded-full px-2 py-0.5 text-[10px] font-semibold" :class="l.kind === 'charge' ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/40' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/40'">{{ l.kind === 'charge' ? 'Charge fixe' : 'Abonnement' }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900 dark:text-white">{{ fmtEUR(l.amount) }}</td>
                            <td class="hidden px-4 py-3 text-slate-500 md:table-cell">{{ l.account_name ?? '—' }}</td>
                            <td class="hidden max-w-xs truncate px-4 py-3 text-slate-400 lg:table-cell" :title="l.note ?? ''">{{ l.note ?? '—' }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="p-12 text-center text-sm text-slate-400">Aucun paiement enregistré pour le moment. Utilisez « ✓ Payé » sur une échéance pour alimenter cet historique.</p>
            </div>

            <!-- Pagination -->
            <div v-if="total > perPage" class="flex items-center justify-between border-t border-slate-100 px-4 py-3 text-sm dark:border-slate-700">
                <button @click="go(page - 1)" :disabled="page <= 1" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold text-slate-600 transition hover:bg-slate-50 disabled:opacity-40 dark:border-slate-700 dark:text-slate-300">← Précédent</button>
                <span class="text-xs text-slate-400">Page {{ page }} / {{ lastPage }} · {{ total }} paiements</span>
                <button @click="go(page + 1)" :disabled="page >= lastPage" class="rounded-lg border border-slate-200 px-3 py-1.5 font-semibold text-slate-600 transition hover:bg-slate-50 disabled:opacity-40 dark:border-slate-700 dark:text-slate-300">Suivant →</button>
            </div>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface Log {
    id: number; subscription_id: number; subscription_name?: string | null;
    kind?: string | null; paid_at: string | null; amount: number;
    account_name?: string | null; note?: string | null;
}
interface Summary { count: number; all_time_total: number; this_month_total: number; }

const logs = ref<Log[]>([]);
const summary = ref<Summary | null>(null);
const total = ref(0);
const lastPage = ref(1);
const page = ref(1);
const perPage = 20;
const error = ref('');

function frDate(d: string | null): string {
    if (!d) return '—';
    const date = new Date(d);
    return isNaN(date.getTime()) ? d : date.toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

async function load(targetPage = page.value) {
    error.value = '';
    try {
        const res = await api<{ data: Log[]; total: number; last_page: number; current_page: number; summary: Summary }>(
            `/subscriptions/payment-history?per_page=${perPage}&page=${targetPage}`,
        );
        logs.value = res.data ?? [];
        total.value = res.total ?? 0;
        lastPage.value = Math.max(1, res.last_page ?? 1);
        page.value = res.current_page || targetPage;
        summary.value = res.summary ?? null;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

function go(p: number) {
    const next = Math.min(Math.max(1, p), lastPage.value);
    page.value = next;
    void load(next);
}

onMounted(() => load(1));
</script>
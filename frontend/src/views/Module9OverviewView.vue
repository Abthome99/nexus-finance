<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Vue générale — Charges fixes &amp; abonnements</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Synthèse de vos dépenses régulières : coûts, échéances et raccourcis vers chaque section.</p>
        </header>

        <!-- KPIs -->
        <section v-if="stats" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Coût mensuel équivalent</p>
                <p class="mt-1 text-2xl font-bold text-indigo-600">{{ fmtEUR(stats.monthly_total) }}</p>
                <p class="mt-1 text-xs text-slate-400">Charges fixes + abonnements actifs</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Annualisé</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(stats.annualized_total) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Éléments actifs</p>
                <p class="mt-1 text-2xl font-bold text-emerald-600">{{ stats.active_count }}</p>
                <p class="mt-1 text-xs text-slate-400">dont {{ stats.by_kind.charge.count }} charges · {{ stats.by_kind.subscription.count }} abonnements</p>
            </div>
            <div class="rounded-2xl border p-5 dark:bg-slate-800" :class="stats.overdue_count > 0 ? 'border-rose-300 bg-rose-50/60' : 'border-slate-200 bg-white'">
                <p class="text-xs uppercase tracking-wide text-slate-400">En retard</p>
                <p class="mt-1 text-2xl font-bold" :class="stats.overdue_count > 0 ? 'text-rose-600' : 'text-emerald-600'">{{ stats.overdue_count }}</p>
                <p v-if="stats.overdue_count > 0" class="mt-1 text-xs font-semibold text-rose-500">Voir « Échéances à venir »</p>
            </div>
        </section>

        <!-- Prochaines échéances + répartition par type -->
        <section v-if="stats" class="grid gap-4 lg:grid-cols-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800 lg:col-span-3">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="font-bold text-slate-900 dark:text-white">Prochaines échéances</h2>
                    <router-link to="/subscriptions/upcoming" class="text-xs font-semibold text-indigo-500 hover:underline">Tout voir →</router-link>
                </div>
                <ul v-if="stats.upcoming.length" class="space-y-2.5">
                    <li v-for="u in stats.upcoming.slice(0, 6)" :key="u.id" class="flex items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-800 dark:text-slate-100">{{ u.name }}</p>
                            <p class="text-xs text-slate-400">{{ u.next_due_date }} · {{ fmtEUR(u.amount) }}</p>
                        </div>
                        <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold"
                            :class="u.overdue ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/40'
                                : u.days_until_due <= settings.alert_days ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40'
                                : 'bg-slate-100 text-slate-600 dark:bg-slate-700'">
                            {{ u.overdue ? `Retard ${Math.abs(u.days_until_due)} j` : u.days_until_due === 0 ? "Aujourd'hui" : `Dans ${u.days_until_due} j` }}
                        </span>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-400">Aucune échéance dans les prochains jours.</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800 lg:col-span-2">
                <h2 class="mb-3 font-bold text-slate-900 dark:text-white">Répartition par type</h2>
                <div v-for="(b, key) in stats.by_kind" :key="key" class="mb-4">
                    <div class="mb-1 flex justify-between text-sm">
                        <span class="font-medium text-slate-600 dark:text-slate-300">{{ key === 'charge' ? 'Charges fixes' : 'Abonnements' }} ({{ b.count }})</span>
                        <span class="font-bold text-slate-900 dark:text-white">{{ fmtEUR(b.monthly_equivalent) }}/mois</span>
                    </div>
                    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                        <div class="h-full rounded-full transition-all" :style="{ width: sharePct(b.monthly_equivalent) + '%', backgroundColor: key === 'charge' ? '#6366f1' : '#10b981' }"></div>
                    </div>
                </div>
                <p v-if="!stats.active_count" class="text-sm text-slate-400">Aucun élément actif.</p>
            </div>
        </section>

        <!-- Raccourcis vers les sous-pages -->
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <router-link v-for="link in shortcuts" :key="link.to" :to="link.to"
                class="group rounded-2xl border border-slate-200 bg-white p-4 transition hover:border-indigo-300 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <p class="font-bold text-slate-900 group-hover:text-indigo-600 dark:text-white">{{ link.title }}</p>
                <p class="mt-1 text-xs text-slate-400">{{ link.desc }}</p>
            </router-link>
        </section>

        <div v-if="loading" class="rounded-lg bg-indigo-50 px-4 py-3 text-sm font-medium text-indigo-600 dark:bg-indigo-900/30">Chargement de la synthèse…</div>
        <p v-else-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';
import { getModule9Settings } from '../composables/module9';

interface Analytics {
    monthly_total: number; annualized_total: number; active_count: number; overdue_count: number;
    by_kind: Record<string, { count: number; monthly_equivalent: number }>;
    upcoming: Array<{ id: number; name: string; kind?: string; amount: number; next_due_date: string | null; days_until_due: number; overdue: boolean }>;
    top_providers: Array<{ name: string; count: number; monthly_equivalent: number }>;
    payments_by_month: Array<{ month: string; total: number; count: number }>;
}

const stats = ref<Analytics | null>(null);
const loading = ref(true);
const error = ref('');
const settings = getModule9Settings();

const shortcuts = [
    { to: '/subscriptions/charges', title: 'Charges fixes', desc: 'Loyer, assurances, impôts…' },
    { to: '/subscriptions/subscriptions', title: 'Abonnements', desc: 'Services récurrents et renouvellements' },
    { to: '/subscriptions/upcoming', title: 'Échéances à venir', desc: 'Calendrier et alertes de prélèvement' },
    { to: '/subscriptions/history', title: 'Historique des paiements', desc: 'Registre complet, filtrable par mois' },
    { to: '/subscriptions/providers', title: 'Fournisseurs et organismes', desc: 'Annuaire et rattachement des charges' },
    { to: '/subscriptions/stats', title: 'Statistiques et analyses', desc: 'Tendances de paiement et top coûts' },
    { to: '/subscriptions/settings', title: 'Paramètres et alertes', desc: 'Seuil d’alerte et préférences d’affichage' },
];

const totalMonthly = ref(0);
function sharePct(v: number): number {
    return totalMonthly.value > 0 ? Math.round((v / totalMonthly.value) * 100) : 0;
}

async function load() {
    loading.value = true; error.value = '';
    try {
        stats.value = await api<Analytics>('/subscriptions/analytics');
        totalMonthly.value = Math.max(
            (stats.value.by_kind.charge?.monthly_equivalent ?? 0)
            + (stats.value.by_kind.subscription?.monthly_equivalent ?? 0), 0.01,
        );
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>class=
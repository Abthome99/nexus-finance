<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">🔍 Détection & rapports récurrents</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Suggestions issues de vos transactions, coûts consolidés et export — aucune création automatique.</p>
        </header>

        <!-- Suggestions détectées -->
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="font-bold text-slate-900 dark:text-white">Détections potentielles</h2>
                <span class="text-xs text-slate-400">{{ detect.analyzed }} transactions analysées · 180 j</span>
            </div>
            <div v-if="detect.suggestions.length" class="space-y-3">
                <article v-for="s in detect.suggestions.slice(0, 10)" :key="s.label"
                    class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-100 p-3 dark:border-slate-700">
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-slate-800 dark:text-slate-100">{{ s.label }}</p>
                        <p class="text-xs text-slate-500">
                            {{ s.occurrences }} occurrences · ≈ {{ money(s.avg_amount) }}/cycle · tous les {{ s.median_interval_days }} j
                            · stabilité {{ s.stability_pct }} %
                            <span v-if="Math.abs(s.price_trend_pct) >= 3" class="font-bold text-amber-600">· {{ s.price_trend_pct > 0 ? '+' : '' }}{{ s.price_trend_pct }} % de variation</span>
                        </p>
                    </div>
                    <span v-if="s.already_tracked" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-500 dark:bg-slate-700">Déjà suivi ✓</span>
                    <span v-else class="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                        :style="{ backgroundColor: s.confidence >= 70 ? '#dcfce7' : '#fef9c3', color: s.confidence >= 70 ? '#16a34a' : '#ca8a04' }">
                        Confiance {{ s.confidence }} %
                    </span>
                    <button v-if="!s.already_tracked" @click="createFromSuggestion(s)"
                        class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-indigo-700">+ Créer l'abonnement</button>
                </article>
            </div>
            <p v-else class="text-sm text-slate-400">Aucune dépense récurrente détectée dans vos transactions récentes (minimum 3 occurrences régulièrement espacées).</p>
        </section>

        <!-- Rapports consolidés -->
        <section v-if="reports" class="grid gap-4 lg:grid-cols-3">
            <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Charges récurrentes / mois</p>
                <p class="mt-1 text-3xl font-bold text-indigo-600">{{ money(reports.monthly_total) }}</p>
                <p class="mt-1 text-xs text-slate-400">≈ {{ money(reports.annual_estimate) }} / an · {{ reports.active_count }} élément(s) actif(s)</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Poids vs revenus du mois</p>
                <p class="mt-1 text-3xl font-bold" :class="(reports.recurring_weight_pct ?? 0) > 40 ? 'text-rose-600' : 'text-emerald-600'">
                    {{ reports.recurring_weight_pct !== null ? reports.recurring_weight_pct + ' %' : '—' }}
                </p>
                <p class="mt-1 text-xs text-slate-400">Revenus : {{ money(reports.income_month) }}</p>
            </article>
            <article class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Reste après charges</p>
                <p class="mt-1 text-3xl font-bold text-slate-900 dark:text-white">{{ reports.remaining_after_charges !== null ? money(reports.remaining_after_charges) : '—' }}</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ reports.disclaimer }}</p>
            </article>
        </section>

        <!-- Détails rapport -->
        <section v-if="reports" class="grid gap-4 lg:grid-cols-3">
            <article v-for="block in reportBlocks" :key="block.title" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <h3 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-400">{{ block.title }}</h3>
                <ul class="space-y-2 text-sm">
                    <li v-for="(value, label) in block.rows" :key="String(label)" class="flex items-center justify-between gap-3">
                        <span class="min-w-0 truncate text-slate-600 dark:text-slate-300">{{ label }}</span>
                        <strong class="shrink-0 text-slate-900 dark:text-white">{{ money(Number(value)) }}</strong>
                    </li>
                </ul>
                <p v-if="!Object.keys(block.rows).length" class="text-xs text-slate-400">Aucune donnée.</p>
            </article>
        </section>

        <!-- Hausses tarifaires + export -->
        <section v-if="reports" class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="min-w-0 flex-1">
                <h3 class="mb-2 text-sm font-bold uppercase tracking-wide text-slate-400">📈 Hausses tarifaires (90 j)</h3>
                <ul v-if="reports.price_hikes_90d.length" class="space-y-1 text-sm">
                    <li v-for="(h, i) in reports.price_hikes_90d" :key="i" class="text-slate-600 dark:text-slate-300">
                        <strong>{{ h.subscription }}</strong> : {{ money(h.from) }} → <span class="font-bold text-amber-600">{{ money(h.to) }}</span> ({{ h.effective_from }})
                    </li>
                </ul>
                <p v-else class="text-xs text-slate-400">Aucune hausse tarifaire enregistrée sur 90 jours.</p>
            </div>
            <button @click="exportCsv" class="rounded-lg bg-slate-800 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-slate-700 dark:bg-indigo-600 dark:hover:bg-indigo-700">⬇ Export CSV</button>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { api, fmtEUR, getToken } from '../api/client';

interface Suggestion {
    label: string; occurrences: number; avg_amount: number; median_interval_days: number;
    stability_pct: number; price_trend_pct: number; suggested_frequency: string;
    confidence: number; last_occurrence: string; already_tracked: boolean;
}
interface Reports {
    monthly_total: number; annual_estimate: number; active_count: number;
    by_category: Record<string, number>; by_provider: Record<string, number>;
    top_costs: { name: string; kind: string; monthly_equivalent: number }[];
    price_hikes_90d: { subscription?: string; from: number; to: number; effective_from?: string }[];
    income_month: number; recurring_weight_pct: number | null; remaining_after_charges: number | null;
    disclaimer: string;
}

const money = (v: number | string) => fmtEUR(Number(v));

const detect = ref<{ analyzed: number; suggestions: Suggestion[] }>({ analyzed: 0, suggestions: [] });
const reports = ref<Reports | null>(null);
const error = ref('');
const success = ref('');

const reportBlocks = computed(() => {
    if (!reports.value) return [];
    const sortDesc = (o: Record<string, number>) => Object.fromEntries(Object.entries(o).sort((a, b) => b[1] - a[1]).slice(0, 8));
    return [
        { title: 'Coût par catégorie', rows: sortDesc(reports.value.by_category) as Record<string, number> },
        { title: 'Coût par fournisseur', rows: sortDesc(reports.value.by_provider) as Record<string, number> },
        { title: 'Top charges les plus coûteuses (€/mois)', rows: Object.fromEntries(reports.value.top_costs.map((t) => [t.name, t.monthly_equivalent])) },
    ];
});

async function load() {
    error.value = '';
    try {
        const [d, r] = await Promise.all([
            api<{ analyzed: number; suggestions: Suggestion[] }>('/recurring/detect'),
            api<Reports>('/recurring/reports'),
        ]);
        detect.value = d;
        reports.value = r;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function createFromSuggestion(s: Suggestion) {
    if (!window.confirm(`Créer « ${s.label} » à ${money(s.avg_amount)} par cycle de ${s.median_interval_days} jours ?`)) return;
    error.value = ''; success.value = '';
    try {
        await api('/subscriptions', { method: 'POST', body: {
            name: s.label, kind: 'subscription', frequency: s.suggested_frequency,
            amount: String(s.avg_amount), currency: 'EUR', status: 'active',
            notes: `Créé depuis la détection automatique (confiance ${s.confidence} %).`,
        } });
        success.value = `« ${s.label} » créé ✓`;
        s.already_tracked = true;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Création impossible.';
    }
}

async function exportCsv() {
    try {
        const token = getToken();
        const res = await fetch('/api/v1/recurring/export.csv', { headers: { Authorization: `Bearer ${token}` } });
        if (!res.ok) throw new Error(`Export impossible (HTTP ${res.status})`);
        const blob = await res.blob();
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url; a.download = 'nexus_charges_recurrentes.csv';
        a.click(); URL.revokeObjectURL(url);
        success.value = 'Export CSV téléchargé ✓';
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Export impossible.';
    }
}

onMounted(load);
</script>
<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Statistiques et analyses</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Tendances de paiement, répartition des coûts et meilleurs fournisseurs — calculées depuis votre historique réel.</p>
        </header>

        <!-- KPIs -->
        <section v-if="stats" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Coût mensuel équivalent</p>
                <p class="mt-1 text-2xl font-bold text-indigo-600">{{ fmtEUR(stats.monthly_total) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Projection annuelle</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(stats.annualized_total) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Éléments actifs</p>
                <p class="mt-1 text-2xl font-bold text-emerald-600">{{ stats.active_count }}</p>
            </div>
            <div class="rounded-2xl border p-5 dark:bg-slate-800" :class="stats.overdue_count > 0 ? 'border-rose-300' : 'border-slate-200'">
                <p class="text-xs uppercase tracking-wide text-slate-400">En retard</p>
                <p class="mt-1 text-2xl font-bold" :class="stats.overdue_count > 0 ? 'text-rose-600' : 'text-emerald-600'">{{ stats.overdue_count }}</p>
            </div>
        </section>

        <!-- Graphiques -->
        <section v-if="stats" class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 font-bold text-slate-900 dark:text-white">Paiements par mois (6 derniers mois)</h2>
                <div ref="monthChart" class="h-64 w-full"></div>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 font-bold text-slate-900 dark:text-white">Top fournisseurs (coût mensuel équivalent)</h2>
                <ul v-if="stats.top_providers.length" class="space-y-3">
                    <li v-for="(p, i) in stats.top_providers" :key="p.name">
                        <div class="mb-1 flex justify-between text-sm">
                            <span class="truncate font-medium text-slate-700 dark:text-slate-200">{{ i + 1 }}. {{ p.name }} <span class="text-xs text-slate-400">({{ p.count }})</span></span>
                            <span class="shrink-0 font-bold text-slate-900 dark:text-white">{{ fmtEUR(p.monthly_equivalent) }}/mois</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                            <div class="h-full rounded-full bg-indigo-500 transition-all" :style="{ width: providerPct(p.monthly_equivalent) + '%' }"></div>
                        </div>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-400">Pas encore suffisamment de données — marquez des paiements pour alimenter cette analyse.</p>
            </div>
        </section>

        <!-- Répartition par type (HTML, sans graphique) -->
        <section v-if="stats" class="grid gap-4 sm:grid-cols-2">
            <div v-for="(b, key) in stats.by_kind" :key="key" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">{{ key === 'charge' ? 'Charges fixes' : 'Abonnements' }}</p>
                <p class="mt-1 text-xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(b.monthly_equivalent) }} / mois</p>
                <p class="mt-1 text-xs text-slate-400">{{ b.count }} élément(s) actif(s)</p>
            </div>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import * as echarts from 'echarts';
import { api, fmtEUR } from '../api/client';

interface Analytics {
    monthly_total: number; annualized_total: number; active_count: number; overdue_count: number;
    by_kind: Record<string, { count: number; monthly_equivalent: number }>;
    top_providers: Array<{ name: string; count: number; monthly_equivalent: number }>;
    payments_by_month: Array<{ month: string; total: number; count: number }>;
}

const stats = ref<Analytics | null>(null);
const error = ref('');
const monthChart = ref<HTMLElement>();
let chart: echarts.ECharts | null = null;

function providerPct(v: number): number {
    const max = Math.max(...(stats.value?.top_providers.map((p) => p.monthly_equivalent) ?? [0]), 1);
    return Math.round((v / max) * 100);
}

function monthLabel(key: string): string {
    const [y, m] = key.split('-').map(Number);
    const names = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return `${names[m - 1] ?? m} ${y}`;
}

async function load() {
    error.value = '';
    try {
        stats.value = await api<Analytics>('/subscriptions/analytics');
        await nextTick();
        renderChart();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

function renderChart() {
    if (!monthChart.value || !stats.value) return;
    chart?.dispose();
    chart = echarts.init(monthChart.value);
    const months = stats.value.payments_by_month;
    chart.setOption({
        tooltip: { trigger: 'axis' },
        grid: { left: 40, right: 12, top: 20, bottom: 30 },
        xAxis: { type: 'category', data: months.map((m) => monthLabel(m.month)), axisLabel: { fontSize: 11 } },
        yAxis: { type: 'value', axisLabel: { formatter: (v: number) => v + ' €' } },
        series: [{
            name: 'Total payé',
            type: 'bar',
            data: months.map((m) => m.total),
            itemStyle: { color: '#6366f1', borderRadius: [6, 6, 0, 0] },
            barMaxWidth: 42,
        }],
    });
}

onMounted(() => void load());
onBeforeUnmount(() => chart?.dispose());
</script>
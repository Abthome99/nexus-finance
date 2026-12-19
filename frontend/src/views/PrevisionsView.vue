<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">

        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">🔮 Prévisions financières</h1>
                <p class="mt-0.5 text-sm text-slate-400">{{ data?.method_note ?? 'Projection sur moyennes réelles — hypothèses toujours affichées.' }}</p>
            </div>
            <button @click="load" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40">⟳ Actualiser</button>
        </header>

        <!-- Sélecteurs horizon + solde actuel -->
        <section class="flex flex-wrap items-center gap-3">
            <div class="flex rounded-xl border border-white/10 bg-white/5 p-1">
                <button v-for="h in [7, 30, 60, 90]" :key="h" @click="horizon = h; load()"
                    class="rounded-lg px-4 py-1.5 text-sm font-semibold transition" :class="horizon === h ? 'bg-gradient-to-r from-cyan-500 to-violet-600 text-white shadow' : 'text-slate-400 hover:text-white'">{{ h }} jours</button>
            </div>
            <p class="text-sm text-slate-300">Solde actuel : <strong class="text-lg font-extrabold text-white">{{ money(data?.balance_now ?? 0) }} €</strong></p>
            <p v-if="data" class="text-[11px] text-slate-500">Base : {{ data.sampled_transactions }} transactions postées sur {{ data.period_days }} j · revenus moy. {{ money(data.avg_daily_income) }} €/j · dépenses {{ money(data.avg_daily_expense) }} €/j</p>
        </section>

        <!-- Cartes scénarios -->
        <section class="grid gap-4 sm:grid-cols-3">
            <article v-for="(label, key) in SCENARIO_LABELS" :key="key"
                @click="scenario = String(key)"
                class="cursor-pointer rounded-2xl border p-5 backdrop-blur-xl transition hover:-translate-y-1"
                :class="scenario === key ? 'border-cyan-400/50 bg-gradient-to-br from-blue-950/60 to-slate-950/60 shadow-[0_0_24px_rgba(56,189,248,.2)]' : 'border-white/10 bg-slate-950/45'">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">{{ label }}</p>
                <p class="mt-1 text-2xl font-extrabold" :class="(data?.scenarios?.[String(key)]?.balance_end ?? 0) >= (data?.balance_now ?? 0) ? 'text-emerald-300' : 'text-rose-300'">
                    {{ money(data?.scenarios?.[String(key)]?.balance_end ?? 0) }} €
                </p>
                <p class="mt-1 text-[11px] text-slate-400">incertitude ± {{ data?.scenarios?.[String(key)]?.uncertainty_percent ?? '—' }} %</p>
            </article>
        </section>

        <!-- Graphique projeté -->
        <section class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
            <h2 class="mb-3 text-sm font-bold text-white">📈 Projection du solde sur {{ horizon }} jours</h2>
            <div v-if="chartEl" ref="chartEl" class="h-72 w-full"></div>
            <p v-else class="py-16 text-center text-sm text-slate-500">Pas encore assez de données pour projeter — ajoutez comptes et transactions.</p>

            <!-- Hypothèses du scénario sélectionné (spec : toujours affichées) -->
            <div v-if="selectedScenario" class="mt-4 grid gap-2 rounded-xl border border-white/10 bg-white/[.04] p-4 text-[12px] sm:grid-cols-3">
                <p><span class="text-slate-400">Scénario :</span> <strong class="text-white">{{ SCENARIO_LABELS[scenario] ?? scenario }}</strong></p>
                <p><span class="text-slate-400">Revenus/j projetés :</span> <strong class="text-emerald-300">{{ money(selectedScenario.assumptions.revenus_moyens_jour) }} €</strong></p>
                <p><span class="text-slate-400">Dépenses/j projetées :</span> <strong class="text-rose-300">{{ money(selectedScenario.assumptions.depenses_moyennes_jour) }} €</strong></p>
            </div>
        </section>

        <!-- Charges récurrentes rappel -->
        <section v-if="data" class="rounded-2xl border border-violet-400/25 bg-gradient-to-b from-violet-950/40 to-slate-950/40 p-5 backdrop-blur-xl">
            <p class="text-sm text-slate-300">📌 Vos charges récurrentes actives représentent ≈ <strong class="text-violet-200">{{ money(data.recurring_monthly_estimate) }} € / mois</strong> — déjà intégrées dans les moyennes de dépenses observées (aucune double comptabilisation).</p>
        </section>

        <p v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-300">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

const money = (v: number) => fmtEUR(Number.isFinite(v) ? v : 0);

interface ScenarioData {
    assumptions: { revenus_moyens_jour: number; depenses_moyennes_jour: number; base_historique?: string };
    uncertainty_percent: number | string;
    balance_end: number;
    points: { day: number; date_projection: string; balance: number }[];
}
interface ForecastData {
    horizon_days: number; balance_now: number; avg_daily_income: number; avg_daily_expense: number;
    recurring_monthly_estimate: number; sampled_transactions: number; period_days: number; method_note: string;
    scenarios: Record<string, ScenarioData>;
}

const SCENARIO_LABELS: Record<string, string> = { optimistic: '🌞 Optimiste', realistic: '⚖️ Réaliste', cautious: '🌧️ Prudent' };

const data = ref<ForecastData | null>(null);
const horizon = ref(30);
const scenario = ref('realistic');
const error = ref('');
const chartEl = ref<HTMLElement | null>(null);
let chart: import('echarts').ECharts | null = null;

const selectedScenario = computed(() => data.value?.scenarios?.[scenario.value] ?? null);

async function load() {
    error.value = '';
    try {
        data.value = await api<ForecastData>(`/forecasts/projections?horizon=${horizon.value}`);
        await renderChart();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Prévisions indisponibles.'; }
}

async function renderChart() {
    if (!chartEl.value || !data.value) return;
    const echarts = await import('echarts');
    if (!chart) chart = echarts.init(chartEl.value);
    const colors: Record<string, string> = { optimistic: '#34d399', realistic: '#38bdf8', cautious: '#fb7185' };
    const series = Object.entries(data.value.scenarios).map(([key, sc]) => ({
        name: SCENARIO_LABELS[key] ?? key,
        type: 'line', smooth: true, symbol: 'circle', symbolSize: 4,
        data: sc.points.map((p) => [p.date_projection, p.balance]),
        lineStyle: { width: key === scenario.value ? 3 : 1.2, color: colors[key], type: key === scenario.value ? 'solid' as const : 'dashed' as const },
        itemStyle: { color: colors[key] },
        areaStyle: key === scenario.value ? { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: `${colors[key]}40` }, { offset: 1, color: 'transparent' }]) } : undefined,
    }));
    chart.setOption({
        tooltip: { trigger: 'axis', backgroundColor: 'rgba(15,23,42,.9)', borderColor: 'rgba(148,163,184,.25)', textStyle: { color: '#e2e8f0' }, valueFormatter: (v: unknown) => money(Number(v)) + ' €' },
        legend: { top: 0, right: 0, textStyle: { color: '#94a3b8', fontSize: 11 } },
        grid: { left: 60, right: 12, top: 28, bottom: 24 },
        xAxis: { type: 'category', data: data.value.scenarios.realistic?.points.map((p) => p.date_projection) ?? [], axisLabel: { color: '#64748b', fontSize: 10 }, axisLine: { lineStyle: { color: 'rgba(148,163,184,.25)' } } },
        yAxis: { type: 'value', splitLine: { lineStyle: { color: 'rgba(148,163,184,.12)' } }, axisLabel: { color: '#64748b', fontSize: 10, formatter: (v: number) => Math.abs(v) >= 1000 ? (v / 1000).toFixed(1) + 'k €' : v + ' €' } },
        series,
    });
}
function onResize() { chart?.resize(); }

onMounted(async () => { window.addEventListener('resize', onResize); await load(); });
onBeforeUnmount(() => { window.removeEventListener('resize', onResize); chart?.dispose(); });
</script>

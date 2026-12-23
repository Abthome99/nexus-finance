<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { api, fmtEUR, fetchBinary, downloadBlob } from '../api/client';

// ---------- Types du contrat API /reports/summary ----------
type MonthlyPoint = { mois: string; revenus: number; depenses: number };
type CatRow = { categorie: string; total: number; nombre: number; pourcentage: number };
type Summary = {
    period: { from: string; to: string };
    totals: { revenus: number; depenses: number; net: number; nombre_operations: number };
    mois_par_mois: MonthlyPoint[];
    top_depenses_categories: CatRow[];
    top_revenus_categories: CatRow[];
};
type TxRow = {
    date: string;
    type: string;
    description: string;
    amount: number | string;
    category?: { name?: string } | null;
};

// ---------- État ----------
const loading = ref(false);
const error = ref('');
const data = ref<Summary | null>(null);
const exportBusy = ref(false);
const lastSync = ref<Date | null>(null);
const syncLabel = computed(() => (lastSync.value ? lastSync.value.toLocaleTimeString('fr-FR') : '—'));
const preset = ref<'mois' | 'trim3' | 'annee' | 'perso'>('mois');
const customFrom = ref('');
const customTo = ref('');

let chart: import('echarts').ECharts | null = null;
let chartEl: HTMLElement | undefined;

// ---------- Helpers ----------
const iso = (d: Date) => d.toISOString().slice(0, 10);
const MOIS_FR = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const labelMois = (m: string) => {
    const [yy, mm] = m.split('-');
    return `${MOIS_FR[parseInt(mm, 10) - 1] ?? mm} ${yy}`;
};

function rangeFor(p: typeof preset.value): { from: string; to: string } {
    const now = new Date();
    if (p === 'mois') return { from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to: iso(now) };
    if (p === 'trim3') {
        const f = new Date(now.getFullYear(), now.getMonth() - 2, 1);
        return { from: iso(f), to: iso(now) };
    }
    if (p === 'annee') return { from: iso(new Date(now.getFullYear(), 0, 1)), to: iso(now) };
    return { from: customFrom.value || iso(new Date(now.getFullYear(), 0, 1)), to: customTo.value || iso(now) };
}

async function charger() {
    loading.value = true;
    error.value = '';
    try {
        const { from, to } = rangeFor(preset.value);
        data.value = await api<Summary>(`reports/summary?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
        lastSync.value = new Date();
        await nextTick();
        dessinerGraph();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Erreur de chargement du rapport.';
        data.value = null;
    } finally {
        loading.value = false;
    }
}

function choisir(p: typeof preset.value) {
    preset.value = p;
    void charger();
}

// ---------- Graphique (même pattern que DashboardView) ----------
async function dessinerGraph() {
    if (!data.value || !chartEl) return;
    const echarts = await import('echarts');
    if (!chart) { chart = echarts.init(chartEl); }
    const pts = data.value.mois_par_mois;
    chart.setOption({
        tooltip: {
            trigger: 'axis',
            valueFormatter: (v: unknown) => fmtEUR(Number(v)),
        },
        legend: { data: ['Revenus', 'Dépenses'], top: 0, textStyle: { color: '#94a3b8' } },
        grid: { left: 50, right: 20, top: 36, bottom: 28 },
        xAxis: {
            type: 'category',
            data: pts.map((p) => labelMois(p.mois)),
            axisLine: { lineStyle: { color: '#334155' } },
            axisLabel: { color: '#94a3b8' },
        },
        yAxis: {
            type: 'value',
            splitLine: { lineStyle: { color: 'rgba(51,65,85,.4)' } },
            axisLabel: { color: '#94a3b8', formatter: (v: number) => `${Math.round(v / 1000)}k €` },
        },
        series: [
            {
                name: 'Revenus', type: 'line', smooth: true, symbol: 'circle', symbolSize: 6,
                itemStyle: { color: '#34d399' }, lineStyle: { width: 2.5 },
                areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: 'rgba(52,211,153,.30)' }, { offset: 1, color: 'rgba(52,211,153,0)' }]) },
                data: pts.map((p) => p.revenus),
            },
            {
                name: 'Dépenses', type: 'line', smooth: true, symbol: 'circle', symbolSize: 6,
                itemStyle: { color: '#60a5fa' }, lineStyle: { width: 2.5 },
                areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: 'rgba(96,165,250,.25)' }, { offset: 1, color: 'rgba(96,165,250,0)' }]) },
                data: pts.map((p) => p.depenses),
            },
        ],
    }, true);
}

// ---------- Export XLSX / PDF côté serveur (données RÉELLES du foyer) ----------
const fileExportBusy = ref<string | null>(null);

async function exporterFichier(format: 'xlsx' | 'pdf') {
    fileExportBusy.value = format; error.value = '';
    const { from, to } = rangeFor(preset.value);
    try {
        const blob = await fetchBinary(`exports/${format}?from=${encodeURIComponent(from)}&to=${encodeURIComponent(to)}`);
        downloadBlob(blob, `rapport-nexus-finance_${from}_${to}.${format}`);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Export impossible.';
    } finally {
        fileExportBusy.value = null;
    }
}

// ---------- Export CSV côté navigateur (données réelles, zéro démo) ----------
async function exporterCsv() {
    const { from, to } = rangeFor(preset.value);
    exportBusy.value = true;
    try {
        const res = await api<{ data: TxRow[] }>(`transactions?date_from=${encodeURIComponent(from)}&date_to=${encodeURIComponent(to)}&per_page=200`);
        const lignes = (res.data ?? []).map((t) => [
            t.date,
            t.type === 'income' ? 'Revenu' : t.type === 'expense' ? 'Dépense' : t.type === 'refund' ? 'Remboursement' : 'Virement',
            (t.description ?? '').replace(/;/g, ' ').replace(/["\r\n]/g, ' '),
            t.category?.name ?? '',
            String(Number(t.amount).toFixed(2)).replace('.', ','),
        ].join(';'));
        const entete = 'date;type;description;categorie;montant';
        const blob = new Blob([`${entete}\n${lignes.join('\n')}`], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `rapport-nexus_${from}_${to}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Export CSV impossible.';
    } finally {
        exportBusy.value = false;
    }
}

// ---------- Synchronisation automatique : recalcul silencieux toutes les 60 s ----------
// (le rapport est toujours recalculé depuis PostgreSQL — jamais de données en cache)
function refreshIfVisible() {
    if (document.visibilityState === 'visible' && !loading.value) { void charger(); }
}

onMounted(() => {
    void charger();
    window.addEventListener('resize', () => chart?.resize());
    window.addEventListener('focus', refreshIfVisible);
    document.addEventListener('visibilitychange', refreshIfVisible);
    window.setInterval(refreshIfVisible, 60_000);
});
</script>

<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Rapports & statistiques</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Tous les chiffres sont calculés depuis vos transactions réelles — aucune donnée de démonstration.</p>
            <p class="mt-1 flex items-center gap-2 text-xs" :class="loading ? 'text-amber-500' : 'text-emerald-600 dark:text-emerald-400'">
                <span v-if="loading">⟳ Synchronisation en cours…</span>
                <span v-else>● Connecté — maj automatique toutes les 60 s · dernière synchro : {{ syncLabel }}</span>
            </p>
        </div>

        <!-- Barre de contrôles : période + actions -->
        <div class="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="flex gap-2">
                <button @click="choisir('mois')" :class="preset === 'mois' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300'" class="rounded-lg px-3 py-1.5 text-sm font-medium transition">Ce mois</button>
                <button @click="choisir('trim3')" :class="preset === 'trim3' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300'" class="rounded-lg px-3 py-1.5 text-sm font-medium transition">3 mois</button>
                <button @click="choisir('annee')" :class="preset === 'annee' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300'" class="rounded-lg px-3 py-1.5 text-sm font-medium transition">Cette année</button>
            </div>
            <div class="flex items-center gap-2">
                <input v-model="customFrom" type="date" @change="choisir('perso')" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200" />
                <span class="text-slate-400">→</span>
                <input v-model="customTo" type="date" @change="choisir('perso')" class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200" />
            </div>
            <div class="ml-auto flex gap-2">
                <button @click="charger()" :disabled="loading" class="rounded-lg bg-slate-100 px-3 py-1.5 text-sm font-medium text-slate-600 transition hover:bg-slate-200 disabled:opacity-50 dark:bg-slate-700 dark:text-slate-300">{{ loading ? 'Chargement…' : 'Actualiser' }}</button>
                <button @click="exporterCsv()" :disabled="exportBusy || !data" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-emerald-500 disabled:opacity-50">{{ exportBusy ? 'Export…' : 'Exporter en CSV' }}</button>
                <button @click="exporterFichier('xlsx')" :disabled="fileExportBusy !== null || !data" class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-blue-700 disabled:opacity-50">{{ fileExportBusy === 'xlsx' ? 'Excel…' : '📊 Excel' }}</button>
                <button @click="exporterFichier('pdf')" :disabled="fileExportBusy !== null || !data" class="rounded-lg bg-rose-600 px-3 py-1.5 text-sm font-medium text-white transition hover:bg-rose-700 disabled:opacity-50">{{ fileExportBusy === 'pdf' ? 'PDF…' : '📄 PDF' }}</button>
            </div>
        </div>

        <p v-if="error" class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-900/20 dark:text-rose-300">{{ error }}</p>

        <div v-if="loading && !data" class="py-16 text-center text-sm text-slate-400">Calcul du rapport en cours…</div>

        <template v-if="data">
            <!-- KPIs -->
            <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Revenus</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ fmtEUR(data.totals.revenus) }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Dépenses</p>
                    <p class="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">{{ fmtEUR(data.totals.depenses) }}</p>
                </div>
                <div class="rounded-2xl border p-5 dark:bg-slate-800" :class="data.totals.net >= 0 ? 'border-emerald-300 dark:border-emerald-700' : 'border-rose-300 dark:border-rose-700'">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Résultat net</p>
                    <p class="mt-1 text-2xl font-bold" :class="data.totals.net >= 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">{{ fmtEUR(data.totals.net) }}</p>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Opérations</p>
                    <p class="mt-1 text-2xl font-bold text-indigo-600 dark:text-indigo-400">{{ data.totals.nombre_operations }}</p>
                </div>
            </section>

            <!-- Courbe mensuelle -->
            <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Évolution mensuelle (revenus vs dépenses)</h2>
                <div ref="chartEl" style="height: 320px; width: 100%;"></div>
            </section>

            <!-- Classements par catégorie -->
            <section class="grid gap-4 lg:grid-cols-2">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <h2 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">Top dépenses par catégorie</h2>
                    <p v-if="!data.top_depenses_categories.length" class="text-sm text-slate-400">Aucune dépense catégorisée sur la période.</p>
                    <ul v-else class="space-y-3">
                        <li v-for="c in data.top_depenses_categories" :key="'d-' + c.categorie">
                            <div class="flex justify-between text-sm">
                                <span class="font-medium text-slate-700 dark:text-slate-200">{{ c.categorie }}</span>
                                <span class="font-semibold text-rose-600 dark:text-rose-400">{{ fmtEUR(c.total) }}</span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-700">
                                <div class="h-2 rounded-full bg-rose-500" :style="{ width: Math.min(100, c.pourcentage) + '%' }"></div>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-400">{{ c.nombre }} opération(s) · {{ c.pourcentage.toFixed(1) }} % des dépenses</p>
                        </li>
                    </ul>
                </div>
                <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                    <h2 class="mb-4 text-sm font-semibold text-slate-700 dark:text-slate-200">Top revenus par catégorie</h2>
                    <p v-if="!data.top_revenus_categories.length" class="text-sm text-slate-400">Aucun revenu catégorisé sur la période.</p>
                    <ul v-else class="space-y-3">
                        <li v-for="c in data.top_revenus_categories" :key="'r-' + c.categorie">
                            <div class="flex justify-between text-sm">
                                <span class="font-medium text-slate-700 dark:text-slate-200">{{ c.categorie }}</span>
                                <span class="font-semibold text-emerald-600 dark:text-emerald-400">{{ fmtEUR(c.total) }}</span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-700">
                                <div class="h-2 rounded-full bg-emerald-500" :style="{ width: Math.min(100, c.pourcentage) + '%' }"></div>
                            </div>
                            <p class="mt-0.5 text-xs text-slate-400">{{ c.nombre }} opération(s) · {{ c.pourcentage.toFixed(1) }} % des revenus</p>
                        </li>
                    </ul>
                </div>
            </section>

            <p class="text-xs text-slate-400 dark:text-slate-500">
                ℹ️ Définitions : les Revenus incluent les remboursements ; les virements entre comptes sont neutres (exclus du net).
                « Sans catégorie » regroupe les opérations qui n'ont pas encore de catégorie — classez vos transactions pour enrichir le rapport.
            </p>
        </template>
    </div>
</template>

<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">

        <!-- ═══════ EN-TÊTE ═══════ -->
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">🏠 Patrimoine</h1>
                <p class="mt-0.5 text-sm text-slate-400">Actifs, passifs et patrimoine net — valorisations manuelles datées, aucune estimation masquée comme réelle.</p>
            </div>
            <button @click="load" class="rounded-xl border border-white/10 bg-white/5 px-4 py-2 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40">⟳ Actualiser</button>
        </header>

        <!-- ═══════ KPIs PATRIMONIAUX ═══════ -->
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-2xl border border-cyan-400/30 bg-gradient-to-br from-blue-950/60 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Total actifs</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(summary?.total_assets ?? 0) }}</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ summary?.assets_count ?? 0 }} actif(s)</p>
            </article>
            <article class="rounded-2xl border border-rose-400/30 bg-gradient-to-br from-rose-950/50 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Total passifs</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(summary?.total_liabilities ?? 0) }}</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ summary?.liabilities_count ?? 0 }} passif(s)</p>
            </article>
            <article class="rounded-2xl border p-5 backdrop-blur-xl transition" :class="(summary?.net_worth ?? 0) >= 0 ? 'border-violet-400/30 bg-gradient-to-br from-violet-950/60 to-slate-950/60' : 'border-rose-500/40 bg-rose-950/40'">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Patrimoine net</p>
                <p class="mt-1 text-2xl font-extrabold" :class="(summary?.net_worth ?? 0) >= 0 ? 'text-violet-200' : 'text-rose-300'">{{ money(summary?.net_worth ?? 0) }}</p>
                <p class="mt-1 text-[11px] text-slate-400">Actifs − passifs</p>
            </article>
            <article class="rounded-2xl border border-emerald-400/30 bg-gradient-to-br from-emerald-950/50 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Liquidités (comptes)</p>
                <p class="mt-1 text-2xl font-extrabold text-emerald-200">{{ money(liquides) }}</p>
                <p class="mt-1 text-[11px] text-slate-400">⚠️ ≠ patrimoine net — deux notions distinctes</p>
            </article>
        </section>

        <!-- ═══════ Répartitions + Évolution ═══════ -->
        <section class="grid gap-4 xl:grid-cols-[1fr_1.4fr]">

            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <h2 class="mb-4 text-sm font-bold text-white">🧭 Répartition des actifs</h2>
                <div v-if="assetSlices.length" class="flex items-center gap-5">
                    <div class="relative h-36 w-36 shrink-0 rounded-full"
                        :style="{ background: conicGradient(assetSlices.map(s => ({ color: s.color, value: s.value }))) }">
                        <span class="absolute inset-[19%] grid place-items-center rounded-full bg-slate-950/90 text-center">
                            <span><strong class="block text-sm text-white">{{ money(summary?.total_assets ?? 0) }}</strong><small class="text-[10px] text-slate-400">actifs</small></span>
                        </span>
                    </div>
                    <ul class="min-w-0 flex-1 space-y-2 text-xs">
                        <li v-for="(s, i) in assetSlices" :key="i" class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="{ background: s.color }"></span>
                            <span class="min-w-0 flex-1 truncate text-slate-300">{{ s.label }} ({{ s.count }})</span>
                            <strong class="text-white">{{ money(s.value) }}</strong>
                        </li>
                    </ul>
                </div>
                <p v-else class="py-10 text-center text-sm text-slate-500">Aucun actif enregistré — ajoutez-en ci-dessous.</p>
            </article>

            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <h2 class="mb-3 text-sm font-bold text-white">📈 Évolution de la valorisation (12 mois)</h2>
                <div v-if="trendHasData" ref="trendEl" class="h-56 w-full"></div>
                <p v-else class="py-10 text-center text-sm text-slate-500">Enregistrez au moins une valorisation pour voir l'évolution patrimoniale.</p>
            </article>
        </section>

        <!-- ═══════ ACTIFS ═══════ -->
        <section class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white">💎 Mes actifs</h2>
                <button @click="showAssetForm = !showAssetForm" class="rounded-lg bg-cyan-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-cyan-500">+ Ajouter un actif</button>
            </div>

            <!-- Formulaire rapide -->
            <form v-if="showAssetForm" @submit.prevent="createAsset" class="mb-4 grid gap-3 rounded-xl border border-white/10 bg-white/[.04] p-4 sm:grid-cols-2 lg:grid-cols-5">
                <input v-model="assetForm.name" placeholder="Nom (ex : Maison principale)" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500 focus:outline-none sm:col-span-2">
                <select v-model="assetForm.type" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                    <option v-for="t in ASSET_TYPES" :key="t.key" :value="t.key">{{ t.label }}</option>
                </select>
                <input v-model="assetForm.current_value" type="number" step="0.01" min="0" placeholder="Valeur actuelle (€)" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                <input v-model="assetForm.acquisition_date" type="date" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                <button type="submit" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-500 lg:col-span-1">Enregistrer</button>
            </form>

            <ul v-if="assets.length" class="grid gap-3 sm:grid-cols-2">
                <li v-for="a in assets" :key="a.id" class="rounded-xl border border-white/5 bg-white/[.04] p-4 transition hover:border-cyan-400/25">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-white">{{ a.name }}</p>
                            <p class="text-[11px] text-slate-400">{{ assetTypeLabel(a.type) }} · {{ money(Number(a.current_value)) }}{{ a.currency !== 'EUR' ? ' (' + a.currency + ')' : '' }}</p>
                        </div>
                        <button @click="removeAsset(a)" class="shrink-0 rounded-lg border border-rose-400/30 px-2 py-1 text-[11px] font-bold text-rose-300 transition hover:bg-rose-500/15">🗑</button>
                    </div>
                    <!-- Enregistrement d'une valorisation datée -->
                    <div class="mt-3 flex gap-2">
                        <input v-model="valuationForms[a.id]" type="date" class="flex-1 rounded-lg border border-white/10 bg-slate-900/60 px-2 py-1.5 text-[11px] text-white" :title="'Date de la valorisation'">
                        <input v-model="valuationValues[a.id]" type="number" step="0.01" min="0" placeholder="Nouvelle valeur €" class="w-36 rounded-lg border border-white/10 bg-slate-900/60 px-2 py-1.5 text-[11px] text-white">
                        <button @click="addValuation(a)" class="rounded-lg bg-violet-600 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-violet-500">📈 Valoriser</button>
                    </div>
                </li>
            </ul>
            <p v-else class="py-8 text-center text-sm text-slate-500">Aucun actif — commencez par votre logement ou votre compte épargne.</p>
        </section>

        <!-- ═══════ PASSIFS ═══════ -->
        <section class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white">📉 Mes passifs (crédits & dettes)</h2>
                <button @click="showLiabForm = !showLiabForm" class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-rose-500">+ Ajouter un passif</button>
            </div>

            <form v-if="showLiabForm" @submit.prevent="createLiability" class="mb-4 grid gap-3 rounded-xl border border-white/10 bg-white/[.04] p-4 sm:grid-cols-2 lg:grid-cols-6">
                <input v-model="liabForm.name" placeholder="Nom (ex : Prêt immobilier)" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500 sm:col-span-2">
                <select v-model="liabForm.type" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                    <option v-for="t in LIAB_TYPES" :key="t.key" :value="t.key">{{ t.label }}</option>
                </select>
                <input v-model="liabForm.principal_amount" type="number" step="0.01" min="0" placeholder="Capital initial €" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                <input v-model="liabForm.interest_rate" type="number" step="0.01" min="0" placeholder="Taux % annuel" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                <input v-model.number="liabForm.duration_months" type="number" step="1" min="1" placeholder="Durée (mois)" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-rose-500">Enregistrer</button>
            </form>

            <ul v-if="liabilities.length" class="grid gap-3 sm:grid-cols-2">
                <li v-for="l in liabilities" :key="l.id" class="rounded-xl border border-white/5 bg-white/[.04] p-4 transition hover:border-rose-400/25">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-bold text-white">{{ l.name }}</p>
                            <p class="text-[11px] text-slate-400">{{ liabTypeLabel(l.type) }} · capital {{ money(Number(l.principal_amount)) }} €</p>
                        </div>
                        <button @click="removeLiability(l)" class="shrink-0 rounded-lg border border-rose-400/30 px-2 py-1 text-[11px] font-bold text-rose-300 transition hover:bg-rose-500/15">🗑</button>
                    </div>
                    <p class="mt-2 text-lg font-extrabold text-rose-200">Reste dû : {{ money(effective(l)) }}</p>
                    <!-- Info amortissement calculée localement (formule d'annuité française) -->
                    <div v-if="Number(l.interest_rate) > 0 && Number(l.duration_months) > 0" class="mt-2 rounded-lg border border-white/5 bg-slate-900/40 px-3 py-2 text-[11px] leading-relaxed text-slate-400">
                        💳 Mensualité estimée : <strong class="text-white">{{ money(annuity(Number(l.principal_amount), Number(l.interest_rate), Number(l.duration_months))) }} €</strong>
                        · Coût total des intérêts : <strong class="text-amber-300">{{ money(totalInterest(Number(l.principal_amount), Number(l.interest_rate), Number(l.duration_months))) }} €</strong><br>
                        <span class="text-slate-500">Calcul locale sur la base capital/taux/durée — mettez à jour « Reste dû » quand votre relevé arrive (jamais de fausse donnée bancaire).</span>
                    </div>
                </li>
            </ul>
            <p v-else class="py-8 text-center text-sm text-slate-500">Aucun passif enregistré — parfait, ou saisissez vos crédits existants.</p>
        </section>

        <p v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-300">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

const money = (v: number) => fmtEUR(Number.isFinite(v) ? v : 0);

// ---------- types ----------
interface Summary {
    total_assets: number; total_liabilities: number; net_worth: number;
    assets_count: number; liabilities_count: number;
    by_asset_type: Record<string, number>; by_liability_type: Record<string, number>;
    trend_12m: { month: string; total: number }[]; disclaimer: string;
}
interface AssetItem { id: number; name: string; type: string; current_value: number | string; currency: string; acquisition_date?: string | null }
interface LiabItem { id: number; name: string; type: string; principal_amount: number | string; interest_rate?: number | string | null; duration_months?: number | null; remaining_balance?: number | string | null }

// ---------- état ----------
const summary = ref<Summary | null>(null);
const assets = ref<AssetItem[]>([]);
const liabilities = ref<LiabItem[]>([]);
const liquides = ref(0);
const error = ref('');
const showAssetForm = ref(false);
const showLiabForm = ref(false);
const assetForm = reactive({ name: '', type: 'immobilier', current_value: '', acquisition_date: '' });
const liabForm = reactive({ name: '', type: 'pret_immobilier', principal_amount: '', interest_rate: '', duration_months: null as number | null });
const valuationForms = ref<Record<number, string>>({});
const valuationValues = ref<Record<number, string>>({});

const ASSET_TYPES = [
    { key: 'immobilier', label: '🏠 Immobilier' }, { key: 'vehicule', label: '🚗 Véhicule' },
    { key: 'epargne', label: '💰 Épargne' }, { key: 'compte', label: '🏦 Compte' },
    { key: 'investissement', label: '📈 Investissement' }, { key: 'objet_valeur', label: '💎 Objet de valeur' },
    { key: 'autre', label: '📦 Autre' },
];
const LIAB_TYPES = [
    { key: 'pret_immobilier', label: '🏠 Prêt immobilier' }, { key: 'credit_auto', label: '🚗 Crédit automobile' },
    { key: 'credit_conso', label: '💳 Crédit conso' }, { key: 'dette_diverse', label: '📄 Dette diverse' },
];
const assetTypeLabel = (t: string) => ASSET_TYPES.find((x) => x.key === t)?.label ?? t;
const liabTypeLabel = (t: string) => LIAB_TYPES.find((x) => x.key === t)?.label ?? t;

// ---------- calculs locaux (transparence financière) ----------
const annuity = (capital: number, ratePct: number, months: number): number => {
    if (capital <= 0 || months <= 0) return 0;
    const r = ratePct / 100 / 12;
    if (r === 0) return capital / months;
    return (capital * r) / (1 - Math.pow(1 + r, -months));
};
const totalInterest = (capital: number, ratePct: number, months: number): number => {
    const m = annuity(capital, ratePct, months);
    return Math.max(0, m * months - capital);
};
const effective = (l: LiabItem) => Number(l.remaining_balance ?? l.principal_amount ?? 0);

// ---------- répartition donut ----------
const ASSET_COLORS: Record<string, string> = {
    immobilier: '#38bdf8', vehicule: '#a78bfa', epargne: '#34d399', compte: '#60a5fa',
    investissement: '#fbbf24', objet_valeur: '#f472b6', autre: '#94a3b8',
};
const assetSlices = computed(() => {
    const entries = Object.entries(summary.value?.by_asset_type ?? {});
    return entries
        .map(([type, value]) => ({ label: assetTypeLabel(type), value: Number(value), color: ASSET_COLORS[type] ?? '#94a3b8', count: assets.value.filter((a) => a.type === type).length }))
        .filter((s) => s.value > 0)
        .sort((a, b) => b.value - a.value);
});

function conicGradient(slices: { color: string; value: number }[]): string {
    const sum = slices.reduce((s, x) => s + x.value, 0) || 1;
    let acc = 0;
    return slices.map((s) => {
        const start = (acc / sum) * 360;
        acc += s.value;
        const end = (acc / sum) * 360;
        return `${s.color} ${start.toFixed(2)}deg ${end.toFixed(2)}deg`;
    }).join(', ');
}

// ---------- graphique évolution ----------
const trendEl = ref<HTMLElement | null>(null);
let trendChart: import('echarts').ECharts | null = null;
const trendHasData = computed(() => (summary.value?.trend_12m ?? []).some((t) => Number(t.total) > 0));

async function renderTrend() {
    if (!trendEl.value || !trendHasData.value) { trendChart?.dispose(); trendChart = null; return; }
    const echarts = await import('echarts');
    if (!trendChart) trendChart = echarts.init(trendEl.value);
    const t = summary.value!.trend_12m;
    trendChart.setOption({
        tooltip: { trigger: 'axis', backgroundColor: 'rgba(15,23,42,.9)', borderColor: 'rgba(148,163,184,.25)', textStyle: { color: '#e2e8f0' } },
        grid: { left: 50, right: 12, top: 16, bottom: 24 },
        xAxis: { type: 'category', data: t.map((x) => new Date(x.month + '-15').toLocaleDateString('fr-FR', { month: 'short' })), axisLabel: { color: '#64748b', fontSize: 10 }, axisLine: { lineStyle: { color: 'rgba(148,163,184,.25)' } } },
        yAxis: { type: 'value', splitLine: { lineStyle: { color: 'rgba(148,163,184,.12)' } }, axisLabel: { color: '#64748b', fontSize: 10, formatter: (v: number) => v >= 1000 ? (v / 1000).toFixed(0) + 'k €' : v + ' €' } },
        series: [{
            type: 'line', smooth: true, symbol: 'circle', symbolSize: 5,
            data: t.map((x) => Number(x.total)),
            lineStyle: { width: 2.5, color: '#a78bfa' }, itemStyle: { color: '#a78bfa' },
            areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: 'rgba(167,139,250,.35)' }, { offset: 1, color: 'rgba(167,139,250,0)' }]) },
        }],
    });
}
function onResize() { trendChart?.resize(); }

// ---------- actions ----------
async function load() {
    error.value = '';
    try {
        const [sumR, aR, lR, accR] = await Promise.allSettled([
            api<Summary>('/patrimoine/summary'),
            api<unknown>('/patrimoine/assets'),
            api<unknown>('/patrimoine/liabilities'),
            api<unknown>('/accounts'),
        ]);
        summary.value = sumR.status === 'fulfilled' ? sumR.value : null;
        assets.value = asList<AssetItem>(aR.status === 'fulfilled' ? aR.value : []);
        liabilities.value = asList<LiabItem>(lR.status === 'fulfilled' ? lR.value : []);
        const accs = asList<{ balance: number | string }>(accR.status === 'fulfilled' ? accR.value : []);
        liquides.value = accs.reduce((s, a) => s + (Number(a.balance) || 0), 0);
        if ([sumR, aR].some((r) => r.status === 'rejected')) {
            error.value = 'Certaines données patrimoniales n’ont pas pu être chargées — réessayez.';
        }
        await renderTrend();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function createAsset() {
    error.value = '';
    try {
        await api('/patrimoine/assets', { method: 'POST', body: {
            name: assetForm.name, type: assetForm.type,
            current_value: assetForm.current_value || 0,
            acquisition_date: assetForm.acquisition_date || null,
        } });
        showAssetForm.value = false; assetForm.name = ''; assetForm.current_value = ''; assetForm.acquisition_date = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function addValuation(a: AssetItem) {
    const date = valuationForms.value[a.id];
    const value = Number(valuationValues.value[a.id]);
    if (!date || !(value > 0)) { error.value = 'Renseignez date et valeur pour valoriser.'; return; }
    if (!window.confirm(`Valoriser « ${a.name} » à ${money(value)} € au ${date} ?`)) return;
    try {
        await api(`/patrimoine/assets/${a.id}/valuations`, { method: 'POST', body: { valued_at: date, value } });
        valuationValues.value[a.id] = ''; 
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Valorisation impossible.'; }
}

async function removeAsset(a: AssetItem) {
    if (!window.confirm(`Supprimer définitivement « ${a.name} » (historique des valorisations compris) ?`)) return;
    try { await api(`/patrimoine/assets/${a.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

async function createLiability() {
    error.value = '';
    try {
        await api('/patrimoine/liabilities', { method: 'POST', body: {
            name: liabForm.name, type: liabForm.type,
            principal_amount: Number(liabForm.principal_amount) || 0,
            interest_rate: liabForm.interest_rate === '' ? null : Number(liabForm.interest_rate),
            duration_months: liabForm.duration_months && liabForm.duration_months > 0 ? liabForm.duration_months : null,
        } });
        showLiabForm.value = false; liabForm.name = ''; liabForm.principal_amount = ''; liabForm.interest_rate = ''; liabForm.duration_months = null;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function removeLiability(l: LiabItem) {
    if (!window.confirm(`Supprimer « ${l.name} » ?`)) return;
    try { await api(`/patrimoine/liabilities/${l.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(async () => {
    window.addEventListener('resize', onResize);
    await load();
});
onBeforeUnmount(() => { window.removeEventListener('resize', onResize); trendChart?.dispose(); });
</script>

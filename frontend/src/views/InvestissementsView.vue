<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">

        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">📈 Investissements</h1>
                <p class="mt-0.5 text-sm text-slate-400">{{ data?.note ?? 'Portefeuille local — aucune cotation temps réel connectée.' }}</p>
            </div>
            <div class="flex gap-2">
                <button @click="showForm = !showForm" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-500">+ Nouvelle position</button>
                <button @click="load" class="rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40">⟳</button>
            </div>
        </header>

        <!-- KPIs -->
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Coût d'acquisition</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(data?.total_cost ?? 0) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ data?.positions_count ?? 0 }} position(s)</p>
            </article>
            <article class="rounded-2xl border border-cyan-400/30 bg-gradient-to-br from-blue-950/60 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Valorisation</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(data?.total_value ?? 0) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">Cours saisis par vos soins (jamais en temps réel)</p>
            </article>
            <article class="rounded-2xl border p-5 backdrop-blur-xl transition" :class="(data?.total_gain_loss ?? 0) >= 0 ? 'border-emerald-400/30 bg-gradient-to-br from-emerald-950/50 to-slate-950/60' : 'border-rose-400/30 bg-gradient-to-br from-rose-950/50 to-slate-950/60'">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">+/- values latentes</p>
                <p class="mt-1 text-2xl font-extrabold" :class="(data?.total_gain_loss ?? 0) >= 0 ? 'text-emerald-200' : 'text-rose-300'">{{ money(data?.total_gain_loss ?? 0) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ data?.gain_pct_global !== null && data?.gain_pct_global !== undefined ? (data!.gain_pct_global > 0 ? '+' : '') + data!.gain_pct_global + ' %' : '' }}</p>
            </article>
            <article class="rounded-2xl border border-violet-400/30 bg-gradient-to-br from-violet-950/60 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Dividendes encaissés</p>
                <p class="mt-1 text-2xl font-extrabold text-violet-200">{{ money(data?.dividends_total ?? 0) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">dont {{ money(data?.dividends_year ?? 0) }} € cette année</p>
            </article>
        </section>

        <!-- Répartition + formulaire -->
        <section class="grid gap-4 xl:grid-cols-[1fr_1.6fr]">
            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <h2 class="mb-4 text-sm font-bold text-white">🧭 Répartition du portefeuille</h2>
                <div v-if="kindSlices.length" class="flex items-center gap-5">
                    <div class="relative h-36 w-36 shrink-0 rounded-full"
                        :style="{ background: conicGradient(kindSlices.map(s => ({ color: s.color, value: s.value }))) }">
                        <span class="absolute inset-[19%] grid place-items-center rounded-full bg-slate-950/90 text-center">
                            <span><strong class="block text-sm text-white">{{ money(data?.total_value ?? 0) }}</strong><small class="text-[10px] text-slate-400">valorisé</small></span>
                        </span>
                    </div>
                    <ul class="min-w-0 flex-1 space-y-2 text-xs">
                        <li v-for="(s, i) in kindSlices" :key="i" class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="{ background: s.color }"></span>
                            <span class="min-w-0 flex-1 truncate text-slate-300">{{ KIND_LABELS[s.key] ?? s.key }} ({{ s.count }})</span>
                            <strong class="text-white">{{ money(s.value) }}</strong>
                        </li>
                    </ul>
                </div>
                <p v-else class="py-10 text-center text-sm text-slate-500">Aucune position — ajoutez votre premier investissement.</p>
            </article>

            <form v-if="showForm" @submit.prevent="createPosition" class="grid gap-3 rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl sm:grid-cols-2 lg:grid-cols-5">
                <input v-model="form.name" placeholder="Nom (ex : TotalEnergies)" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500 sm:col-span-2">
                <select v-model="form.kind" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                    <option value="action">📊 Action</option><option value="etf">🧺 ETF</option>
                    <option value="obligation">🏛️ Obligation</option><option value="fonds">💼 Fonds</option>
                    <option value="autre">📦 Autre placement</option>
                </select>
                <input v-model="form.ticker" placeholder="Ticker (facultatif)" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm uppercase text-white placeholder:text-slate-500">
                <input v-model.number="form.quantity" type="number" step="any" min="0" placeholder="Quantité" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                <input v-model.number="form.acquisition_price" type="number" step="0.01" min="0" placeholder="Prix moyen d'acquisition €" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                <button type="submit" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-500 lg:col-span-1">Enregistrer</button>
            </form>
        </section>

        <!-- Positions -->
        <section v-if="positions.length" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <article v-for="p in positions" :key="p.id" class="rounded-2xl border border-white/10 bg-slate-950/45 p-4 backdrop-blur-xl transition hover:border-cyan-400/25">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-white">{{ p.name }} <span v-if="p.ticker" class="font-mono text-[10px] text-slate-400">{{ p.ticker }}</span></p>
                        <p class="text-[11px] text-slate-400">{{ KIND_LABELS[p.kind] ?? p.kind }} · {{ formatQty(p.quantity) }} × {{ money(Number(p.acquisition_price)) }} €</p>
                    </div>
                    <button @click="removePosition(p)" class="shrink-0 rounded-lg border border-rose-400/30 px-2 py-1 text-[11px] font-bold text-rose-300 transition hover:bg-rose-500/15">🗑</button>
                </div>

                <div class="mt-3 flex items-baseline justify-between">
                    <p class="text-lg font-extrabold text-white">{{ money(p.value) }} €</p>
                    <span v-if="p.gain_pct !== null && p.gain_pct !== undefined" class="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                          :class="p.gain >= 0 ? 'bg-emerald-500/15 text-emerald-300' : 'bg-rose-500/15 text-rose-300'">
                        {{ p.gain >= 0 ? '+' : '' }}{{ money(p.gain) }} € ({{ p.gain_pct > 0 ? '+' : '' }}{{ p.gain_pct }} %)
                    </span>
                </div>
                <p class="mt-1 text-[10px] text-slate-500">Cours retenu : {{ p.current_price !== null ? money(Number(p.current_price)) + ' €' : 'coût acquisition (cours non saisi)' }} · source : <strong>{{ p.source === 'estimation' ? 'estimation' : 'manuelle' }}</strong></p>

                <!-- Mise à jour du cours (source obligatoire) -->
                <div class="mt-3 grid grid-cols-[1fr_auto_auto] gap-2">
                    <input v-model.number="priceInputs[p.id]" type="number" step="0.01" min="0" placeholder="Nouveau cours €"
                        class="rounded-lg border border-white/10 bg-slate-900/60 px-2 py-1.5 text-[11px] text-white placeholder:text-slate-500">
                    <select v-model.number="sourceInputs[p.id]" class="rounded-lg border border-white/10 bg-slate-900/60 px-2 py-1.5 text-[11px] text-white">
                        <option value="manuelle">Manuel</option>
                        <option value="estimation">Estimation</option>
                    </select>
                    <button @click="updatePrice(p)" class="rounded-lg bg-violet-600 px-3 py-1.5 text-[11px] font-bold text-white transition hover:bg-violet-500">💹</button>
                </div>

                <!-- Dividende -->
                <div class="mt-2 grid grid-cols-[auto_1fr_auto] gap-2">
                    <input v-model="divInputs[p.id]" type="number" step="0.01" min="0" placeholder="Dividende €"
                        class="rounded-lg border border-white/10 bg-slate-900/60 px-2 py-1.5 text-[11px] text-white placeholder:text-slate-500">
                    <button @click="addDividend(p)" class="rounded-lg border border-violet-400/30 px-3 py-1.5 text-[11px] font-bold text-violet-300 transition hover:bg-violet-500/15">➕ Encaisser</button>
                    <span v-if="p.dividends_total > 0" class="self-center text-right text-[11px] font-bold text-emerald-300">{{ money(p.dividends_total) }} €</span>
                </div>
            </article>
        </section>

        <p v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-300">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

const money = (v: number) => fmtEUR(Number.isFinite(v) ? v : 0);
const formatQty = (q: number | string) => {
    const n = Number(q);
    return Number.isInteger(n) ? String(n) : n.toLocaleString('fr-FR', { maximumFractionDigits: 6 });
};

interface PositionRow {
    id: number; name: string; kind: string; ticker?: string | null;
    quantity: number; acquisition_price: number; current_price: number | null;
    source: string; cost: number; value: number; gain: number;
    gain_pct: number | null; dividends_total: number;
}
interface PortfolioData {
    positions_count: number; total_cost: number; total_value: number; total_gain_loss: number;
    gain_pct_global: number | null; dividends_total: number; dividends_year: number;
    by_kind: Record<string, number>; note: string;
    positions: PositionRow[];
}
type PositionItem = PositionRow;

const data = ref<PortfolioData | null>(null);
const positions = computed(() => data.value?.positions ?? []);
const showForm = ref(false);
const error = ref('');
const priceInputs = reactive<Record<number, number | ''>>({});
const sourceInputs = reactive<Record<number, string>>({});
const divInputs = reactive<Record<number, number | ''>>({});

const form = reactive({ name: '', kind: 'action', ticker: '', quantity: '' as number | string, acquisition_price: '' as number | string });

const KIND_LABELS: Record<string, string> = { action: '📊 Action', etf: '🧺 ETF', obligation: '🏛️ Obligation', fonds: '💼 Fonds', autre: '📦 Autre' };
const KIND_COLORS: Record<string, string> = { action: '#38bdf8', etf: '#a78bfa', obligation: '#34d399', fonds: '#fbbf24', autre: '#94a3b8' };

const kindSlices = computed(() => {
    const byKind = data.value?.by_kind ?? {};
    return Object.entries(byKind)
        .map(([key, value]) => ({ key, value: Number(value), color: KIND_COLORS[key] ?? '#94a3b8', count: positions.value.filter((p) => p.kind === key).length }))
        .filter((s) => s.value > 0)
        .sort((a, b) => b.value - a.value);
});

function conicGradient(slices: { color: string; value: number }[]): string {
    const sum = slices.reduce((s, x) => s + x.value, 0) || 1;
    let acc = 0;
    return slices.map((s) => {
        const start = (acc / sum) * 360;
        acc += s.value;
        return `${s.color} ${start.toFixed(2)}deg ${((acc / sum) * 360).toFixed(2)}deg`;
    }).join(', ');
}

async function load() {
    error.value = '';
    try {
        data.value = await api<PortfolioData>('/investments/portfolio');
        // Pré-remplit les champs source par défaut.
        for (const p of positions.value) {
            if (!sourceInputs[p.id]) sourceInputs[p.id] = 'manuelle';
        }
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function createPosition() {
    error.value = '';
    try {
        await api('/investments/positions', { method: 'POST', body: {
            name: form.name, kind: form.kind, ticker: form.ticker || null,
            quantity: Number(form.quantity), acquisition_price: Number(form.acquisition_price),
        } });
        showForm.value = false; form.name = ''; form.ticker = ''; form.quantity = ''; form.acquisition_price = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function updatePrice(p: PositionItem) {
    const price = Number(priceInputs[p.id]);
    if (!(price > 0)) { error.value = 'Saisissez un cours valide (€).'; return; }
    if (!window.confirm(`Mettre à jour le cours de « ${p.name} » à ${money(price)} € (source : ${sourceInputs[p.id]}) ?`)) return;
    try {
        await api(`/investments/positions/${p.id}/valuation`, { method: 'POST', body: { price_per_unit: price, source: sourceInputs[p.id] } });
        priceInputs[p.id] = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Mise à jour impossible.'; }
}

async function addDividend(p: PositionItem) {
    const amount = Number(divInputs[p.id]);
    if (!(amount > 0)) { error.value = 'Saisissez un montant de dividende valide.'; return; }
    if (!window.confirm(`Encaisser un dividende de ${money(amount)} € pour « ${p.name} » aujourd'hui ?`)) return;
    try {
        await api(`/investments/positions/${p.id}/dividends`, { method: 'POST', body: { paid_at: new Date().toISOString().slice(0, 10), amount_total: amount } });
        divInputs[p.id] = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Dividende impossible.'; }
}

async function removePosition(p: PositionItem) {
    if (!window.confirm(`Supprimer « ${p.name} » (historique des valorisations et dividendes compris) ?`)) return;
    try { await api(`/investments/positions/${p.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

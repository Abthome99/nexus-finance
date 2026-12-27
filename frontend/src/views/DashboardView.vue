<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">

        <!-- ═══════ HERO : salutation + mois ═══════ -->
        <section class="relative overflow-hidden rounded-3xl border border-white/10 bg-gradient-to-r from-indigo-950/80 via-slate-900/70 to-violet-950/70 p-6 shadow-[0_24px_60px_rgba(2,6,23,.45)] backdrop-blur-xl">
            <!-- Halos décoratifs + silhouette de montagnes CSS/SVG -->
            <span aria-hidden="true" class="pointer-events-none absolute -top-16 right-[16%] h-56 w-56 rounded-full bg-cyan-500/15 blur-[70px]"></span>
            <span aria-hidden="true" class="pointer-events-none absolute -bottom-20 left-[4%] h-52 w-52 rounded-full bg-violet-600/15 blur-[80px]"></span>
            <!-- Montagnes en couches 100 % SVG local (aucune image externe, esprit « IA locale ») -->
            <svg aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 h-28 w-full" viewBox="0 0 1200 140" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="mtnA" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#7dd3fc"/><stop offset="100%" stop-color="#818cf8"/></linearGradient>
                    <linearGradient id="mtnB" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#38bdf8"/><stop offset="100%" stop-color="#a78bfa"/></linearGradient>
                </defs>
                <path d="M0 112 L170 46 L310 92 L470 26 L640 86 L800 40 L950 98 L1100 52 L1200 108 L1200 140 L0 140 Z" fill="url(#mtnA)" opacity=".30"/>
                <path d="M0 126 L120 78 L260 108 L430 58 L600 104 L760 66 L920 112 L1080 72 L1200 120 L1200 140 L0 140 Z" fill="url(#mtnB)" opacity=".55"/>
                <g fill="#e0f2fe" opacity=".9">
                    <circle cx="180" cy="30" r="1.4"/><circle cx="420" cy="18" r="1.2"/><circle cx="640" cy="42" r="1.5"/>
                    <circle cx="880" cy="22" r="1.1"/><circle cx="1040" cy="48" r="1.3"/><circle cx="760" cy="12" r="1.0"/>
                </g>
            </svg>

            <div class="relative z-10 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold tracking-tight text-white sm:text-3xl">Bonjour {{ firstName }} 👋</h1>
                    <p class="mt-1 text-sm text-slate-300/80">Voici un aperçu de votre situation financière en direct.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button @click="load" class="rounded-xl border border-white/15 bg-white/10 px-3 py-2 text-xs font-semibold text-slate-200 backdrop-blur transition hover:border-cyan-400/40 hover:bg-cyan-500/15" :disabled="loading">⟳ {{ loading ? '…' : 'Rafraîchir' }}</button>
                    <!-- Sélecteur de mois FONCTIONNEL : les KPI « Revenus/Dépenses du mois » portent
                         sur le mois choisi (par défaut : mois courant). Indispensable pour consulter
                         un relevé importé d'un mois précédent sans confusion. -->
                    <select v-model.number="monthOffset" class="rounded-xl border border-white/15 bg-white/10 px-3 py-2 text-xs font-semibold text-slate-200 backdrop-blur transition hover:border-cyan-400/40 focus:outline-none [&>option]:text-slate-900">
                        <option v-for="o in monthOptions" :key="o.value" :value="o.value">📅 {{ o.label }}{{ o.current ? ' (en cours)' : '' }}</option>
                    </select>
                </div>
            </div>
        </section>

        <!-- ═══════ KPIs ═══════ -->
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article v-for="k in kpis" :key="k.label"
                class="group relative overflow-hidden rounded-2xl border p-5 backdrop-blur-xl transition hover:-translate-y-1"
                :class="k.cardCls">
                <span aria-hidden="true" class="pointer-events-none absolute -right-8 -top-8 h-24 w-24 rounded-full blur-2xl opacity-40" :style="{ background: k.glow }"></span>
                <div class="flex items-center gap-3">
                    <span class="grid h-11 w-11 place-items-center rounded-xl text-xl shadow-lg" :style="{ background: k.iconBg, boxShadow: `0 0 22px ${k.glow}` }">{{ k.icon }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-semibold uppercase tracking-wide text-slate-300/80">{{ k.label }}</p>
                        <p class="mt-0.5 truncate text-2xl font-extrabold text-white">{{ k.value }}</p>
                    </div>
                </div>
                <div class="mt-4 flex items-end justify-between gap-3">
                    <p v-if="k.trend !== null" class="flex items-center gap-1 text-xs font-bold"
                        :class="k.trend >= 0 ? 'text-emerald-300' : 'text-rose-300'">
                        {{ k.trend >= 0 ? '▲' : '▼' }} {{ Math.abs(k.trend).toFixed(1) }} % <span class="font-normal text-slate-400">vs mois préc.</span>
                    </p>
                    <p v-else class="text-xs text-slate-500">Tendance indisponible</p>
                    <!-- Mini-sparkline CSS (6 derniers mois) -->
                    <div class="flex h-9 items-end gap-[3px]" :title="'Derniers 6 mois'">
                        <span v-for="(v, i) in k.spark" :key="i" class="w-2 rounded-t-sm"
                            :style="{ height: Math.max(12, (v / k.sparkMax) * 100) + '%', background: k.sparkColor, opacity: .45 + (i / Math.max(1, k.spark.length - 1)) * .55 }"></span>
                    </div>
                </div>
            </article>
        </section>

        <!-- ═══════ Rangée principale : évolution · budgets · assistant ═══════ -->
        <!-- ═══════ Carte Reste à vivre (données réelles, mise à jour auto à chaque chargement) ═══════ -->
        <section class="rounded-3xl border border-white/10 bg-gradient-to-br from-indigo-950/60 via-slate-900/50 to-violet-950/40 p-6 shadow-[0_20px_50px_rgba(2,6,23,.4)] backdrop-blur-xl">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="text-sm font-bold uppercase tracking-wider text-slate-300">Reste à vivre</h2>
                <p class="text-[11px] text-slate-500">Revenus mensuels − charges fixes (crédits, abonnements et charges incluses)</p>
            </div>

            <div v-if="restesAVivre.disponible === null" class="rounded-xl border border-white/10 bg-white/[.03] px-5 py-4 text-sm text-slate-400">
                <template v-if="!restesAVivre.revenus">📈 Aucun revenu enregistré sur les 30 derniers jours — saisissez vos revenus (salaires…) pour voir votre capacité mensuelle réelle.</template>
                <template v-else>🧾 Aucune charge fixe active détectée — ajoutez des crédits/abonnements ou vérifiez le module Charges récurrentes.</template>
            </div>

            <div v-else class="grid items-center gap-6 sm:grid-cols-[180px_1fr]">
                <!-- Donut conic-gradient : charges absorbées vs capacité restante -->
                <div class="mx-auto h-[170px] w-[170px] rounded-full" :style="{ background: `conic-gradient(#fb7185 0 ${restesAVivre.pctCharges}%, #34d399 ${restesAVivre.pctCharges}% 100%)` }">
                    <div class="flex h-[126px] w-[126px] flex-col items-center justify-center rounded-full bg-slate-950/90 text-center shadow-inner">
                        <p class="text-2xl font-extrabold text-white">{{ restesAVivre.pctCharges?.toFixed(1) }} %</p>
                        <p class="px-4 text-[10px] leading-tight text-slate-500">des revenus absorbés par les charges fixes</p>
                    </div>
                </div>

                <div class="space-y-2.5">
                    <div class="flex items-baseline justify-between rounded-xl bg-white/[.04] px-4 py-2.5">
                        <span class="text-sm text-slate-400">Revenus mensuels<span v-if="restesAVivre.mode === '30j'" class="ml-1 text-[10px] text-slate-500">(estimation sur 30 j)</span></span>
                        <strong class="text-sm font-bold text-emerald-300">{{ money(restesAVivre.revenus ?? 0) }} €</strong>
                    </div>
                    <div class="flex items-baseline justify-between rounded-xl bg-white/[.04] px-4 py-2.5">
                        <span class="text-sm text-slate-400">Charges fixes mensuelles</span>
                        <strong class="text-sm font-bold text-rose-300">{{ money(restesAVivre.charges ?? 0) }} €</strong>
                    </div>
                    <div class="flex items-baseline justify-between rounded-xl bg-white/[.04] px-4 py-2.5">
                        <span class="text-sm text-slate-400">dont mensualités de crédits</span>
                        <strong class="text-sm font-semibold text-orange-300">{{ money(restesAVivre.creditsMensuels) }} €</strong>
                    </div>
                    <div class="flex items-baseline justify-between rounded-xl border px-4 py-3" :class="restesAVivre.disponible >= 0 ? 'border-emerald-500/25 bg-emerald-500/10' : 'border-rose-500/25 bg-rose-500/10'">
                        <span class="text-sm font-semibold text-slate-200">Reste à vivre disponible</span>
                        <strong class="text-xl font-extrabold" :class="restesAVivre.disponible >= 0 ? 'text-emerald-300' : 'text-rose-300'">{{ money(restesAVivre.disponible ?? 0) }} €</strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-[1.9fr_1.15fr_1fr]">

            <!-- Évolution financière -->
            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-sm font-bold text-white">📊 Évolution financière</h2>
                    <div class="flex rounded-xl border border-white/10 bg-white/5 p-1 text-xs font-semibold">
                        <button v-for="p in periods" :key="p.key" @click="period = p.key"
                            class="rounded-lg px-2.5 py-1 transition" :class="period === p.key ? 'bg-gradient-to-r from-cyan-500 to-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'">{{ p.label }}</button>
                    </div>
                </div>
                <div v-if="evolution.labels.length" ref="chartEl" class="h-64 w-full"></div>
                <p v-else class="py-16 text-center text-sm text-slate-500">Pas encore assez de transactions pour afficher la courbe.</p>
            </article>

            <!-- Budgets du mois -->
            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-bold text-white">🎯 Budgets du mois</h2>
                    <router-link to="/budgets" class="text-xs font-semibold text-cyan-300 transition hover:text-cyan-200">Voir tout →</router-link>
                </div>
                <ul v-if="budgetRows.length" class="space-y-4">
                    <li v-for="b in budgetRows" :key="b.id">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="truncate font-medium text-slate-200">{{ b.icon }} {{ b.name }}</span>
                            <div class="flex shrink-0 items-center gap-2">
                                <span class="text-slate-400">{{ money(b.spent) }} / {{ money(b.limit) }} €</span>
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold" :style="{ backgroundColor: b.pillBg, color: b.textColor }">{{ Math.round(b.pct) }} %</span>
                            </div>
                        </div>
                        <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full transition-all duration-700" :style="{ width: Math.min(100, b.pct) + '%', background: b.barColor }"></div>
                        </div>
                    </li>
                </ul>
                <p v-else class="py-12 text-center text-sm text-slate-500">Aucun budget défini — créez-en dans Budgets.</p>
            </article>

            <!-- Assistant IA -->
            <article class="relative overflow-hidden rounded-2xl border border-violet-400/25 bg-gradient-to-b from-violet-950/60 to-slate-950/50 p-5 backdrop-blur-xl">
                <span aria-hidden="true" class="pointer-events-none absolute -right-10 -top-10 h-28 w-28 rounded-full bg-violet-500/20 blur-3xl"></span>
                <div class="mb-4 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-violet-500 to-fuchsia-600 text-lg shadow-[0_0_18px_rgba(139,92,246,.55)]">🤖</span>
                        <h2 class="text-sm font-bold text-white">Assistant IA</h2>
                    </div>
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/30 bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-bold text-emerald-300">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_8px_#34d399]"></span> Local · Ollama
                    </span>
                </div>
                <p class="mb-4 text-xs leading-relaxed text-slate-300/90">
                    Posez vos questions sur vos finances : analyses, optimisations et simulations — traitées exclusivement par votre IA locale, aucune donnée financière ne quitte ce serveur.
                </p>
                <div class="space-y-2">
                    <button v-for="q in aiQuick" :key="q.label" @click="router.push('/assistant')"
                        class="flex w-full items-center justify-between rounded-xl border border-white/10 bg-white/5 px-3.5 py-2.5 text-xs font-semibold text-slate-200 transition hover:border-violet-400/40 hover:bg-violet-500/15">
                        {{ q.label }} <span class="text-violet-300">↗</span>
                    </button>
                </div>
            </article>
        </section>

        <!-- ═══════ Rangée basse : transactions récentes · charges récurrentes ═══════ -->
        <section class="grid gap-4 xl:grid-cols-[1.6fr_1fr]">

            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-bold text-white">🧾 Transactions récentes</h2>
                    <router-link to="/transactions" class="text-xs font-semibold text-cyan-300 transition hover:text-cyan-200">Voir tout →</router-link>
                </div>
                <ul v-if="recentTx.length" class="space-y-3">
                    <li v-for="t in recentTx" :key="t.id" class="flex items-center gap-3 rounded-xl border border-white/5 bg-white/[.04] px-3 py-2.5 transition hover:border-cyan-400/25">
                        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-gradient-to-br from-slate-700 to-slate-800 text-base">{{ t.icon }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-white">{{ t.description || 'Transaction' }}</p>
                            <p class="truncate text-[11px] text-slate-400">{{ t.meta }}</p>
                        </div>
                        <span class="shrink-0 text-sm font-extrabold" :class="t.amount >= 0 ? 'text-emerald-300' : 'text-rose-300'">
                            {{ t.amount >= 0 ? '+' : '' }}{{ money(Math.abs(t.amount)) }} €
                        </span>
                    </li>
                </ul>
                <p v-else class="py-12 text-center text-sm text-slate-500">Aucune transaction enregistrée.</p>
            </article>

            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="flex items-center gap-2 text-sm font-bold text-white">🔁 Charges récurrentes</h2>
                    <router-link to="/subscriptions/calendar" class="text-xs font-semibold text-cyan-300 transition hover:text-cyan-200">Calendrier →</router-link>
                </div>
                <div v-if="recurTotal > 0" class="flex items-center gap-5">
                    <div class="relative h-36 w-36 shrink-0 rounded-full"
                        :style="{ background: `conic-gradient(#38bdf8 0deg ${recurPctA}deg, #a78bfa ${recurPctA}deg 360deg)` }">
                        <span class="absolute inset-[18%] grid place-items-center rounded-full bg-slate-950/90 text-center">
                            <span><strong class="block text-sm text-white">{{ money(recurTotal) }}</strong><small class="text-[10px] text-slate-400">€/mois</small></span>
                        </span>
                    </div>
                    <ul class="min-w-0 flex-1 space-y-2.5 text-xs">
                        <li class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-sm bg-cyan-400"></span>
                            <span class="min-w-0 flex-1 truncate text-slate-300">Charges fixes ({{ chargesRow.count }})</span>
                            <strong class="text-white">{{ money(chargesRow.monthly_equivalent) }} €</strong>
                        </li>
                        <li class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-sm bg-violet-400"></span>
                            <span class="min-w-0 flex-1 truncate text-slate-300">Abonnements ({{ subsRow.count }})</span>
                            <strong class="text-white">{{ money(subsRow.monthly_equivalent) }} €</strong>
                        </li>
                        <li class="border-t border-white/10 pt-2 text-[11px] text-slate-400">Soit {{ money(recurTotal * 12) }} € / an — hors imprévus.</li>
                    </ul>
                </div>
                <p v-else class="py-12 text-center text-sm text-slate-500">Aucune charge ou abonnement actif pour le moment.</p>
            </article>
        </section>

        <p v-if="loadError" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-300">{{ loadError }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api, asList, fmtEUR } from '../api/client';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const auth = useAuthStore();

const money = (v: number) => fmtEUR(Number.isFinite(v) ? v : 0);

// ---------- état ----------
const loading = ref(false);
const loadError = ref('');
const period = ref<'7j' | '30j' | '3m' | '1a' | 'tout'>('3m');
const periods: { key: typeof period.value; label: string }[] = [
    { key: '7j', label: '7j' }, { key: '30j', label: '30j' }, { key: '3m', label: '3m' },
    { key: '1a', label: '1a' }, { key: 'tout', label: 'Tout' },
];

interface Tx { id: number | string; date: string; type: string; amount: number | string; description?: string; category_id?: string | null; account_id_from?: string | null; account_id_to?: string | null; status?: string; }
interface Account { id: string; name: string; balance: number | string; initial_balance?: number | string; }
interface Budget { id: string; category_id?: string; amount_limit: number | string; period_start?: string | null; }

const txs = ref<Tx[]>([]);
const accounts = ref<Account[]>([]);
const budgets = ref<Budget[]>([]);
const categoriesMap = ref<Record<string, { name: string; icon?: string }>>({});
const recur = ref<{ charges: { count: number; monthly_equivalent: number }; subs: { count: number; monthly_equivalent: number } } | null>(null);

// ---------- dérivés ----------
const firstName = computed(() => (auth.user?.name ?? 'vous').split(' ')[0]);

// ---------- Sélecteur de mois (12 derniers, dont le courant) ----------
const monthOffset = ref(0);
const monthOptions = computed(() => {
    const out: { value: number; label: string; current: boolean }[] = [];
    for (let i = 0; i < 12; i++) {
        const d = new Date();
        d.setMonth(d.getMonth() - i);
        out.push({
            value: i,
            label: d.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }),
            current: i === 0,
        });
    }
    return out;
});

const num = (v: unknown) => Number(v) || 0;
const txAmount = (t: Tx) => num(t.amount);
const isIncome = (t: Tx) => ['income', 'refund'].includes(t.type);

// Série mensuelle calculée côté serveur (SQL PostgreSQL, toutes transactions,
// sans plafond de lignes). Repli sur le calcul client si l'endpoint échoue.
const monthlySeries = ref<Record<string, { revenus: number; depenses: number }>>({});
// Solde orphelin calculé côté serveur (null tant que /dashboard/monthly n'a pas répondu).
const monthlyOrphanNet = ref<number | null>(null);

function sumInMonth(monthOffset: number): { income: number; expense: number } {
    const ref = new Date();
    ref.setMonth(ref.getMonth() - monthOffset);
    const ym = `${ref.getFullYear()}-${String(ref.getMonth() + 1).padStart(2, '0')}`;

    // Source privilégiée : agrégats serveur (exhaustifs, quelle que soit la taille du foyer).
    const srv = monthlySeries.value[ym];
    if (srv) return { income: srv.revenus, expense: srv.depenses };

    // Repli client (seulement si /dashboard/monthly n'a pas répondu).
    let income = 0, expense = 0;
    const rows = Array.isArray(txs.value) ? txs.value : [];
    for (const t of rows) {
        if (!t || typeof t.date !== 'string' || t.date.slice(0, 7) !== ym) continue;
        if (isIncome(t)) income += txAmount(t); else if (t.type === 'expense') expense += txAmount(t);
    }
    return { income, expense };
}

const sparkFor = (kind: 'income' | 'expense' | 'net') => {
    const out: number[] = [];
    for (let i = 5; i >= 0; i--) {
        const s = sumInMonth(i);
        out.push(kind === 'income' ? s.income : kind === 'expense' ? s.expense : s.income - s.expense);
    }
    return out;
};
const trendOf = (cur: number, prev: number): number | null => prev > 0 ? ((cur - prev) / prev) * 100 : null;

// ---------- Reste à vivre : calcul 100% données réelles (jamais de valeur fictive) ----------
// Revenus = transactions entrées du mois calendaire courant ; sinon moyenne des 30 derniers jours.
// Charges fixes = total mensuel normalisé des subscriptions actives (inclut automatiquement
// les mensualités de crédits synchronisées, sans double comptabilisation).
const creditsActifs = ref<Array<{ status?: string; monthly_with_insurance?: number | string }>>([]);
// Épargne réelle (module Épargne) — repli sur le flux net si l'endpoint échoue.
const savingsSummary = ref<{ this_month_total?: string; last_month_total?: string } | null>(null);
const chargesMensuelles = ref<number | null>(null);

const restesAVivre = computed(() => {
    // Garde-fous explicites : même un état inattendu ne doit jamais casser le rendu du dashboard.
    const txList: Tx[] = Array.isArray(txs.value) ? (txs.value as Tx[]) : [];
    const crList: Array<{ status?: string; monthly_with_insurance?: number | string }> =
        Array.isArray(creditsActifs.value) ? creditsActifs.value : [];

    let creditsMensuels = 0;
    for (const c of crList) {
        if (c && c.status === 'active') { creditsMensuels += Math.abs(Number(c.monthly_with_insurance ?? 0)); }
    }

    const today = new Date();
    const firstOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
    const estIncome = (t: Tx) => Boolean(t) && (t.type === 'income' || t.type === 'refund');

    let revenusMois = 0;
    for (const t of txList) {
        if (estIncome(t) && new Date(String(t.date)) >= firstOfMonth && new Date(String(t.date)) <= today) {
            revenusMois += Math.abs(Number(t.amount));
        }
    }
    let mode: 'mois' | '30j' | null = revenusMois > 0 ? 'mois' : null;

    if (mode === null) {
        const cutoff = new Date(Date.now() - 30 * 86400000);
        let r30 = 0;
        for (const t of txList) {
            if (estIncome(t) && new Date(String(t.date)) >= cutoff) { r30 += Math.abs(Number(t.amount)); }
        }
        if (r30 > 0) { revenusMois = r30; mode = '30j'; }
    }

    const charges = chargesMensuelles.value ?? null;
    const pret = revenusMois > 0 && charges !== null && charges > 0;
    return {
        creditsMensuels: Math.round(creditsMensuels * 100) / 100,
        revenus: revenusMois > 0 ? Math.round(revenusMois * 100) / 100 : null,
        charges,
        disponible: pret ? Math.round((revenusMois - charges!) * 100) / 100 : null,
        pctCharges: pret ? Math.round((charges! / revenusMois) * 1000) / 10 : null,
        mode,
    };
});

const kpis = computed(() => {
    // Solde honnête : soldes des comptes rattachés (journal) PLUS les opérations publiées
    // sans compte — sinon « Salarié », paiements hors compte etc. resteraient invisibles.
    // Les virements internes sont exclus (jamais comptés deux fois). Se self-corrige :
    // une fois rattachée à un compte, l'opération sort de ce segment.
    // Solde orphelin : valeur serveur si disponible (exhaustive), sinon repli client.
    const orphanNetServer = monthlyOrphanNet.value;
    const orphanNetClient = (Array.isArray(txs.value) ? txs.value : []).reduce((sum, t) => {
        if (!t || typeof t.amount === 'undefined') return sum;
        if ((t.account_id_from ?? null) !== null || (t.account_id_to ?? null) !== null) return sum;
        if (t.type === 'transfer') return sum;
        const sign = ['income', 'refund'].includes(t.type) ? 1 : -1;
        return sum + sign * Math.abs(Number(t.amount));
    }, 0);
    const orphanNet = orphanNetServer !== null ? orphanNetServer : orphanNetClient;
    const balance = accounts.value.reduce((s, a) => s + num(a.balance), 0) + orphanNet;
    // KPI sur le mois CHOISI via le sélecteur du header (0 = mois courant).
    // Toutes les transactions (import PDF comme saisie manuelle) y sont comprises,
    // publiées seulement — même origine, même calcul, aucune double comptation.
    const cur = sumInMonth(monthOffset.value);
    const prev = sumInMonth(monthOffset.value + 1);
    // Source de vérité : versements réels du module Épargne ; repli honnête sur le flux net
    // uniquement si l'endpoint n'a pas répondu (aucune donnée inventée par ailleurs).
    const savTotal = Number(savingsSummary.value?.this_month_total ?? NaN);
    const savPrev = Number(savingsSummary.value?.last_month_total ?? NaN);
    const savings = Number.isFinite(savTotal) ? savTotal : cur.income - cur.expense;

    return [
        { label: 'Solde total', value: money(balance), icon: '💳',
          cardCls: 'border-cyan-400/30 bg-gradient-to-br from-blue-950/70 to-slate-950/60', glow: 'rgba(56,189,248,.5)', iconBg: 'linear-gradient(135deg,#0ea5e9,#2563eb)',
          trend: null as number | null, spark: [], sparkMax: 1, sparkColor: '#38bdf8' },
        { label: 'Revenus du mois', value: money(cur.income), icon: '⬇️',
          cardCls: 'border-emerald-400/30 bg-gradient-to-br from-emerald-950/60 to-slate-950/60', glow: 'rgba(52,211,153,.5)', iconBg: 'linear-gradient(135deg,#10b981,#059669)',
          trend: trendOf(cur.income, prev.income), spark: sparkFor('income'), sparkMax: Math.max(...sparkFor('income'), 1), sparkColor: '#34d399' },
        { label: 'Dépenses du mois', value: money(cur.expense), icon: '⬆️',
          cardCls: 'border-rose-400/30 bg-gradient-to-br from-rose-950/60 to-slate-950/60', glow: 'rgba(251,113,133,.5)', iconBg: 'linear-gradient(135deg,#f43f5e,#e11d48)',
          trend: trendOf(cur.expense, prev.expense), spark: sparkFor('expense'), sparkMax: Math.max(...sparkFor('expense'), 1), sparkColor: '#fb7185' },
        { label: 'Épargne du mois', value: money(savings), icon: '🐖',
          cardCls: 'border-violet-400/30 bg-gradient-to-br from-violet-950/60 to-slate-950/60', glow: 'rgba(167,139,250,.5)', iconBg: 'linear-gradient(135deg,#8b5cf6,#6d28d9)',
          trend: Number.isFinite(savPrev) ? trendOf(savings, savPrev) : null, spark: sparkFor('net'), sparkMax: Math.max(...sparkFor('net').map(Math.abs), 1), sparkColor: '#a78bfa' },
    ];
});

// ---------- budgets dérivés ----------
const budgetRows = computed(() => {
    const ym = new Date().toISOString().slice(0, 7);
    return budgets.value.map((b) => {
        const cat = b.category_id ? categoriesMap.value[b.category_id] : undefined;
        const spent = (Array.isArray(txs.value) ? txs.value : [])
            .filter((t) => t.type === 'expense' && t.category_id === b.category_id && (t.date ?? '').slice(0, 7) === ym)
            .reduce((s, t) => s + txAmount(t), 0);
        const limit = num(b.amount_limit);
        const pct = limit > 0 ? (spent / limit) * 100 : 0;
        const barColor = pct >= 90 ? 'linear-gradient(90deg,#fb7185,#e11d48)' : pct >= 70 ? 'linear-gradient(90deg,#fbbf24,#f59e0b)' : 'linear-gradient(90deg,#34d399,#10b981)';
        const textColor = pct >= 90 ? '#fda4af' : pct >= 70 ? '#fcd34d' : '#6ee7b7';
        const pillBg = pct >= 90 ? 'rgba(244,63,94,.18)' : pct >= 70 ? 'rgba(251,191,36,.16)' : 'rgba(52,211,153,.16)';
        return { id: b.id, name: cat?.name ?? 'Budget', icon: cat?.icon ?? '📦', spent, limit, pct, barColor, textColor, pillBg };
    }).slice(0, 5);
});

// ---------- transactions récentes ----------
const catIcon = (id?: string | null) => categoriesMap.value[id ?? '']?.icon ?? '💠';
const recentTx = computed(() => (Array.isArray(txs.value) ? txs.value : [])
    .slice().sort((a, b) => ((b as Tx).date ?? '').localeCompare((a as Tx).date ?? ''))
    .slice(0, 5)
    .map((t) => ({
        id: t.id,
        icon: catIcon(t.category_id),
        description: t.description,
        meta: `${t.type === 'income' ? 'Revenu' : t.type === 'transfer' ? 'Virement' : 'Dépense'} · ${t.date ?? '—'} · ${categoriesMap.value[t.category_id ?? '']?.name ?? 'Non catégorisé'}`,
        amount: isIncome(t) ? Math.abs(txAmount(t)) : -Math.abs(txAmount(t)),
    })));

// ---------- assistant IA (liens réels) ----------
const aiQuick = [
    { label: 'Analyser mes dépenses' },
    { label: 'Optimiser mon budget' },
    { label: 'Simuler un projet' },
];

// ---------- graphique ECharts ----------
const chartEl = ref<HTMLElement | null>(null);
let chart: import('echarts').ECharts | null = null;
const evolution = computed(() => {
    const now = new Date();
    const from = period.value === '7j' ? new Date(now.getTime() - 6 * 86400000)
        : period.value === '30j' ? new Date(now.getTime() - 29 * 86400000)
        : period.value === '3m' ? new Date(now.getFullYear(), now.getMonth() - 2, 1)
        : period.value === '1a' ? new Date(now.getFullYear() - 1, now.getMonth(), 1)
        : null;
    const rows = (Array.isArray(txs.value) ? txs.value : []).filter((t) => !from || ((t as Tx).date ?? '') >= from.toISOString().slice(0, 10));

    // Regroupement : quotidien si courte période, mensuel sinon.
    const buckets = new Map<string, { income: number; expense: number }>();
    for (const t of rows) {
        if (!t.date) continue;
        const key = period.value === '7j' || period.value === '30j' ? t.date : t.date.slice(0, 7);
        const b = buckets.get(key) ?? { income: 0, expense: 0 };
        if (isIncome(t)) b.income += txAmount(t); else if (t.type === 'expense') b.expense += txAmount(t);
        buckets.set(key, b);
    }
    const sorted = [...buckets.keys()].sort();
    return {
        labels: sorted.map((k) => k.length === 7 ? k : new Date(k + '-15').toLocaleDateString('fr-FR', { month: 'short', year: period.value === 'tout' || period.value === '1a' ? 'numeric' : undefined })),
        income: sorted.map((k) => Math.round(buckets.get(k)!.income)),
        expense: sorted.map((k) => Math.round(buckets.get(k)!.expense)),
    };
});

async function renderChart() {
    if (!chartEl.value || evolution.value.labels.length === 0) { chart?.dispose(); chart = null; return; }
    const echarts = await import('echarts');
    if (!chart) { chart = echarts.init(chartEl.value); }
    chart.setOption({
        tooltip: { trigger: 'axis', backgroundColor: 'rgba(15,23,42,.9)', borderColor: 'rgba(148,163,184,.25)', textStyle: { color: '#e2e8f0' } },
        legend: { data: ['Revenus', 'Dépenses'], top: 0, right: 0, textStyle: { color: '#94a3b8', fontSize: 11 } },
        grid: { left: 44, right: 12, top: 28, bottom: 24 },
        xAxis: { type: 'category', data: evolution.value.labels, axisLine: { lineStyle: { color: 'rgba(148,163,184,.25)' } }, axisLabel: { color: '#64748b', fontSize: 10 } },
        yAxis: { type: 'value', splitLine: { lineStyle: { color: 'rgba(148,163,184,.12)' } }, axisLabel: { color: '#64748b', fontSize: 10, formatter: (v: number) => v >= 1000 ? (v / 1000).toFixed(1) + 'k €' : v + ' €' } },
        series: [
            { name: 'Revenus', type: 'line', smooth: true, symbol: 'circle', symbolSize: 5,
              data: evolution.value.income,
              lineStyle: { width: 2.5, color: '#34d399' }, itemStyle: { color: '#34d399' },
              areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: 'rgba(52,211,153,.35)' }, { offset: 1, color: 'rgba(52,211,153,0)' }]) } },
            { name: 'Dépenses', type: 'line', smooth: true, symbol: 'circle', symbolSize: 5,
              data: evolution.value.expense,
              lineStyle: { width: 2.5, color: '#60a5fa' }, itemStyle: { color: '#60a5fa' },
              areaStyle: { color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [{ offset: 0, color: 'rgba(96,165,250,.30)' }, { offset: 1, color: 'rgba(96,165,250,0)' }]) } },
        ],
    });
}
function onResize() { chart?.resize(); }

// ---------- répartition charges ----------
const chargesRow = computed(() => recur.value?.charges ?? { count: 0, monthly_equivalent: 0 });
const subsRow = computed(() => recur.value?.subs ?? { count: 0, monthly_equivalent: 0 });
const recurTotal = computed(() => round2(chargesRow.value.monthly_equivalent + subsRow.value.monthly_equivalent));
const recurPctA = computed(() => {
    const r = recur.value;
    if (!r || recurTotal.value <= 0) return 0;
    const total = r.charges.monthly_equivalent + r.subs.monthly_equivalent;
    return total > 0 ? (r.charges.monthly_equivalent / total) * 360 : 0;
});
const round2 = (v: number) => Math.round(v * 100) / 100;

// ---------- chargement ----------
async function load() {
    loading.value = true; loadError.value = '';

    // Foyer résolu via le getter du store (qui retombe sur localStorage après login/refresh) ;
    // paramètre omis s'il est indisponible : l'en-tête X-Household-Id prend alors le relais.
    const hh = auth.householdId ?? '';
    const txQuery = hh
        ? `/transactions?per_page=200&household_id=${encodeURIComponent(hh)}`
        : '/transactions?per_page=200';

    // allSettled : un endpoint défaillant ne doit plus faire tomber toute la page.
    const [accR, txR, budR, catR, anR, loansR, savR, monR] = await Promise.allSettled([
        api<unknown>('/accounts'),
        api<unknown>(txQuery),
        api<unknown>('/budgets'),
        api<unknown>('/categories'),
        api<unknown>('/subscriptions/analytics'),
        api<unknown>('/loans'),
        api<unknown>('/savings/summary'),
        // Totaux mensuels calculés en SQL côté serveur (toutes transactions,
        // sans limite de lignes) — source privilégiée pour les KPI/sparklines.
        api<{ mois: { mois: string; revenus: number | string; depenses: number | string }[]; orphan_net?: number | string }>(
            `/dashboard/monthly?months=18&household_id=${encodeURIComponent(hh)}`),
    ]);

    const val = <T,>(r: PromiseSettledResult<T>, fallback: T): T => r.status === 'fulfilled' ? r.value : fallback;

    accounts.value = asList<Account>(val(accR, []));

    // Reste à vivre : mensualités de crédits + charges fixes normalisées (données réelles).
    creditsActifs.value = asList<{ status?: string; monthly_with_insurance?: number | string }>(val(loansR, []));

    // Épargne du mois : contributions réellement enregistrées dans le module Épargne.
    const sav = val(savR, null) as { this_month_total?: string; last_month_total?: string } | null;
    savingsSummary.value = sav && typeof sav.this_month_total !== 'undefined' ? sav : null;
    const anParsed = val(anR, null) as { monthly_total?: number | string } | null;
    chargesMensuelles.value = anParsed && anParsed.monthly_total !== undefined ? Number(anParsed.monthly_total) : null;
    // /transactions renvoie un paginateur IMBRIQUÉ {data:{current_page,data:[…]}} :
    // asList() le dépile proprement — l'ancien code s'arrêtait à parsed.data (objet)
    // et fixait donc tous les totaux mensuels à 0 (symptôme : revenus/dépenses vides).
    txs.value = asList<Tx>(val(txR, []));

    // Série mensuelle serveur indexée par YYYY-MM (repli client si l'endpoint échoue).
    const mon = val(monR, null);
    monthlySeries.value = Object.fromEntries(
        Array.isArray(mon?.mois) ? mon.mois.map((m) => [
            m.mois,
            { revenus: Number(m.revenus) || 0, depenses: Number(m.depenses) || 0 },
        ]) : []
    );
    monthlyOrphanNet.value = mon && typeof mon.orphan_net !== 'undefined'
        ? Number(mon.orphan_net) : null;
    budgets.value = asList<Budget>(val(budR, []));
    const catList = asList<{ id: string; name: string; icon?: string }>(val(catR, []));
    categoriesMap.value = Object.fromEntries(catList.map((c) => [c.id, c]));

    const an = val(anR, null);
    if (an && typeof an === 'object' && 'by_kind' in (an as object)) {
        const k = (an as { by_kind: Record<string, { count?: number; monthly_equivalent?: number }> }).by_kind;
        recur.value = {
            charges: { count: k.charge?.count ?? 0, monthly_equivalent: k.charge?.monthly_equivalent ?? 0 },
            subs: { count: k.subscription?.count ?? 0, monthly_equivalent: k.subscription?.monthly_equivalent ?? 0 },
        };
    }

    // Erreurs détaillées si plusieurs blocs échouent (aide au diagnostic utilisateur).
    const failed = [accR, txR, budR].filter((r) => r.status === 'rejected').length;
    if (failed > 0) {
        loadError.value = `${failed} source(s) de données indisponibles — réessayez ou reconnectez-vous.`;
    }

    loading.value = false;
    await renderChart();
}

// Trace de version dans la console — permet de vérifier que le bon bundle est chargé
// (diagnostic cache navigateur).
console.info('%c NEXUS Finance — dashboard build ac4fdf7-glass ', 'background:#0ea5e9;color:#fff;font-weight:bold');

onMounted(async () => {
    window.addEventListener('resize', onResize);
    await load();
});
onBeforeUnmount(() => { window.removeEventListener('resize', onResize); chart?.dispose(); });
</script>

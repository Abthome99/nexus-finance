<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Tableau de bord</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ auth.household?.name ?? 'Mon foyer' }} · {{ monthLabel }}</p>
            </div>
            <button @click="loadAll" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                Rafraîchir
            </button>
        </header>

        <!-- KPIs -->
        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="kpi in kpis" :key="kpi.label" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ kpi.label }}</p>
                <p class="mt-1 text-2xl font-bold" :class="kpi.color ?? 'text-slate-900 dark:text-white'">{{ kpi.value }}</p>
            </div>
        </section>

        <!-- Dépenses par catégorie (ECharts) -->
        <section v-if="categorySpend.length" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <h2 class="mb-3 text-sm font-bold text-slate-700 dark:text-slate-200">Dépenses par catégorie ({{ monthLabel }})</h2>
            <div ref="chartEl" class="h-64 w-full"></div>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 bg-white/50 p-8 text-center dark:border-slate-700">
            <p class="text-sm text-slate-400">Aucune dépense ce mois-ci. Ajoutez vos premières transactions pour voir vos graphiques.</p>
        </section>

        <!-- Dernières transactions + budgets -->
        <section class="grid gap-4 lg:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 text-sm font-bold text-slate-700 dark:text-slate-200">Dernières transactions</h2>
                <ul v-if="recent.length" class="space-y-3">
                    <li v-for="t in recent" :key="t.id" class="flex items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-800 dark:text-slate-100">{{ t.description || labelOf(t.type) }}</p>
                            <p class="text-xs text-slate-400">{{ t.date }} · {{ typeName(t.type) }}</p>
                        </div>
                        <span class="shrink-0 font-bold" :class="Number(t.amount) >= 0 ? 'text-emerald-600' : 'text-rose-600'">
                            {{ Number(t.amount) >= 0 ? '+' : '' }}{{ fmtEUR(Math.abs(Number(t.amount))) }}
                        </span>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-400">Aucune transaction pour le moment.</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 text-sm font-bold text-slate-700 dark:text-slate-200">Budgets en cours</h2>
                <ul v-if="budgets.length" class="space-y-4">
                    <li v-for="b in budgets.slice(0, 5)" :key="b.id">
                        <div class="mb-1 flex justify-between text-sm">
                            <span class="font-medium text-slate-700 dark:text-slate-200">{{ categoryName(b.category_id) }} — Global</span>
                            <span :class="percentClass(b.percent)" class="font-bold">{{ b.percent }} %</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                            <div class="h-full rounded-full transition-all" :class="barClass(b.percent)" :style="{ width: Math.min(100, b.percent) + '%' }"></div>
                        </div>
                        <p class="mt-1 text-xs text-slate-400">{{ fmtEUR(b.consumed) }} / {{ fmtEUR(b.amount_limit) }}</p>
                    </li>
                </ul>
                <p v-else class="text-sm text-slate-400">Aucun budget défini. Créez vos premières enveloppes.</p>
            </div>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30 dark:text-red-300">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue';
import * as echarts from 'echarts';
import { useAuthStore } from '../stores/auth';
import { api, asList, fmtEUR } from '../api/client';

interface Account { id: string; name: string; type: string; balance: number | string; initial_balance: number | string; }
interface Tx { id: number; date: string; type: string; amount: string; description?: string; category_id?: string | null; status?: string; }
interface Budget { id: number; category_id?: string | null; amount_limit: string; consumed: number; percent: number; alert_level?: string | null; }
interface Category { id: string; name: string; icon?: string; color?: string; }

const auth = useAuthStore();
const error = ref('');
const accounts = ref<Account[]>([]);
const txs = ref<Tx[]>([]);
const budgets = ref<Budget[]>([]);
const categories = ref<Category[]>([]);
const chartEl = ref<HTMLElement>();
let chart: echarts.ECharts | null = null;

const monthPrefix = new Date().toISOString().slice(0, 7); // AAAA-MM
const monthLabel = new Date().toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });

const totalBalance = computed(() => accounts.value.reduce((s, a) => s + Number(a.balance ?? 0), 0));
const monthTxs = computed(() => txs.value.filter((t) => t.date.startsWith(monthPrefix) && t.status !== 'voided'));
const income = computed(() => monthTxs.value.filter((t) => ['income', 'refund'].includes(t.type)).reduce((s, t) => s + Math.abs(Number(t.amount)), 0));
const expense = computed(() => monthTxs.value.filter((t) => t.type === 'expense').reduce((s, t) => s + Math.abs(Number(t.amount)), 0));

const subsSummary = ref<{ active_count: number; monthly_total: number; annualized_total: number } | null>(null);

const kpis = computed(() => [
    { label: 'Solde total', value: fmtEUR(totalBalance.value), color: totalBalance.value >= 0 ? 'text-slate-900 dark:text-white' : 'text-rose-600' },
    { label: 'Revenus du mois', value: fmtEUR(income.value), color: 'text-emerald-600' },
    { label: `Dépenses du mois`, value: fmtEUR(expense.value), color: 'text-rose-600' },
    { label: "Taux d'épargne", value: income.value > 0 ? Math.round(((income.value - expense.value) / income.value) * 100) + ' %' : '—', color: 'text-indigo-600' },
    { label: 'Charges fixes / mois', value: fmtEUR(subsSummary.value?.monthly_total ?? 0), color: 'text-fuchsia-600' },
]);

const recent = computed(() => [...txs.value].sort((a, b) => (b.date < a.date ? -1 : 1)).slice(0, 8));

const categorySpend = computed(() => {
    const map = new Map<string, number>();
    for (const t of monthTxs.value.filter((x) => x.type === 'expense')) {
        const name = categories.value.find((c) => c.id === t.category_id)?.name ?? 'Sans catégorie';
        map.set(name, (map.get(name) ?? 0) + Math.abs(Number(t.amount)));
    }
    return [...map.entries()].map(([name, value]) => ({ name, value })).sort((a, b) => b.value - a.value).slice(0, 8);
});

const typeName = (t: string) => ({ income: 'Revenu', expense: 'Dépense', transfer: 'Virement', refund: 'Remboursement' }[t] ?? t);
const labelOf = (t: string) => typeName(t);
const categoryName = (id?: string | null) => categories.value.find((c) => c.id === id)?.name ?? 'Budget global';
const percentClass = (p: number) => p >= 100 ? 'text-rose-600' : p >= 80 ? 'text-amber-500' : 'text-emerald-600';
const barClass = (p: number) => p >= 100 ? 'bg-rose-500' : p >= 80 ? 'bg-amber-400' : 'bg-indigo-500';

async function loadAll() {
    error.value = '';
    try {
        const [accRaw, txRaw, budRaw, catRaw, subRaw] = await Promise.all([
            api<unknown>('/accounts'),
            api<unknown>(`/transactions?per_page=200&household_id=${auth.householdId ?? ''}`),
            api<unknown>('/budgets'),
            api<unknown>('/categories'),
            // Fetch additive : en cas d'échec, la valeur null n'affecte pas le reste du tableau de bord.
            api<{ active_count: number; monthly_total: number; annualized_total: number } | null>('/subscriptions/summary').catch(() => null),
        ]);
        accounts.value = asList<Account>(accRaw);
        txs.value = asList<Tx>((txRaw as any)?.data ?? txRaw);
        budgets.value = asList<Budget>(budRaw);
        categories.value = asList<Category>(catRaw);
        subsSummary.value = subRaw;
        renderChart();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Impossible de charger les données.';
    }
}

function renderChart() {
    if (!chartEl.value || !categorySpend.value.length) return;
    chart?.dispose();
    chart = echarts.init(chartEl.value);
    chart.setOption({
        tooltip: { trigger: 'item' },
        legend: { bottom: 0, textStyle: { fontSize: 11 } },
        series: [{
            type: 'pie', radius: ['45%', '70%'], center: ['50%', '45%'],
            label: { formatter: '{b}\n{d}%', fontSize: 11 },
            data: categorySpend.value.map((c) => ({ name: c.name, value: Math.round(c.value * 100) / 100 })),
            color: ['#6366f1', '#10b981', '#f59e0b', '#ec4899', '#3b82f6', '#ef4444', '#14b8a6', '#8b5cf6'],
        }],
    });
}

onMounted(() => { void loadAll(); });
onBeforeUnmount(() => chart?.dispose());
</script>

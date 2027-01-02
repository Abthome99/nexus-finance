<script setup lang="ts">
/**
 * Dashboard — centre de pilotage financier « Premium Glass » (données RÉELLES uniquement).
 * Consomme GET /dashboard/analytics : KPIs + évolutions, séries mensuelles, répartitions,
 * évolution de solde par compte, épargne, budgets, dernières transactions, alertes, prévisions.
 * Règles respectées : virements exclus des flux, montants décimaux serveur, isolation foyer,
 * prévisions marquées is_forecast (jamais confondues avec du réel), filtres réactifs.
 */
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur, pctTone, typeLabel } from '../utils/format'
import PageHeader from '../components/ui/PageHeader.vue'
import EChart from '../components/ui/EChart.vue'
import ProgressBar from '../components/ui/ProgressBar.vue'
import EmptyState from '../components/ui/EmptyState.vue'
import type { EChartsOption } from 'echarts'

interface Kpi {
  total_balance: string
  income_this_month: string
  expense_this_month: string
  net_this_month: string
  savings_capacity: string
  savings_total: string
  transactions_count_month: number
  previous: { income: string; expense: string; net: string }
  delta: { income: string | null; expense: string | null; net: string | null }
}
interface MonthPoint { month: string; month_key: string; income: string; expense: string; net: string }
interface CatPoint { category: string; total: string; percent: string }
interface BalanceSerie { account_id: string; name: string; points: Array<{ month: string; balance: string }> }
interface SavingsPoint { month: string; deposited: string; withdrawn: string; cumulative: string }
interface TrackedBudget { budget_id: string; name: string; period: [string, string]; planned: string; spent: string; remaining: string; percent: string; alert: string | null }
interface RecentTx { id: string; entry_date: string | null; description: string | null; category: string | null; type: string; amount: string; account_name: string | null; source: string }
interface Alert { type: string; severity: 'danger' | 'warning' | 'info'; title: string; message: string }
interface Forecast { horizon_days: number; projected_income: string; projected_expense: string; projected_net: string; subscriptions_due: string; assumptions: Record<string, unknown> }

interface Analytics {
  generated_at: string
  period: { from: string; to: string; months: number }
  kpis: Kpi
  monthly: MonthPoint[]
  expense_by_category: CatPoint[]
  income_by_source: CatPoint[]
  balance_evolution: BalanceSerie[]
  savings_progress: SavingsPoint[]
  budgets: TrackedBudget[]
  recent_transactions: RecentTx[]
  alerts: Alert[]
  forecasts: { generated_at: string; history_months: number; projections: Forecast[]; is_forecast: boolean }
}

interface AccountOption { id: string; name: string }

const router = useRouter()
const data = ref<Analytics | null>(null)
const accounts = ref<AccountOption[]>([])
const error = ref<string | null>(null)
const loading = ref(false)

// ---- Filtres (§8) : fenêtre temporelle + compte + catégorie + type ----
const monthsWindow = ref(6)
const filterAccount = ref('')
const filterCategory = ref('')
const filterType = ref('')

function buildQuery(): string {
  const p = new URLSearchParams()
  p.set('months', String(monthsWindow.value))
  if (filterAccount.value) p.set('account_id', filterAccount.value)
  if (filterCategory.value) p.set('category', filterCategory.value)
  if (filterType.value) p.set('type', filterType.value)
  return '?' + p.toString()
}

async function load(): Promise<void> {
  error.value = null
  loading.value = true
  try {
    const res = await api.get<{ data: Analytics }>('/dashboard/analytics' + buildQuery())
    data.value = res.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  } finally {
    loading.value = false
  }
}

async function loadAccounts(): Promise<void> {
  try {
    const res = await api.get<unknown>('/accounts')
    accounts.value = asList<AccountOption>(res)
  } catch { /* liste de comptes facultative pour le filtre */ }
}

function setWindow(m: number): void { monthsWindow.value = m; void load() }
function onSliceClick(): void { void router.push({ name: 'transactions' }) }

// ---- Helpers d'affichage ----
function deltaTone(d: string | null, inverse = false): string {
  if (d === null) return 'flat'
  const n = Number(d)
  if (!Number.isFinite(n) || n === 0) return 'flat'
  const positive = n > 0
  // Pour les dépenses, une hausse est « négative » (ton rouge) ; pour les revenus, positive.
  const good = inverse ? !positive : positive
  return good ? 'up' : 'down'
}
function deltaLabel(d: string | null): string {
  if (d === null) return '—'
  const n = Number(d)
  if (!Number.isFinite(n)) return '—'
  return (n > 0 ? '+' : '') + n.toFixed(1) + ' %'
}

function budgetTone(percent: string): 'green' | 'warn' | 'over' {
  const t = String(pctTone(percent))
  if (t === 'over') return 'over'
  if (t === 'warn') return 'warn'
  return 'green'
}

const ALERT_ICON: Record<string, string> = { danger: '⛔', warning: '⚠️', info: 'ℹ️' }
const ALERT_BADGE: Record<string, string> = { danger: 'badge-red', warning: 'badge-amber', info: 'badge-blue' }

// ---- Options ECharts (séries RÉELLES uniquement) ----
const incomeExpenseOption = computed<EChartsOption>(() => {
  const m = data.value?.monthly ?? []
  return {
    tooltip: { trigger: 'axis' },
    legend: { data: ['Revenus', 'Dépenses', 'Solde net'], top: 0, textStyle: { fontSize: 11 } },
    xAxis: { type: 'category', data: m.map((x) => x.month), axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: .12 } }, axisLabel: { fontSize: 10 } },
    series: [
      { name: 'Revenus', type: 'bar', data: m.map((x) => Number(x.income)), itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] } },
      { name: 'Dépenses', type: 'bar', data: m.map((x) => Number(x.expense)), itemStyle: { color: '#fb7185', borderRadius: [4, 4, 0, 0] } },
      { name: 'Solde net', type: 'line', smooth: true, data: m.map((x) => Number(x.net)), itemStyle: { color: '#22d3ee' }, lineStyle: { width: 2 } },
    ],
  }
})

const expensePieOption = computed<EChartsOption>(() => {
  const cats = data.value?.expense_by_category ?? []
  return {
    tooltip: { trigger: 'item', formatter: '{b} : {c} € ({d} %)' },
    legend: { type: 'scroll', orient: 'vertical', right: 0, top: 'middle', textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
    series: [{
      name: 'Dépenses', type: 'pie', radius: ['42%', '68%'], center: ['38%', '50%'],
      label: { show: false }, emphasis: { label: { show: true, fontSize: 12, fontWeight: 'bold' } },
      data: cats.map((c) => ({ name: c.category, value: Number(c.total) })),
    }],
    color: ['#22d3ee', '#8b5cf6', '#60a5fa', '#fbbf24', '#34d399', '#fb7185', '#a78bfa', '#38bdf8', '#f472b6', '#4ade80'],
  }
})

const incomePieOption = computed<EChartsOption>(() => {
  const src = data.value?.income_by_source ?? []
  return {
    tooltip: { trigger: 'item', formatter: '{b} : {c} € ({d} %)' },
    legend: { type: 'scroll', orient: 'vertical', right: 0, top: 'middle', textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
    series: [{
      name: 'Revenus', type: 'pie', radius: ['42%', '68%'], center: ['38%', '50%'],
      label: { show: false }, emphasis: { label: { show: true, fontSize: 12, fontWeight: 'bold' } },
      data: src.map((c) => ({ name: c.category, value: Number(c.total) })),
    }],
    color: ['#34d399', '#22d3ee', '#60a5fa', '#fbbf24', '#8b5cf6'],
  }
})

const balanceOption = computed<EChartsOption>(() => {
  const series = data.value?.balance_evolution ?? []
  const months = series[0]?.points.map((p) => p.month) ?? []
  const palette = ['#22d3ee', '#8b5cf6', '#60a5fa', '#34d399', '#fbbf24', '#fb7185']
  return {
    tooltip: { trigger: 'axis' },
    legend: { data: series.map((s) => s.name), top: 0, textStyle: { fontSize: 10 }, type: 'scroll' },
    xAxis: { type: 'category', data: months, axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: .12 } }, axisLabel: { fontSize: 10 } },
    series: series.map((s, i) => ({
      name: s.name, type: 'line' as const, smooth: true,
      data: s.points.map((p) => Number(p.balance)),
      itemStyle: { color: palette[i % palette.length] }, lineStyle: { width: 2 },
    })),
  }
})

const savingsOption = computed<EChartsOption>(() => {
  const pts = data.value?.savings_progress ?? []
  return {
    tooltip: { trigger: 'axis' },
    legend: { data: ['Dépôts', 'Retraits', 'Cumul'], top: 0, textStyle: { fontSize: 11 } },
    xAxis: { type: 'category', data: pts.map((p) => p.month), axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: .12 } }, axisLabel: { fontSize: 10 } },
    series: [
      { name: 'Dépôts', type: 'bar', data: pts.map((p) => Number(p.deposited)), itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] } },
      { name: 'Retraits', type: 'bar', data: pts.map((p) => Number(p.withdrawn)), itemStyle: { color: '#fb7185', borderRadius: [4, 4, 0, 0] } },
      { name: 'Cumul', type: 'line', smooth: true, data: pts.map((p) => Number(p.cumulative)), itemStyle: { color: '#22d3ee' }, lineStyle: { width: 2 } },
    ],
  }
})

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    void router.push({ name: 'login' })
    return
  }
  void loadAccounts()
  void load()
})
</script>

<template>
  <div class="page">
    <PageHeader title="Dashboard" subtitle="Centre de pilotage financier — données réelles du foyer, virements internes exclus des flux, prévisions distinguées du réel.">
      <template #actions>
        <button class="btn btn-ghost" :disabled="loading" @click="load">{{ loading ? '…' : 'Actualiser' }}</button>
      </template>
    </PageHeader>

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-else-if="loading && !data" class="hint">Chargement…</p>

    <template v-else-if="data">
      <!-- ==== §8 Filtres ==== -->
      <div class="card filters mt-16">
        <div class="filter-group">
          <span class="hint">Période :</span>
          <button class="btn btn-sm" :class="{ 'btn-active': monthsWindow === 6 }" @click="setWindow(6)">6 mois</button>
          <button class="btn btn-sm" :class="{ 'btn-active': monthsWindow === 12 }" @click="setWindow(12)">12 mois</button>
        </div>
        <select v-model="filterAccount" class="input filter-select" @change="load">
          <option value="">Tous les comptes</option>
          <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
        </select>
        <select v-model="filterType" class="input filter-select" @change="load">
          <option value="">Tous les types</option>
          <option value="revenu">Revenus</option>
          <option value="depense">Dépenses</option>
          <option value="virement">Virements</option>
          <option value="remboursement">Remboursements</option>
        </select>
      </div>

      <!-- ==== §1 KPIs avec évolution vs mois précédent ==== -->
      <div class="grid grid-4 mt-16">
        <div class="card kpi">
          <div class="kpi-label">Solde total</div>
          <div class="kpi-value">{{ fmtEur(data.kpis.total_balance) }}</div>
          <div class="hint">{{ data.kpis.transactions_count_month }} transactions ce mois</div>
        </div>
        <div class="card kpi">
          <div class="kpi-label">Revenus du mois</div>
          <div class="kpi-value up">{{ fmtEur(data.kpis.income_this_month) }}</div>
          <div class="kpi-delta" :class="deltaTone(data.kpis.delta.income)">{{ deltaLabel(data.kpis.delta.income) }} vs mois préc.</div>
        </div>
        <div class="card kpi">
          <div class="kpi-label">Dépenses du mois</div>
          <div class="kpi-value down">{{ fmtEur(data.kpis.expense_this_month) }}</div>
          <div class="kpi-delta" :class="deltaTone(data.kpis.delta.expense, true)">{{ deltaLabel(data.kpis.delta.expense) }} vs mois préc.</div>
        </div>
        <div class="card kpi">
          <div class="kpi-label">Capacité d'épargne</div>
          <div class="kpi-value" :class="Number(data.kpis.savings_capacity) >= 0 ? 'up' : 'down'">{{ fmtEur(data.kpis.savings_capacity) }}</div>
          <div class="hint">Épargne totale : {{ fmtEur(data.kpis.savings_total) }}</div>
        </div>
      </div>

      <!-- ==== §2 Graphiques revenus/dépenses + répartition dépenses ==== -->
      <div class="grid grid-2 mt-16">
        <div class="card">
          <div class="section-title">Évolution revenus / dépenses</div>
          <EChart :option="incomeExpenseOption" :height="300" />
        </div>
        <div class="card">
          <div class="section-title">Répartition des dépenses <span class="hint">(cliquer → transactions)</span></div>
          <EChart v-if="data.expense_by_category.length" :option="expensePieOption" :height="300" clickable @slice-click="onSliceClick" />
          <EmptyState v-else icon="🍽️" title="Aucune dépense sur la période" message="Les dépenses catégorisées apparaîtront ici." />
        </div>
      </div>

      <!-- ==== §2 Évolution du solde + répartition revenus + épargne ==== -->
      <div class="grid grid-2 mt-16">
        <div class="card">
          <div class="section-title">Évolution du solde par compte</div>
          <EChart v-if="data.balance_evolution.length" :option="balanceOption" :height="300" />
          <EmptyState v-else icon="🏦" title="Aucun compte" message="Créez un compte pour suivre l'évolution des soldes." />
        </div>
        <div class="card">
          <div class="section-title">Répartition des revenus</div>
          <EChart v-if="data.income_by_source.length" :option="incomePieOption" :height="300" clickable @slice-click="onSliceClick" />
          <EmptyState v-else icon="💶" title="Aucun revenu sur la période" message="Les revenus catégorisés apparaîtront ici." />
        </div>
      </div>

      <div class="card mt-16">
        <div class="section-title">Progression de l'épargne</div>
        <EChart v-if="data.savings_progress.length" :option="savingsOption" :height="280" />
        <EmptyState v-else icon="🐖" title="Aucun mouvement d'épargne" message="Déposez ou retirez sur un objectif pour voir la progression." />
      </div>

      <!-- ==== §4 Suivi budgétaire + §7 Alertes ==== -->
      <div class="grid grid-2 mt-16">
        <div class="card">
          <div class="section-title">Suivi du budget (mois courant)</div>
          <ul v-if="data.budgets.length" class="row-list bud-rows">
            <li v-for="b in data.budgets" :key="b.budget_id" class="bud-row">
              <div class="bud-head">
                <strong>{{ b.name }}</strong>
                <span class="hint">{{ fmtEur(b.spent) }} / {{ fmtEur(b.planned) }}</span>
              </div>
              <ProgressBar :percent="Number(b.percent)" :tone="budgetTone(b.percent)" />
              <div class="bud-stats">
                <span>{{ b.percent }} %</span>
                <span v-if="b.alert" class="badge" :class="b.alert === 'depassé' ? 'badge-red' : 'badge-amber'">
                  {{ b.alert === 'depassé' ? 'DÉPASSÉ' : 'Limite atteinte' }}
                </span>
              </div>
            </li>
          </ul>
          <EmptyState v-else icon="🎯" title="Aucun budget ce mois" message="Créez un budget pour suivre la consommation réelle." />
        </div>

        <div class="card">
          <div class="section-title">Informations et alertes</div>
          <ul v-if="data.alerts.length" class="row-list alert-list">
            <li v-for="(a, i) in data.alerts" :key="i" class="alert-row">
              <span class="badge" :class="ALERT_BADGE[a.severity] ?? 'badge-blue'">{{ ALERT_ICON[a.severity] }} {{ a.title }}</span>
              <span class="hint">{{ a.message }}</span>
            </li>
          </ul>
          <EmptyState v-else icon="✅" title="Aucune alerte" message="Tout est sous contrôle." />
        </div>
      </div>

      <!-- ==== §5 Dernières transactions ==== -->
      <div class="card mt-16">
        <div class="section-title">
          Dernières transactions
          <button class="btn btn-sm" @click="router.push({ name: 'transactions' })">Tout voir</button>
        </div>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr><th>Date</th><th>Libellé</th><th>Catégorie</th><th>Compte</th><th>Type</th><th class="amount">Montant</th></tr>
            </thead>
            <tbody>
              <tr v-for="tx in data.recent_transactions" :key="tx.id">
                <td>{{ tx.entry_date ?? '—' }}</td>
                <td>{{ tx.description ?? '—' }}</td>
                <td>{{ tx.category ?? 'Sans catégorie' }}</td>
                <td>{{ tx.account_name ?? '—' }}</td>
                <td><span class="badge" :class="tx.type === 'depense' ? 'badge-red' : tx.type === 'revenu' ? 'badge-green' : 'badge-blue'">{{ typeLabel(tx.type) }}</span></td>
                <td class="amount" :class="tx.type === 'depense' ? 'down' : 'up'">{{ tx.type === 'depense' ? '−' : '+' }}{{ fmtEur(tx.amount) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="!data.recent_transactions.length" class="hint mt-16">Aucune transaction enregistrée.</p>
      </div>

      <!-- ==== §6 Prévisions (distinctes du réel) ==== -->
      <div class="card mt-16 forecast-card">
        <div class="section-title">
          Prévisions et analyses
          <span class="badge badge-violet">Estimations — non comptabilisées</span>
        </div>
        <p class="hint mb-8">
          Méthode : moyenne mobile sur {{ data.forecasts.history_months }} mois de données réelles + échéances d'abonnements du calendrier réel.
          Incertitude : {{ data.forecasts.projections[0]?.assumptions.uncertainty === 'elevee_historique_court' ? 'élevée (historique court)' : 'modérée' }}.
        </p>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr><th>Horizon</th><th>Revenus prévus</th><th>Dépenses prévues</th><th>Net prévu</th><th>Abonnements dus</th></tr>
            </thead>
            <tbody>
              <tr v-for="f in data.forecasts.projections" :key="f.horizon_days">
                <td>{{ f.horizon_days }} jours</td>
                <td class="up">{{ fmtEur(f.projected_income) }}</td>
                <td class="down">{{ fmtEur(f.projected_expense) }}</td>
                <td :class="Number(f.projected_net) >= 0 ? 'up' : 'down'">{{ fmtEur(f.projected_net) }}</td>
                <td>{{ fmtEur(f.subscriptions_due) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.filters { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; padding: 14px 20px; }
.filter-group { display: flex; gap: 8px; align-items: center; }
.filter-select { width: auto; min-width: 160px; }
.btn-sm { padding: 6px 12px; font-size: .78rem; }
.btn-active { border-color: var(--border-strong); background: var(--panel-strong); }

.kpi .kpi-label { font-size: .74rem; text-transform: uppercase; letter-spacing: .1em; color: var(--txt-3); font-weight: 700; }
.kpi .kpi-value { font-size: 1.5rem; font-weight: 800; letter-spacing: -.02em; margin: 8px 0 4px; }
.kpi .kpi-value.up { color: var(--green); }
.kpi .kpi-value.down { color: var(--red); }
.kpi-delta { font-size: .76rem; font-weight: 700; }
.kpi-delta.up { color: var(--green); }
.kpi-delta.down { color: var(--red); }
.kpi-delta.flat { color: var(--txt-3); }

.bud-rows { flex-direction: column; }
.bud-row { display: flex; flex-direction: column; gap: 6px; padding: 10px 0; border-bottom: 1px solid rgba(148, 180, 255, .08); }
.bud-head { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
.bud-stats { display: flex; gap: 12px; align-items: center; font-size: .82rem; color: var(--txt-2); }

.alert-list { flex-direction: column; }
.alert-row { display: flex; flex-direction: column; gap: 4px; padding: 9px 0; border-bottom: 1px solid rgba(148, 180, 255, .08); }

.table-wrap { overflow-x: auto; }
.forecast-card { border-color: rgba(139, 92, 246, .30); }
.mb-8 { margin-bottom: 8px; }
</style>
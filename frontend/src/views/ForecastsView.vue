<script setup lang="ts">
/**
 * Rubrique « Prévisions » (§1–§9) — anticipation financière à partir des DONNÉES RÉELLES du foyer.
 * Consomme /forecasts/overview (payload riche : projections de solde par compte avec découverts,
 * revenus/dépenses/épargne prévisionnels, alertes, séries réel vs estimation, fiabilité + signal
 * d'historique insuffisant), la détection/CRUD des récurrences (§4) et réutilise le module
 * Simulations existant (§6). Les estimations sont VISUELLEMENT distinguées du réel (§8) ; rien
 * d'inventé : fiabilité affichée, alertes compréhensibles, virements exclus des flux.
 */
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur, typeLabel } from '../utils/format'
import PageHeader from '../components/ui/PageHeader.vue'
import EChart from '../components/ui/EChart.vue'
import type { EChartsOption } from 'echarts'

// ---- Formes du payload /forecasts/overview (champs optionnels → accès sûrs, §9) ----
interface Projection { horizon_days: number; projected_balance: string; nature: string; overdraft: boolean }
interface HistoryPoint { month: string; balance: string; nature: string }
interface AccountProjection { account_id: string; name: string; type: string; current_balance: string; nature: string; projections: Projection[]; history: HistoryPoint[]; min_balance_projected: string }
interface IncomeForecast { recurring_income: string; is_recurring: boolean; volatility: string; this_month_expected: string; next_month_estimated: string; three_months: Array<{ month: string; expected_income: string; recurring: boolean }>; previous_months: Array<{ month: string; income: string }>; nature: string }
interface Withdrawal { date: string | null; label: string; amount: string; kind: string; nature: string }
interface ExpenseForecast { fixed_upcoming: string; variable_estimated: string; total_monthly_projected: string; upcoming_withdrawals: Withdrawal[]; previous_months: Array<{ month: string; expense: string }>; nature: string }
interface SavingsProjection { current_savings: string; potential_end_of_month: string; monthly_capacity: string; three_months: Array<{ month: string; projected_savings: string }>; savable_percent_of_income: string | null; nature: string }
interface Alert { type: string; severity: string; title: string; message: string }
interface RecurrenceItem { id: string; kind: string; category: string | null; description: string | null; amount: string; frequency: string; interval_days: number | null; status: string; next_expected_date: string | null; occurrences_count: number; confidence: string | null }
interface AccountOption { id: string; name: string }

interface OverviewPayload {
  generated_at: string
  reliability: { history_months: number; level: string; insufficient_history: boolean; message: string | null }
  avg_monthly_income: string
  avg_monthly_expense: string
  accounts_projection: AccountProjection[]
  income_forecast: IncomeForecast
  expense_forecast: ExpenseForecast
  savings_projection: SavingsProjection
  alerts: Alert[]
  charts: Record<string, unknown>
}

const router = useRouter()
const data = ref<OverviewPayload | null>(null)
const recurrences = ref<RecurrenceItem[]>([])
const accounts = ref<AccountOption[]>([])
const error = ref<string | null>(null)
const loading = ref(false)
const detecting = ref(false)

// Filtres (§8 : compte / catégorie / type).
const filterAccount = ref('')
const filterCategory = ref('')
const filterType = ref('')

// Compte sélectionné pour le graphique de solde (§1).
const selectedAccountId = ref('')

function params(): URLSearchParams {
  const p = new URLSearchParams()
  if (filterAccount.value) p.set('account_id', filterAccount.value)
  if (filterCategory.value) p.set('category', filterCategory.value)
  if (filterType.value) p.set('type', filterType.value)
  return p
}

async function load(): Promise<void> {
  error.value = null
  loading.value = true
  try {
    const res = await api.get<{ data: OverviewPayload }>(`/forecasts/overview?${params().toString()}`)
    data.value = res.data
    if (!selectedAccountId.value && res.data.accounts_projection.length > 0) {
      selectedAccountId.value = res.data.accounts_projection[0].account_id
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
    data.value = null
  } finally {
    loading.value = false
  }
}

async function loadAccounts(): Promise<void> {
  try {
    const res = await api.get<unknown>('/accounts')
    accounts.value = asList<AccountOption>(res)
  } catch { /* filtre facultatif */ }
}

async function loadRecurrences(): Promise<void> {
  try {
    const res = await api.get<{ data: RecurrenceItem[] }>('/forecasts/recurrences')
    recurrences.value = asList<RecurrenceItem>(res.data ?? res)
  } catch { /* section facultative */ }
}

async function detectRecurrences(): Promise<void> {
  detecting.value = true
  error.value = null
  try {
    await api.post('/forecasts/recurrences/detect', {})
    await loadRecurrences()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Détection impossible'
  } finally {
    detecting.value = false
  }
}

async function setRecurrenceStatus(item: RecurrenceItem, status: 'confirmed' | 'ignored' | 'detected'): Promise<void> {
  try {
    await api.patch(`/forecasts/recurrences/${item.id}`, { status })
    await loadRecurrences()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Action impossible'
  }
}

async function removeRecurrence(item: RecurrenceItem): Promise<void> {
  if (!window.confirm(`Supprimer la récurrence « ${item.description ?? item.category ?? 'sans libellé'} » ?`)) return
  try {
    await api.delete(`/forecasts/recurrences/${item.id}`)
    await loadRecurrences()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

// ---- §6 Scénarios : réutilisation du module Simulations existant (aucune transaction modifiée). ----
const scenarioResult = ref<unknown>(null)
const scenarioError = ref<string | null>(null)
async function runScenario(type: 'income_change' | 'expense_change', monthlyDelta: number, horizonDays: number): Promise<void> {
  scenarioError.value = null
  scenarioResult.value = null
  try {
    const res = await api.post<{ data: unknown }>('/simulations', { type, monthly_delta: monthlyDelta, horizon_days: horizonDays })
    scenarioResult.value = res.data
  } catch (e) {
    scenarioError.value = e instanceof Error ? e.message : 'Simulation impossible'
  }
}

function setSelectedAccount(id: string): void { selectedAccountId.value = id }

const selectedProjection = computed<AccountProjection | null>(() => {
  if (!data.value || !selectedAccountId.value) return null
  return data.value.accounts_projection.find((a) => a.account_id === selectedAccountId.value) ?? null
})

// ---- Graphiques (§8) : réel (solide) vs estimation (pointillé), couleurs distinctes. ----
const balanceChart = computed<EChartsOption>(() => {
  const acc = selectedProjection.value
  if (!acc) return {}
  const months = acc.history.map((h) => h.month)
  const realSeries = acc.history.map((h) => Number(h.balance))
  // Projection alignée sur la même catégorie temporelle (horizons → points étiquetés).
  const forecastLabels = acc.projections.map((p) => `+${p.horizon_days} j`)
  const forecastValues = acc.projections.map((p) => Number(p.projected_balance))
  return {
    tooltip: { trigger: 'axis' },
    legend: { data: ['Solde réel', 'Projection'], top: 0, textStyle: { fontSize: 11 } },
    xAxis: { type: 'category', data: [...months, ...forecastLabels], axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
    series: [
      { name: 'Solde réel', type: 'line', smooth: true, data: realSeries, itemStyle: { color: '#34d399' }, lineStyle: { width: 2 }, connectNulls: false },
      { name: 'Projection', type: 'line', smooth: true, data: [...Array(months.length - 1).fill(null), ...forecastValues], itemStyle: { color: '#22d3ee' }, lineStyle: { width: 2, type: 'dashed' }, areaStyle: { opacity: 0.08 } },
    ],
  }
})

const incomeExpenseChart = computed<EChartsOption>(() => {
  if (!data.value) return {}
  const inc = data.value.income_forecast.three_months.map((m) => Number(m.expected_income))
  // Dépenses prévisionnelles mensuelles (fixes+variables) comme référence comparative.
  const expBase = Number(data.value.expense_forecast.total_monthly_projected)
  const months = data.value.income_forecast.three_months.map((m) => m.month)
  return {
    tooltip: { trigger: 'axis' },
    legend: { data: ['Revenus attendus', 'Dépenses prévisionnelles'], top: 0, textStyle: { fontSize: 11 } },
    xAxis: { type: 'category', data: months, axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
    series: [
      { name: 'Revenus attendus', type: 'bar', data: inc, itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] } },
      { name: 'Dépenses prévisionnelles', type: 'bar', data: months.map(() => expBase), itemStyle: { color: '#fb7185', borderRadius: [4, 4, 0, 0] } },
    ],
  }
})

const savingsChart = computed<EChartsOption>(() => {
  if (!data.value) return {}
  const sm = data.value.savings_projection.three_months
  return {
    tooltip: { trigger: 'axis' },
    xAxis: { type: 'category', data: sm.map((x) => x.month), axisLine: { show: false }, axisTick: { show: false } },
    yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
    series: [{ name: 'Épargne projetée', type: 'line', smooth: true, data: sm.map((x) => Number(x.projected_savings)), itemStyle: { color: '#22d3ee' }, lineStyle: { width: 2, type: 'dashed' }, areaStyle: { opacity: 0.1 } }],
  }
})

const severityTone = (s: string): string => s === 'danger' ? 'down' : (s === 'warning' ? 'warn' : 'flat')
const statusTone = (s: string): string => s === 'confirmed' ? 'up' : (s === 'ignored' ? 'flat' : 'warn')

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    void router.push({ name: 'login' })
    return
  }
  void loadAccounts()
  void loadRecurrences()
  void load()
})
</script>

<template>
  <div class="page">
    <PageHeader title="Prévisions" subtitle="Anticipation financière à partir de vos données réelles — les estimations sont distinguées du réel, la fiabilité est affichée, les virements internes sont exclus des flux.">
      <template #actions>
        <button class="btn btn-ghost" :disabled="loading" @click="load">{{ loading ? '…' : 'Actualiser' }}</button>
      </template>
    </PageHeader>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <!-- §10 : les informations les plus importantes dès l'ouverture → fiabilité + alertes en tête. -->
    <div v-if="data && data.reliability.insufficient_history" class="card notice warn mt-16">
      ⚠ {{ data.reliability.message }}
    </div>

    <div v-if="data && data.alerts.length" class="card alerts mt-16">
      <div class="section-title">Alertes et anticipations (§7)</div>
      <ul class="alert-list">
        <li v-for="(alert, i) in data.alerts" :key="i" class="alert-item" :class="severityTone(alert.severity)">
          <span class="alert-title">{{ alert.title }}</span>
          <span class="alert-msg">{{ alert.message }}</span>
        </li>
      </ul>
    </div>

    <!-- Filtres (§8) -->
    <div class="card filters mt-16">
      <select v-model="filterAccount" class="input filter-select" @change="load">
        <option value="">Tous les comptes</option>
        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
      </select>
      <input v-model="filterCategory" class="input filter-input" placeholder="Catégorie" @change="load" />
      <select v-model="filterType" class="input filter-select" @change="load">
        <option value="">Tous les types</option>
        <option value="revenu">Revenus</option>
        <option value="depense">Dépenses</option>
      </select>
      <span v-if="data" class="hint">Fiabilité : <b>{{ data.reliability.level }}</b> ({{ data.reliability.history_months }} mois d'historique)</span>
    </div>

    <p v-if="loading && !data" class="hint mt-16">Chargement…</p>

    <template v-else-if="data">
      <!-- §1 Projections de solde par compte -->
      <div class="card mt-16">
        <div class="section-title">Évolution du solde bancaire (§1) — réel vs prévisionnel</div>
        <div class="account-tabs">
          <button v-for="acc in data.accounts_projection" :key="acc.account_id" class="btn btn-sm" :class="{ 'btn-active': acc.account_id === selectedAccountId }" @click="setSelectedAccount(acc.account_id)">{{ acc.name }}</button>
        </div>
        <EChart v-if="selectedProjection" :option="balanceChart" :height="300" />
        <div v-if="selectedProjection" class="grid grid-2 mt-16">
          <div>
            <div class="hint">Solde actuel (réel)</div>
            <div class="kpi-value" :class="selectedProjection.current_balance.startsWith('-') ? 'down' : 'up'">{{ fmtEur(selectedProjection.current_balance) }}</div>
          </div>
          <div>
            <div class="hint">Solde projeté le plus bas</div>
            <div class="kpi-value" :class="Number(selectedProjection.min_balance_projected) < 0 ? 'down' : 'flat'">{{ fmtEur(selectedProjection.min_balance_projected) }}</div>
          </div>
        </div>
        <div v-if="selectedProjection" class="table-wrap mt-16">
          <table class="data-table">
            <thead><tr><th>Horizon</th><th>Solde prévisionnel</th><th>Decouvert</th></tr></thead>
            <tbody>
              <tr v-for="p in selectedProjection.projections" :key="p.horizon_days">
                <td>{{ p.horizon_days }} jours</td>
                <td :class="p.overdraft ? 'down' : 'up'">{{ fmtEur(p.projected_balance) }}</td>
                <td>{{ p.overdraft ? '⚠ Oui' : 'Non' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- §2 Revenus + §3 Dépenses -->
      <div class="grid grid-2 mt-16">
        <div class="card">
          <div class="section-title">Revenus prévisionnels (§2)</div>
          <div class="kpi-value up">{{ fmtEur(data.income_forecast.this_month_expected) }}</div>
          <div class="hint">Ce mois-ci · récurrent : {{ data.income_forecast.is_recurring ? 'oui' : 'non' }} (volatilité {{ data.income_forecast.volatility }} %)</div>
          <EChart :option="incomeExpenseChart" :height="240" />
        </div>
        <div class="card">
          <div class="section-title">Dépenses prévisionnelles (§3)</div>
          <div class="kpi-value down">{{ fmtEur(data.expense_forecast.total_monthly_projected) }}</div>
          <div class="hint">Fixes à venir : {{ fmtEur(data.expense_forecast.fixed_upcoming) }} · variables estimées : {{ fmtEur(data.expense_forecast.variable_estimated) }}</div>
          <div v-if="data.expense_forecast.upcoming_withdrawals.length" class="table-wrap mt-16">
            <table class="data-table">
              <thead><tr><th>Date</th><th>Libellé</th><th>Montant</th></tr></thead>
              <tbody><tr v-for="(w, i) in data.expense_forecast.upcoming_withdrawals" :key="i"><td>{{ w.date }}</td><td>{{ w.label }}</td><td class="down amount">{{ fmtEur(w.amount) }}</td></tr></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- §5 Épargne -->
      <div class="card mt-16">
        <div class="section-title">Projection de l'épargne (§5)</div>
        <div class="grid grid-4">
          <div><div class="hint">Épargne actuelle</div><div class="kpi-value up">{{ fmtEur(data.savings_projection.current_savings) }}</div></div>
          <div><div class="hint">Potentiel fin de mois</div><div class="kpi-value">{{ fmtEur(data.savings_projection.potential_end_of_month) }}</div></div>
          <div><div class="hint">Capacité mensuelle</div><div class="kpi-value" :class="data.savings_projection.monthly_capacity.startsWith('-') ? 'down' : 'up'">{{ fmtEur(data.savings_projection.monthly_capacity) }}</div></div>
          <div><div class="hint">% du revenu épargnable</div><div class="kpi-value">{{ data.savings_projection.savable_percent_of_income ?? '—' }} %</div></div>
        </div>
        <EChart :option="savingsChart" :height="240" />
      </div>

      <!-- §4 Récurrences détectées -->
      <div class="card mt-16">
        <div class="section-title">Opérations récurrentes détectées (§4) <span class="hint">(estimations — jamais créées comme transactions réelles)</span></div>
        <button class="btn btn-main btn-sm" :disabled="detecting" @click="detectRecurrences">{{ detecting ? '…' : 'Lancer la détection' }}</button>
        <div v-if="recurrences.length" class="table-wrap mt-16">
          <table class="data-table">
            <thead><tr><th>Libellé</th><th>Type</th><th>Montant</th><th>Fréquence</th><th>Prochaine</th><th>Fiabilité</th><th>Statut</th><th></th></tr></thead>
            <tbody>
              <tr v-for="item in recurrences" :key="item.id">
                <td>{{ item.description ?? item.category ?? '—' }}</td>
                <td>{{ typeLabel(item.kind) }}</td>
                <td class="amount">{{ fmtEur(item.amount) }}</td>
                <td>{{ item.frequency }}</td>
                <td>{{ item.next_expected_date ?? '—' }}</td>
                <td>{{ item.confidence ?? '—' }} %</td>
                <td><span :class="statusTone(item.status)">{{ item.status }}</span></td>
                <td class="actions">
                  <button v-if="item.status !== 'confirmed'" class="btn btn-sm" @click="setRecurrenceStatus(item, 'confirmed')">Confirmer</button>
                  <button v-if="item.status !== 'ignored'" class="btn btn-sm btn-ghost" @click="setRecurrenceStatus(item, 'ignored')">Ignorer</button>
                  <button class="btn btn-sm btn-danger" @click="removeRecurrence(item)">Supprimer</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="hint mt-16">Aucune récurrence détectée. Lancez la détection pour analyser votre historique.</p>
      </div>

      <!-- §6 Scénarios (réutilisation du module Simulations) -->
      <div class="card mt-16">
        <div class="section-title">Scénarios financiers (§6) <span class="hint">(simulation — vos transactions réelles ne sont pas modifiées)</span></div>
        <div class="scenario-row">
          <button class="btn btn-sm" @click="runScenario('expense_change', Number(data.avg_monthly_expense) * 0.1, 90)">Dépenses +10 %</button>
          <button class="btn btn-sm" @click="runScenario('income_change', -Number(data.avg_monthly_income) * 0.1, 90)">Revenus −10 %</button>
          <button class="btn btn-sm" @click="runScenario('expense_change', 500, 30)">Achat exceptionnel 500 €</button>
          <button class="btn btn-sm" @click="runScenario('income_change', Number(data.avg_monthly_income), 180)">Situation dans 6 mois</button>
          <span class="spacer"></span>
          <button class="btn btn-ghost btn-sm" @click="router.push({ name: 'simulations' })">Simulations complètes →</button>
        </div>
        <p v-if="scenarioError" class="error-msg">{{ scenarioError }}</p>
        <pre v-if="scenarioResult" class="scenario-out">{{ JSON.stringify(scenarioResult, null, 2) }}</pre>
      </div>
    </template>
  </div>
</template>

<style scoped>
.filters { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 14px 16px; }
.filter-select, .filter-input { width: auto; min-width: 140px; }
.notice.warn { border-left: 3px solid var(--amber, #f59e0b); padding: 12px 16px; }
.alerts .alert-list { list-style: none; display: flex; flex-direction: column; gap: 8px; }
.alert-item { display: flex; gap: 10px; align-items: baseline; padding: 8px 10px; border-radius: 8px; font-size: .85rem; }
.alert-item.down { background: rgba(251, 113, 133, .1); }
.alert-item.warn { background: rgba(245, 158, 11, .1); }
.alert-item.flat { background: var(--panel-strong); }
.alert-title { font-weight: 700; }
.alert-msg { color: var(--txt-2); }
.account-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
.btn-sm { padding: 6px 12px; font-size: .78rem; }
.btn-active { border-color: var(--border-strong); background: var(--panel-strong); }
.btn-danger { border-color: rgba(251, 113, 133, .4); color: var(--red); }
.kpi-value { font-size: 1.3rem; font-weight: 800; letter-spacing: -.02em; margin-top: 4px; }
.kpi-value.up { color: var(--green); }
.kpi-value.down { color: var(--red); }
.scenario-row { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.spacer { flex: 1; }
.scenario-out { margin-top: 12px; padding: 10px; background: var(--panel-strong); border-radius: 8px; font-size: .75rem; overflow-x: auto; white-space: pre-wrap; }
.table-wrap { overflow-x: auto; }
.amount { text-align: right; }
.actions { display: flex; gap: 6px; }
.up { color: var(--green); }
.down { color: var(--red); }
.warn { color: var(--amber, #f59e0b); }
.flat { color: var(--txt-3); }
</style>
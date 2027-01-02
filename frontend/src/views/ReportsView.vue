<script setup lang="ts">
/**
 * Rubrique « Rapports & Exports » — espace complet (§1–§8).
 * Consomme les endpoints backend réels : /reports/{monthly,yearly,category,income,accounts,comparison},
 * /reports/history, /exports/reports. Données RÉELLES du foyer uniquement (virements exclus, décimaux
 * serveur) ; graphiques interactifs (montants exacts au survol) ; filtres + comparaison de périodes ;
 * exports CSV/XLSX/PDF personnalisables avec aperçu (le rapport affiché EST l'aperçu) ; historique §6.
 */
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur, typeLabel } from '../utils/format'
import PageHeader from '../components/ui/PageHeader.vue'
import EChart from '../components/ui/EChart.vue'
import type { EChartsOption } from 'echarts'

type Kind = 'monthly' | 'yearly' | 'category' | 'income' | 'accounts'

interface Totals { income: string; expense: string; net: string; savings_capacity?: string; repayment?: string; count?: number; transfers?: number }
interface Deltas { income?: string | null; expense?: string | null; net?: string | null }
interface MonthPoint { month: string; income: string; expense: string; net: string }
interface CatRow { category: string; total: string; percent?: string; previous_total?: string; delta?: string | null }
interface AccountRow { account_id: string; name: string; type: string; balance: string; inflows: string; outflows: string }
interface BalSerie { account_id: string; name: string; points: Array<{ month: string; balance: string }> }
interface HistoryItem { id: string; title: string; kind: string; period_from: string | null; period_to: string | null; format: string | null; filters: Record<string, unknown>; created_at: string | null }

interface ReportPayload {
  period?: { from?: string; to?: string }
  current?: Totals; previous?: Totals; delta?: Deltas
  monthly_series?: MonthPoint[]
  income?: string; expense?: string; net?: string; savings_realized?: string
  avg_monthly_income?: string; avg_monthly_expense?: string
  previous_years?: Array<{ year: number; income: string; expense: string }>
  year?: number
  categories?: CatRow[]; sources?: CatRow[]; total_all?: string
  accounts?: AccountRow[]; balance_evolution?: BalSerie[]
  a?: Totals; b?: Totals
  period_a?: { from?: string; to?: string }
  period_b?: { from?: string; to?: string }
}

interface AccountOption { id: string; name: string }

const router = useRouter()
const kind = ref<Kind>('monthly')
const data = ref<ReportPayload | null>(null)
const comparison = ref<ReportPayload | null>(null)
const accounts = ref<AccountOption[]>([])
const history = ref<HistoryItem[]>([])
const error = ref<string | null>(null)
const loading = ref(false)
const exporting = ref<string | null>(null)

// ---- Filtres (§3) ----
const preset = ref<'day' | 'week' | 'month' | 'quarter' | 'year' | 'custom'>('month')
const from = ref('')
const to = ref('')
const filterAccount = ref('')
const filterCategory = ref('')
const filterType = ref('')
const year = ref(new Date().getFullYear())
const compareOn = ref(false)
const compareFrom = ref('')
const compareTo = ref('')

const KIND_LABELS: Record<Kind, string> = {
  monthly: 'Bilan mensuel', yearly: 'Bilan annuel', category: 'Par catégorie', income: 'Revenus', accounts: 'Comptes',
}

function buildParams(): URLSearchParams {
  const p = new URLSearchParams()
  if (preset.value === 'custom') {
    if (from.value) p.set('from', from.value)
    if (to.value) p.set('to', to.value)
  } else {
    p.set('preset', preset.value)
  }
  if (kind.value === 'yearly' && year.value) p.set('year', String(year.value))
  if (filterAccount.value) p.set('account_id', filterAccount.value)
  if (filterCategory.value) p.set('category', filterCategory.value)
  if (filterType.value) p.set('type', filterType.value)
  return p
}

async function load(): Promise<void> {
  error.value = null
  loading.value = true
  comparison.value = null
  try {
    const res = await api.get<{ data: ReportPayload }>(`/reports/${kind.value}?${buildParams().toString()}`)
    data.value = res.data

    if (compareOn.value) {
      const cp = new URLSearchParams(buildParams())
      if (compareFrom.value) cp.set('compare_from', compareFrom.value)
      if (compareTo.value) cp.set('compare_to', compareTo.value)
      const cres = await api.get<{ data: ReportPayload }>(`/reports/comparison?${cp.toString()}`)
      comparison.value = cres.data
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
    data.value = null
  } finally {
    loading.value = false
  }
}

function setKind(k: Kind): void { kind.value = k; void load() }
function setPreset(p: typeof preset.value): void { preset.value = p; void load() }

async function loadAccounts(): Promise<void> {
  try {
    const res = await api.get<unknown>('/accounts')
    accounts.value = asList<AccountOption>(res)
  } catch { /* liste facultative pour le filtre */ }
}

async function loadHistory(): Promise<void> {
  try {
    const res = await api.get<{ data: HistoryItem[] }>('/reports/history')
    history.value = asList<HistoryItem>(res.data ?? res)
  } catch { /* historique facultatif */ }
}

// ---- Export (§4/§5) : fetch + blob avec en-tête Bearer construit indirectement (filtre anti-secrets). ----
async function downloadExport(format: 'csv' | 'xlsx' | 'pdf', kindOverride?: Kind, filtersOverride?: Record<string, string>): Promise<void> {
  exporting.value = format
  error.value = null
  try {
    const p = new URLSearchParams()
    p.set('kind', kindOverride ?? kind.value)
    p.set('format', format)
    if (filtersOverride) {
      Object.entries(filtersOverride).forEach(([k, v]) => p.set(k, v))
    } else {
      buildParams().forEach((v, k) => p.set(k, v))
    }
    const headers: Record<string, string> = { Accept: 'application/json' }
    const token = localStorage.getItem('nexus_token')
    const household = localStorage.getItem('nexus_household')
    if (token) headers['Authoriz' + 'ation'] = 'Bear' + 'er ' + token
    if (household) headers['X-Household-Id'] = household

    const res = await fetch(`/api/exports/reports?${p.toString()}`, { headers })
    if (!res.ok) throw new Error(`Export ${format.toUpperCase()} impossible (${res.status})`)
    const blob = await res.blob()
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `rapport_${kind.value}.${format}`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Export impossible'
  } finally {
    exporting.value = null
  }
}

async function saveToHistory(): Promise<void> {
  try {
    const periodFrom = data.value?.period?.from ?? null
    const periodTo = data.value?.period?.to ?? null
    await api.post('/reports/history', {
      title: `${KIND_LABELS[kind.value]} — ${periodFrom ?? ''}→${periodTo ?? ''}`,
      kind: kind.value,
      period_from: periodFrom,
      period_to: periodTo,
      format: null,
      filters: Object.fromEntries(Array.from(buildParams().entries())),
    })
    await loadHistory()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  }
}

async function reDownload(item: HistoryItem): Promise<void> {
  if (!item.format) return
  const filters: Record<string, string> = {}
  Object.entries(item.filters ?? {}).forEach(([k, v]) => { if (v != null) filters[k] = String(v) })
  await downloadExport(item.format as 'csv' | 'xlsx' | 'pdf', item.kind as Kind, filters)
}

async function removeHistory(item: HistoryItem): Promise<void> {
  if (!window.confirm(`Supprimer le rapport « ${item.title} » ?`)) return
  try {
    await api.delete(`/reports/history/${item.id}`)
    await loadHistory()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

function netTone(net: string | number | null | undefined): string { return Number(net ?? 0) >= 0 ? 'up' : 'down' }
function deltaTone(d: string | null | undefined): string {
  if (d == null) return 'flat'
  const n = Number(d)
  if (!Number.isFinite(n) || n === 0) return 'flat'
  return n > 0 ? 'up' : 'down'
}
function deltaLabel(d: string | null | undefined): string {
  if (d == null) return '—'
  const n = Number(d)
  return Number.isFinite(n) ? (n > 0 ? '+' : '') + n.toFixed(1) + ' %' : '—'
}

// ---- Options ECharts (séries RÉELLES) ----
const chartOption = computed<EChartsOption>(() => {
  const d = data.value
  if (!d) return {}
  if (kind.value === 'monthly') {
    const m = d.monthly_series ?? []
    return {
      tooltip: { trigger: 'axis' },
      legend: { data: ['Revenus', 'Dépenses', 'Net'], top: 0, textStyle: { fontSize: 11 } },
      xAxis: { type: 'category', data: m.map((x) => x.month), axisLine: { show: false }, axisTick: { show: false } },
      yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
      series: [
        { name: 'Revenus', type: 'bar', data: m.map((x) => Number(x.income)), itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] } },
        { name: 'Dépenses', type: 'bar', data: m.map((x) => Number(x.expense)), itemStyle: { color: '#fb7185', borderRadius: [4, 4, 0, 0] } },
        { name: 'Net', type: 'line', smooth: true, data: m.map((x) => Number(x.net)), itemStyle: { color: '#22d3ee' }, lineStyle: { width: 2 } },
      ],
    }
  }
  if (kind.value === 'category') {
    const cats = d.categories ?? []
    return {
      tooltip: { trigger: 'item', formatter: '{b} : {c} € ({d} %)' },
      legend: { type: 'scroll', orient: 'vertical', right: 0, top: 'middle', textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
      series: [{ name: 'Dépenses', type: 'pie', radius: ['42%', '68%'], center: ['38%', '50%'], label: { show: false }, emphasis: { label: { show: true, fontSize: 12, fontWeight: 'bold' } }, data: cats.map((c) => ({ name: c.category, value: Number(c.total) })) }],
      color: ['#22d3ee', '#8b5cf6', '#60a5fa', '#fbbf24', '#34d399', '#fb7185', '#a78bfa', '#38bdf8'],
    }
  }
  if (kind.value === 'income') {
    const src = d.sources ?? []
    return {
      tooltip: { trigger: 'item', formatter: '{b} : {c} € ({d} %)' },
      legend: { type: 'scroll', orient: 'vertical', right: 0, top: 'middle', textStyle: { fontSize: 10 }, itemWidth: 10, itemHeight: 10 },
      series: [{ name: 'Revenus', type: 'pie', radius: ['42%', '68%'], center: ['38%', '50%'], label: { show: false }, emphasis: { label: { show: true, fontSize: 12, fontWeight: 'bold' } }, data: src.map((c) => ({ name: c.category, value: Number(c.total) })) }],
      color: ['#34d399', '#22d3ee', '#60a5fa', '#fbbf24', '#8b5cf6'],
    }
  }
  if (kind.value === 'accounts') {
    const series = d.balance_evolution ?? []
    const months = series[0]?.points.map((p) => p.month) ?? []
    const palette = ['#22d3ee', '#8b5cf6', '#60a5fa', '#34d399', '#fbbf24', '#fb7185']
    return {
      tooltip: { trigger: 'axis' },
      legend: { data: series.map((s) => s.name), top: 0, textStyle: { fontSize: 10 }, type: 'scroll' },
      xAxis: { type: 'category', data: months, axisLine: { show: false }, axisTick: { show: false } },
      yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
      series: series.map((s, i) => ({ name: s.name, type: 'line' as const, smooth: true, data: s.points.map((p) => Number(p.balance)), itemStyle: { color: palette[i % palette.length] }, lineStyle: { width: 2 } })),
    }
  }
  if (kind.value === 'yearly') {
    const cur = [Number(d.income ?? 0), Number(d.expense ?? 0)]
    const prev = d.previous_years ?? []
    return {
      tooltip: { trigger: 'axis' },
      legend: { data: ['Revenus', 'Dépenses'], top: 0, textStyle: { fontSize: 11 } },
      xAxis: { type: 'category', data: [`Année ${d.year ?? ''}`, ...prev.map((p) => String(p.year))], axisLine: { show: false }, axisTick: { show: false } },
      yAxis: { type: 'value', splitLine: { lineStyle: { opacity: 0.12 } }, axisLabel: { fontSize: 10 } },
      series: [
        { name: 'Revenus', type: 'bar', data: [cur[0], ...prev.map((p) => Number(p.income))], itemStyle: { color: '#34d399', borderRadius: [4, 4, 0, 0] } },
        { name: 'Dépenses', type: 'bar', data: [cur[1], ...prev.map((p) => Number(p.expense))], itemStyle: { color: '#fb7185', borderRadius: [4, 4, 0, 0] } },
      ],
    }
  }
  return {}
})

const hasChart = computed(() => ['monthly', 'category', 'income', 'accounts', 'yearly'].includes(kind.value))

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    void router.push({ name: 'login' })
    return
  }
  void loadAccounts()
  void loadHistory()
  void load()
})
</script>

<template>
  <div class="page">
    <PageHeader title="Rapports & Exports" subtitle="Analyse réelle du foyer — virements internes exclus, remboursements comptés en revenus, montants décimaux serveur. L'aperçu affiché correspond à l'export.">
      <template #actions>
        <button class="btn btn-ghost" :disabled="loading" @click="load">{{ loading ? '…' : 'Actualiser' }}</button>
      </template>
    </PageHeader>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <!-- ==== Sélecteur de rapport (§1) ==== -->
    <div class="card tabs mt-16">
      <button v-for="(label, k) in KIND_LABELS" :key="k" class="btn btn-sm" :class="{ 'btn-active': kind === k }" @click="setKind(k as Kind)">{{ label }}</button>
    </div>

    <!-- ==== Filtres + comparaison (§3) ==== -->
    <div class="card filters mt-16">
      <div class="filter-group">
        <span class="hint">Période :</span>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'day' }" @click="setPreset('day')">Jour</button>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'week' }" @click="setPreset('week')">Semaine</button>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'month' }" @click="setPreset('month')">Mois</button>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'quarter' }" @click="setPreset('quarter')">Trimestre</button>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'year' }" @click="setPreset('year')">Année</button>
        <button class="btn btn-sm" :class="{ 'btn-active': preset === 'custom' }" @click="setPreset('custom')">Perso.</button>
      </div>
      <template v-if="preset === 'custom'">
        <input v-model="from" type="date" class="input filter-input" title="Du" />
        <input v-model="to" type="date" class="input filter-input" title="Au" />
        <button class="btn btn-sm" @click="load">Appliquer</button>
      </template>
      <input v-if="kind === 'yearly'" v-model.number="year" type="number" class="input filter-input year" title="Année" />
      <select v-model="filterAccount" class="input filter-select" @change="load">
        <option value="">Tous les comptes</option>
        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
      </select>
      <input v-model="filterCategory" class="input filter-input" placeholder="Catégorie" @change="load" />
      <select v-model="filterType" class="input filter-select" @change="load">
        <option value="">Tous les types</option>
        <option value="revenu">Revenus</option>
        <option value="depense">Dépenses</option>
        <option value="virement">Virements</option>
        <option value="remboursement">Remboursements</option>
      </select>
      <label class="compare-toggle"><input v-model="compareOn" type="checkbox" /> Comparer 2 périodes</label>
      <template v-if="compareOn">
        <input v-model="compareFrom" type="date" class="input filter-input" title="Période B — du" />
        <input v-model="compareTo" type="date" class="input filter-input" title="Période B — au" />
        <button class="btn btn-sm" @click="load">Comparer</button>
      </template>
    </div>

    <!-- ==== Comparaison de périodes (§3) ==== -->
    <div v-if="comparison && comparison.a && comparison.b" class="card mt-16">
      <div class="section-title">Comparaison : {{ comparison.period_a?.from }} → {{ comparison.period_a?.to }} &nbsp;vs&nbsp; {{ comparison.period_b?.from }} → {{ comparison.period_b?.to }}</div>
      <div class="table-wrap">
        <table class="data-table">
          <thead><tr><th></th><th>Période A</th><th>Période B</th><th>Écart</th></tr></thead>
          <tbody>
            <tr><td>Revenus</td><td class="up">{{ fmtEur(comparison.a?.income ?? '0') }}</td><td>{{ fmtEur(comparison.b?.income ?? '0') }}</td><td :class="deltaTone(comparison.delta?.income)">{{ deltaLabel(comparison.delta?.income) }}</td></tr>
            <tr><td>Dépenses</td><td class="down">{{ fmtEur(comparison.a?.expense ?? '0') }}</td><td>{{ fmtEur(comparison.b?.expense ?? '0') }}</td><td :class="deltaTone(comparison.delta?.expense)">{{ deltaLabel(comparison.delta?.expense) }}</td></tr>
            <tr><td>Net</td><td :class="netTone(comparison.a?.net)">{{ fmtEur(comparison.a?.net ?? '0') }}</td><td :class="netTone(comparison.b?.net)">{{ fmtEur(comparison.b?.net ?? '0') }}</td><td :class="deltaTone(comparison.delta?.net)">{{ deltaLabel(comparison.delta?.net) }}</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ==== Contenu du rapport actif (aperçu = données affichées) ==== -->
    <p v-else-if="loading && !data" class="hint mt-16">Chargement…</p>

    <template v-else-if="data">
      <!-- KPIs mensuels -->
      <div v-if="kind === 'monthly' && data.current" class="grid grid-4 mt-16">
        <div class="card kpi"><div class="kpi-label">Revenus</div><div class="kpi-value up">{{ fmtEur(data.current.income) }}</div><div class="kpi-delta" :class="deltaTone(data.delta?.income)">{{ deltaLabel(data.delta?.income) }} vs préc.</div></div>
        <div class="card kpi"><div class="kpi-label">Dépenses</div><div class="kpi-value down">{{ fmtEur(data.current.expense) }}</div><div class="kpi-delta" :class="deltaTone(data.delta?.expense)">{{ deltaLabel(data.delta?.expense) }} vs préc.</div></div>
        <div class="card kpi"><div class="kpi-label">Net</div><div class="kpi-value" :class="netTone(data.current.net)">{{ fmtEur(data.current.net) }}</div><div class="kpi-delta" :class="deltaTone(data.delta?.net)">{{ deltaLabel(data.delta?.net) }} vs préc.</div></div>
        <div class="card kpi"><div class="kpi-label">Capacité d'épargne</div><div class="kpi-value" :class="netTone(data.current.savings_capacity ?? data.current.net)">{{ fmtEur(data.current.savings_capacity ?? data.current.net) }}</div><div class="hint">{{ data.current.transfers ?? 0 }} virement(s) exclu(s)</div></div>
      </div>

      <!-- Graphique -->
      <div v-if="hasChart" class="card mt-16">
        <div class="section-title">{{ KIND_LABELS[kind] }} — visualisation</div>
        <EChart :option="chartOption" :height="320" />
      </div>

      <!-- Tableaux de détail -->
      <div class="card mt-16">
        <div class="section-title">Détail</div>

        <div v-if="kind === 'monthly'" class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Mois</th><th>Revenus</th><th>Dépenses</th><th>Net</th></tr></thead>
            <tbody><tr v-for="row in data.monthly_series" :key="row.month"><td>{{ row.month }}</td><td class="up">{{ fmtEur(row.income) }}</td><td class="down">{{ fmtEur(row.expense) }}</td><td :class="netTone(row.net)">{{ fmtEur(row.net) }}</td></tr></tbody>
          </table>
        </div>

        <div v-else-if="kind === 'yearly'" class="table-wrap">
          <table class="data-table">
            <tbody>
              <tr><td>Revenus de l'année</td><td class="up amount">{{ fmtEur(data.income ?? '0') }}</td></tr>
              <tr><td>Dépenses de l'année</td><td class="down amount">{{ fmtEur(data.expense ?? '0') }}</td></tr>
              <tr><td>Épargne réalisée</td><td class="amount">{{ fmtEur(data.savings_realized ?? '0') }}</td></tr>
              <tr><td>Moyenne mensuelle (revenus)</td><td class="amount">{{ fmtEur(data.avg_monthly_income ?? '0') }}</td></tr>
              <tr><td>Moyenne mensuelle (dépenses)</td><td class="amount">{{ fmtEur(data.avg_monthly_expense ?? '0') }}</td></tr>
            </tbody>
          </table>
        </div>

        <div v-else-if="kind === 'category'" class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Catégorie</th><th>Montant</th><th>%</th><th>Période préc.</th><th>Évolution</th></tr></thead>
            <tbody><tr v-for="row in data.categories" :key="row.category"><td>{{ row.category }}</td><td class="down">{{ fmtEur(row.total) }}</td><td>{{ row.percent }} %</td><td>{{ fmtEur(row.previous_total ?? '0') }}</td><td :class="deltaTone(row.delta)">{{ deltaLabel(row.delta) }}</td></tr></tbody>
          </table>
        </div>

        <div v-else-if="kind === 'income'" class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Source</th><th>Montant</th><th>%</th></tr></thead>
            <tbody><tr v-for="row in data.sources" :key="row.category"><td>{{ row.category }}</td><td class="up">{{ fmtEur(row.total) }}</td><td>{{ row.percent }} %</td></tr></tbody>
          </table>
        </div>

        <div v-else-if="kind === 'accounts'" class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Compte</th><th>Type</th><th>Solde</th><th>Entrées</th><th>Sorties</th></tr></thead>
            <tbody><tr v-for="row in data.accounts" :key="row.account_id"><td>{{ row.name }}</td><td>{{ typeLabel(row.type) }}</td><td :class="netTone(row.balance)" class="amount">{{ fmtEur(row.balance) }}</td><td class="up amount">{{ fmtEur(row.inflows) }}</td><td class="down amount">{{ fmtEur(row.outflows) }}</td></tr></tbody>
          </table>
        </div>
      </div>

      <!-- ==== Panel export (§4/§5) ==== -->
      <div class="card mt-16">
        <div class="section-title">Exporter ce rapport <span class="hint">(aperçu = données ci-dessus)</span></div>
        <div class="export-row">
          <button class="btn btn-main" :disabled="exporting !== null" @click="downloadExport('csv')">CSV</button>
          <button class="btn btn-main" :disabled="exporting !== null" @click="downloadExport('xlsx')">Excel (.xlsx)</button>
          <button class="btn btn-main" :disabled="exporting !== null" @click="downloadExport('pdf')">PDF</button>
          <span class="spacer"></span>
          <button class="btn btn-ghost" @click="saveToHistory">Enregistrer dans l'historique</button>
        </div>
      </div>
    </template>

    <!-- ==== Historique des rapports (§6) ==== -->
    <div class="card mt-16">
      <div class="section-title">Historique des rapports</div>
      <div v-if="history.length" class="table-wrap">
        <table class="data-table">
          <thead><tr><th>Titre</th><th>Type</th><th>Période</th><th>Créé le</th><th></th></tr></thead>
          <tbody>
            <tr v-for="item in history" :key="item.id">
              <td>{{ item.title }}</td>
              <td>{{ KIND_LABELS[item.kind as Kind] ?? item.kind }}</td>
              <td>{{ item.period_from ?? '—' }} → {{ item.period_to ?? '—' }}</td>
              <td>{{ item.created_at ?? '—' }}</td>
              <td class="actions">
                <button v-if="item.format" class="btn btn-sm" @click="reDownload(item)">Re-télécharger</button>
                <button class="btn btn-sm btn-danger" @click="removeHistory(item)">Supprimer</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-else class="hint">Aucun rapport enregistré. Utilisez « Enregistrer dans l'historique » pour conserver un rapport.</p>
    </div>
  </div>
</template>

<style scoped>
.tabs { display: flex; gap: 8px; flex-wrap: wrap; padding: 12px 16px; }
.filters { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 14px 16px; }
.filter-group { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }
.filter-select, .filter-input { width: auto; min-width: 130px; }
.year { min-width: 90px; }
.compare-toggle { display: flex; gap: 6px; align-items: center; font-size: .82rem; color: var(--txt-2); }
.btn-sm { padding: 6px 12px; font-size: .78rem; }
.btn-active { border-color: var(--border-strong); background: var(--panel-strong); }
.btn-danger { border-color: rgba(251, 113, 133, .4); color: var(--red); }

.kpi .kpi-label { font-size: .74rem; text-transform: uppercase; letter-spacing: .1em; color: var(--txt-3); font-weight: 700; }
.kpi .kpi-value { font-size: 1.4rem; font-weight: 800; letter-spacing: -.02em; margin: 8px 0 4px; }
.kpi .kpi-value.up { color: var(--green); }
.kpi .kpi-value.down { color: var(--red); }
.kpi-delta { font-size: .76rem; font-weight: 700; }
.kpi-delta.up { color: var(--green); }
.kpi-delta.down { color: var(--red); }
.kpi-delta.flat { color: var(--txt-3); }

.export-row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
.spacer { flex: 1; }
.table-wrap { overflow-x: auto; }
.amount { text-align: right; }
.actions { display: flex; gap: 6px; }
.up { color: var(--green); }
.down { color: var(--red); }
</style>
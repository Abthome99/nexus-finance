<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur } from '../utils/format'

interface LoanOption { id: string; name: string }

// Résultat de simulation — formes réelles du SimulationService selon le type.
interface SimResult {
  type: 'credit' | 'early_repayment' | 'income_change' | 'expense_change'
  inputs?: Record<string, string>
  monthly_payment?: string
  insurance_monthly?: string
  total_cost?: { principal: string; interest: string; insurance: string; total: string }
  impact?: { avg_monthly_income: string; avg_monthly_expense: string; reste_a_vivre_after: string; absorbed_percent_of_income?: string }
  loan?: { id: string; name: string }
  repayment?: string
  before?: { monthly_payment: string; total_interest: string }
  after?: { monthly_payment: string; total_interest: string; remaining_capital: string }
  interest_saved?: string
  baseline?: { net_projected: string; avg_income: string; avg_expense: string }
  projected?: { net: string }
  net_variation?: string
  assumptions?: Record<string, string>
}

const router = useRouter()
const loans = ref<LoanOption[]>([])
const simType = ref<'credit' | 'early_repayment' | 'income_change' | 'expense_change'>('credit')
const result = ref<SimResult | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)

const creditForm = ref({ capital: '', interest_rate: '', duration_months: '', insurance_monthly: '' })
const earlyForm = ref({ loan_id: '', amount: '' })
const flowForm = ref({ monthly_delta: '', horizon_days: '30' })

const TYPE_LABELS: Record<string, string> = {
  credit: 'Nouveau crédit (simulation)',
  early_repayment: 'Remboursement anticipé',
  income_change: 'Variation de revenus',
  expense_change: 'Variation de dépenses',
}

async function loadLoans(): Promise<void> {
  try {
    const res = await api.get<unknown>('/loans')
    loans.value = asList<LoanOption>(res)
    if (loans.value.length > 0 && !earlyForm.value.loan_id) earlyForm.value.loan_id = loans.value[0].id
  } catch { /* pas de blocage : le simulateur reste utilisable pour les autres types */ }
}

async function run(): Promise<void> {
  busy.value = true
  error.value = null
  result.value = null
  try {
    const body: Record<string, string> = { type: simType.value }
    if (simType.value === 'credit') {
      body.capital = String(Number(creditForm.value.capital))
      body.interest_rate = String(Number(creditForm.value.interest_rate))
      body.duration_months = String(Number(creditForm.value.duration_months))
      if (creditForm.value.insurance_monthly !== '') body.insurance_monthly = String(Number(creditForm.value.insurance_monthly))
    } else if (simType.value === 'early_repayment') {
      body.loan_id = earlyForm.value.loan_id
      body.amount = String(Number(earlyForm.value.amount))
    } else {
      body.monthly_delta = String(Number(flowForm.value.monthly_delta))
      body.horizon_days = String(Number(flowForm.value.horizon_days))
    }
    const res = await api.post<{ data: SimResult }>('/simulations', body)
    result.value = res.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Simulation impossible'
  } finally {
    busy.value = false
  }
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void loadLoans()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Simulations</h1>
    <p class="sub">Scénarios calculés en bcmath à partir de vos données réelles — hypothèses toujours affichées, jamais inventées.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="card sim-card">
      <select v-model="simType" class="input">
        <option v-for="(label, key) in TYPE_LABELS" :key="key" :value="key">{{ label }}</option>
      </select>

      <!-- Nouveau crédit -->
      <form v-if="simType === 'credit'" class="form row-form" @submit.prevent="run">
        <input v-model="creditForm.capital" type="number" step="0.01" min="0.01" class="input" placeholder="Capital (€)" required />
        <input v-model="creditForm.interest_rate" type="number" step="0.01" min="0" max="100" class="input" placeholder="Taux annuel (%)" required />
        <input v-model="creditForm.duration_months" type="number" min="1" max="1200" class="input" placeholder="Durée (mois)" required />
        <input v-model="creditForm.insurance_monthly" type="number" step="0.01" min="0" class="input" placeholder="Assurance mensuelle (facultatif)" />
        <button class="btn btn-main" type="submit" :disabled="busy">Simuler</button>
      </form>

      <!-- Remboursement anticipé -->
      <form v-else-if="simType === 'early_repayment'" class="form row-form" @submit.prevent="run">
        <select v-model="earlyForm.loan_id" class="input" required>
          <option value="" disabled>Crédit…</option>
          <option v-for="loan in loans" :key="loan.id" :value="loan.id">{{ loan.name }}</option>
        </select>
        <input v-model="earlyForm.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant anticipé (€)" required />
        <button class="btn btn-main" type="submit" :disabled="busy || !earlyForm.loan_id">Simuler</button>
      </form>

      <!-- Variation de flux -->
      <form v-else class="form row-form" @submit.prevent="run">
        <input v-model="flowForm.monthly_delta" type="number" step="0.01" class="input" placeholder="Delta mensuel (€ — négatif pour une baisse)" required />
        <input v-model="flowForm.horizon_days" type="number" min="1" max="3650" class="input" placeholder="Horizon (jours)" required />
        <button class="btn btn-main" type="submit" :disabled="busy">Simuler</button>
      </form>
    </section>

    <section v-if="result" class="card result">
      <h3>{{ TYPE_LABELS[result.type] }} — résultat</h3>

      <!-- Crédit -->
      <div v-if="result.type === 'credit'" class="stats">
        <span>Mensualité : <b>{{ fmtEur(result.monthly_payment ?? '0') }}</b></span>
        <span v-if="result.insurance_monthly && Number(result.insurance_monthly) > 0">Assurance : {{ fmtEur(result.insurance_monthly) }}/mois</span>
        <span v-if="result.total_cost">Coût total : {{ fmtEur(result.total_cost.total) }} (intérêts {{ fmtEur(result.total_cost.interest) }})</span>
        <span v-if="result.impact">Reste à vivre après crédit : <b>{{ fmtEur(result.impact.reste_a_vivre_after) }}</b></span>
        <span v-if="result.impact?.absorbed_percent_of_income">Crédit absorbe {{ result.impact.absorbed_percent_of_income }} % du revenu moyen</span>
      </div>

      <!-- Remboursement anticipé -->
      <div v-else-if="result.type === 'early_repayment'" class="stats">
        <span v-if="result.loan">Crédit : {{ result.loan.name }}</span>
        <span>Remboursement : {{ fmtEur(result.repayment ?? '0') }}</span>
        <span v-if="result.before">Avant — mensualité {{ fmtEur(result.before.monthly_payment) }}, intérêts totaux {{ fmtEur(result.before.total_interest) }}</span>
        <span v-if="result.after">Après — mensualité {{ fmtEur(result.after.monthly_payment) }}, intérêts {{ fmtEur(result.after.total_interest) }}, capital restant {{ fmtEur(result.after.remaining_capital) }}</span>
        <span class="up">Intérêts économisés : <b>{{ fmtEur(result.interest_saved ?? '0') }}</b></span>
      </div>

      <!-- Variation de flux -->
      <div v-else class="stats">
        <span v-if="result.baseline">Revenu moyen {{ fmtEur(result.baseline.avg_income) }} / dépense moyenne {{ fmtEur(result.baseline.avg_expense) }}</span>
        <span v-if="result.projected">Net projeté : <b>{{ fmtEur(result.projected.net) }}</b></span>
        <span :class="Number(result.net_variation ?? 0) >= 0 ? 'up' : 'down'">Variation du net : {{ Number(result.net_variation ?? 0) >= 0 ? '+' : '' }}{{ fmtEur(result.net_variation ?? '0') }}</span>
      </div>

      <p v-if="result.assumptions" class="muted assumptions">
        Hypothèses : {{ Object.entries(result.assumptions).map(([k, v]) => `${k} : ${v}`).join(' · ') }}
      </p>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.sim-card { display: flex; flex-direction: column; gap: 12px; margin-bottom: 16px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.row-form { flex-direction: row; flex-wrap: wrap; align-items: center; }
.row-form .input { width: auto; flex: 1 1 160px; }
.result h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.stats { display: flex; flex-direction: column; gap: 6px; font-size: 0.9rem; color: var(--txt-2); }
.up { color: var(--green); }
.down { color: var(--red); }
.assumptions { margin-top: 10px; font-size: 0.75rem; }
.muted { color: var(--txt-3); }
</style>
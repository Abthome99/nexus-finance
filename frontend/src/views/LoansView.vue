<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur, typeLabel } from '../utils/format'

interface TotalCost {
  principal: string
  interest: string
  insurance: string
  total: string
}

interface LoanRow {
  id: string
  name: string
  type: string
  capital_initial: string
  interest_rate: string
  duration_months: number
  status: string
  monthly_payment: string
  remaining_capital: string
  next_due_date: string | null
  total_cost: TotalCost
}

interface ScheduleLine {
  index: number
  date: string
  payment: string
  interest: string
  principal: string
  remaining: string
}

const router = useRouter()
const loans = ref<LoanRow[]>([])
const error = ref<string | null>(null)
const expanded = ref<string | null>(null)
const schedule = ref<ScheduleLine[]>([])
const totalCost = ref<string>('0')
const costBreakdown = ref<TotalCost | null>(null)

const form = ref({
  name: '',
  type: 'pret_immobilier',
  capital_initial: '',
  interest_rate: '',
  duration_months: '',
  start_date: new Date().toISOString().slice(0, 10),
})

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<unknown>('/loans')
    loans.value = asList<LoanRow>(res)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    await api.post('/loans', {
      name: form.value.name,
      type: form.value.type,
      capital_initial: String(Number(form.value.capital_initial)),
      interest_rate: String(Number(form.value.interest_rate)),
      duration_months: Number(form.value.duration_months),
      start_date: form.value.start_date,
    })
    form.value.name = ''
    form.value.capital_initial = ''
    form.value.interest_rate = ''
    form.value.duration_months = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création impossible'
  }
}

async function toggleSchedule(id: string): Promise<void> {
  if (expanded.value === id) {
    expanded.value = null
    return
  }
  error.value = null
  try {
    const res = await api.get<{ data: LoanRow; schedule: ScheduleLine[]; total_cost: TotalCost }>(`/loans/${id}`)
    schedule.value = res.schedule
    costBreakdown.value = res.total_cost
    totalCost.value = res.total_cost.total
    expanded.value = id
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Détail impossible'
  }
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void load()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Crédits & emprunts</h1>
    <p class="sub">Annuité constante (formule indépendante vérifiée en test) — capital/intérêts distingués, jamais de flottants.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>Nouveau crédit</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Prêt immobilier)" required />
          <select v-model="form.type" class="input">
            <option value="pret_immobilier">Prêt immobilier</option>
            <option value="credit_auto">Crédit auto</option>
            <option value="credit_conso">Crédit conso</option>
            <option value="autre">Autre</option>
          </select>
          <input v-model="form.capital_initial" type="number" step="0.01" min="0.01" class="input" placeholder="Capital initial" required />
          <input v-model="form.interest_rate" type="number" step="0.01" min="0" max="100" class="input" placeholder="Taux annuel (%)" required />
          <input v-model="form.duration_months" type="number" min="1" max="1200" class="input" placeholder="Durée (mois)" required />
          <input v-model="form.start_date" type="date" class="input" required />
          <button class="btn btn-main" type="submit">Créer</button>
        </form>
      </div>

      <div class="card">
        <h3>Crédits ({{ loans.length }})</h3>
        <ul class="list">
          <li v-for="loan in loans" :key="loan.id" class="row">
            <div class="row-head">
              <strong>{{ loan.name }}</strong>
              <span class="muted">{{ typeLabel(loan.type) }} — {{ loan.status }}</span>
            </div>
            <div class="stats">
              <span>Mensualité : <b>{{ fmtEur(loan.monthly_payment) }}</b></span>
              <span>Capital restant : {{ fmtEur(loan.remaining_capital) }}</span>
              <span>Coût total : {{ fmtEur(loan.total_cost?.total ?? '0') }}</span>
              <span v-if="loan.next_due_date">Prochaine échéance : {{ loan.next_due_date }}</span>
            </div>
            <button class="btn btn-ghost small" @click="toggleSchedule(loan.id)">
              {{ expanded === loan.id ? 'Masquer' : 'Voir' }} l'échéancier
            </button>
          </li>
          <li v-if="loans.length === 0" class="muted">Aucun crédit enregistré.</li>
        </ul>
      </div>
    </section>

    <div v-if="expanded" class="card schedule">
      <h3>Échéancier — coût total {{ fmtEur(totalCost) }}</h3>
      <p v-if="costBreakdown" class="muted breakdown">
        Capital : {{ fmtEur(costBreakdown.principal) }} ·
        Intérêts : {{ fmtEur(costBreakdown.interest) }} ·
        Assurance : {{ fmtEur(costBreakdown.insurance) }}
      </p>
      <table>
        <thead>
          <tr><th>#</th><th>Date</th><th>Mensualité</th><th>Intérêts</th><th>Capital</th><th>Reste dû</th></tr>
        </thead>
        <tbody>
          <tr v-for="line in schedule" :key="line.index">
            <td>{{ line.index }}</td>
            <td>{{ line.date }}</td>
            <td>{{ fmtEur(line.payment) }}</td>
            <td>{{ fmtEur(line.interest) }}</td>
            <td>{{ fmtEur(line.principal) }}</td>
            <td>{{ fmtEur(line.remaining) }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 16px; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px; flex-wrap: wrap; }
.stats { display: flex; gap: 14px; flex-wrap: wrap; font-size: 0.85rem; color: var(--txt-2); margin-bottom: 8px; }
.small { padding: 6px 12px; font-size: 0.78rem; }
.schedule { margin-top: 16px; overflow-x: auto; }
.breakdown { margin: -6px 0 10px; font-size: 0.8rem; }
table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
th, td { padding: 7px 10px; text-align: left; border-bottom: 1px solid var(--glass-border); white-space: nowrap; }
th { color: var(--txt-3); font-weight: 600; text-transform: uppercase; font-size: 0.72rem; letter-spacing: 0.06em; }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
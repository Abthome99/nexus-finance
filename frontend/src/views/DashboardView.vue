<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import NavBar from '../components/NavBar.vue'

interface DashboardData {
  total_balance: string
  income_this_month: string
  expense_this_month: string
  net_this_month: string
  fixed_charges_this_month: string
  reste_a_vivre: string
  savings_total: string
  budget_alerts: Array<{ name: string; percent: string; alert: string }>
}

const router = useRouter()
const data = ref<DashboardData | null>(null)
const error = ref<string | null>(null)

function fmt(amount: string): string {
  const n = Number(amount)
  return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number.isFinite(n) ? n : 0)
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<{ data: DashboardData }>('/dashboard')
    data.value = res.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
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
  <div class="dash">
    <NavBar />

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="kpis" v-if="data">
      <div class="card kpi"><h3>Solde total</h3><div class="value">{{ fmt(data.total_balance) }}</div></div>
      <div class="card kpi"><h3>Revenus du mois</h3><div class="value up">{{ fmt(data.income_this_month) }}</div></div>
      <div class="card kpi"><h3>Dépenses du mois</h3><div class="value down">{{ fmt(data.expense_this_month) }}</div></div>
      <div class="card kpi"><h3>Reste à vivre</h3><div class="value">{{ fmt(data.reste_a_vivre) }}</div>
        <div class="sub">Charges fixes : {{ fmt(data.fixed_charges_this_month) }}</div>
      </div>
    </section>

    <section class="grid" v-if="data">
      <div class="card">
        <h3>Alertes budgets</h3>
        <ul v-if="data.budget_alerts.length">
          <li v-for="(alert, i) in data.budget_alerts" :key="i">
            {{ alert.name }} — {{ alert.percent }} % ({{ alert.alert }})
          </li>
        </ul>
        <p v-else class="muted">Aucune alerte — tout est sous contrôle.</p>
      </div>
      <div class="card">
        <h3>Épargne cumulée</h3>
        <div class="value">{{ fmt(data.savings_total) }}</div>
      </div>
    </section>

    <footer class="foot">
      Données réelles du foyer — jamais de donnée inventée. Montants en décimal (bcmath côté serveur).
    </footer>
  </div>
</template>

<style scoped>
.dash { max-width: 1100px; margin: 0 auto; padding: 24px; }
.topbar { display: flex; align-items: center; gap: 12px; margin-bottom: 22px; flex-wrap: wrap; }
.brand { font-weight: 800; font-size: 1.1rem; display: flex; align-items: center; gap: 8px; }
.brand .mark { width: 30px; height: 30px; border-radius: 9px; background: var(--grad-main); display: grid; place-items: center; color: #fff; }
.brand b { background: var(--grad-main); -webkit-background-clip: text; background-clip: text; color: transparent; }
.household { padding: 6px 14px; border-radius: 999px; background: var(--glass); border: 1px solid var(--glass-border); font-size: 0.85rem; color: var(--txt-2); }
.kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 18px; }
.kpi h3 { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.1em; color: var(--txt-3); margin-bottom: 8px; }
.value { font-size: 1.6rem; font-weight: 800; }
.value.up { color: var(--green); }
.value.down { color: var(--red); }
.sub { margin-top: 6px; font-size: 0.75rem; color: var(--txt-3); }
.grid { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; }
.grid h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 10px; }
.grid ul { list-style: none; display: flex; flex-direction: column; gap: 8px; font-size: 0.9rem; }
.muted { color: var(--txt-3); font-size: 0.85rem; }
.foot { margin-top: 26px; padding-top: 14px; border-top: 1px solid var(--glass-border); color: var(--txt-3); font-size: 0.75rem; }
@media (max-width: 900px) { .kpis, .grid { grid-template-columns: 1fr 1fr; } }
</style>
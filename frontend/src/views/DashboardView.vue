<script setup lang="ts">
/**
 * Dashboard — migrated to refonte v2 « Premium Glass » (lot 1).
 * SAME API CONTRACT: GET /dashboard → { data: DashboardData } (backend untouched, rule 11).
 * Only real data is displayed — never fabricated figures (no chart series endpoint exists yet;
 * ECharts charts arrive in lot 4 fed by real endpoints, e.g. /reports/summary).
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import PageHeader from '../components/ui/PageHeader.vue'
import StatCard from '../components/ui/StatCard.vue'
import ProgressBar from '../components/ui/ProgressBar.vue'
import EmptyState from '../components/ui/EmptyState.vue'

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

/** Tonalité badge dérivée de la chaîne réelle retournée par le serveur (jamais inventée). */
function alertTone(alert: string): 'badge-red' | 'badge-amber' | 'badge-blue' {
  const a = alert.toLowerCase()
  if (a.includes('dépass') || a.includes('depass')) return 'badge-red'
  if (a.includes('proche') || a.includes('attention') || a.includes('90') || a.includes('seuil')) return 'badge-amber'
  return 'badge-blue'
}

function percentOf(alert: string): number {
  const n = Number(alert)
  return Number.isFinite(n) ? n : 0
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
  <div class="page">
    <PageHeader
      title="Dashboard"
      subtitle="Données réelles du foyer — jamais de donnée inventée. Montants en décimal (bcmath côté serveur)."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-else-if="!data" class="hint">Chargement…</p>

    <template v-else>
      <div class="grid grid-4">
        <StatCard label="Solde total" :value="fmt(data.total_balance)" />
        <StatCard label="Revenus du mois" :value="fmt(data.income_this_month)" accent="up" />
        <StatCard label="Dépenses du mois" :value="fmt(data.expense_this_month)" accent="down" />
        <StatCard label="Reste à vivre" :value="fmt(data.reste_a_vivre)">
          <div class="hint">Charges fixes : {{ fmt(data.fixed_charges_this_month) }}</div>
        </StatCard>
      </div>

      <div class="grid grid-2 mt-16">
        <div class="card">
          <div class="section-title">Alertes budgets</div>
          <ul v-if="data.budget_alerts.length" class="alert-list">
            <li v-for="(a, i) in data.budget_alerts" :key="i">
              <div class="alert-row">
                <span class="badge" :class="alertTone(a.alert)">{{ a.name }}</span>
                <b>{{ percentOf(a.percent) }} %</b>
              </div>
              <ProgressBar :percent="percentOf(a.percent)" :tone="alertTone(a.alert) === 'badge-red' ? 'warn' : 'grad'" />
              <div class="hint">{{ a.alert }}</div>
            </li>
          </ul>
          <EmptyState v-else icon="✅" title="Aucune alerte" message="Tout est sous contrôle." />
        </div>

        <div class="card">
          <div class="section-title">Épargne cumulée</div>
          <div class="big-value">{{ fmt(data.savings_total) }}</div>
          <div class="hint mt-16">Montant réel du foyer (décimal serveur). Graphiques ECharts : lot 4, alimentés par des séries réelles uniquement.</div>
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.alert-list { list-style: none; display: flex; flex-direction: column; gap: 16px; }
.alert-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; font-size: .9rem; color: var(--txt-2); }
.big-value { font-size: 1.9rem; font-weight: 800; letter-spacing: -.02em; }
</style>

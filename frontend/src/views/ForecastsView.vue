<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur } from '../utils/format'

interface Assumptions {
  method: string
  avg_monthly_income: string
  avg_monthly_expense: string
  uncertainty: string
}

interface Projection {
  horizon_days: number
  projected_income: string
  projected_expense: string
  projected_net: string
  subscriptions_due: string
  assumptions: Assumptions
}

interface ForecastData {
  generated_at: string
  history_months: number
  projections: Projection[]
}

const router = useRouter()
const data = ref<ForecastData | null>(null)
const error = ref<string | null>(null)

const UNCERTAINTY_LABELS: Record<string, string> = {
  elevee_historique_court: 'Élevée — historique court',
  moderee: 'Modérée',
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<{ data: ForecastData }>('/forecasts')
    data.value = res.data
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

function netTone(net: string): string {
  return Number(net) >= 0 ? 'up' : 'down'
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
    <h1>Prévisions 7 / 30 / 60 / 90 jours</h1>
    <p class="sub">Projection par moyenne mobile sur les mois réels — hypothèses affichées, incertitude signalée honnêtement.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section v-if="data" class="grid">
      <div v-for="proj in data.projections" :key="proj.horizon_days" class="card horizon">
        <h3>Dans {{ proj.horizon_days }} jours</h3>
        <div class="net" :class="netTone(proj.projected_net)">{{ fmtEur(proj.projected_net) }}</div>
        <div class="stats">
          <span>Revenus projetés : {{ fmtEur(proj.projected_income) }}</span>
          <span>Dépenses projetées : {{ fmtEur(proj.projected_expense) }}</span>
          <span>Abonnements échus : {{ fmtEur(proj.subscriptions_due) }}</span>
        </div>
        <div class="assumptions">
          <span class="badge">{{ UNCERTAINTY_LABELS[proj.assumptions.uncertainty] ?? proj.assumptions.uncertainty }}</span>
          <span class="muted">Méthode : {{ proj.assumptions.method }} — moyennes sur {{ data.history_months }} mois réels (généré le {{ data.generated_at }}).</span>
        </div>
      </div>
    </section>
    <p v-if="!data && !error" class="muted">Chargement…</p>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; }
.horizon h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 10px; }
.net { font-size: 1.5rem; font-weight: 800; margin-bottom: 8px; }
.net.up { color: var(--green); }
.net.down { color: var(--red); }
.stats { display: flex; flex-direction: column; gap: 4px; font-size: 0.85rem; color: var(--txt-2); margin-bottom: 10px; }
.assumptions { display: flex; flex-direction: column; gap: 6px; }
.badge { align-self: flex-start; padding: 3px 10px; border-radius: 999px; background: var(--glass); border: 1px solid var(--glass-border); font-size: 0.72rem; }
.muted { color: var(--txt-3); font-size: 0.75rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
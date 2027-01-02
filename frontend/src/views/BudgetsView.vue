<script setup lang="ts">
/**
 * Budgets — refonte v2 lot 2 « Premium Glass ».
 * Logique STRICTEMENT conservée (règle 11) : /budgets via asList, consommation réelle calculée
 * côté serveur (bcmath), mêmes libellés d'alertes, même jauge de progression.
 * La jauge utilise désormais le composant ProgressBar partagé (tons vert/ambre/rouge réels).
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur, pctTone } from '../utils/format'
import PageHeader from '../components/ui/PageHeader.vue'
import ProgressBar from '../components/ui/ProgressBar.vue'
import EmptyState from '../components/ui/EmptyState.vue'

interface TrackedBudget {
  budget_id: string
  name: string
  period: [string, string]
  planned: string
  spent: string
  remaining: string
  percent: string
  alert: string | null
}

const router = useRouter()
const budgets = ref<TrackedBudget[]>([])
const error = ref<string | null>(null)

const form = ref({ name: '', amount: '', period_start: '', period_end: '' })

const ALERT_LABELS: Record<string, string> = {
  seuil_50: '50 % atteints',
  seuil_75: '75 % atteints',
  seuil_90: '90 % atteints',
  depassé: 'DÉPASSÉ',
}

const ALERT_BADGES: Record<string, string> = {
  seuil_50: 'badge-blue',
  seuil_75: 'badge-amber',
  seuil_90: 'badge-amber',
  depassé: 'badge-red',
}

function budgetTone(percent: string): 'green' | 'warn' | 'over' {
  const t = String(pctTone(percent))
  if (t === 'over') return 'over'
  if (t === 'warn') return 'warn'
  return 'green'
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<unknown>('/budgets')
    budgets.value = asList<TrackedBudget>(res)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    await api.post('/budgets', {
      name: form.value.name,
      amount: Number(form.value.amount),
      period_start: form.value.period_start,
      period_end: form.value.period_end,
    })
    form.value.name = ''
    form.value.amount = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création impossible'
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
      title="Budgets"
      subtitle="Consommation réelle calculée côté serveur (bcmath) — jamais de données inventées."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid split">
      <div class="card">
        <div class="section-title">Nouveau budget</div>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Courses)" required />
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant planifié" required />
          <div class="dates-2">
            <input v-model="form.period_start" type="date" class="input" required />
            <input v-model="form.period_end" type="date" class="input" required />
          </div>
          <button class="btn btn-main" type="submit" :disabled="!form.name || !form.amount">Créer</button>
        </form>
      </div>

      <div class="card">
        <div class="section-title">Budgets du foyer ({{ budgets.length }})</div>
        <ul v-if="budgets.length" class="row-list bud-rows">
          <li v-for="b in budgets" :key="b.budget_id" class="bud-row">
            <div class="bud-head">
              <strong>{{ b.name }}</strong>
              <span class="hint">{{ b.period[0] }} → {{ b.period[1] }}</span>
            </div>
            <ProgressBar :percent="Number(b.percent)" :tone="budgetTone(b.percent)" />
            <div class="bud-stats">
              <span>{{ fmtEur(b.spent) }} / {{ fmtEur(b.planned) }}</span>
              <span :class="pctTone(b.percent) === 'over' ? 'down' : ''">{{ b.percent }} %</span>
              <span v-if="b.alert" class="badge" :class="ALERT_BADGES[b.alert] ?? 'badge-blue'">
                {{ ALERT_LABELS[b.alert] ?? b.alert }}
              </span>
            </div>
          </li>
        </ul>
        <EmptyState
          v-else
          icon="🎯"
          title="Aucun budget"
          message="Créez un budget pour suivre les dépenses réelles du foyer, période par période."
        />
      </div>
    </section>
  </div>
</template>

<style scoped>
.split { grid-template-columns: 1fr 1.6fr; }
@media (max-width: 900px) { .split { grid-template-columns: 1fr; } }

.bud-row { flex-direction: column; align-items: stretch; gap: 6px; }
.bud-head { display: flex; justify-content: space-between; gap: 10px; align-items: baseline; }
.bud-stats { display: flex; gap: 12px; align-items: center; margin-top: 4px; font-size: .85rem; color: var(--txt-2); flex-wrap: wrap; }
.down { color: var(--red); }
</style>

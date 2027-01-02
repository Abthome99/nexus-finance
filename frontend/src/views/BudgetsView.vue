<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur, pctTone } from '../utils/format'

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
    <NavBar />
    <h1>Budgets</h1>
    <p class="sub">Consommation réelle calculée côté serveur (bcmath) — jamais de données inventées.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>Nouveau budget</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Courses)" required />
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant planned" required />
          <div class="dates">
            <input v-model="form.period_start" type="date" class="input" required />
            <input v-model="form.period_end" type="date" class="input" required />
          </div>
          <button class="btn btn-main" type="submit" :disabled="!form.name || !form.amount">Créer</button>
        </form>
      </div>

      <div class="card">
        <h3>Budgets du foyer ({{ budgets.length }})</h3>
        <ul class="list">
          <li v-for="b in budgets" :key="b.budget_id" class="row">
            <div class="row-head">
              <strong>{{ b.name }}</strong>
              <span class="period">{{ b.period[0] }} → {{ b.period[1] }}</span>
            </div>
            <div class="bar">
              <div class="fill" :class="pctTone(b.percent)" :style="{ width: Math.min(100, Number(b.percent)) + '%' }"></div>
            </div>
            <div class="stats">
              <span>{{ fmtEur(b.spent) }} / {{ fmtEur(b.planned) }}</span>
              <span :class="pctTone(b.percent) === 'over' ? 'down' : ''">{{ b.percent }} %</span>
              <span v-if="b.alert" class="badge">{{ ALERT_LABELS[b.alert] ?? b.alert }}</span>
            </div>
          </li>
          <li v-if="budgets.length === 0" class="muted">Aucun budget — créez-en un pour suivre les dépenses réelles.</li>
        </ul>
      </div>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 16px; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.dates { display: grid; grid-template-columns: 1fr 1fr; gap: 9px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 12px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
.period { color: var(--txt-3); font-size: 0.75rem; }
.bar { height: 8px; border-radius: 999px; background: var(--glass); overflow: hidden; }
.fill { height: 100%; border-radius: 999px; transition: width 0.3s; }
.fill.ok { background: var(--green); }
.fill.warn { background: var(--amber); }
.fill.over { background: var(--red); }
.stats { display: flex; gap: 12px; align-items: center; margin-top: 6px; font-size: 0.85rem; color: var(--txt-2); flex-wrap: wrap; }
.down { color: var(--red); }
.badge { padding: 2px 9px; border-radius: 999px; background: var(--glass); border: 1px solid var(--glass-border); font-size: 0.72rem; }
.muted { color: var(--txt-3); font-size: 0.85rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
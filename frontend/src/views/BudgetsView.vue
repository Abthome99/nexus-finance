<script setup lang="ts">
/**
 * Budgets — refonte v2 lot 2 « Premium Glass » + CRUD complet (correctif utilisateur).
 * Logique API STRICTEMENT conservée (règle 11) : /budgets via asList, consommation réelle
 * calculée côté serveur (bcmath), mêmes libellés d'alertes, même jauge ProgressBar.
 * AJOUTÉS : Modifier/Supprimer dans la liste avec confirmation ; rechargement automatique
 * après chaque opération (la consommation est recalculée serveur — jamais dupliquée).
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

const editingId = ref<string | null>(null)
const confirmId = ref<string | null>(null)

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

function startEdit(b: TrackedBudget): void {
  editingId.value = b.budget_id
  confirmId.value = null
  form.value = {
    name: b.name,
    amount: String(Number(b.planned)),
    period_start: b.period[0],
    period_end: b.period[1],
  }
}

function cancelEdit(): void {
  editingId.value = null
  form.value = { name: '', amount: '', period_start: '', period_end: '' }
}

async function removeBudget(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/budgets/${id}`)
    confirmId.value = null
    if (editingId.value === id) cancelEdit()
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body = {
      name: form.value.name,
      amount: Number(form.value.amount),
      period_start: form.value.period_start,
      period_end: form.value.period_end,
    }

    if (editingId.value) {
      await api.patch(`/budgets/${editingId.value}`, body)
    } else {
      await api.post('/budgets', body)
    }

    editingId.value = null
    form.value.name = ''
    form.value.amount = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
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
        <div class="section-title">{{ editingId ? 'Modifier le budget' : 'Nouveau budget' }}</div>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Courses)" required />
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant planifié" required />
          <div class="dates-2">
            <input v-model="form.period_start" type="date" class="input" required />
            <input v-model="form.period_end" type="date" class="input" required />
          </div>
          <div class="form-actions">
            <button class="btn btn-main" type="submit" :disabled="!form.name || !form.amount">
              {{ editingId ? 'Mettre à jour' : 'Créer' }}
            </button>
            <button v-if="editingId" class="btn" type="button" @click="cancelEdit">Annuler</button>
          </div>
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
            <div class="row-actions">
              <template v-if="confirmId === b.budget_id">
                <span class="hint confirm-hint">Supprimer ce budget&nbsp;?</span>
                <button class="btn btn-danger" @click="removeBudget(b.budget_id)">Oui, supprimer</button>
                <button class="btn" @click="confirmId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-sm" title="Modifier ce budget" @click="startEdit(b)">Modifier</button>
                <button class="btn btn-sm btn-danger-ghost" title="Supprimer ce budget" @click="confirmId = b.budget_id">Supprimer</button>
              </template>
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
.row-actions { display: inline-flex; align-items: center; gap: 6px; margin-top: 4px; }
.row-actions .btn { padding: 5px 10px; font-size: 0.75rem; }
.confirm-hint { white-space: nowrap; }
.form-actions { display: flex; gap: 8px; }
.btn-danger { background: var(--danger, #e5484d); color: #fff; border: none; }
.btn-danger-ghost { color: var(--danger, #e5484d); }
</style>
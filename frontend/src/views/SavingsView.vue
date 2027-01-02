<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur, pctTone } from '../utils/format'

interface GoalProgress {
  goal_id: string
  name: string
  target_amount: string
  balance: string
  remaining: string
  percent: string
  monthly_rate: string
  eta: string | null
  status: string
  target_date: string | null
  achieved: boolean
}

interface Account { id: string; name: string }

const router = useRouter()
const goals = ref<GoalProgress[]>([])
const accounts = ref<Account[]>([])
const error = ref<string | null>(null)

const goalForm = ref({ name: '', target_amount: '', target_date: '' })
const contrib = ref<{ goal_id: string; type: 'deposit' | 'withdrawal'; amount: string; contribution_date: string; account_id: string } | null>(null)

// CRUD (correctif utilisateur) : édition + suppression avec confirmation.
const editingGoalId = ref<string | null>(null)
const confirmGoalId = ref<string | null>(null)

function startEditGoal(g: GoalProgress): void {
  editingGoalId.value = g.goal_id
  confirmGoalId.value = null
  goalForm.value = { name: g.name, target_amount: String(Number(g.target_amount)), target_date: g.target_date ?? '' }
}

function cancelEditGoal(): void {
  editingGoalId.value = null
  goalForm.value = { name: '', target_amount: '', target_date: '' }
}

async function removeGoal(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/savings/goals/${id}`)
    confirmGoalId.value = null
    if (editingGoalId.value === id) cancelEditGoal()
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

async function load(): Promise<void> {
  error.value = null
  try {
    const [gRes, aRes] = await Promise.all([
      api.get<unknown>('/savings/goals'),
      api.get<unknown>('/accounts'),
    ])
    goals.value = asList<GoalProgress>(gRes)
    accounts.value = asList<Account>(aRes)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function createGoal(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = {
      name: goalForm.value.name,
      target_amount: String(Number(goalForm.value.target_amount)),
    }
    if (goalForm.value.target_date) body.target_date = goalForm.value.target_date

    if (editingGoalId.value) {
      await api.patch(`/savings/goals/${editingGoalId.value}`, body)
    } else {
      await api.post('/savings/goals', body)
    }

    editingGoalId.value = null
    goalForm.value.name = ''
    goalForm.value.target_amount = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  }
}

async function submitContribution(): Promise<void> {
  if (!contrib.value) return
  error.value = null
  try {
    const body: Record<string, string> = {
      type: contrib.value.type,
      amount: String(Number(contrib.value.amount)),
      contribution_date: contrib.value.contribution_date || new Date().toISOString().slice(0, 10),
    }
    if (contrib.value.account_id) body.account_id = contrib.value.account_id
    await api.post(`/savings/goals/${contrib.value.goal_id}/contribute`, body)
    contrib.value = null
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Contribution impossible'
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
    <h1>Épargne & objectifs</h1>
    <p class="sub">Solde = dépôts − retraits (bcmath). Le retrait au-delà du solde est refusé par le serveur.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>{{ editingGoalId ? 'Modifier l’objectif' : 'Nouvel objectif' }}</h3>
        <form class="form" @submit.prevent="createGoal">
          <input v-model="goalForm.name" class="input" placeholder="Nom (ex : Vacances)" required />
          <input v-model="goalForm.target_amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant cible" required />
          <input v-model="goalForm.target_date" type="date" class="input" title="Date cible (facultatif)" />
          <div class="btn-row">
            <button class="btn btn-main" type="submit">{{ editingGoalId ? 'Mettre à jour' : 'Créer l’objectif' }}</button>
            <button v-if="editingGoalId" class="btn btn-ghost" type="button" @click="cancelEditGoal">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h3>Objectifs ({{ goals.length }})</h3>
        <ul class="list">
          <li v-for="g in goals" :key="g.goal_id" class="row">
            <div class="row-head">
              <strong>{{ g.name }}</strong>
              <span v-if="g.achieved" class="badge ok">Atteint ✓</span>
            </div>
            <div class="bar">
              <div class="fill" :class="pctTone(g.percent)" :style="{ width: Math.min(100, Number(g.percent)) + '%' }"></div>
            </div>
            <div class="stats">
              <span>{{ fmtEur(g.balance) }} / {{ fmtEur(g.target_amount) }}</span>
              <span>{{ g.percent }} %</span>
              <span v-if="g.eta" class="muted">rythme : {{ fmtEur(g.monthly_rate) }}/mois — fin estimée {{ g.eta }}</span>
            </div>
            <div class="actions">
              <button class="btn btn-ghost" @click="contrib = { goal_id: g.goal_id, type: 'deposit', amount: '', contribution_date: new Date().toISOString().slice(0, 10), account_id: '' }">
                Déposer / retirer
              </button>
              <template v-if="confirmGoalId === g.goal_id">
                <span class="muted confirm-q">Supprimer ?</span>
                <button class="btn btn-danger small" @click="removeGoal(g.goal_id)">Oui, supprimer</button>
                <button class="btn btn-ghost small" @click="confirmGoalId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-ghost small" title="Modifier cet objectif" @click="startEditGoal(g)">Modifier</button>
                <button class="btn btn-ghost small danger-text" title="Supprimer (versements purgeés)" @click="confirmGoalId = g.goal_id">Supprimer</button>
              </template>
            </div>
          </li>
          <li v-if="goals.length === 0" class="muted">Aucun objectif — créez-en un pour suivre votre épargne.</li>
        </ul>
      </div>
    </section>

    <div v-if="contrib" class="card contribute">
      <h3>Contribution</h3>
      <form class="form row-form" @submit.prevent="submitContribution">
        <select v-model="contrib.type" class="input">
          <option value="deposit">Dépôt</option>
          <option value="withdrawal">Retrait</option>
        </select>
        <input v-model="contrib.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant" required />
        <input v-model="contrib.contribution_date" type="date" class="input" required />
        <select v-model="contrib.account_id" class="input">
          <option value="">Compte (facultatif)</option>
          <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
        </select>
        <button class="btn btn-main" type="submit">Valider</button>
        <button class="btn btn-ghost" type="button" @click="contrib = null">Annuler</button>
      </form>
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
.row-form { flex-direction: row; flex-wrap: wrap; align-items: center; }
.row-form .input { width: auto; flex: 1 1 160px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 12px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
.bar { height: 8px; border-radius: 999px; background: var(--glass); overflow: hidden; }
.fill { height: 100%; border-radius: 999px; }
.fill.ok { background: var(--green); }
.fill.warn { background: var(--amber); }
.fill.over { background: var(--red); }
.stats { display: flex; gap: 12px; margin-top: 6px; font-size: 0.85rem; color: var(--txt-2); flex-wrap: wrap; }
.badge { padding: 2px 9px; border-radius: 999px; background: var(--glass); border: 1px solid var(--glass-border); font-size: 0.72rem; }
.badge.ok { color: var(--green); }
.actions { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.btn-row { display: flex; gap: 8px; }
.confirm-q { white-space: nowrap; }
.small { padding: 4px 9px; font-size: 0.72rem; }
.danger-text { color: var(--red); }
.btn-danger { background: var(--red); color: #fff; border: none; }
.contribute { margin-top: 16px; }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
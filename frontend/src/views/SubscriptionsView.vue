<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur } from '../utils/format'

interface Occurrence {
  id: string
  due_date: string | null
  amount: string
  status: 'planned' | 'overdue' | 'paid' | 'skipped'
  transaction_id: string | null
}

interface SubscriptionRow {
  id: string
  name: string
  amount: string
  frequency: 'monthly' | 'yearly' | 'weekly'
  first_charge: string | null
  status: string
  occurrences: Occurrence[]
}

interface Account { id: string; name: string }

const router = useRouter()
const subscriptions = ref<SubscriptionRow[]>([])
const accounts = ref<Account[]>([])
const error = ref<string | null>(null)

const form = ref({
  name: '',
  amount: '',
  frequency: 'monthly',
  first_charge: new Date().toISOString().slice(0, 10),
  account_id: '',
})

const FREQ_LABELS: Record<string, string> = { monthly: 'Mensuel', yearly: 'Annuel', weekly: 'Hebdomadaire' }
const STATUS_LABELS: Record<string, string> = {
  planned: 'Prévue', overdue: 'En retard', paid: 'Payée', skipped: 'Ignorée',
}

// CRUD (correctif utilisateur) : édition + suppression avec confirmation.
const editingSubId = ref<string | null>(null)
const confirmSubId = ref<string | null>(null)

function startEditSub(sub: SubscriptionRow): void {
  editingSubId.value = sub.id
  confirmSubId.value = null
  form.value = {
    name: sub.name,
    amount: String(Number(sub.amount)),
    frequency: sub.frequency,
    first_charge: sub.first_charge ?? new Date().toISOString().slice(0, 10),
    account_id: '',
  }
}

function cancelEditSub(): void {
  editingSubId.value = null
  form.value = {
    name: '',
    amount: '',
    frequency: 'monthly',
    first_charge: new Date().toISOString().slice(0, 10),
    account_id: accounts.value.length > 0 ? accounts.value[0].id : '',
  }
}

async function removeSub(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/subscriptions/${id}`)
    confirmSubId.value = null
    if (editingSubId.value === id) cancelEditSub()
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

async function load(): Promise<void> {
  error.value = null
  try {
    const [sRes, aRes] = await Promise.all([
      api.get<unknown>('/subscriptions'),
      api.get<unknown>('/accounts'),
    ])
    subscriptions.value = asList<SubscriptionRow>(sRes)
    accounts.value = asList<Account>(aRes)
    if (accounts.value.length > 0 && !form.value.account_id) {
      form.value.account_id = accounts.value[0].id
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = {
      name: form.value.name,
      amount: String(Number(form.value.amount)),
      frequency: form.value.frequency,
      first_charge: form.value.first_charge,
    }
    if (form.value.account_id) body.account_id = form.value.account_id

    if (editingSubId.value) {
      await api.patch(`/subscriptions/${editingSubId.value}`, body)
    } else {
      await api.post('/subscriptions', body)
    }

    editingSubId.value = null
    form.value.name = ''
    form.value.amount = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  }
}

async function markPaid(occurrenceId: string): Promise<void> {
  error.value = null
  try {
    await api.post(`/subscriptions/occurrences/${occurrenceId}/mark-paid`, {})
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Marquage impossible (double paiement refusé par le serveur)'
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
    <h1>Abonnements & récurrences</h1>
    <p class="sub">Génération idempotente des échéances (contrainte UNIQUE par abonnement) — rejouer ne crée jamais de doublon.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>{{ editingSubId ? 'Modifier l’abonnement' : 'Nouvel abonnement' }}</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Streaming)" required />
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant" required />
          <select v-model="form.frequency" class="input">
            <option value="monthly">Mensuel</option>
            <option value="yearly">Annuel</option>
            <option value="weekly">Hebdomadaire</option>
          </select>
          <input v-model="form.first_charge" type="date" class="input" required />
          <select v-model="form.account_id" class="input">
            <option value="">Compte (facultatif)</option>
            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
          </select>
          <div class="btn-row">
            <button class="btn btn-main" type="submit">{{ editingSubId ? 'Mettre à jour' : 'Créer' }}</button>
            <button v-if="editingSubId" class="btn btn-ghost" type="button" @click="cancelEditSub">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h3>Abonnements ({{ subscriptions.length }})</h3>
        <ul class="list">
          <li v-for="sub in subscriptions" :key="sub.id" class="row">
            <div class="row-head">
              <strong>{{ sub.name }}</strong>
              <span class="muted">{{ FREQ_LABELS[sub.frequency] ?? sub.frequency }} · {{ fmtEur(sub.amount) }} · {{ sub.status }}</span>
            </div>
            <ul class="occs">
              <li v-for="occ in sub.occurrences.slice(0, 6)" :key="occ.id" class="occ">
                <span class="date">{{ occ.due_date ?? '—' }}</span>
                <span>{{ fmtEur(occ.amount) }}</span>
                <span class="badge" :class="'st-' + occ.status">{{ STATUS_LABELS[occ.status] ?? occ.status }}</span>
                <button v-if="occ.status !== 'paid'" class="btn btn-ghost small" @click="markPaid(occ.id)">Marquer payée</button>
              </li>
            </ul>
            <div class="actions">
              <template v-if="confirmSubId === sub.id">
                <span class="muted confirm-q">Supprimer ? Les échéances à venir sont purgeées ; les dépenses déjà enregistrées sont conservées.</span>
                <button class="btn btn-danger small" @click="removeSub(sub.id)">Oui, supprimer</button>
                <button class="btn btn-ghost small" @click="confirmSubId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-ghost small" title="Modifier cet abonnement" @click="startEditSub(sub)">Modifier</button>
                <button class="btn btn-ghost small danger-text" title="Supprimer cet abonnement" @click="confirmSubId = sub.id">Supprimer</button>
              </template>
            </div>
          </li>
          <li v-if="subscriptions.length === 0" class="muted">Aucun abonnement — les échéances sont générées automatiquement jusqu'à 12 mois.</li>
        </ul>
      </div>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 16px; align-items: start; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 12px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
.occs { list-style: none; display: flex; flex-direction: column; gap: 5px; }
.occ { display: flex; gap: 10px; align-items: center; font-size: 0.83rem; color: var(--txt-2); flex-wrap: wrap; }
.date { color: var(--txt-3); font-size: 0.75rem; white-space: nowrap; }
.badge { padding: 2px 9px; border-radius: 999px; font-size: 0.7rem; border: 1px solid var(--glass-border); background: var(--glass); }
.st-planned { color: var(--txt-2); }
.st-overdue { color: var(--red); }
.st-paid { color: var(--green); }
.small { padding: 4px 9px; font-size: 0.72rem; }
.actions { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.btn-row { display: flex; gap: 8px; }
.confirm-q { white-space: normal; }
.danger-text { color: var(--red); }
.btn-danger { background: var(--red); color: #fff; border: none; }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
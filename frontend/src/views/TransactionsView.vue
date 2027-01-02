<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'

interface Account { id: string; name: string; type: string; balance?: string }
interface Tx {
  id: string
  type: 'revenu' | 'depense' | 'virement' | 'remboursement'
  amount: string
  entry_date: string
  description: string | null
  category: string | null
  account_id: string
  source: string
}

const router = useRouter()
const transactions = ref<Tx[]>([])
const accounts = ref<Account[]>([])
const error = ref<string | null>(null)
const loading = ref(false)

// Formulaire de saisie (toujours rattaché à un compte — leçon du projet : plus jamais de saisie sans compte).
const form = ref({
  type: 'depense' as Tx['type'],
  amount: '',
  account_id: '',
  entry_date: new Date().toISOString().slice(0, 10),
  description: '',
  category: '',
  account_id_to: '',
})

const fmt = (amount: string): string =>
  new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number(amount) || 0)

const totalDepenses = computed(() =>
  transactions.value.filter((t) => t.type === 'depense').reduce((acc, t) => acc + Number(t.amount), 0),
)
const totalRevenus = computed(() =>
  transactions.value.filter((t) => t.type === 'revenu' || t.type === 'remboursement')
    .reduce((acc, t) => acc + Number(t.amount), 0),
)

async function load(): Promise<void> {
  error.value = null
  loading.value = true
  try {
    const [txRes, accRes] = await Promise.all([
      api.get<unknown>('/transactions'),
      api.get<{ data: Account[] }>('/accounts'),
    ])
    // asList dépile le paginateur IMBRIQUÉ de Laravel (bug « totaux à 0 » d'autrefois).
    transactions.value = asList<Tx>(txRes)
    accounts.value = asList<Account>(accRes)
    if (!form.value.account_id && accounts.value.length > 0) {
      form.value.account_id = accounts.value[0].id
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  } finally {
    loading.value = false
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, unknown> = {
      type: form.value.type,
      amount: Number(form.value.amount),
      account_id: form.value.account_id,
      entry_date: form.value.entry_date,
    }
    if (form.value.description) body.description = form.value.description
    if (form.value.category) body.category = form.value.category
    if (form.value.type === 'virement' && form.value.account_id_to) {
      body.account_id_to = form.value.account_id_to
    }
    await api.post('/transactions', body)
    form.value.amount = ''
    form.value.description = ''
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
  <div class="tx-page">
    <NavBar />

    <div class="totals-strip">
      Revenus : <b class="up">{{ fmt(String(totalRevenus)) }}</b> ·
      Dépenses : <b class="down">{{ fmt(String(totalDepenses)) }}</b>
      <span class="muted-note">(sur les transactions chargées)</span>
    </div>

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-if="loading" class="muted">Chargement…</p>

    <section class="grid">
      <div class="card">
        <h3>Nouvelle transaction</h3>
        <form class="form" @submit.prevent="submit">
          <select v-model="form.type" class="input">
            <option value="depense">Dépense</option>
            <option value="revenu">Revenu</option>
            <option value="virement">Virement (interne — non compté comme dépense)</option>
            <option value="remboursement">Remboursement</option>
          </select>
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant" required />
          <select v-model="form.account_id" class="input" required>
            <option value="" disabled>Compte source…</option>
            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
          </select>
          <select v-if="form.type === 'virement'" v-model="form.account_id_to" class="input">
            <option value="">Compte de destination…</option>
            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
          </select>
          <input v-model="form.entry_date" type="date" class="input" required />
          <input v-model="form.description" class="input" placeholder="Libellé (facultatif)" />
          <input v-model="form.category" class="input" placeholder="Catégorie (facultatif)" />
          <button class="btn btn-main" type="submit" :disabled="!form.account_id || !form.amount">Enregistrer</button>
        </form>
        <p class="hint">Chaque transaction génère une écriture comptable équilibrée (partie double, décimaux).</p>
      </div>

      <div class="card">
        <h3>Dernières transactions</h3>
        <ul class="list">
          <li v-for="tx in transactions.slice(0, 20)" :key="tx.id" class="row">
            <span class="desc">{{ tx.description || tx.type }}</span>
            <span :class="tx.type === 'depense' ? 'down' : 'up'">{{ tx.type === 'depense' ? '−' : '+' }}{{ fmt(tx.amount) }}</span>
            <span class="date">{{ tx.entry_date }}</span>
          </li>
          <li v-if="transactions.length === 0" class="muted">Aucune transaction — la liste affiche uniquement les données réelles du foyer.</li>
        </ul>
      </div>
    </section>
  </div>
</template>

<style scoped>
.tx-page { max-width: 1100px; margin: 0 auto; padding: 24px; }
.totals-strip { display: flex; gap: 6px; align-items: baseline; flex-wrap: wrap; font-size: 0.88rem; color: var(--txt-2); margin-bottom: 14px; }
.muted-note { color: var(--txt-3); font-size: 0.75rem; }
.up { color: var(--green); }
.down { color: var(--red); }
.grid { display: grid; grid-template-columns: 1fr 1.4fr; gap: 16px; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.hint { margin-top: 10px; font-size: 0.72rem; color: var(--txt-3); }
.list { list-style: none; display: flex; flex-direction: column; gap: 6px; max-height: 480px; overflow-y: auto; }
.row { display: grid; grid-template-columns: 1fr auto auto; gap: 10px; align-items: baseline; padding: 7px 0; border-bottom: 1px solid var(--glass-border); font-size: 0.88rem; }
.desc { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.date { color: var(--txt-3); font-size: 0.75rem; }
.muted { color: var(--txt-3); font-size: 0.85rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
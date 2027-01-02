<script setup lang="ts">
/**
 * Transactions — refonte v2 lot 2 « Premium Glass ».
 * Logique STRICTEMENT conservée (règle 11) : mêmes appels API (/transactions, /accounts via asList),
 * même formulaire (virements internes non comptés comme dépenses/revenus), mêmes totaux calculés
 * côté client sur les transactions chargées. Seuls le gabarit et les classes changent.
 */
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import PageHeader from '../components/ui/PageHeader.vue'
import StatCard from '../components/ui/StatCard.vue'
import EmptyState from '../components/ui/EmptyState.vue'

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
  <div class="page">
    <PageHeader
      title="Transactions"
      subtitle="Saisie et historique du foyer. Les virements internes ne sont jamais comptés comme dépenses/revenus."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-if="loading" class="hint">Chargement…</p>

    <div class="grid grid-2">
      <StatCard label="Revenus (transactions chargées)" :value="fmt(String(totalRevenus))" accent="up" />
      <StatCard label="Dépenses (transactions chargées)" :value="fmt(String(totalDepenses))" accent="down" />
    </div>

    <section class="grid split mt-16">
      <div class="card">
        <div class="section-title">Nouvelle transaction</div>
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
        <p class="hint mt-16">Chaque transaction génère une écriture comptable équilibrée (partie double, décimaux).</p>
      </div>

      <div class="card">
        <div class="section-title">Dernières transactions</div>
        <ul v-if="transactions.length" class="row-list tx-rows">
          <li v-for="tx in transactions.slice(0, 20)" :key="tx.id">
            <span class="desc">{{ tx.description || tx.type }}</span>
            <span class="tx-meta">
              <span class="hint">{{ tx.entry_date }}</span>
              <b :class="tx.type === 'depense' ? 'down' : 'up'">{{ tx.type === 'depense' ? '−' : '+' }}{{ fmt(tx.amount) }}</b>
            </span>
          </li>
        </ul>
        <EmptyState
          v-else
          icon="🧾"
          title="Aucune transaction"
          message="La liste n'affiche que des données réelles du foyer — saisissez-en une pour commencer."
        />
      </div>
    </section>
  </div>
</template>

<style scoped>
.split { grid-template-columns: 1fr 1.4fr; }
@media (max-width: 900px) { .split { grid-template-columns: 1fr; } }

.tx-rows { flex-direction: column; }
.tx-rows > li { justify-content: space-between; gap: 12px; }
.desc { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--txt); font-weight: 600; }
.tx-meta { display: flex; align-items: baseline; gap: 12px; flex-shrink: 0; }
</style>

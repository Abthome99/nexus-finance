<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur } from '../utils/format'

interface AccountRow {
  id: string
  name: string
  type: string
  currency: string
  initial_balance: string
  balance?: string
}

const router = useRouter()
const accounts = ref<AccountRow[]>([])
const error = ref<string | null>(null)

const form = ref({ name: '', type: 'courant', currency: 'EUR', initial_balance: '' })

const TYPE_LABELS_FR: Record<string, string> = {
  courant: 'Compte courant',
  epargne: 'Épargne',
  espece: 'Espèces',
  carte: 'Carte',
  credit: 'Crédit',
  investissement: 'Investissement',
  placement: 'Placement',
  actif: 'Actif',
  passif: 'Passif',
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<unknown>('/accounts')
    accounts.value = asList<AccountRow>(res)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = {
      name: form.value.name,
      type: form.value.type,
      currency: form.value.currency,
    }
    if (form.value.initial_balance !== '') body.initial_balance = String(Number(form.value.initial_balance))
    await api.post('/accounts', body)
    form.value.name = ''
    form.value.initial_balance = ''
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
    <h1>Comptes financiers</h1>
    <p class="sub">Soldes calculés depuis les écritures comptables (journal_lines) — jamais de solde saisi deux fois.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>Nouveau compte</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Compte courant)" required />
          <select v-model="form.type" class="input">
            <option value="courant">Compte courant</option>
            <option value="epargne">Épargne</option>
            <option value="espece">Espèces</option>
            <option value="carte">Carte</option>
            <option value="credit">Crédit</option>
            <option value="investissement">Investissement</option>
            <option value="placement">Placement</option>
            <option value="actif">Actif</option>
            <option value="passif">Passif</option>
          </select>
          <input v-model="form.currency" class="input" maxlength="3" placeholder="Devise (EUR)" required />
          <input v-model="form.initial_balance" type="number" step="0.01" class="input" placeholder="Solde initial (facultatif)" />
          <button class="btn btn-main" type="submit">Créer</button>
        </form>
      </div>

      <div class="card">
        <h3>Comptes ({{ accounts.length }})</h3>
        <ul class="list">
          <li v-for="acc in accounts" :key="acc.id" class="row">
            <div class="row-head">
              <strong>{{ acc.name }}</strong>
              <span class="muted">{{ TYPE_LABELS_FR[acc.type] ?? acc.type }} · {{ acc.currency }}</span>
            </div>
            <div class="balance">{{ fmtEur(acc.balance ?? '0') }}</div>
          </li>
          <li v-if="accounts.length === 0" class="muted">Aucun compte — créez-en un pour saisir des transactions.</li>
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
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.balance { margin-top: 6px; font-size: 1.15rem; font-weight: 800; }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
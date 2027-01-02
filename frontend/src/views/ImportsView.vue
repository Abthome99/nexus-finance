<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { fmtEur } from '../utils/format'

interface ImportItemRow {
  id: string
  row_index: number
  entry_date: string | null
  label: string
  amount: string
  inferred_type: string
  status: 'pending' | 'duplicate' | 'imported' | 'rejected'
  category: string | null // proposition automatique du moteur (100 % local) — override humain possible §4B
}

interface CategoryOption { id: string; name: string }

interface ImportJobData {
  id: string
  filename: string
  source: string
  status: string
  total_rows: number
  items: ImportItemRow[]
}

interface Account { id: string; name: string }

const router = useRouter()
const job = ref<ImportJobData | null>(null)
const accounts = ref<Account[]>([])
const error = ref<string | null>(null)
const busy = ref(false)
const selectedAccount = ref('')
const decisions = ref<Record<string, 'accept' | 'reject'>>({})
// §4B : overrides humains de catégorie — {item_id: nom|''} ; '' = suppression explicite de la proposition auto.
const categories = ref<CategoryOption[]>([])
const categoryOverrides = ref<Record<string, string>>({})

const STATUS_LABELS: Record<string, string> = {
  pending: 'En attente',
  duplicate: 'Doublon détecté',
  imported: 'Importée',
  rejected: 'Rejetée',
}

async function loadAccounts(): Promise<void> {
  const res = await api.get<unknown>('/accounts')
  accounts.value = asList<Account>(res)
  if (accounts.value.length > 0 && !selectedAccount.value) {
    selectedAccount.value = accounts.value[0].id
  }
}

async function uploadCsv(file: File): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const form = new FormData()
    form.append('file', file)
    const res = await fetch('/api/imports', {
      method: 'POST',
      headers: { Authorization: `Bearer ${localStorage.getItem('nexus_token')}`, 'X-Household-Id': localStorage.getItem('nexus_household') ?? '' },
      body: form,
    })
    const body = (await res.json()) as { data?: ImportJobData; message?: string }
    if (!res.ok) throw new Error(body.message ?? `Erreur ${res.status}`)
    job.value = body.data ?? null
    decisions.value = {}
    await loadAccounts()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Import CSV impossible'
  } finally {
    busy.value = false
  }
}

async function uploadPdf(file: File): Promise<void> {
  busy.value = true
  error.value = null
  try {
    const form = new FormData()
    form.append('file', file)
    const res = await fetch('/api/imports/pdf', {
      method: 'POST',
      headers: { Authorization: `Bearer ${localStorage.getItem('nexus_token')}`, 'X-Household-Id': localStorage.getItem('nexus_household') ?? '' },
      body: form,
    })
    const body = (await res.json()) as { data?: ImportJobData; message?: string }
    if (!res.ok) throw new Error(body.message ?? `Erreur ${res.status}`)
    job.value = body.data ?? null
    decisions.value = {}
    await loadAccounts()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Import PDF impossible'
  } finally {
    busy.value = false
  }
}

async function confirm(): Promise<void> {
  if (!job.value || !selectedAccount.value) return
  busy.value = true
  error.value = null
  try {
    // §4B : overrides humains — catégories existantes du foyer uniquement (le serveur refuse le reste en 422).
    const categoriesBody: Record<string, string | null> = {}
    for (const [itemId, value] of Object.entries(categoryOverrides.value)) {
      categoriesBody[itemId] = value === '' ? null : value // '' = suppression explicite de la proposition auto
    }
    await api.post(`/imports/${job.value.id}/confirm`, {
      account_id: selectedAccount.value,
      decisions: decisions.value,
      ...(Object.keys(categoriesBody).length > 0 ? { categories: categoriesBody } : {}),
    })
    const res = await api.get<{ data: ImportJobData }>(`/imports/${job.value.id}`)
    job.value = res.data
    categoryOverrides.value = {}
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Validation impossible'
  } finally {
    busy.value = false
  }
}

async function loadCategories(): Promise<void> {
  try {
    const res = await api.get<unknown>('/categories')
    categories.value = asList<CategoryOption>(res)
  } catch { /* catégories optionnelles : la proposition automatique du moteur fonctionne quand même */ }
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void loadAccounts()
  void loadCategories()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Imports bancaires</h1>
    <p class="sub">CSV (virgule/points-virgules) ou PDF — extraction 100 % locale (pdftotext), classification auto des catégories avec override humain, file de validation, anti-doublons date+montant+libellé.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-if="busy" class="muted">Traitement en cours…</p>

    <section class="grid">
      <div class="card">
        <h3>Envoyer un relevé</h3>
        <label class="dropzone">
          <input type="file" accept=".csv,.txt" @change="uploadCsv(($event.target as HTMLInputElement).files?.[0]!)" />
          <span>Fichier CSV (.csv, .txt — 10 Mo max)</span>
        </label>
        <label class="dropzone">
          <input type="file" accept=".pdf" @change="uploadPdf(($event.target as HTMLInputElement).files?.[0]!)" />
          <span>Relevé PDF (extraction locale — OCR non couvert en v1)</span>
        </label>
      </div>

      <div class="card">
        <h3>File de validation {{ job ? `— ${job.filename}` : '' }}</h3>
        <p v-if="!job" class="muted">Aucun import en cours. Déposez un fichier pour voir les transactions détectées.</p>
        <ul v-else class="list">
          <li v-for="item in job.items" :key="item.id" class="row">
            <div class="row-head">
              <span class="date">{{ item.entry_date ?? '—' }}</span>
              <strong class="label">{{ item.label }}</strong>
              <span :class="item.inferred_type === 'depense' ? 'down' : 'up'">{{ item.inferred_type === 'depense' ? '−' : '+' }}{{ fmtEur(item.amount) }}</span>
            </div>
            <div class="row-foot">
              <span class="badge" :class="'st-' + item.status">{{ STATUS_LABELS[item.status] ?? item.status }}</span>
              <template v-if="item.status === 'pending'">
                <select
                  class="input cat-select"
                  :value="categoryOverrides[item.id] ?? item.category ?? ''"
                  @change="categoryOverrides[item.id] = ($event.target as HTMLSelectElement).value"
                  title="§4B — catégorie retenue : override humain prioritaire, sinon proposition automatique du moteur (catégories existantes du foyer)"
                >
                  <option value="">{{ item.category ? `Auto : ${item.category}` : 'Aucune catégorie' }}</option>
                  <option v-for="c in categories" :key="c.id" :value="c.name">{{ c.name }}</option>
                </select>
                <button class="btn btn-ghost small" @click="decisions[item.id] = 'accept'">Accepter</button>
                <button class="btn btn-ghost small" @click="decisions[item.id] = 'reject'">Rejeter</button>
              </template>
            </div>
          </li>
        </ul>
        <div v-if="job && job.items.some((i) => i.status === 'pending')" class="confirm-box">
          <select v-model="selectedAccount" class="input">
            <option value="" disabled>Compte destination…</option>
            <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
          </select>
          <button class="btn btn-main" :disabled="!selectedAccount || busy" @click="confirm">
            Valider la sélection (les lignes acceptées deviennent des transactions tracées)
          </button>
        </div>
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
.dropzone { display: block; margin-bottom: 12px; padding: 18px; border: 2px dashed var(--glass-border); border-radius: 14px; text-align: center; cursor: pointer; color: var(--txt-2); font-size: 0.88rem; transition: 0.15s; }
.dropzone:hover { border-color: var(--stroke); background: var(--glass); }
.dropzone input { display: none; }
.list { list-style: none; display: flex; flex-direction: column; gap: 8px; max-height: 420px; overflow-y: auto; }
.row { padding: 8px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; gap: 12px; align-items: baseline; flex-wrap: wrap; }
.date { color: var(--txt-3); font-size: 0.78rem; white-space: nowrap; }
.label { flex: 1; min-width: 120px; font-size: 0.9rem; }
.up { color: var(--green); }
.down { color: var(--red); }
.row-foot { display: flex; gap: 8px; margin-top: 6px; align-items: center; flex-wrap: wrap; }
.row-foot .cat-select { width: auto; min-width: 170px; padding: 5px 8px; font-size: 0.78rem; }
.badge { padding: 2px 9px; border-radius: 999px; font-size: 0.72rem; border: 1px solid var(--glass-border); background: var(--glass); }
.st-pending { color: var(--amber); }
.st-duplicate { color: var(--txt-3); }
.st-imported { color: var(--green); }
.st-rejected { color: var(--red); }
.small { padding: 5px 10px; font-size: 0.75rem; }
.confirm-box { display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap; align-items: center; }
.confirm-box .input { flex: 1 1 200px; }
.muted { color: var(--txt-3); font-size: 0.85rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
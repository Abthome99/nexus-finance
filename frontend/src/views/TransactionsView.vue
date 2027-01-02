<script setup lang="ts">
/**
 * Transactions — centre de gestion complet des opérations financières (§1–§12).
 *
 * Logique existante CONSERVÉE (règle 11) : mêmes appels API, CRUD + modification/suppression avec
 * confirmation, badge « Import » (traçabilité), rechargement automatique après chaque opération.
 * AJOUTÉS : tableau complet triable avec couleurs revenu/dépense (§1), saisie simple + multiple (§2),
 * sélection multiple + actions groupées (§4), recherche + filtres combinables + réinitialisation (§5),
 * sélecteur de catégorie avec recherche/création — plates, sans sous-catégorie (§6), indicateurs
 * évolutifs selon les filtres (§9), récurrences distinguées prévu/exécuté (§8, réutilisation de
 * l'infra existante), pagination + thèmes clair/sombre + responsive (§11). Les virements internes ne
 * sont jamais comptés comme dépenses/revenus ; chaque opération importée reste modifiable sans toucher
 * au relevé d'origine ; suppression = soft delete restaurable.
 */
import { onMounted, ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'

interface Account { id: string; name: string; type: string; balance?: string }
interface Category { id: string; name: string; type: string }
interface Tx {
  id: string
  type: 'revenu' | 'depense' | 'virement' | 'remboursement'
  amount: string
  entry_date: string
  description: string | null
  category: string | null
  account_id: string
  account_id_to?: string | null
  notes?: string | null
  payment_method?: string | null
  status?: string
  source: string
}
interface TxMeta { total: number; per_page: number; current_page: number; last_page: number }
interface StatsPayload {
  total: number
  income: string
  expense: string
  net: string
  uncategorized_count: number
  expenses_by_category: Array<{ category: string; total: string }>
}
interface RecurrenceItem {
  id: string; kind: string; category: string | null; description: string | null
  amount: string; frequency: string; status: string; next_expected_date: string | null; confidence: string | null
}

const router = useRouter()
const transactions = ref<Tx[]>([])
const accounts = ref<Account[]>([])
const categories = ref<Category[]>([])
const recurrences = ref<RecurrenceItem[]>([])
const stats = ref<StatsPayload | null>(null)
const meta = ref<TxMeta | null>(null)
const error = ref<string | null>(null)
const loading = ref(false)

// ---- Filtres combinables (§5) + recherche + tri + pagination ----
const filter = ref({
  search: '', type: '', category: '', account_id: '', source: '', status: '',
  from: '', to: '', month: '', year: '', amount_min: '', amount_max: '',
})
const sort = ref('')
const dir = ref<'asc' | 'desc'>('desc')
const page = ref(1)
const perPage = 50

// §6 Sélecteur de catégorie (plates, sans sous-catégorie) : recherche côté serveur + création.
const catQuery = ref('')
const categoryChoices = computed<Category[]>(() => categories.value)
async function filterCategories(): Promise<void> {
  try {
    categories.value = asList<Category>(await api.get<unknown>(`/categories?search=${encodeURIComponent(catQuery.value)}`))
  } catch { /* liste facultative */ }
}
async function newCategory(): Promise<void> {
  const name = window.prompt('Nouvelle catégorie (nom) :')?.trim()
  if (!name) return
  try {
    await api.post('/categories', { name, type: 'depense', color: '#22d3ee' })
    form.value.category = name
    await loadCategories()
  } catch (e) { error.value = e instanceof Error ? e.message : 'Création de catégorie impossible' }
}

// Libellés d'affichage (§1 type / origine / statut).
const TYPE_LBL: Record<string, string> = { revenu: 'Revenu', depense: 'Dépense', virement: 'Virement', remboursement: 'Remboursement' }
const ORIGIN_LBL: Record<string, string> = { manual: 'Manuelle', csv_import: 'Import CSV', pdf_import: 'Import PDF' }
const STATUS_LBL: Record<string, string> = { validee: 'Validée', a_valider: 'À valider' }
function typeLbl(t: string): string { return TYPE_LBL[t] ?? t }
function originLbl(s: string): string { return ORIGIN_LBL[s] ?? s }
function statusLbl(s?: string | null): string { return STATUS_LBL[s ?? ''] ?? (s ?? '—') }

function queryParams(): URLSearchParams {
  const p = new URLSearchParams()
  for (const [k, v] of Object.entries(filter.value)) if (v) p.set(k, v)
  if (sort.value) { p.set('sort', sort.value); p.set('dir', dir.value) }
  p.set('per_page', String(perPage)); p.set('page', String(page.value))
  return p
}

async function load(): Promise<void> {
  error.value = null
  loading.value = true
  try {
    const res = await api.get<unknown>(`/transactions?${queryParams().toString()}`)
    transactions.value = asList<Tx>(res)
    const body = res as { meta?: TxMeta }
    meta.value = body.meta ?? null
    if (accounts.value.length === 0) {
      accounts.value = asList<Account>(await api.get<unknown>('/accounts'))
      if (!form.value.account_id && accounts.value.length > 0) form.value.account_id = accounts.value[0].id
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  } finally {
    loading.value = false
  }
}

async function loadStats(): Promise<void> {
  try {
    const qs = new URLSearchParams()
    for (const [k, v] of Object.entries(filter.value)) if (v) qs.set(k, v)
    const res = await api.get<{ data: StatsPayload }>(`/transactions/stats?${qs.toString()}`)
    stats.value = res.data
  } catch { /* indicateurs facultatifs */ }
}

async function loadCategories(): Promise<void> {
  try { categories.value = asList<Category>(await api.get<unknown>('/categories')) } catch { /* facultatif */ }
}

function applyFilters(): void { page.value = 1; void load(); void loadStats() }
function resetFilters(): void {
  filter.value = { search: '', type: '', category: '', account_id: '', source: '', status: '', from: '', to: '', month: '', year: '', amount_min: '', amount_max: '' }
  sort.value = ''; dir.value = 'desc'; page.value = 1
  void load(); void loadStats()
}
function toggleSort(col: string): void {
  if (sort.value === col) dir.value = dir.value === 'asc' ? 'desc' : 'asc'
  else { sort.value = col; dir.value = 'desc' }
  void load()
}

// ---- Sélection multiple + actions groupées (§4) ----
const selected = ref<Set<string>>(new Set())
function toggleOne(id: string): void {
  const s = new Set(selected.value); s.has(id) ? s.delete(id) : s.add(id); selected.value = s
}
function toggleAll(): void {
  selected.value = selected.value.size === transactions.value.length ? new Set() : new Set(transactions.value.map((t) => t.id))
}
const bulkCategory = ref('')
const bulkAccount = ref('')

async function bulkCategoryApply(): Promise<void> {
  if (selected.value.size === 0 || !bulkCategory.value) return
  await api.post('/transactions/bulk/category', { ids: [...selected.value], category: bulkCategory.value })
  selected.value = new Set(); bulkCategory.value = ''; await load(); await loadStats()
}
async function bulkAccountApply(): Promise<void> {
  if (selected.value.size === 0 || !bulkAccount.value) return
  await api.post('/transactions/bulk/account', { ids: [...selected.value], account_id: bulkAccount.value })
  selected.value = new Set(); bulkAccount.value = ''; await load()
}
async function bulkStatus(status: string): Promise<void> {
  if (selected.value.size === 0) return
  await api.post('/transactions/bulk/status', { ids: [...selected.value], status })
  selected.value = new Set(); await load()
}
async function bulkDelete(): Promise<void> {
  if (selected.value.size === 0 || !window.confirm(`Supprimer les ${selected.value.size} transaction(s) sélectionnée(s) ? (restaurable)`)) return
  await api.post('/transactions/bulk/delete', { ids: [...selected.value] })
  selected.value = new Set(); await load(); await loadStats()
}
function exportSelected(): void {
  const rows = transactions.value.filter((t) => selected.value.has(t.id))
  const header = ['Date', 'Libellé', 'Type', 'Montant', 'Catégorie', 'Compte', 'Origine', 'Statut']
  const lines = [header.join(';')].concat(rows.map((t) => [
    t.entry_date, (t.description ?? '').replace(/;/g, ','), t.type, t.amount,
    (t.category ?? '').replace(/;/g, ','), accounts.value.find((a) => a.id === t.account_id)?.name ?? '', t.source, t.status ?? '',
  ].join(';')))
  const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a'); link.href = url; link.download = 'transactions-selection.csv'; link.click()
  URL.revokeObjectURL(url)
}

// ---- Saisie simple (§2) + mode multiple (file d'attente → création groupée) ----
const editingId = ref<string | null>(null)
const confirmId = ref<string | null>(null)
const form = ref({
  type: 'depense' as Tx['type'], amount: '', account_id: '', entry_date: new Date().toISOString().slice(0, 10),
  description: '', category: '', account_id_to: '', payment_method: '', status: 'validee', notes: '',
})
const queue = ref<Array<Record<string, unknown>>>([])
function enqueue(): void {
  if (!form.value.account_id || !form.value.amount) return
  const item: Record<string, unknown> = {
    type: form.value.type, amount: Number(form.value.amount), account_id: form.value.account_id, entry_date: form.value.entry_date,
  }
  if (form.value.description) item.description = form.value.description
  if (form.value.category) item.category = form.value.category
  if (form.value.notes) item.notes = form.value.notes
  if (form.value.payment_method) item.payment_method = form.value.payment_method
  if (form.value.type === 'virement' && form.value.account_id_to) item.account_id_to = form.value.account_id_to
  queue.value.push(item)
  form.value.amount = ''; form.value.description = ''; form.value.notes = ''
}
async function flushQueue(): Promise<void> {
  if (queue.value.length === 0) return
  error.value = null
  try {
    const res = await api.post<{ data: { created: number; failed: number } }>('/transactions/bulk/create', { transactions: queue.value })
    if (res.data.failed > 0) error.value = `${res.data.created} créée(s), ${res.data.failed} échec(s).`
    queue.value = []; await load(); await loadStats()
  } catch (e) { error.value = e instanceof Error ? e.message : 'Création multiple impossible' }
}

function startEdit(tx: Tx): void {
  editingId.value = tx.id; confirmId.value = null
  form.value = {
    type: tx.type, amount: String(tx.amount), account_id: tx.account_id, entry_date: tx.entry_date,
    description: tx.description ?? '', category: tx.category ?? '', account_id_to: tx.account_id_to ?? '',
    payment_method: tx.payment_method ?? '', status: tx.status ?? 'validee', notes: tx.notes ?? '',
  }
}
function cancelEdit(): void { editingId.value = null; form.value.amount = ''; form.value.description = ''; form.value.category = ''; form.value.account_id_to = ''; form.value.notes = '' }

async function removeTx(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/transactions/${id}`)
    confirmId.value = null
    if (editingId.value === id) cancelEdit()
    await load(); await loadStats() // actualisation automatique des soldes/statistiques.
  } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible' }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, unknown> = {
      type: form.value.type, amount: Number(form.value.amount), account_id: form.value.account_id, entry_date: form.value.entry_date,
    }
    if (form.value.description) body.description = form.value.description
    if (form.value.category) body.category = form.value.category
    if (form.value.notes) body.notes = form.value.notes
    if (form.value.payment_method) body.payment_method = form.value.payment_method
    if (body.status !== undefined || form.value.status) body.status = form.value.status
    if (form.value.type === 'virement' && form.value.account_id_to) body.account_id_to = form.value.account_id_to

    if (editingId.value) await api.patch(`/transactions/${editingId.value}`, body)
    else await api.post('/transactions', body)

    editingId.value = null; form.value.amount = ''; form.value.description = ''; form.value.notes = ''
    await load(); await loadStats() // écriture remplacée (pas de double comptage), soldes recalculés.
  } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible' }
}

// ---- Récurrences (§8) — réutilisation de l'infra existante (/forecasts/recurrences). ----
async function loadRecurrences(): Promise<void> {
  try { recurrences.value = asList<RecurrenceItem>(await api.get<unknown>('/forecasts/recurrences')) } catch { /* facultatif */ }
}
async function detectRecurrences(): Promise<void> {
  try { await api.post('/forecasts/recurrences/detect', {}); await loadRecurrences() } catch (e) { error.value = e instanceof Error ? e.message : 'Détection impossible' }
}
async function setRecurrence(id: string, status: string): Promise<void> {
  try { await api.patch(`/forecasts/recurrences/${id}`, { status }); await loadRecurrences() } catch (e) { error.value = e instanceof Error ? e.message : 'Action impossible' }
}

const fmt = (amount: string | number): string =>
  new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(Number(amount) || 0)
const acctName = (id: string): string => accounts.value.find((a) => a.id === id)?.name ?? '—'
const maxExpense = computed(() => Math.max(1, ...(stats.value?.expenses_by_category.map((c) => Number(c.total)) ?? [0])))

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) { router.push({ name: 'login' }); return }
  void load(); void loadStats(); void loadCategories(); void loadRecurrences()
})
</script>

<template>
  <div class="page">
    <PageHeader
      title="Transactions"
      subtitle="Consultez, ajoutez, importez, modifiez, supprimez, catégorisez et analysez toutes vos opérations. Les virements internes ne sont jamais comptés comme dépenses/revenus ; les opérations importées restent modifiables sans toucher au relevé d'origine."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>

    <!-- §9 Indicateurs évolutifs selon les filtres -->
    <div v-if="stats" class="grid grid-stats">
      <div class="card kpi"><div class="hint">Transactions</div><div class="kpi-value">{{ stats.total }}</div></div>
      <div class="card kpi"><div class="hint">Revenus</div><div class="kpi-value up">{{ fmt(stats.income) }}</div></div>
      <div class="card kpi"><div class="hint">Dépenses</div><div class="kpi-value down">{{ fmt(stats.expense) }}</div></div>
      <div class="card kpi"><div class="hint">Solde net</div><div class="kpi-value" :class="Number(stats.net) >= 0 ? 'up' : 'down'">{{ fmt(stats.net) }}</div></div>
      <div class="card kpi"><div class="hint">Non catégorisées</div><div class="kpi-value" :class="stats.uncategorized_count > 0 ? 'warn' : 'flat'">{{ stats.uncategorized_count }}</div></div>
    </div>
    <div v-if="stats && stats.expenses_by_category.length" class="card mt-16">
      <div class="section-title">Dépenses par catégorie</div>
      <div v-for="c in stats.expenses_by_category" :key="c.category" class="cat-bar-row">
        <span class="cat-name">{{ c.category }}</span>
        <span class="cat-track"><span class="cat-fill" :style="{ width: (Number(c.total) / maxExpense) * 100 + '%' }"></span></span>
        <b class="cat-total">{{ fmt(c.total) }}</b>
      </div>
    </div>

    <!-- §5 Recherche + filtres combinables + réinitialisation -->
    <div class="card filters mt-16">
      <input v-model="filter.search" class="input" placeholder="Rechercher (libellé, catégorie...)" @keyup.enter="applyFilters" />
      <select v-model="filter.type" class="input sm" @change="applyFilters"><option value="">Tous types</option><option value="revenu">Revenus</option><option value="depense">Dépenses</option><option value="virement">Virements</option><option value="remboursement">Remboursements</option></select>
      <input v-model="filter.category" class="input sm" placeholder="Catégorie" @change="applyFilters" />
      <select v-model="filter.account_id" class="input sm" @change="applyFilters"><option value="">Tous comptes</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
      <select v-model="filter.source" class="input sm" @change="applyFilters"><option value="">Toute origine</option><option value="manual">Manuelle</option><option value="csv_import">Import CSV</option><option value="pdf_import">Import PDF</option></select>
      <select v-model="filter.status" class="input sm" @change="applyFilters"><option value="">Tous statuts</option><option value="validee">Validée</option><option value="a_valider">À valider</option></select>
      <input v-model="filter.from" type="date" class="input sm" @change="applyFilters" title="Du" />
      <input v-model="filter.to" type="date" class="input sm" @change="applyFilters" title="Au" />
      <input v-model="filter.amount_min" type="number" class="input sm" placeholder="Min" @change="applyFilters" />
      <input v-model="filter.amount_max" type="number" class="input sm" placeholder="Max" @change="applyFilters" />
      <button class="btn btn-ghost btn-sm" @click="resetFilters">Réinitialiser</button>
    </div>

    <!-- §4 Barre d'actions groupées (sélection multiple) -->
    <div v-if="selected.size > 0" class="card bulk-bar mt-16">
      <b>{{ selected.size }} sélectionnée(s)</b>
      <select v-model="bulkCategory" class="input sm"><option value="">Catégorie...</option><option v-for="c in categories" :key="c.id" :value="c.name">{{ c.name }}</option></select>
      <button class="btn btn-sm" @click="bulkCategoryApply">Appliquer catégorie</button>
      <select v-model="bulkAccount" class="input sm"><option value="">Compte...</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
      <button class="btn btn-sm" @click="bulkAccountApply">Changer compte</button>
      <button class="btn btn-sm" @click="bulkStatus('validee')">Valider</button>
      <button class="btn btn-sm" @click="exportSelected">Exporter la sélection</button>
      <button class="btn btn-sm btn-danger-ghost" @click="bulkDelete">Supprimer</button>
    </div>

    <!-- §1 Tableau complet triable + couleurs + sélection -->
    <p v-if="loading" class="hint mt-16">Chargement...</p>
    <div class="table-wrap mt-16">
      <table class="data-table tx-table">
        <thead>
          <tr>
            <th><input type="checkbox" :checked="selected.size === transactions.length && transactions.length > 0" @change="toggleAll" title="Tout sélectionner" /></th>
            <th class="sorty" @click="toggleSort('date')">Date</th>
            <th>Libellé</th>
            <th class="sorty amount" @click="toggleSort('amount')">Montant</th>
            <th class="sorty" @click="toggleSort('type')">Type</th>
            <th class="sorty" @click="toggleSort('category')">Catégorie</th>
            <th>Compte</th>
            <th>Paiement</th>
            <th>Origine</th>
            <th>Statut</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="tx in transactions" :key="tx.id" :class="{ sel: selected.has(tx.id) }">
            <td><input type="checkbox" :checked="selected.has(tx.id)" @change="toggleOne(tx.id)" /></td>
            <td>{{ tx.entry_date }}</td>
            <td class="desc-cell">
              <span v-if="tx.source && tx.source !== 'manual'" class="badge badge-blue imp" :title="'Origine : ' + tx.source">Import</span>
              {{ tx.description || tx.type }}
            </td>
            <td class="amount" :class="tx.type === 'depense' ? 'down' : (tx.type === 'virement' ? 'muted' : 'up')">{{ tx.type === 'depense' ? '−' : '+' }}{{ fmt(tx.amount) }}</td>
            <td>{{ typeLbl(tx.type) }}</td>
            <td>{{ tx.category ?? '—' }}</td>
            <td>{{ acctName(tx.account_id) }}</td>
            <td>{{ tx.payment_method ?? '—' }}</td>
            <td>{{ originLbl(tx.source) }}</td>
            <td><span :class="tx.status === 'a_valider' ? 'warn' : 'flat'">{{ statusLbl(tx.status) }}</span></td>
            <td class="acts">
              <button class="btn btn-sm" @click="startEdit(tx)">Modifier</button>
              <template v-if="confirmId === tx.id">
                <button class="btn btn-sm btn-danger" @click="removeTx(tx.id)">Confirmer</button>
                <button class="btn btn-sm" @click="confirmId = null">Non</button>
              </template>
              <button v-else class="btn btn-sm btn-danger-ghost" @click="confirmId = tx.id">Supprimer</button>
            </td>
          </tr>
        </tbody>
      </table>
      <EmptyState v-if="transactions.length === 0 && !loading" icon="🧾" title="Aucune transaction" message="Ajustez les filtres ou saisissez une opération pour commencer." />
    </div>

    <!-- §11 Pagination -->
    <div v-if="meta && meta.last_page > 1" class="pager">
      <button class="btn btn-sm" :disabled="page <= 1" @click="page--; load()">Précédent</button>
      <span class="hint">Page {{ meta.current_page }} / {{ meta.last_page }}</span>
      <button class="btn btn-sm" :disabled="page >= meta.last_page" @click="page++; load()">Suivant</button>
    </div>

    <!-- §2 Saisie simple + multiple -->
    <section class="grid split mt-16">
      <div class="card">
        <div class="section-title">{{ editingId ? 'Modifier la transaction' : 'Nouvelle transaction' }}</div>
        <form class="form" @submit.prevent="submit">
          <select v-model="form.type" class="input"><option value="depense">Dépense</option><option value="revenu">Revenu</option><option value="virement">Virement (interne)</option><option value="remboursement">Remboursement</option></select>
          <input v-model="form.amount" type="number" step="0.01" min="0.01" class="input" placeholder="Montant" required />
          <select v-model="form.account_id" class="input" required><option value="" disabled>Compte source...</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
          <select v-if="form.type === 'virement'" v-model="form.account_id_to" class="input"><option value="">Compte de destination...</option><option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option></select>
          <input v-model="form.entry_date" type="date" class="input" required />
          <input v-model="form.description" class="input" placeholder="Libellé" />
          <!-- §6 Sélecteur de catégorie (plates) avec recherche + création -->
          <div class="cat-picker">
            <input v-model="catQuery" class="input sm" placeholder="Rechercher une catégorie..." @input="filterCategories" />
            <select v-model="form.category" class="input sm" size="1"><option value="">— Catégorie —</option><option v-for="c in categoryChoices" :key="c.id" :value="c.name">{{ c.name }}</option></select>
            <button type="button" class="btn btn-sm" @click="newCategory">+ Créer</button>
          </div>
          <select v-model="form.payment_method" class="input"><option value="">Moyen de paiement...</option><option value="carte">Carte</option><option value="especes">Espèces</option><option value="virement">Virement</option><option value="cheque">Chèque</option><option value="prelevement">Prélèvement</option></select>
          <select v-model="form.status" class="input"><option value="validee">Validée</option><option value="a_valider">À valider</option></select>
          <textarea v-model="form.notes" class="input notes" rows="2" placeholder="Notes / commentaire"></textarea>
          <div class="form-actions">
            <button class="btn btn-main" type="submit" :disabled="!form.account_id || !form.amount">{{ editingId ? 'Mettre à jour' : 'Enregistrer' }}</button>
            <button v-if="!editingId" class="btn" type="button" @click="enqueue">Ajouter à la file</button>
            <button v-if="editingId" class="btn" type="button" @click="cancelEdit">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <div class="section-title">File d'attente (ajout multiple — §2)</div>
        <ul v-if="queue.length" class="row-list">
          <li v-for="(q, i) in queue" :key="i"><span>{{ q.description || q.type }} — {{ fmt(String(q.amount)) }}</span><button class="btn btn-sm btn-danger-ghost" @click="queue.splice(i, 1)">Retirer</button></li>
        </ul>
        <p v-else class="hint">Aucune opération en file. Remplissez le formulaire puis « Ajouter à la file » pour créer plusieurs transactions d'un coup.</p>
        <div class="form-actions mt-16">
          <button class="btn btn-main" :disabled="queue.length === 0" @click="flushQueue">Enregistrer la file ({{ queue.length }})</button>
          <button class="btn" :disabled="queue.length === 0" @click="queue = []">Vider</button>
        </div>

        <!-- §8 Récurrences (prévu vs exécuté) — réutilisation de l'infra existante -->
        <div class="section-title mt-16">Récurrences détectées (§8)</div>
        <button class="btn btn-sm" @click="detectRecurrences">Lancer la détection</button>
        <ul v-if="recurrences.length" class="row-list rec-list">
          <li v-for="r in recurrences" :key="r.id">
            <span>{{ r.description || r.category }} · {{ fmt(r.amount) }} · <b :class="r.status === 'confirmed' ? 'up' : 'flat'">{{ r.status }}</b></span>
            <span class="hint">prochain : {{ r.next_expected_date ?? '—' }}</span>
            <span class="acts"><button class="btn btn-sm" @click="setRecurrence(r.id, 'confirmed')">Confirmer</button><button class="btn btn-sm btn-ghost" @click="setRecurrence(r.id, 'ignored')">Ignorer</button></span>
          </li>
        </ul>
        <p v-else class="hint mt-16">Aucune récurrence. Les échéances d'abonnements et opérations répétitives sont détectées depuis votre historique — elles ne créent jamais de transaction réelle sans votre confirmation.</p>
      </div>
    </section>
  </div>
</template>

<script lang="ts">
// Libellés d'affichage (type/origine/statut) + recherche/création de catégorie (§6) — helpers isolés.
const TYPE_LBL: Record<string, string> = { revenu: 'Revenu', depense: 'Dépense', virement: 'Virement', remboursement: 'Remboursement' }
const ORIGIN_LBL: Record<string, string> = { manual: 'Manuelle', csv_import: 'Import CSV', pdf_import: 'Import PDF' }
const STATUS_LBL: Record<string, string> = { validee: 'Validée', a_valider: 'À valider' }
export function typeLbl(t: string): string { return TYPE_LBL[t] ?? t }
export function originLbl(s: string): string { return ORIGIN_LBL[s] ?? s }
export function statusLbl(s?: string | null): string { return STATUS_LBL[s ?? ''] ?? (s ?? '—') }
</script>

<style scoped>
.grid-stats { grid-template-columns: repeat(5, 1fr); gap: 10px; }
@media (max-width: 900px) { .grid-stats { grid-template-columns: repeat(2, 1fr); } }
.kpi { padding: 12px 14px; }
.kpi-value { font-size: 1.3rem; font-weight: 800; letter-spacing: -.02em; margin-top: 4px; }
.kpi-value.up { color: var(--green, #34d399); }
.kpi-value.down { color: var(--red, #fb7185); }
.kpi-value.warn { color: var(--amber, #f59e0b); }
.kpi-value.flat { color: var(--txt-3, #94a3b8); }
.cat-bar-row { display: flex; align-items: center; gap: 10px; margin-top: 6px; font-size: .82rem; }
.cat-name { min-width: 120px; color: var(--txt-2); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cat-track { flex: 1; height: 8px; background: var(--panel-strong); border-radius: 4px; overflow: hidden; }
.cat-fill { display: block; height: 100%; background: var(--cyan, #22d3ee); }
.cat-total { color: var(--txt); }
.filters { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding: 12px 14px; }
.filters .input { width: auto; min-width: 120px; }
.input.sm { min-width: 90px; max-width: 150px; }
.bulk-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding: 12px 14px; }
.table-wrap { overflow-x: auto; }
.tx-table th.sorty { cursor: pointer; user-select: none; }
.tx-table td.desc-cell { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tx-table tr.sel { background: var(--panel-strong); }
.tx-table .amount { text-align: right; font-variant-numeric: tabular-nums; }
.up { color: var(--green, #34d399); }
.down { color: var(--red, #fb7185); }
.muted { color: var(--txt-3, #94a3b8); }
.warn { color: var(--amber, #f59e0b); }
.flat { color: var(--txt-3, #94a3b8); }
.imp { flex-shrink: 0; margin-right: 6px; }
.acts { display: flex; gap: 6px; }
.btn-sm { padding: 5px 10px; font-size: .75rem; }
.btn-danger { background: var(--danger, #e5484d); color: #fff; border: none; }
.btn-danger-ghost { color: var(--danger, #e5484d); }
.btn-ghost { background: transparent; }
.pager { display: flex; gap: 10px; align-items: center; justify-content: center; margin-top: 12px; }
.split { grid-template-columns: 1fr 1.2fr; }
@media (max-width: 900px) { .split { grid-template-columns: 1fr; } }
.form-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.notes { width: 100%; resize: vertical; font: inherit; }
.cat-picker { display: flex; gap: 6px; align-items: center; }
.rec-list { flex-direction: column; gap: 8px; }
.row-list { list-style: none; display: flex; flex-direction: column; gap: 6px; }
.row-list li { display: flex; justify-content: space-between; align-items: center; gap: 10px; font-size: .82rem; }
.section-title.mt-16 { margin-top: 16px; }
.mb-8 { margin-bottom: 8px; }
</style>
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur } from '../utils/format'

interface AssetRow {
  id: string
  name: string
  category: string
  value: string
  valuation_date?: string | null
  source: string
  notes?: string | null
}

const router = useRouter()
const assets = ref<AssetRow[]>([])
const total = ref('0')
const byCategory = ref<Record<string, string>>({})
const error = ref<string | null>(null)

const form = ref({ name: '', category: 'immobilier', value: '', valuation_date: '', source: 'manual', notes: '' })

// CRUD (correctif utilisateur) : édition + suppression avec confirmation.
const editingAssetId = ref<string | null>(null)
const confirmAssetId = ref<string | null>(null)

function startEditAsset(asset: AssetRow): void {
  editingAssetId.value = asset.id
  confirmAssetId.value = null
  form.value = {
    name: asset.name,
    category: asset.category,
    value: String(Number(asset.value)),
    valuation_date: asset.valuation_date ?? '',
    source: asset.source,
    notes: asset.notes ?? '',
  }
}

function cancelEditAsset(): void {
  editingAssetId.value = null
  form.value = { name: '', category: 'immobilier', value: '', valuation_date: '', source: 'manual', notes: '' }
}

async function removeAsset(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/assets/${id}`)
    confirmAssetId.value = null
    if (editingAssetId.value === id) cancelEditAsset()
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

// Enums réels du backend : Asset::CATEGORIES / Asset::SOURCES.
const CATEGORY_LABELS: Record<string, string> = {
  immobilier: 'Immobilier',
  vehicule: 'Véhicule',
  epargne: 'Épargne',
  investissement: 'Investissement',
  objets: 'Objets',
  autre: 'Autre',
}
const SOURCE_LABELS: Record<string, string> = {
  manual: 'Saisie manuelle',
  imported: 'Importée',
  estimated: 'Estimée',
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<{ data: unknown; total: string; by_category: Record<string, string> }>('/assets')
    assets.value = asList<AssetRow>(res.data)
    total.value = res.total
    byCategory.value = res.by_category ?? {}
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = {
      name: form.value.name,
      category: form.value.category,
      value: String(Number(form.value.value)),
      source: form.value.source,
    }
    if (form.value.valuation_date) body.valuation_date = form.value.valuation_date
    if (form.value.notes) body.notes = form.value.notes

    if (editingAssetId.value) {
      await api.patch(`/assets/${editingAssetId.value}`, body)
    } else {
      await api.post('/assets', body)
    }

    editingAssetId.value = null
    form.value.name = ''
    form.value.value = ''
    form.value.notes = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  }
}

function share(value: string): number {
  const t = Number(total.value)
  if (!Number.isFinite(t) || t <= 0) return 0
  return Math.min(100, (Number(value) / t) * 100)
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
    <h1>Patrimoine — actifs</h1>
    <p class="sub">Valeurs saisies ou importées, source tracée (manuelle / importée / estimée) — jamais de valorisation inventée.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>{{ editingAssetId ? 'Modifier l’actif' : 'Nouvel actif' }}</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Résidence principale)" required />
          <select v-model="form.category" class="input">
            <option v-for="(label, key) in CATEGORY_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>
          <input v-model="form.value" type="number" step="0.01" min="0" class="input" placeholder="Valeur (€)" required />
          <input v-model="form.valuation_date" type="date" class="input" title="Date d'évaluation (facultatif)" />
          <select v-model="form.source" class="input">
            <option v-for="(label, key) in SOURCE_LABELS" :key="key" :value="key">Source : {{ label }}</option>
          </select>
          <input v-model="form.notes" class="input" placeholder="Notes (facultatif)" />
          <div class="btn-row">
            <button class="btn btn-main" type="submit">{{ editingAssetId ? 'Mettre à jour' : 'Créer' }}</button>
            <button v-if="editingAssetId" class="btn btn-ghost" type="button" @click="cancelEditAsset">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h3>Patrimoine total</h3>
        <div class="total">{{ fmtEur(total) }}</div>
        <ul class="cats">
          <li v-for="(value, cat) in byCategory" :key="cat" class="cat">
            <div class="cat-head">
              <span>{{ CATEGORY_LABELS[String(cat)] ?? cat }}</span>
              <b>{{ fmtEur(String(value)) }}</b>
            </div>
            <div class="bar"><div class="fill" :style="{ width: share(String(value)) + '%' }"></div></div>
          </li>
        </ul>

        <h3 class="mt">Actifs ({{ assets.length }})</h3>
        <ul class="list">
          <li v-for="asset in assets" :key="asset.id" class="row">
            <div class="row-head">
              <strong>{{ asset.name }}</strong>
              <span class="muted">{{ CATEGORY_LABELS[asset.category] ?? asset.category }} · {{ SOURCE_LABELS[asset.source] ?? asset.source }}{{ asset.valuation_date ? ` · évalué le ${asset.valuation_date}` : '' }}</span>
            </div>
            <div class="value">{{ fmtEur(asset.value) }}</div>
            <p v-if="asset.notes" class="notes">{{ asset.notes }}</p>
            <div class="actions">
              <template v-if="confirmAssetId === asset.id">
                <span class="muted confirm-q">Supprimer cet actif ?</span>
                <button class="btn btn-danger small" @click="removeAsset(asset.id)">Oui, supprimer</button>
                <button class="btn btn-ghost small" @click="confirmAssetId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-ghost small" title="Modifier cet actif" @click="startEditAsset(asset)">Modifier</button>
                <button class="btn btn-ghost small danger-text" title="Supprimer cet actif" @click="confirmAssetId = asset.id">Supprimer</button>
              </template>
            </div>
          </li>
          <li v-if="assets.length === 0" class="muted">Aucun actif enregistré — le total reflète uniquement les données réelles du foyer.</li>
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
.card h3.mt { margin-top: 20px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.total { font-size: 1.7rem; font-weight: 800; margin-bottom: 12px; }
.cats { list-style: none; display: flex; flex-direction: column; gap: 10px; margin-bottom: 8px; }
.cat-head { display: flex; justify-content: space-between; gap: 10px; font-size: 0.88rem; }
.bar { height: 7px; border-radius: 999px; background: var(--glass); overflow: hidden; margin-top: 4px; }
.fill { height: 100%; border-radius: 999px; background: var(--grad-main); }
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.value { margin-top: 4px; font-weight: 800; }
.notes { margin-top: 4px; font-size: 0.78rem; color: var(--txt-3); }
.actions { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.btn-row { display: flex; gap: 8px; }
.small { padding: 4px 9px; font-size: 0.72rem; }
.confirm-q { white-space: nowrap; }
.danger-text { color: var(--red); }
.btn-danger { background: var(--red); color: #fff; border: none; }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
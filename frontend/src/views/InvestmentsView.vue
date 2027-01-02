<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur } from '../utils/format'

interface PositionRow {
  id: string
  symbol: string
  name?: string | null
  kind: string
  quantity: string
  acquisition_price: string
  acquisition_cost: string
  current_value_per_unit?: string | null
  valuation?: string | null
  pl_value?: string | null
  valuation_source: string
  valuation_date?: string | null
}

const router = useRouter()
const positions = ref<PositionRow[]>([])
const totalAcquisition = ref('0')
const totalValuation = ref<string | null>(null)
const valuationAvailable = ref(false)
const error = ref<string | null>(null)

const form = ref({
  symbol: '',
  name: '',
  kind: 'action',
  quantity: '',
  acquisition_price: '',
  acquisition_date: '',
  valuation_source: 'manual',
  current_value_per_unit: '',
  valuation_date: '',
})

// CRUD (correctif utilisateur) : édition + suppression avec confirmation.
const editingPosId = ref<string | null>(null)
const confirmPosId = ref<string | null>(null)

function startEditPos(pos: PositionRow): void {
  editingPosId.value = pos.id
  confirmPosId.value = null
  form.value = {
    symbol: pos.symbol,
    name: pos.name ?? '',
    kind: pos.kind,
    quantity: String(Number(pos.quantity)),
    acquisition_price: String(Number(pos.acquisition_price)),
    acquisition_date: '', // non renvoyé par l'API index : on le redemande si besoin.
    valuation_source: pos.valuation_source,
    current_value_per_unit: pos.current_value_per_unit !== null && pos.current_value_per_unit !== undefined ? String(Number(pos.current_value_per_unit)) : '',
    valuation_date: pos.valuation_date ?? '',
  }
}

function cancelEditPos(): void {
  editingPosId.value = null
  form.value = {
    symbol: '', name: '', kind: 'action', quantity: '', acquisition_price: '',
    acquisition_date: '', valuation_source: 'manual', current_value_per_unit: '', valuation_date: '',
  }
}

async function removePos(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/investments/positions/${id}`)
    confirmPosId.value = null
    if (editingPosId.value === id) cancelEditPos()
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
  }
}

// Enums réels du backend : InvestmentPosition::KINDS / SOURCES.
const KIND_LABELS: Record<string, string> = {
  action: 'Action',
  etf: 'ETF',
  obligation: 'Obligation',
  fonds: 'Fonds',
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
    const res = await api.get<{ data: unknown; total_acquisition: string; total_valuation: string | null; valuation_available: boolean }>(
      '/investments/positions',
    )
    positions.value = asList<PositionRow>(res.data)
    totalAcquisition.value = res.total_acquisition
    totalValuation.value = res.total_valuation
    valuationAvailable.value = res.valuation_available
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = {
      symbol: form.value.symbol,
      kind: form.value.kind,
      quantity: String(Number(form.value.quantity)),
      acquisition_price: String(Number(form.value.acquisition_price)),
      valuation_source: form.value.valuation_source,
    }
    if (form.value.name) body.name = form.value.name
    if (form.value.acquisition_date) body.acquisition_date = form.value.acquisition_date
    if (form.value.current_value_per_unit !== '') body.current_value_per_unit = String(Number(form.value.current_value_per_unit))
    if (form.value.valuation_date) body.valuation_date = form.value.valuation_date

    if (editingPosId.value) {
      await api.patch(`/investments/positions/${editingPosId.value}`, body)
    } else {
      await api.post('/investments/positions', body)
    }

    editingPosId.value = null
    form.value.symbol = ''
    form.value.name = ''
    form.value.quantity = ''
    form.value.acquisition_price = ''
    form.value.current_value_per_unit = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Enregistrement impossible'
  }
}

function plTone(pl: string | null | undefined): string {
  if (pl === null || pl === undefined) return ''
  return Number(pl) >= 0 ? 'up' : 'down'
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
    <h1>Portefeuille d'investissements</h1>
    <p class="sub">Positions et plus-values calculées depuis vos saisies — aucune cotation inventée : sans valorisation, la plus-value reste « — ».</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>{{ editingPosId ? 'Modifier la position' : 'Nouvelle position' }}</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.symbol" class="input" placeholder="Symbole (ex : EWLD)" required />
          <input v-model="form.name" class="input" placeholder="Nom (facultatif)" />
          <select v-model="form.kind" class="input">
            <option v-for="(label, key) in KIND_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>
          <input v-model="form.quantity" type="number" step="any" min="0.000001" class="input" placeholder="Quantité" required />
          <input v-model="form.acquisition_price" type="number" step="0.01" min="0.01" class="input" placeholder="Prix de revient unitaire (€)" required />
          <input v-model="form.acquisition_date" type="date" class="input" title="Date d'acquisition (facultatif)" />
          <select v-model="form.valuation_source" class="input">
            <option v-for="(label, key) in SOURCE_LABELS" :key="key" :value="key">Source valorisation : {{ label }}</option>
          </select>
          <input v-model="form.current_value_per_unit" type="number" step="0.01" min="0" class="input" placeholder="Valeur unitaire actuelle (€ — facultatif)" />
          <input v-model="form.valuation_date" type="date" class="input" title="Date de valorisation (facultatif)" />
          <div class="btn-row">
            <button class="btn btn-main" type="submit">{{ editingPosId ? 'Mettre à jour' : 'Créer' }}</button>
            <button v-if="editingPosId" class="btn btn-ghost" type="button" @click="cancelEditPos">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <h3>Totaux</h3>
        <div class="stats">
          <span>Dû acquisition : <b>{{ fmtEur(totalAcquisition) }}</b></span>
          <span v-if="valuationAvailable">Valorisation : <b>{{ fmtEur(totalValuation ?? '0') }}</b></span>
        </div>
        <p v-if="!valuationAvailable" class="muted note">
          Aucune valorisation saisie — la plus-value n'est pas inventée. Renseignez une valeur unitaire actuelle pour l'activer.
        </p>

        <h3 class="mt">Positions ({{ positions.length }})</h3>
        <ul class="list">
          <li v-for="pos in positions" :key="pos.id" class="row">
            <div class="row-head">
              <strong>{{ pos.symbol }}</strong>
              <span class="muted">{{ KIND_LABELS[pos.kind] ?? pos.kind }} · {{ pos.quantity }} × {{ fmtEur(pos.acquisition_price) }} · source : {{ SOURCE_LABELS[pos.valuation_source] ?? pos.valuation_source }}{{ pos.valuation_date ? ` (${pos.valuation_date})` : '' }}</span>
            </div>
            <div class="stats">
              <span>Dû : {{ fmtEur(pos.acquisition_cost) }}</span>
              <span v-if="pos.valuation !== null && pos.valuation !== undefined">Valoru : {{ fmtEur(pos.valuation) }}</span>
              <span v-else class="muted">Valoru : —</span>
              <span v-if="pos.pl_value !== null && pos.pl_value !== undefined" :class="plTone(pos.pl_value)">
                P±V : {{ Number(pos.pl_value) >= 0 ? '+' : '' }}{{ fmtEur(pos.pl_value) }}
              </span>
              <span v-else class="muted">P±V : —</span>
            </div>
            <p v-if="pos.name" class="notes">{{ pos.name }}</p>
            <div class="actions">
              <template v-if="confirmPosId === pos.id">
                <span class="muted confirm-q">Supprimer cette position ?</span>
                <button class="btn btn-danger small" @click="removePos(pos.id)">Oui, supprimer</button>
                <button class="btn btn-ghost small" @click="confirmPosId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-ghost small" title="Modifier cette position" @click="startEditPos(pos)">Modifier</button>
                <button class="btn btn-ghost small danger-text" title="Supprimer cette position" @click="confirmPosId = pos.id">Supprimer</button>
              </template>
            </div>
          </li>
          <li v-if="positions.length === 0" class="muted">Aucune position enregistrée.</li>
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
.stats { display: flex; gap: 14px; flex-wrap: wrap; font-size: 0.85rem; color: var(--txt-2); }
.note { margin-top: 8px; font-size: 0.78rem; }
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 6px; }
.notes { margin-top: 4px; font-size: 0.78rem; color: var(--txt-3); }
.actions { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.btn-row { display: flex; gap: 8px; }
.small { padding: 4px 9px; font-size: 0.72rem; }
.confirm-q { white-space: nowrap; }
.danger-text { color: var(--red); }
.btn-danger { background: var(--red); color: #fff; border: none; }
.up { color: var(--green); }
.down { color: var(--red); }
.muted { color: var(--txt-3); font-size: 0.82rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
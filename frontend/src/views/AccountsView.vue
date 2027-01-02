<script setup lang="ts">
/**
 * Comptes — refonte v2 lot 2 « Premium Glass » + CRUD complet (correctif utilisateur).
 * Logique API STRICTEMENT conservée (règle 11) : /accounts via asList, création avec solde
 * initial facultatif, libellés FR des types, soldes calculés serveur depuis les écritures.
 * AJOUTÉS : Modifier/Supprimer dans la liste ; le backend REFUSE la suppression d'un compte
 * avec historique (garde anti-cascade) — le message est affiché tel quel.
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import { fmtEur } from '../utils/format'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'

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

const editingId = ref<string | null>(null)
const confirmId = ref<string | null>(null)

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

function startEdit(acc: AccountRow): void {
  editingId.value = acc.id
  confirmId.value = null
  form.value = {
    name: acc.name,
    type: acc.type,
    currency: acc.currency,
    initial_balance: acc.initial_balance ?? '',
  }
}

function cancelEdit(): void {
  editingId.value = null
  form.value = { name: '', type: 'courant', currency: 'EUR', initial_balance: '' }
}

async function removeAcc(id: string): Promise<void> {
  error.value = null
  try {
    await api.delete(`/accounts/${id}`)
    confirmId.value = null
    if (editingId.value === id) cancelEdit()
    await load()
  } catch (e) {
    // Le garde 422 (compte avec transactions) remonte son message explicite.
    error.value = e instanceof Error ? e.message : 'Suppression impossible'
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

    if (editingId.value) {
      await api.patch(`/accounts/${editingId.value}`, body)
    } else {
      await api.post('/accounts', body)
    }

    editingId.value = null
    form.value.name = ''
    form.value.initial_balance = ''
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
      title="Comptes financiers"
      subtitle="Soldes calculés depuis les écritures comptables (journal_lines) — jamais de solde saisi deux fois. Un compte avec historique bancaire ne peut pas être supprimé (protection anti-perte)."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid split">
      <div class="card">
        <div class="section-title">{{ editingId ? 'Modifier le compte' : 'Nouveau compte' }}</div>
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
          <div class="form-actions">
            <button class="btn btn-main" type="submit">{{ editingId ? 'Mettre à jour' : 'Créer' }}</button>
            <button v-if="editingId" class="btn" type="button" @click="cancelEdit">Annuler</button>
          </div>
        </form>
      </div>

      <div class="card">
        <div class="section-title">Comptes ({{ accounts.length }})</div>
        <ul v-if="accounts.length" class="row-list acc-rows">
          <li v-for="acc in accounts" :key="acc.id">
            <div class="acc-info">
              <strong>{{ acc.name }}</strong>
              <div class="hint">{{ TYPE_LABELS_FR[acc.type] ?? acc.type }} · {{ acc.currency }}</div>
            </div>
            <div class="balance">{{ fmtEur(acc.balance ?? '0') }}</div>
            <span class="row-actions">
              <template v-if="confirmId === acc.id">
                <span class="hint confirm-hint">Supprimer&nbsp;?</span>
                <button class="btn btn-danger" @click="removeAcc(acc.id)">Oui, supprimer</button>
                <button class="btn" @click="confirmId = null">Non</button>
              </template>
              <template v-else>
                <button class="btn btn-sm" title="Modifier ce compte" @click="startEdit(acc)">Modifier</button>
                <button class="btn btn-sm btn-danger-ghost" title="Supprimer (refusé si transactions rattachées)" @click="confirmId = acc.id">Supprimer</button>
              </template>
            </span>
          </li>
        </ul>
        <EmptyState
          v-else
          icon="🏦"
          title="Aucun compte"
          message="Créez un compte pour saisir des transactions — les soldes sont calculés depuis les écritures."
        />
      </div>
    </section>
  </div>
</template>

<style scoped>
.split { grid-template-columns: 1fr 1.6fr; }
@media (max-width: 900px) { .split { grid-template-columns: 1fr; } }

.acc-rows > li { justify-content: space-between; gap: 12px; align-items: center; }
.acc-info { min-width: 0; }
.balance { font-size: 1.15rem; font-weight: 800; flex-shrink: 0; }
.row-actions { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; }
.row-actions .btn { padding: 5px 10px; font-size: 0.75rem; }
.confirm-hint { white-space: nowrap; }
.form-actions { display: flex; gap: 8px; }
.btn-danger { background: var(--danger, #e5484d); color: #fff; border: none; }
.btn-danger-ghost { color: var(--danger, #e5484d); }
</style>
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import NavBar from '../components/NavBar.vue'
import { useAuthStore } from '../stores/auth'

interface MemberRow {
  id: string
  user_id: number
  name?: string | null
  email?: string | null
  role: 'owner' | 'admin' | 'member'
  joined_at?: string | null
}

interface FamilyData {
  household: { id: string; name: string }
  members: MemberRow[]
  invitations: null // v1 : pas d'invitation par e-mail (honnêteté, jamais de faux)
}

const router = useRouter()
const auth = useAuthStore()
const data = ref<FamilyData | null>(null)
const error = ref<string | null>(null)
const busy = ref(false)

const ROLE_LABELS: Record<string, string> = { owner: 'Propriétaire', admin: 'Administrateur', member: 'Membre' }

const myMember = ref<MemberRow | null>(null)
const canManage = ref(false)

function refreshPermissions(members: MemberRow[]): void {
  myMember.value = members.find((m) => String(m.user_id) === String(auth.user?.id)) ?? null
  canManage.value = myMember.value !== null && (myMember.value.role === 'owner' || myMember.value.role === 'admin')
}

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<{ data: FamilyData }>('/family')
    data.value = res.data
    refreshPermissions(res.data.members)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function setRole(member: MemberRow, role: string): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await api.patch(`/family/members/${member.id}/role`, { role })
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Changement de rôle refusé'
    await load() // revert l'affichage sur l'état serveur réel
  } finally {
    busy.value = false
  }
}

async function removeMember(member: MemberRow): Promise<void> {
  if (!window.confirm(`Retirer ${member.name ?? member.email ?? 'ce membre'} du foyer ?`)) return
  busy.value = true
  error.value = null
  try {
    await api.delete(`/family/members/${member.id}`)
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Retrait refusé'
  } finally {
    busy.value = false
  }
}

function isSelf(member: MemberRow): boolean {
  return String(member.user_id) === String(auth.user?.id)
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
    <h1>Foyer — membres & rôles</h1>
    <p class="sub">{{ data?.household.name ?? 'Foyer' }} — le owner est protégé, on ne modifie jamais son propre rôle, seul owner/admin gère les membres.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section v-if="data" class="card">
      <h3>Membres ({{ data.members.length }})</h3>
      <ul class="list">
        <li v-for="member in data.members" :key="member.id" class="row">
          <div class="who">
            <strong>{{ member.name ?? '—' }}</strong>
            <span class="muted">{{ member.email }}{{ member.joined_at ? ` · depuis le ${member.joined_at}` : '' }}{{ isSelf(member) ? ' · vous' : '' }}</span>
          </div>
          <div class="controls">
            <select
              class="input role"
              :value="member.role"
              :disabled="busy || !canManage || isSelf(member) || member.role === 'owner'"
              @change="setRole(member, ($event.target as HTMLSelectElement).value)"
            >
              <option value="admin">Administrateur</option>
              <option value="member">Membre</option>
            </select>
            <span class="badge" :class="'r-' + member.role">{{ ROLE_LABELS[member.role] ?? member.role }}</span>
            <button
              v-if="canManage && !isSelf(member) && member.role !== 'owner'"
              class="btn btn-ghost small danger"
              :disabled="busy"
              @click="removeMember(member)"
            >
              Retirer
            </button>
          </div>
        </li>
      </ul>

      <p v-if="data.invitations === null" class="muted note">
        Invitations par e-mail : non disponibles en v1 — aucune invitation factice n'est affichée.
      </p>
      <p v-if="!canManage" class="muted note">
        Votre rôle ne permet pas de gérer les membres (seul owner/admin peut attribuer les rôles et retirer des membres).
      </p>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--glass-border); flex-wrap: wrap; }
.who { display: flex; flex-direction: column; gap: 2px; }
.controls { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.role { width: auto; min-width: 150px; }
.badge { padding: 3px 10px; border-radius: 999px; font-size: 0.72rem; border: 1px solid var(--glass-border); background: var(--glass); }
.r-owner { color: var(--amber); }
.r-admin { color: var(--cyan); }
.r-member { color: var(--txt-2); }
.small { padding: 5px 10px; font-size: 0.75rem; }
.danger { color: var(--red); }
.note { margin-top: 12px; font-size: 0.78rem; }
.muted { color: var(--txt-3); font-size: 0.8rem; }
@media (max-width: 900px) { .row { flex-direction: column; align-items: flex-start; } }
</style>
<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'

interface RuleRow {
  id: string
  name: string
  trigger: 'balance_below' | 'balance_above' | 'budget_percent_exceeded' | 'due_date_within_days'
  params?: Record<string, unknown> | null
  action?: string
  active?: boolean
  cooldown_minutes?: number
}

interface NotificationRow {
  id: string
  title: string
  message: string
  level: 'info' | 'warning' | 'danger'
  read?: boolean
  created_at?: string | null
}

const router = useRouter()
const rules = ref<RuleRow[]>([])
const notifications = ref<NotificationRow[]>([])
const error = ref<string | null>(null)
const busy = ref(false)
const runSummary = ref<{ evaluated: number; triggered: number; cooldown: number; no_trigger: number } | null>(null)

// Enums réels du backend : AutomationRule::TRIGGERS (+ params lus par AutomationService).
const TRIGGER_LABELS: Record<string, string> = {
  balance_below: 'Solde sous seuil',
  balance_above: 'Solde au-dessus du seuil',
  budget_percent_exceeded: 'Budget à un seuil de consommation',
  due_date_within_days: 'Échéance proche',
}

const form = ref({
  name: '',
  trigger: 'balance_below' as RuleRow['trigger'],
  threshold: '100',
  account_type: '',
  percent: '90',
  min_alert: 'depassé',
  days: '3',
  cooldown_minutes: '1440',
})

async function load(): Promise<void> {
  error.value = null
  try {
    const [rRes, nRes] = await Promise.all([
      api.get<unknown>('/automations'),
      api.get<unknown>('/notifications'),
    ])
    rules.value = asList<RuleRow>(rRes)
    notifications.value = asList<NotificationRow>(nRes)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  busy.value = true
  error.value = null
  try {
    // Params façonnés selon le déclencheur — exactement ce que lit AutomationService.
    const params: Record<string, unknown> = {}
    if (form.value.trigger === 'balance_below' || form.value.trigger === 'balance_above') {
      params.threshold = Number(form.value.threshold)
      if (form.value.account_type) params.account_type = form.value.account_type
    } else if (form.value.trigger === 'budget_percent_exceeded') {
      params.percent = Number(form.value.percent)
      params.min_alert = form.value.min_alert
    } else {
      params.days = Number(form.value.days)
    }

    await api.post('/automations', {
      name: form.value.name,
      trigger: form.value.trigger,
      params,
      action: 'notify', // seule action autorisée par le backend (validate in:notify)
      cooldown_minutes: Number(form.value.cooldown_minutes),
      active: true,
    })
    form.value.name = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création impossible'
  } finally {
    busy.value = false
  }
}

async function toggleActive(rule: RuleRow): Promise<void> {
  busy.value = true
  error.value = null
  try {
    await api.patch(`/automations/${rule.id}`, { active: !rule.active })
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Modification refusée'
    await load()
  } finally {
    busy.value = false
  }
}

async function runNow(rule: RuleRow): Promise<void> {
  busy.value = true
  error.value = null
  runSummary.value = null
  try {
    const res = await api.post<{ data: { rule: string; summary: { evaluated: number; triggered: number; cooldown: number; no_trigger: number } } }>(
      `/automations/${rule.id}/run`,
    )
    runSummary.value = res.data.summary
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Exécution impossible'
  } finally {
    busy.value = false
  }
}

async function markRead(notification: NotificationRow): Promise<void> {
  try {
    await api.post(`/notifications/${notification.id}/read`)
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Marquage impossible'
  }
}

const unreadCount = ref(0)
function refreshUnread(): void {
  unreadCount.value = notifications.value.filter((n) => !n.read).length
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void load().then(refreshUnread)
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Automatisations & notifications</h1>
    <p class="sub">Déclencheurs évalués côté serveur avec cooldown anti-spam — notifications internes du foyer uniquement, jamais d'envoi externe.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>
    <p v-if="runSummary" class="muted note">
      Dernier lancement : {{ runSummary.evaluated }} règle(s) évaluée(s), {{ runSummary.triggered }} déclenchée(s),
      {{ runSummary.cooldown }} en cooldown, {{ runSummary.no_trigger }} sans déclenchement.
    </p>

    <section class="grid">
      <div class="card">
        <h3>Nouvelle règle</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Alerte solde)" required />
          <select v-model="form.trigger" class="input">
            <option v-for="(label, key) in TRIGGER_LABELS" :key="key" :value="key">{{ label }}</option>
          </select>

          <template v-if="form.trigger === 'balance_below' || form.trigger === 'balance_above'">
            <input v-model="form.threshold" type="number" step="0.01" min="0" class="input" placeholder="Seuil (€)" required />
            <select v-model="form.account_type" class="input">
              <option value="">Tous les comptes</option>
              <option value="courant">Compte courant</option>
              <option value="epargne">Épargne</option>
              <option value="espece">Espèces</option>
              <option value="carte">Carte</option>
              <option value="credit">Crédit</option>
            </select>
          </template>
          <template v-else-if="form.trigger === 'budget_percent_exceeded'">
            <input v-model="form.percent" type="number" min="1" max="100" class="input" placeholder="Seuil en % (ex : 90)" required />
            <select v-model="form.min_alert" class="input">
              <option value="depassé">Déclencher à partir de : dépassement</option>
              <option value="seuil_90">Déclencher à partir de : 90 %</option>
            </select>
          </template>
          <template v-else>
            <input v-model="form.days" type="number" min="1" max="60" class="input" placeholder="Jours avant l'échéance (ex : 3)" required />
          </template>

          <input v-model="form.cooldown_minutes" type="number" min="0" max="525600" class="input" placeholder="Cooldown (minutes — 1440 = 24 h)" required />
          <button class="btn btn-main" type="submit" :disabled="busy">Créer</button>
        </form>
      </div>

      <div class="card">
        <h3>Règles ({{ rules.length }})</h3>
        <ul class="list">
          <li v-for="rule in rules" :key="rule.id" class="row">
            <div class="row-head">
              <strong>{{ rule.name }}</strong>
              <span class="muted">{{ TRIGGER_LABELS[rule.trigger] ?? rule.trigger }} · cooldown {{ rule.cooldown_minutes ?? 1440 }} min</span>
            </div>
            <div class="controls">
              <button class="btn btn-ghost small" :disabled="busy" @click="toggleActive(rule)">
                {{ rule.active === false ? 'Réactiver' : 'Désactiver' }}
              </button>
              <button class="btn btn-main small" :disabled="busy" @click="runNow(rule)">Lancer maintenant</button>
              <span class="badge" :class="rule.active === false ? 'off' : 'on'">{{ rule.active === false ? ' inactive' : 'active' }}</span>
            </div>
          </li>
          <li v-if="rules.length === 0" class="muted">Aucune règle — créez-en une pour être alerté automatiquement.</li>
        </ul>
      </div>
    </section>

    <section class="card mt">
      <h3>Notifications ({{ unreadCount }} non lue(s) sur {{ notifications.length }})</h3>
      <ul class="list">
        <li v-for="n in notifications" :key="n.id" class="row notif" :class="n.read ? '' : 'unread'">
          <div class="row-head">
            <strong>{{ n.title }}</strong>
            <span class="badge" :class="'lv-' + n.level">{{ n.level === 'danger' ? 'Critique' : n.level === 'warning' ? 'Alerte' : 'Info' }}</span>
          </div>
          <p class="msg">{{ n.message }}</p>
          <div class="controls">
            <span class="muted">{{ n.created_at ?? '' }}</span>
            <button v-if="!n.read" class="btn btn-ghost small" @click="markRead(n)">Marquer lu</button>
          </div>
        </li>
        <li v-if="notifications.length === 0" class="muted">Aucune notification — le foyer est calme.</li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: 1fr 1.4fr; gap: 16px; align-items: start; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.card.mt { margin-top: 16px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 10px; }
.row { padding: 10px 0; border-bottom: 1px solid var(--glass-border); }
.row-head { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 6px; }
.controls { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 6px; }
.small { padding: 5px 10px; font-size: 0.75rem; }
.badge { padding: 2px 9px; border-radius: 999px; font-size: 0.7rem; border: 1px solid var(--glass-border); background: var(--glass); }
.badge.on { color: var(--green); }
.badge.off { color: var(--txt-3); }
.lv-info { color: var(--cyan); }
.lv-warning { color: var(--amber); }
.lv-danger { color: var(--red); }
.notif.unread { border-left: 3px solid var(--cyan); padding-left: 10px; }
.msg { font-size: 0.85rem; color: var(--txt-2); }
.note { margin-bottom: 12px; font-size: 0.8rem; }
.muted { color: var(--txt-3); font-size: 0.8rem; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
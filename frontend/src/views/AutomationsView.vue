<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Automatisations</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Règles d'alerte locales — solde, budget mensuel, échéances. Évaluées toutes les 15 min + à la demande.</p>
            </div>
            <button @click="toggleForm" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700">{{ showForm ? 'Fermer' : '+ Nouvelle règle' }}</button>
        </header>

        <!-- Formulaire -->
        <section v-if="showForm" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Nom de la règle *</span>
                    <input v-model="form.name" type="text" maxlength="120"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Type de déclencheur *</span>
                    <select v-model="form.trigger_type" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <option value="balance_below">Solde sous un seuil</option>
                        <option value="balance_above">Solde au-dessus d'un seuil</option>
                        <option value="budget_percent_exceeded">% des revenus du mois dépassé</option>
                        <option value="due_date_within_days">Échéances dans N jours</option>
                    </select>
                </label>
            </div>

            <!-- Paramètres selon le type -->
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <template v-if="['balance_below','balance_above'].includes(form.trigger_type)">
                    <label class="block">
                        <span class="mb-1 block text-xs font-medium text-slate-500">Seuil (€) *</span>
                        <input v-model.number="form.amount" type="number" step="0.01"
                               class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    </label>
                </template>
                <template v-if="form.trigger_type === 'budget_percent_exceeded'">
                    <label class="block">
                        <span class="mb-1 block text-xs font-medium text-slate-500">Seuil (% des revenus) *</span>
                        <input v-model.number="form.percent" type="number" min="1" max="200" step="5"
                               class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    </label>
                </template>
                <template v-if="form.trigger_type === 'due_date_within_days'">
                    <label class="block">
                        <span class="mb-1 block text-xs font-medium text-slate-500">Horizon (jours) *</span>
                        <input v-model.number="form.days" type="number" min="0" max="90" step="1"
                               class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-xs font-medium text-slate-500">Seuil (nb d'échéances) *</span>
                        <input v-model.number="form.min_count" type="number" min="1" max="50" step="1"
                               class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    </label>
                </template>
                <label class="block sm:col-span-3 max-w-xs">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Cooldown (min, anti-spam)</span>
                    <input v-model.number="form.cooldown_minutes" type="number" min="0" max="1440" step="15"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
            </div>

            <button @click="createRule" :disabled="saving" class="mt-4 rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700 disabled:opacity-50">{{ saving ? 'Enregistrement…' : 'Créer la règle' }}</button>
        </section>

        <!-- Règles -->
        <section v-if="rules.length" class="grid gap-4 lg:grid-cols-2">
            <article v-for="r in rules" :key="r.id" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-slate-900 dark:text-white">{{ r.name }}</h3>
                        <p class="mt-1 text-xs text-slate-400">{{ triggerLabel(r.trigger?.type) }} · cooldown {{ r.cooldown_minutes ?? 60 }} min</p>
                    </div>
                    <button @click="toggleRule(r.id)" :title="r.is_active ? 'Désactiver' : 'Activer'"
                            class="relative h-6 w-11 shrink-0 rounded-full transition" :class="r.is_active ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'">
                        <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :style="{ left: r.is_active ? 'calc(100% - 22px)' : '2px' }"></span>
                    </button>
                </div>
                <p class="mt-2 text-xs" :class="r.is_active ? 'text-emerald-600' : 'text-slate-400'">{{ r.is_active ? '● Active — évaluée toutes les 15 min' : '○Inactive' }}</p>
                <div class="mt-3 flex gap-2 border-t border-slate-100 pt-3 dark:border-slate-700">
                    <button @click="testNow" :disabled="testing" class="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-violet-700 disabled:opacity-50">▶ Tester tout le foyer</button>
                    <button @click="removeRule(r)" class="ml-auto rounded-lg px-2 py-1.5 text-xs font-semibold text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-950/40">🗑</button>
                </div>
            </article>
        </section>
        <p v-else class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-400 dark:border-slate-600">Aucune règle pour le moment — créez votre première automatisation.</p>

        <!-- Notifications générées -->
        <section v-if="notifications.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">🔔 Notifications des règles ({{ unread }} non lues)</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="n in notifications" :key="n.id" class="flex items-start justify-between gap-3 px-5 py-3 text-sm" :class="n.read_at ? 'opacity-60' : ''">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-100">{{ n.title }}</p>
                        <p class="text-xs text-slate-500">{{ n.body }}</p>
                        <p class="text-[11px] text-slate-400">{{ (n.created_at ?? '').slice(0, 16) }}</p>
                    </div>
                    <button v-if="!n.read_at" @click="markRead(n.id)" class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold text-violet-500 transition hover:bg-violet-50 dark:hover:bg-violet-950/40">✓ Lu</button>
                </li>
            </ul>
        </section>

        <!-- Journal -->
        <section v-if="runs.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">📒 Dernières exécutions</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="x in runs" :key="x.run_id" class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-100">{{ x.rule_name }}</p>
                        <p class="text-xs text-slate-400">{{ (x.run_at ?? '').slice(0, 16) }}<span v-if="x.context"> · {{ runContext(x.context) }}</span></p>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="runClass(x.status)">{{ runLabel(x.status) }}</span>
                </li>
            </ul>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api } from '../api/client';

interface RuleRow {
    id: number; name: string; trigger?: { type?: string; params?: Record<string, unknown> };
    is_active?: boolean | 0 | 1; cooldown_minutes?: number;
}
interface RunRow { run_id: number; rule_name: string; status: string; context?: string | object | null; run_at?: string; }
interface NotifRow { id: number; title: string; body: string; created_at?: string; read_at?: string | null; }

const showForm = ref(false); const saving = ref(false); const testing = ref(false);
const rules = ref<RuleRow[]>([]); const runs = ref<RunRow[]>([]); const notifications = ref<NotifRow[]>([]);
const error = ref(''); const success = ref('');

const form = reactive({ name: '', trigger_type: 'balance_below', amount: 100, percent: 80, days: 3, min_count: 1, cooldown_minutes: 60 });

const unread = computed(() => notifications.value.filter((n) => !n.read_at).length);

const TRIGGER_LABELS: Record<string, string> = {
    balance_below: 'Solde sous un seuil', balance_above: 'Solde au-dessus d’un seuil',
    budget_percent_exceeded: '% des revenus dépassé', due_date_within_days: 'Échéances dans N jours',
};
const triggerLabel = (t?: string) => TRIGGER_LABELS[t ?? ''] ?? t;
const runLabel = (s: string) => ({ triggered: '⚡ Déclenchée', skipped: 'Ignorée', failed: 'Échec' }[s] ?? s);
const runClass = (s: string) => s === 'triggered' ? 'bg-violet-100 text-violet-700 dark:bg-violet-950/40'
    : s === 'failed' ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/40'
    : 'bg-slate-100 text-slate-600 dark:bg-slate-700';

function runContext(c?: RunRow['context']): string {
    if (!c) return '';
    const obj = typeof c === 'string' ? JSON.parse(c) : c;
    const keys = Object.entries(obj).filter(([k]) => !['reason'].includes(k));
    return keys.map(([k, v]) => `${k}=${v}`).join(' · ');
}

async function load() {
    error.value = '';
    try {
        const [aR, nR] = await Promise.all([
            api<{ rules?: RuleRow[]; recent_runs?: RunRow[] }>('/automations'),
            api<{ notifications?: NotifRow[] }>('/automations/notifications'),
        ]);
        rules.value = aR.rules ?? [];
        runs.value = aR.recent_runs ?? [];
        notifications.value = nR.notifications ?? [];
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

function toggleForm() { showForm.value = !showForm.value; error.value = ''; success.value = ''; }

function buildTrigger(): Record<string, unknown> {
    const p: Record<string, unknown> = {};
    switch (form.trigger_type) {
        case 'balance_below': case 'balance_above': p.amount = form.amount; break;
        case 'budget_percent_exceeded': p.percent = form.percent; break;
        case 'due_date_within_days': p.days = form.days; p.min_count = form.min_count; break;
    }
    return { type: form.trigger_type, params: p };
}

async function createRule() {
    saving.value = true; error.value = ''; success.value = '';
    try {
        await api('/automations', { method: 'POST', body: { name: form.name, trigger: buildTrigger(), cooldown_minutes: form.cooldown_minutes } });
        showForm.value = false; form.name = '';
        success.value = 'Règle créée ✓ — évaluée toutes les 15 minutes.';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Création impossible.'; }
    finally { saving.value = false; }
}

async function toggleRule(id: number) {
    try { await api(`/automations/${id}/toggle`, { method: 'PATCH', body: {} }); success.value = 'Statut mis à jour.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Mise à jour impossible.'; }
}

async function testNow() {
    testing.value = true; error.value = ''; success.value = '';
    try {
        const r = await api<{ message: string }>('/automations/run-now', { method: 'POST', body: {} });
        success.value = r.message;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Test impossible.'; }
    finally { testing.value = false; }
}

async function removeRule(r: RuleRow) {
    if (!window.confirm(`Supprimer la règle « ${r.name} » ?`)) return;
    try { await api(`/automations/${r.id}`, { method: 'DELETE' }); success.value = 'Règle supprimée.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

async function markRead(id: number) {
    try { await api(`/automations/notifications/${id}/read`, { method: 'POST', body: {} }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Marquage impossible.'; }
}

onMounted(load);
</script>

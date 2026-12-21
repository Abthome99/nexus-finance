<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Épargne</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Objectifs d'épargne et progression réelle — chaque versement est tracé.</p>
            </div>
            <button @click="toggleForm" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700">
                {{ showForm ? 'Fermer' : '+ Nouvel objectif' }}
            </button>
        </header>

        <!-- Bandeau de synthèse -->
        <section class="grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Total épargné</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(summary.total_saved ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-violet-200 bg-violet-50/60 p-5 dark:border-violet-900">
                <p class="text-xs uppercase tracking-wide text-violet-500">Épargne de ce mois</p>
                <p class="mt-1 text-2xl font-bold text-violet-700 dark:text-violet-300">{{ fmtEUR(summary.this_month_total ?? 0) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Objectifs en cours</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ summary.goals_open ?? 0 }}<span class="text-sm font-normal text-slate-400"> / {{ summary.goals_count ?? 0 }}</span></p>
            </div>
        </section>

        <!-- Formulaire de création -->
        <section v-if="showForm" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Nom de l'objectif *</span>
                    <input v-model="form.name" type="text" maxlength="120" placeholder="Ex : Vacation d'été"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Montant cible (€) *</span>
                    <input v-model="form.target_amount" type="number" min="0.01" step="0.01" placeholder="Ex : 5000"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Échéance cible (facultatif)</span>
                    <input v-model="form.deadline" type="date"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <div class="flex items-end gap-2">
                    <button @click="createGoal" :disabled="saving" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700 disabled:opacity-50">{{ saving ? 'Enregistrement…' : 'Créer l’objectif' }}</button>
                </div>
            </div>
        </section>

        <!-- Objectifs -->
        <section v-if="goals.length" class="grid gap-4 lg:grid-cols-2">
            <article v-for="g in goals" :key="g.id" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-slate-900 dark:text-white">{{ g.name }}</h3>
                        <p class="mt-0.5 text-xs text-slate-400">
                            {{ fmtEUR(g.saved) }} / {{ fmtEUR(g.target_amount) }} · {{ g.contributions_count }} versement(s)
                        </p>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="statusClass(g.status)">{{ statusLabel(g.status) }}</span>
                </div>

                <!-- Barre de progression -->
                <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-900">
                    <div class="h-full rounded-full transition-all" :style="{ width: Math.min(100, g.pct) + '%', background: 'linear-gradient(90deg,#22d3ee,#8b5cf6)' }"></div>
                </div>
                <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500">
                    <span class="font-bold" :class="g.pct >= 100 ? 'text-emerald-600' : 'text-violet-600'">{{ g.pct }} %</span>
                    <span>Reste {{ fmtEUR(g.remaining) }}</span>
                    <span v-if="g.avg_monthly && Number(g.avg_monthly) > 0">Rythme {{ fmtEUR(g.avg_monthly) }}/mois</span>
                    <span v-if="g.estimated_date" :class="g.on_track === false ? 'text-rose-500' : 'text-emerald-600'">
                        Atteinte estimée {{ g.estimated_date }}{{ g.deadline ? (g.on_track ? ' ✓ (avant l’échéance)' : ' ⚠ (après l’échéance)') : '' }}
                    </span>
                </p>

                <!-- Versement rapide -->
                <div class="mt-3 flex items-center gap-2">
                    <input v-model="contrib[g.id].amount" type="number" min="0.01" step="0.01" placeholder="Montant €"
                           class="w-28 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <input v-model="contrib[g.id].date" type="date"
                           class="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <button @click="addContribution(g)" :disabled="busy === g.id" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-50">+ Ajouter</button>
                </div>

                <!-- Actions -->
                <div class="mt-3 flex items-center gap-2 border-t border-slate-100 pt-3 dark:border-slate-700">
                    <select v-model="contrib[g.id].nextStatus" @change="updateStatus(g)" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-900">
                        <option value="open">En cours</option>
                        <option value="paused">En pause</option>
                        <option value="completed">Terminé</option>
                        <option value="cancelled">Annulé</option>
                    </select>
                    <button @click="removeGoal(g)" class="ml-auto rounded-lg px-2 py-1 text-xs font-semibold text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-950/40">🗑 Supprimer</button>
                </div>
            </article>
        </section>
        <p v-else class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-400 dark:border-slate-600">
            Aucun objectif d'épargne pour le moment — créez votre premier objectif ci-dessus.
        </p>

        <!-- Derniers versements -->
        <section v-if="recent.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">🪙 Derniers versements</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="c in recent" :key="c.id" class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-100">{{ c.goal_name }}</p>
                        <p class="text-xs text-slate-400">{{ c.date }}<span v-if="c.description"> · {{ c.description }}</span></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-bold text-emerald-600">+{{ fmtEUR(c.amount) }}</span>
                        <button @click="removeContribution(c.id)" class="rounded-lg px-2 py-1 text-xs font-semibold text-slate-400 transition hover:bg-slate-50 dark:hover:bg-slate-900">✕</button>
                    </div>
                </li>
            </ul>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface GoalRow {
    id: string; name: string; status: string; currency: string;
    target_amount: string; saved: string; pct: number; remaining: string;
    contributions_count: number; avg_monthly: string | null;
    months_to_target: number | null; estimated_date: string | null; on_track: boolean | null;
    deadline: string | null; notes: string | null;
}
interface Summary {
    total_saved?: string; this_month_total?: string; goals_count?: number; goals_open?: number;
}
interface RecentRow { id: number; goal_name: string; date: string; amount: string; description: string | null; }

const today = new Date().toISOString().slice(0, 10);
const summary = ref<Summary>({});
const goals = ref<GoalRow[]>([]);
const recent = ref<RecentRow[]>([]);
const showForm = ref(false);
const saving = ref(false);
const busy = ref<string | null>(null);
const error = ref(''); const success = ref('');

const form = reactive({ name: '', target_amount: '', deadline: '' });
const contrib = reactive<Record<string, { amount: string; date: string; nextStatus: string }>>({});

function ensureContrib(g: GoalRow) {
    if (!contrib[g.id]) contrib[g.id] = { amount: '', date: today, nextStatus: g.status };
}

const statusClass = (s: string) => ({
    open: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40',
    paused: 'bg-amber-100 text-amber-700 dark:bg-amber-950/40',
    completed: 'bg-violet-100 text-violet-700 dark:bg-violet-950/40',
}[s] ?? 'bg-slate-100 text-slate-600 dark:bg-slate-700');
const statusLabel = (s: string) => ({ open: 'En cours', paused: 'En pause', completed: 'Terminé 🎉', cancelled: 'Annulé' }[s] ?? s);

function toggleForm() { showForm.value = !showForm.value; error.value = ''; success.value = ''; }

async function load() {
    error.value = '';
    try {
        const [sumRaw, recRaw] = await Promise.all([
            api<unknown>('/savings/summary'),
            api<unknown>('/savings/contributions?limit=10'),
        ]);
        summary.value = (sumRaw as Summary) ?? {};
        recent.value = ((recRaw as { contributions?: RecentRow[] })?.contributions ?? []);

        const sum = await api<{ goals?: GoalRow[] }>('/savings');
        goals.value = sum.goals ?? [];
        for (const g of goals.value) ensureContrib(g);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function createGoal() {
    saving.value = true; error.value = ''; success.value = '';
    try {
        await api('/savings', { method: 'POST', body: {
            name: form.name, target_amount: form.target_amount,
            deadline: form.deadline || null,
        } });
        showForm.value = false; form.name = ''; form.target_amount = ''; form.deadline = '';
        success.value = 'Objectif créé ✓';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Création impossible.';
    } finally { saving.value = false; }
}

async function addContribution(g: GoalRow) {
    const c = contrib[g.id];
    if (!c || !c.amount || Number(c.amount) <= 0) { error.value = 'Indiquez un montant de versement supérieur à 0.'; return; }
    busy.value = g.id; error.value = ''; success.value = '';
    try {
        const r = await api<{ goal_completed?: boolean }>(`/savings/${g.id}/contributions`, { method: 'POST', body: {
            amount: c.amount, date: c.date || today,
        } });
        success.value = `Versement ajouté ✓${r.goal_completed ? ' — objectif atteint 🎉' : ''}`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Versement impossible.';
    } finally { busy.value = null; }
}

async function updateStatus(g: GoalRow) {
    const c = contrib[g.id]; if (!c) return;
    try {
        await api(`/savings/${g.id}`, { method: 'PUT', body: { status: c.nextStatus } });
        success.value = 'Statut mis à jour.'; await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Mise à jour impossible.'; }
}

async function removeGoal(g: GoalRow) {
    if (!window.confirm(`Supprimer « ${g.name} » et tous ses versements ?`)) return;
    try {
        await api(`/savings/${g.id}`, { method: 'DELETE' });
        success.value = 'Objectif supprimé.'; await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

async function removeContribution(id: number) {
    if (!window.confirm('Supprimer ce versement ?')) return;
    try {
        await api(`/savings/contributions/${id}`, { method: 'DELETE' });
        success.value = 'Versement supprimé.'; await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

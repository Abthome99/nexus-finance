<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Projets</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Budget prévisionnel vs réel, tâches et jalons — chaque dépense est rattachée à son projet.</p>
            </div>
            <button @click="toggleForm" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700">{{ showForm ? 'Fermer' : '+ Nouveau projet' }}</button>
        </header>

        <!-- Stats -->
        <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase text-slate-400">En cours</p>
                <p class="mt-1 text-xl font-bold text-violet-600">{{ stats.in_progress ?? 0 }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase text-slate-400">Planifiés</p>
                <p class="mt-1 text-xl font-bold text-cyan-600">{{ stats.planned ?? 0 }}</p>
            </div>
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-900">
                <p class="text-xs uppercase text-emerald-500">Terminés</p>
                <p class="mt-1 text-xl font-bold text-emerald-600">{{ stats.done ?? 0 }}</p>
            </div>
            <div class="rounded-2xl border p-4" :class="Number(stats.overdue ?? 0) > 0 ? 'border-rose-200 bg-rose-50/60 dark:border-rose-900' : 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800'">
                <p class="text-xs uppercase text-slate-400">En retard</p>
                <p class="mt-1 text-xl font-bold" :class="Number(stats.overdue ?? 0) > 0 ? 'text-rose-600' : 'text-slate-500'">{{ stats.overdue ?? 0 }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase text-slate-400">Budget / dépensé</p>
                <p class="mt-1 text-sm font-bold text-slate-900 dark:text-white">{{ fmtEUR(Number(stats.budget_total ?? 0)) }} <span class="text-xs font-normal text-slate-400">→ {{ fmtEUR(Number(stats.spent_total ?? 0)) }}</span></p>
            </div>
        </section>

        <!-- Formulaire création -->
        <section v-if="showForm" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Nom *</span>
                    <input v-model="form.name" type="text" maxlength="120" placeholder="Ex : Rénovation cuisine"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Type</span>
                    <select v-model="form.type" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <option value="personal">Personnel</option><option value="family">Famille</option>
                        <option value="professional">Professionnel</option><option value="real_estate">Immobilier</option>
                        <option value="travel">Voyage</option><option value="purchase">Achat</option><option value="savings">Épargne</option>
                    </select></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Priorité</span>
                    <select v-model="form.priority" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <option value="low">Basse</option><option value="normal">Normale</option><option value="high">Haute</option>
                    </select></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Début</span>
                    <input v-model="form.start_date" type="date" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Fin</span>
                    <input v-model="form.end_date" type="date" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Budget total (€)</span>
                    <input v-model="form.budget_total" type="number" min="0" step="100"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
                <label><span class="mb-1 block text-xs font-medium text-slate-500">Couleur</span>
                    <input v-model="form.color" type="color" class="h-10 w-full rounded-lg border border-slate-200 dark:border-slate-700"></label>
                <div class="flex items-end">
                    <button :disabled="saving" @click="createProject" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700 disabled:opacity-50">{{ saving ? 'Création…' : 'Créer le projet' }}</button>
                </div>
            </div>
        </section>

        <!-- Liste des projets -->
        <section v-if="projects.length" class="grid gap-4 lg:grid-cols-2">
            <article v-for="p in projects" :key="p.id" @click="select(p)" class="cursor-pointer rounded-2xl border bg-white p-5 transition hover:shadow-md dark:bg-slate-800"
                     :style="{ borderColor: selected?.id === p.id ? p.color : undefined }" :class="selected?.id === p.id ? 'ring-2 ring-offset-1' : ''">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="h-3 w-3 shrink-0 rounded-full" :style="{ background: p.color }"></span>
                        <div>
                            <h3 class="font-bold text-slate-900 dark:text-white">{{ p.name }}</h3>
                            <p class="text-xs text-slate-400">{{ typeLabel(p.type) }} · {{ p.tasks_done }}/{{ p.tasks_total }} tâches</p>
                        </div>
                    </div>
                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="statusClass(p.status)">{{ statusLabel(p.status) }}</span>
                </div>
                <div v-if="p.budget_total" class="mt-3">
                    <div class="flex justify-between text-xs"><span class="text-slate-500">Dépensé / budget</span><span class="font-bold" :class="(p.pct_budget ?? 0) >= 100 ? 'text-rose-600' : 'text-emerald-600'">{{ fmtEUR(p.spent) }} / {{ fmtEUR(p.budget_total) }}</span></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-900">
                        <div class="h-full transition-all" :style="{ width: Math.min(100, p.pct_budget ?? 0) + '%', background: (p.pct_budget ?? 0) >= 100 ? '#e11d48' : 'linear-gradient(90deg,#22d3ee,#8b5cf6)' }"></div>
                    </div>
                </div>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 text-xs text-slate-500">
                    <span v-if="p.tasks_total">Progression tâches {{ p.tasks_pct }} %</span>
                    <span v-if="p.end_date" :class="p.overdue ? 'font-bold text-rose-600' : ''">{{ p.overdue ? '⚠ Échéance dépassée (' + p.end_date + ')' : 'Fin prévue ' + p.end_date }}</span>
                    <button @click.stop="removeProject(p)" class="ml-auto rounded-lg px-1.5 py-0.5 text-xs font-semibold text-rose-400 transition hover:bg-rose-50 dark:hover:bg-rose-950/40">🗑</button>
                </div>
            </article>
        </section>
        <p v-else class="rounded-2xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-400 dark:border-slate-600">Aucun projet — créez votre premier projet ci-dessus.</p>

        <!-- Détail projet sélectionné : tâches + dépenses -->
        <section v-if="selected" class="space-y-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">✅ Tâches & jalons — {{ selected.name }}</h2>
                    <select v-model="selectedStatus" @change="updateStatus(selected!)" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-900">
                        <option value="planned">Planifié</option><option value="in_progress">En cours</option>
                        <option value="done">Terminé</option><option value="archived">Archivé</option><option value="cancelled">Annulé</option>
                    </select>
                </div>
                <form @submit.prevent="addTask" class="mb-3 flex flex-wrap gap-2">
                    <input v-model="taskForm.title" type="text" maxlength="200" placeholder="Nouvelle tâche…"
                           class="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <input v-model="taskForm.due_date" type="date" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                    <label class="flex items-center gap-1.5 text-xs text-slate-500"><input v-model="taskForm.is_milestone" type="checkbox">Jalon</label>
                    <button type="submit" class="rounded-lg bg-violet-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-violet-700">＋ Ajouter</button>
                </form>
                <ul v-if="selectedTasks.length" class="space-y-1.5">
                    <li v-for="t in selectedTasks" :key="t.id" class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-slate-50 dark:hover:bg-slate-900/40">
                        <input type="checkbox" :checked="!!t.completed_at" @change="toggleTask(t)" class="h-4 w-4 accent-violet-600">
                        <span class="flex-1 text-sm" :class="t.completed_at ? 'text-slate-400 line-through' : 'text-slate-800 dark:text-slate-200'">
                            {{ t.is_milestone ? '🚩 ' : '' }}{{ t.title }}
                        </span>
                        <span v-if="t.due_date" class="text-xs text-slate-400">{{ t.due_date }}</span>
                        <button @click="removeTask(t.id)" class="rounded-lg px-1.5 text-xs text-slate-300 transition hover:text-rose-500">✕</button>
                    </li>
                </ul>
                <p v-else class="py-3 text-center text-sm text-slate-400">Aucune tâche pour ce projet.</p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <h2 class="mb-3 text-lg font-bold text-slate-900 dark:text-white">💶 Dépenses rattachées ({{ expenses.total ?? '0,00' }} €)</h2>
                <ul v-if="expenses.list.length" class="space-y-1.5">
                    <li v-for="e in expenses.list" :key="e.id" class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 text-sm hover:bg-slate-50 dark:hover:bg-slate-900/40">
                        <div><p class="text-slate-800 dark:text-slate-200">{{ e.description || 'Dépense' }}</p><p class="text-xs text-slate-400">{{ e.date }} · {{ e.type === 'expense' ? 'Dépense' : 'Revenu/financement' }}</p></div>
                        <div class="flex items-center gap-3"><span class="font-bold text-slate-900 dark:text-white">{{ fmtEUR(e.amount) }}</span><button @click="detach(e.id)" class="rounded-lg px-1.5 text-xs text-slate-300 transition hover:text-rose-500">✕</button></div>
                    </li>
                </ul>
                <p v-else class="py-2 text-sm text-slate-400">Aucune dépense rattachée.</p>
                <form @submit.prevent="attach" class="mt-3 flex gap-2 border-t border-slate-100 pt-3 dark:border-slate-700">
                    <select v-model="attachTxId" class="flex-1 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <option value="">— Choisir une transaction disponible —</option>
                        <option v-for="c in attachCandidates" :key="c.id" :value="String(c.id)">{{ c.date }} · {{ c.description || 'Transaction' }} · {{ fmtEUR(c.amount) }}</option>
                    </select>
                    <button type="submit" :disabled="!attachTxId" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-40">Rattacher</button>
                </form>
            </div>

            <p class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-xs text-slate-400 dark:border-slate-600">
                🛠 Phase 2 (roadmap, conforme à votre spec) : Gantt, documents/justificatifs, simulations de scénarios, assistant IA local, collaboration foyer — chaque dépense et tâche est déjà tracée pour les supporter.
            </p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface ProjRow {
    id: string; name: string; notes?: string | null; type: string; status: string; priority: string;
    start_date?: string | null; end_date?: string | null; overdue?: boolean;
    budget_total?: string | null; spent: string; pct_budget?: number | null; remaining?: string | null;
    color: string; tasks_done: number; tasks_total: number; tasks_pct: number;
}
interface TaskRow { id: number; project_id: string; title: string; due_date?: string | null; is_milestone: boolean; completed_at?: string | null; sort_order: number; }
interface ExpRow { id: number; date: string; type: string; amount: string; description?: string | null; }

const stats = ref<Record<string, unknown>>({});
const projects = ref<ProjRow[]>([]);
const selected = ref<ProjRow | null>(null);
const selectedTasks = ref<TaskRow[]>([]);
const expenses = reactive<{ list: ExpRow[]; total?: string }>({ list: [] });
const attachCandidates = ref<Array<{ id: number; date: string; description?: string | null; amount: string; type: string; project_id?: unknown }>>([]);
const attachTxId = ref('');
const selectedStatus = ref('planned');
const showForm = ref(false);
const saving = ref(false);
const error = ref('');

const form = reactive({ name: '', type: 'personal', priority: 'normal', start_date: '', end_date: '', budget_total: '', color: '#8b5cf6' });
const taskForm = reactive({ title: '', due_date: '', is_milestone: false });

const TYPE_LABELS: Record<string, string> = { personal: 'Personnel', family: 'Famille', professional: 'Professionnel', real_estate: 'Immobilier', travel: 'Voyage', purchase: 'Achat', savings: 'Épargne' };
const statusLabel = (s: string) => ({ planned: 'Planifié', in_progress: 'En cours', done: 'Terminé', archived: 'Archivé', cancelled: 'Annulé' }[s] ?? s);
const typeLabel = (t: string) => TYPE_LABELS[t] ?? t;
const statusClass = (s: string) => ({
    in_progress: 'bg-violet-100 text-violet-700 dark:bg-violet-950/40', planned: 'bg-cyan-100 text-cyan-700 dark:bg-cyan-950/40',
    done: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40', cancelled: 'bg-slate-100 text-slate-500 dark:bg-slate-700',
}[s] ?? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40');

function toggleForm() { showForm.value = !showForm.value; error.value = ''; }

async function load() {
    error.value = '';
    try {
        const r = await api<{ stats?: Record<string, number | string>; projects?: ProjRow[] }>('/projects');
        stats.value = r.stats ?? {};
        projects.value = r.projects ?? [];
        if (selected.value) { const fresh = projects.value.find((p) => p.id === selected.value?.id); selected.value = fresh ?? null; }
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function loadUnlinked() {
    try {
        const t = await api<unknown>('/transactions?per_page=200');
        // /transactions = paginateur imbriqué {data:{current_page,data:[…]}} : dépiler les 2 niveaux.
        const inner = Array.isArray(t) ? t : ((t as { data?: unknown }).data ?? []);
        const arr = (Array.isArray(inner) ? inner : ((inner as { data?: unknown[] }).data ?? [])) as Array<{ id: number; date: string; description?: string | null; amount: string; type: string; project_id?: unknown }>;
        attachCandidates.value = arr.filter((x) => x.type === 'expense' && !x.project_id).slice(0, 50);
    } catch { attachCandidates.value = []; }
}

async function select(p: ProjRow) {
    selected.value = p; selectedStatus.value = p.status; error.value = '';
    try {
        const [tk, ex] = await Promise.all([
            api<{ tasks?: TaskRow[] }>(`/projects/${p.id}/tasks`),
            api<{ expenses?: ExpRow[]; total?: string }>(`/projects/${p.id}/expenses`),
        ]);
        selectedTasks.value = tk.tasks ?? [];
        expenses.list = ex.expenses ?? []; expenses.total = ex.total;
    } catch (e) { error.value = e instanceof Error ? e.message : 'Détail indisponible.'; }
}

async function createProject() {
    saving.value = true; error.value = '';
    try {
        await api('/projects', { method: 'POST', body: { name: form.name, type: form.type, priority: form.priority, start_date: form.start_date || null, end_date: form.end_date || null, budget_total: form.budget_total || null, color: form.color } });
        showForm.value = false; form.name = ''; form.budget_total = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Création impossible.'; }
    finally { saving.value = false; }
}

async function removeProject(p: ProjRow) {
    if (!window.confirm(`Supprimer « ${p.name} », ses tâches et dissocier ses dépenses ?`)) return;
    try { await api(`/projects/${p.id}`, { method: 'DELETE' }); if (selected.value?.id === p.id) selected.value = null; await load(); } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

async function addTask() {
    if (!selected.value || !taskForm.title.trim()) return;
    try {
        await api(`/projects/${selected.value.id}/tasks`, { method: 'POST', body: { title: taskForm.title, due_date: taskForm.due_date || null, is_milestone: taskForm.is_milestone } });
        taskForm.title = ''; taskForm.due_date = ''; taskForm.is_milestone = false;
        await select(selected.value);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Ajout de tâche impossible.'; }
}

async function toggleTask(t: TaskRow) {
    try { await api(`/projects/tasks/${t.id}`, { method: 'PUT', body: { completed: !t.completed_at } }); if (selected.value) await select(selected.value); await load(); } catch (e) { error.value = e instanceof Error ? e.message : 'Action impossible.'; }
}

async function removeTask(id: number) {
    try { await api(`/projects/tasks/${id}`, { method: 'DELETE' }); if (selected.value) await select(selected.value); await load(); } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

async function updateStatus(p: ProjRow) {
    try { await api(`/projects/${p.id}`, { method: 'PUT', body: { status: selectedStatus.value } }); await load(); } catch (e) { error.value = e instanceof Error ? e.message : 'Mise à jour impossible.'; }
}

async function attach() {
    if (!selected.value || !attachTxId.value) return;
    try {
        await api(`/projects/${selected.value.id}/expenses/attach`, { method: 'POST', body: { transaction_id: Number(attachTxId.value) } });
        attachTxId.value = '';
        await select(selected.value); await load(); await loadUnlinked();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Rattachement impossible.'; }
}

async function detach(txId: number) {
    if (!selected.value) return;
    try { await api(`/projects/${selected.value.id}/expenses/detach`, { method: 'POST', body: { transaction_id: txId } }); await select(selected.value); await load(); await loadUnlinked(); } catch (e) { error.value = e instanceof Error ? e.message : 'Détachement impossible.'; }
}

onMounted(() => { load(); loadUnlinked(); });
</script>

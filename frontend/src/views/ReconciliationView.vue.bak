<template>
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">📅 Calendrier des échéances</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Prélèvements, renouvellements et fins d’essai — couleurs par statut, filtres multiples.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button @click="runReconciliation" :disabled="reconBusy" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-emerald-500 disabled:opacity-50">{{ reconBusy ? '⟳ Rapprochement…' : '🤖 Lancer le rapprochement' }}</button>
                <button @click="runAlerts" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-bold text-white transition hover:bg-amber-600">🔔 Vérifier les alertes</button>
            </div>
        </header>

        <!-- Rapprochement : résultat du dernier run + correspondances probables à confirmer -->
        <section v-if="reconResult || pendingList.length" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 dark:border-emerald-800/60">
            <p v-if="reconResult && !pendingList.length" class="text-sm font-semibold text-emerald-700 dark:text-emerald-300">
                ✅ Rapprochement terminé — {{ reconResult.auto_matched }} échéance(s) marquée(s) payée(s) automatiquement.
            </p>
            <template v-if="pendingList.length">
                <p class="mb-2 text-sm font-bold text-amber-600 dark:text-amber-400">🔎 Correspondances probables à confirmer (montant et dates concordent, mots-clés absents) :</p>
                <ul class="space-y-2">
                    <li v-for="p in pendingList" :key="p.id" class="flex flex-wrap items-center gap-3 rounded-xl border border-white/10 bg-white/[.05] px-3 py-2">
                        <span class="min-w-0 flex-1 truncate text-xs text-slate-600 dark:text-slate-300">Échéance #{{ p.occurrence_id }} · score {{ Number(p.score).toFixed(1) }} · écart {{ Number(p.amount_diff ?? 0).toFixed(2) }} €</span>
                        <button @click="confirmPending(p.id)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-500">✓ Confirmer le paiement</button>
                        <button @click="rejectPending(p.id)" class="rounded-lg border border-rose-400/60 px-3 py-1.5 text-xs font-semibold text-rose-500 transition hover:bg-rose-500/10">✖ Rejeter</button>
                    </li>
                </ul>
            </template>
        </section>

        <!-- Barre d’outils : vue + filtres -->
        <section class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="flex rounded-lg border border-slate-200 p-1 dark:border-slate-600">
                <button v-for="v in ['Mois','Semaine','Liste']" :key="v" @click="view = v"
                    class="rounded-md px-4 py-1.5 text-sm font-semibold transition"
                    :class="view === v ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-700'">{{ v }}</button>
            </div>
            <select v-model="filters.status" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-800">
                <option value="">Tous statuts</option>
                <option value="planned">Prévu</option><option value="overdue">En retard</option>
                <option value="pending">En attente</option><option value="paid">Payé</option>
                <option value="cancelled">Annulé</option><option value="disputed">Contesté</option>
            </select>
            <select v-model="filters.kind" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-800">
                <option value="">Tous types</option><option value="charge">Charge fixe</option><option value="subscription">Abonnement</option>
            </select>
            <select v-model="filters.accountId" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-800">
                <option value="">Tous comptes</option>
                <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
            </select>
            <select v-model="filters.categoryId" class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-800">
                <option value="">Toutes catégories</option>
                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
            <input v-model="filters.search" type="search" placeholder="Rechercher un service…"
                class="flex-1 rounded-lg border border-slate-200 px-3 py-1.5 text-sm dark:border-slate-600 dark:bg-slate-800">
            <span class="text-xs text-slate-400">{{ filtered.length }} échéance(s)</span>
        </section>

        <!-- ===== VUE MOIS ===== -->
        <section v-if="view === 'Mois'" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-3 flex items-center justify-between">
                <button @click="shiftMonth(-1)" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700">←</button>
                <h2 class="text-lg font-bold capitalize text-slate-900 dark:text-white">{{ monthLabel }}</h2>
                <div class="flex gap-2">
                    <button @click="goToday" class="rounded-lg px-3 py-1 text-sm font-semibold text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/40">Aujourd’hui</button>
                    <button @click="shiftMonth(1)" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700">→</button>
                </div>
            </div>
            <div class="grid grid-cols-7 gap-1 text-center text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                <span v-for="d in ['Lun','Mar','Mer','Jeu','Ven','Sam','Dim']" :key="d">{{ d }}</span>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <div v-for="cell in monthCells" :key="cell.key"
                    class="min-h-[92px] rounded-lg p-1.5 transition"
                    :class="cell.inMonth ? 'bg-slate-50 dark:bg-slate-900/60' : 'bg-transparent opacity-40'">
                    <p class="mb-1 text-right text-xs font-bold" :class="cell.isToday ? 'text-indigo-600 dark:text-indigo-300' : 'text-slate-500'">{{ cell.day }}</p>
                    <div v-for="occ in cell.occurrences.slice(0, 3)" :key="occ.id" @click="selectOccurrence(occ)"
                        class="mb-1 cursor-pointer truncate rounded-md px-1.5 py-0.5 text-[11px] font-semibold transition hover:opacity-80"
                        :style="{ backgroundColor: statusColor(occ).bg, color: statusColor(occ).fg }" :title="occ.subscription?.name">
                        {{ occ.subscription?.name }} · {{ money(occ.amount) }}
                    </div>
                    <p v-if="cell.occurrences.length > 3" class="text-[10px] font-semibold text-slate-400">+{{ cell.occurrences.length - 3 }} autre(s)</p>
                </div>
            </div>
        </section>

        <!-- ===== VUE SEMAINE ===== -->
        <section v-else-if="view === 'Semaine'" class="space-y-2">
            <div class="flex items-center justify-between rounded-2xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-800">
                <button @click="shiftWeek(-1)" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700">← semaine</button>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Semaine du {{ weekStart }}</h2>
                <button @click="shiftWeek(1)" class="rounded-lg px-3 py-1 text-sm font-bold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700">semaine →</button>
            </div>
            <article v-for="day in weekDays" :key="day.date" class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-800">
                <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-400">{{ day.label }}</h3>
                <div v-for="occ in day.occurrences" :key="occ.id" class="flex flex-wrap items-center gap-2 border-t border-slate-100 py-1.5 first:border-t-0 dark:border-slate-700">
                    <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: statusColor(occ).fg }"></span>
                    <strong class="min-w-0 flex-1 truncate text-sm text-slate-800 dark:text-slate-100">{{ occ.subscription?.name }}</strong>
                    <span class="text-xs text-slate-500">{{ occ.subscription?.kind === 'charge' ? 'Charge fixe' : 'Abonnement' }} · {{ occ.subscription?.account?.name ?? 'compte —' }}</span>
                    <strong class="text-sm font-bold" :style="{ color: statusColor(occ).fg }">{{ money(occ.amount) }}</strong>
                    <button @click="selectOccurrence(occ)" class="rounded-md border border-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300">Actions ▾</button>
                </div>
                <p v-if="!day.occurrences.length" class="text-xs text-slate-400">Aucune échéance.</p>
            </article>
        </section>

        <!-- ===== VUE LISTE ===== -->
        <section v-else class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <table class="w-full text-sm">
                <thead class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400 dark:border-slate-700">
                    <tr><th class="px-4 py-3">Échéance</th><th class="px-4 py-3">Service</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Montant</th><th class="px-4 py-3">Statut</th><th class="px-4 py-3 text-right">Actions</th></tr>
                </thead>
                <tbody>
                    <tr v-for="occ in filtered" :key="occ.id" class="border-b border-slate-50 transition hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-900/40">
                        <td class="whitespace-nowrap px-4 py-2.5 text-slate-600 dark:text-slate-300">{{ occ.due_date }}</td>
                        <td class="px-4 py-2.5 font-semibold text-slate-800 dark:text-slate-100">{{ occ.subscription?.name }}<span v-if="occ.subscription?.merchant?.name" class="block text-xs font-normal text-slate-400">{{ occ.subscription.merchant.name }}</span></td>
                        <td class="px-4 py-2.5 text-xs text-slate-500">{{ occ.subscription?.kind === 'charge' ? 'Charge fixe' : 'Abonnement' }}</td>
                        <td class="px-4 py-2.5 font-bold" :style="{ color: statusColor(occ).fg }">{{ money(occ.amount) }}</td>
                        <td class="px-4 py-2.5"><span class="rounded-full px-2 py-0.5 text-[11px] font-bold" :style="{ backgroundColor: statusColor(occ).bg, color: statusColor(occ).fg }">{{ occ.status_label }}</span></td>
                        <td class="px-4 py-2.5 text-right"><button @click="selectOccurrence(occ)" class="rounded-md border border-slate-200 px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300">Actions ▾</button></td>
                    </tr>
                    <tr v-if="!filtered.length"><td colspan="6" class="px-4 py-8 text-center text-sm text-slate-400">Aucune échéance ne correspond aux filtres.</td></tr>
                </tbody>
            </table>
        </section>

        <!-- Panneau d’action sur l’échéance sélectionnée -->
        <section v-if="selected" class="rounded-2xl border border-indigo-200 bg-indigo-50/60 p-5 dark:border-indigo-900 dark:bg-indigo-950/30">
            <h3 class="mb-1 font-bold text-slate-900 dark:text-white">{{ selected.subscription?.name }}</h3>
            <p class="mb-3 text-sm text-indigo-900/80 dark:text-indigo-200">Échéance du {{ selected.due_date }} · {{ money(selected.amount) }} · {{ selected.status_label }}</p>
            <p v-if="selected.reconciliation?.status === 'auto_matched'" class="mb-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-500/15 px-2.5 py-1 text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                🤖 Payé automatiquement — rapprochement {{ selected.reconciliation.level === 'certain' ? 'certain' : 'confirmé' }} (score {{ selected.reconciliation.score.toFixed(1) }})
            </p>
            <p v-else-if="selected.reconciliation?.status === 'pending'" class="mb-3 inline-flex items-center gap-1.5 rounded-full bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-600 dark:text-amber-400">
                🔎 Correspondance probable en attente de confirmation
            </p>
            <div class="flex flex-wrap gap-2">
                <button @click="paySelected" :disabled="selected.status === 'paid'"
                    class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40">✓ Enregistrer le paiement</button>
                <select v-model="payAccountId" class="rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800">
                    <option value="">Choisir un compte…</option>
                    <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
                <button @click="changeStatus('disputed')" :disabled="selected.status === 'paid'" class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-700 transition hover:bg-amber-50 disabled:opacity-40">⚠ Contestée</button>
                <button @click="changeStatus('cancelled')" :disabled="selected.status === 'paid'" class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700 transition hover:bg-rose-50 disabled:opacity-40">✖ Annuler</button>
                <button @click="selected = null" class="rounded-lg px-3 py-2 text-sm text-slate-500 hover:bg-white dark:hover:bg-slate-800">Fermer</button>
            </div>
        </section>

        <!-- Alertes du jour -->
        <section v-if="alerts.length" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <h2 class="mb-3 text-sm font-bold uppercase tracking-wide text-slate-400">🔔 Dernières alertes</h2>
            <ul class="space-y-2">
                <li v-for="a in alerts.slice(0, 8)" :key="a.id" class="flex items-start gap-2 text-sm">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full" :style="{ backgroundColor: a.type === 'anomaly' ? '#f43f5e' : '#f59e0b' }"></span>
                    <div><strong class="text-slate-800 dark:text-slate-100">{{ a.title }}</strong><p class="text-xs text-slate-500">{{ a.body }}</p></div>
                </li>
            </ul>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

interface Occurrence {
    id: number; due_date: string; amount: number | string; currency: string;
    status: string; status_label: string; effective_status?: string;
    reconciliation?: { log_id: number; level: string; status: string; score: number } | null;
    subscription?: { id: number; name: string; kind?: string; frequency?: string; category?: { id?: string; name?: string; color?: string }; account?: { id?: string; name?: string }; merchant?: { id?: number; name?: string } } | null;
}
interface Account { id: string; name: string }
interface Category { id: string; name: string }
interface Alert { id: number; type: string; title: string; body: string }

const money = (v: number | string) => fmtEUR(Number(v));

const view = ref<'Mois' | 'Semaine' | 'Liste'>('Mois');
const occurrences = ref<Occurrence[]>([]);

// ---------- Rapprochement bancaire : run, correspondances probables, badges ----------
const reconBusy = ref(false);
const reconResult = ref<{ auto_matched: number; pending: number } | null>(null);
const pendingList = ref<Array<{ id: number; occurrence_id: number; score?: number | string; amount_diff?: number | string }>>([]);

async function runReconciliation() {
    reconBusy.value = true;
    try {
        reconResult.value = await api<{ auto_matched: number; pending: number }>('/reconciliation/run', { method: 'POST' });
        if (reconResult.value.pending > 0) {
            const res = await api<{ pending: Array<{ id: number; occurrence_id: number; score?: number | string; amount_diff?: number | string }> }>('/reconciliation/pending');
            pendingList.value = res.pending ?? [];
        } else {
            pendingList.value = [];
        }
        await load();
    } catch {
        reconResult.value = null;
    } finally {
        reconBusy.value = false;
    }
}

async function confirmPending(logId: number) {
    const ok = await api<{ confirmed: boolean }>(`/reconciliation/logs/${logId}/confirm`, { method: 'POST' });
    pendingList.value = pendingList.value.filter((p) => p.id !== logId);
    if (ok.confirmed) { await load(); }
}

async function rejectPending(logId: number) {
    await api(`/reconciliation/logs/${logId}/reject`, { method: 'POST' });
    pendingList.value = pendingList.value.filter((p) => p.id !== logId);
}
const accounts = ref<Account[]>([]);
const categories = ref<Category[]>([]);
const alerts = ref<Alert[]>([]);
const selected = ref<Occurrence | null>(null);
const payAccountId = ref('');
const error = ref('');
const success = ref('');

const filters = reactive({ status: '', kind: '', accountId: '', categoryId: '', search: '' });

// ---- Navigation temporelle ----
const cursor = ref(new Date());
const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const monthLabel = computed(() => cursor.value.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' }));
function shiftMonth(delta: number) { const d = new Date(cursor.value); d.setMonth(d.getMonth() + delta); cursor.value = d; }
function goToday() { cursor.value = new Date(); }
const weekAnchor = ref(new Date());
function shiftWeek(delta: number) { const d = new Date(weekAnchor.value); d.setDate(d.getDate() + delta * 7); weekAnchor.value = d; }

const weekStart = computed(() => {
    const d = new Date(weekAnchor.value);
    const day = (d.getDay() + 6) % 7; // lundi = 0
    d.setDate(d.getDate() - day);
    return iso(d);
});

const weekDays = computed(() => {
    const start = new Date(weekStart.value + 'T12:00:00');
    return Array.from({ length: 7 }, (_, i) => {
        const d = new Date(start); d.setDate(d.getDate() + i);
        const key = iso(d);
        return { date: key, label: d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }),
                 occurrences: occurrences.value.filter((o) => o.due_date === key) };
    });
});

const monthCells = computed(() => {
    const first = new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1);
    const offset = (first.getDay() + 6) % 7;
    const todayIso = iso(new Date());
    const cells: { key: string; day: number; inMonth: boolean; isToday: boolean; occurrences: Occurrence[] }[] = [];
    for (let i = -offset; i < -offset + 42; i++) {
        const d = new Date(cursor.value.getFullYear(), cursor.value.getMonth(), 1 + i);
        const key = iso(d);
        cells.push({
            key, day: d.getDate(), inMonth: d.getMonth() === cursor.value.getMonth(), isToday: key === todayIso,
            occurrences: occurrences.value.filter((o) => o.due_date === key),
        });
    }
    return cells;
});

// ---- Filtrage ----
const filtered = computed(() => occurrences.value.filter((o) => {
    if (filters.status && o.status !== filters.status) return false;
    if (filters.kind && o.subscription?.kind !== filters.kind) return false;
    if (filters.accountId && o.subscription?.account?.id !== filters.accountId) return false;
    if (filters.categoryId && o.subscription?.category?.id !== filters.categoryId) return false;
    const q = filters.search.trim().toLowerCase();
    if (q && !(o.subscription?.name ?? '').toLowerCase().includes(q)) return false;
    return true;
}));

function statusColor(o: Occurrence): { bg: string; fg: string } {
    const map: Record<string, { bg: string; fg: string }> = {
        paid: { bg: '#dcfce7', fg: '#16a34a' }, planned: { bg: '#e0f2fe', fg: '#0284c7' },
        overdue: { bg: '#fee2e2', fg: '#dc2626' }, pending: { bg: '#fef9c3', fg: '#ca8a04' },
        cancelled: { bg: '#f1f5f9', fg: '#64748b' }, disputed: { bg: '#fae8ff', fg: '#c026d3' },
    };
    return map[o.effective_status ?? o.status] ?? { bg: '#f1f5f9', fg: '#64748b' };
}

function selectOccurrence(o: Occurrence) { selected.value = o; payAccountId.value = ''; }

async function load() {
    error.value = '';
    try {
        const [occ, accs, cats, notif] = await Promise.all([
            api<unknown>('/subscriptions/occurrences?limit=500'),
            api<unknown>('/accounts'), api<unknown>('/categories'),
            api<unknown>('/recurring/notifications?limit=20').catch(() => []),
        ]);
        occurrences.value = Array.isArray(occ) ? occ : ((occ as { data?: Occurrence[] }).data ?? []);
        accounts.value = asList<Account>(accs);
        categories.value = asList<Category>(cats);
        alerts.value = asList<Alert>(notif);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function runAlerts() {
    success.value = '';
    try {
        const res = await api<{ generated: number; notifications: Alert[] }>('/recurring/alerts/run', { method: 'POST' });
        alerts.value = res.notifications ?? [];
        success.value = `${res.generated} alerte(s) générée(s) ✓`;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Génération des alertes impossible.';
    }
}

async function paySelected() {
    if (!selected.value) return;
    if (!window.confirm(`Confirmer le paiement de « ${selected.value.subscription?.name} » (${money(selected.value.amount)}) le ${selected.value.due_date} ?`)) return;
    error.value = ''; success.value = '';
    try {
        const body: Record<string, unknown> = {};
        if (payAccountId.value) body.account_id = payAccountId.value;
        await api(`/subscriptions/occurrence/${selected.value.id}/pay`, { method: 'POST', body });
        success.value = 'Paiement enregistré ✓';
        selected.value = null;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Paiement impossible.';
    }
}

async function changeStatus(status: 'disputed' | 'cancelled') {
    if (!selected.value) return;
    if (!window.confirm(`Confirmer le passage au statut « ${status === 'disputed' ? 'Contesté' : 'Annulé'} » ?`)) return;
    try {
        await api(`/subscriptions/occurrence/${selected.value.id}`, { method: 'PATCH', body: { status } });
        selected.value = null; success.value = 'Statut mis à jour ✓';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Mise à jour impossible.';
    }
}

onMounted(load);
</script>
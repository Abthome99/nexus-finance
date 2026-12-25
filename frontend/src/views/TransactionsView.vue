<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Transactions</h1>
            <div class="flex items-center gap-2">
                <select v-model="filters.type" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                    <option value="">Tous types</option>
                    <option value="income">Revenus</option>
                    <option value="expense">Dépenses</option>
                    <option value="transfer">Virements</option>
                    <option value="refund">Remboursements</option>
                </select>
                <button @click="showForm = !showForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">
                    {{ showForm ? 'Fermer' : '+ Nouvelle transaction' }}
                </button>
            </div>
        </header>

        <!-- Formulaire -->
        <form v-if="showForm" @submit.prevent="onCreate" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Type</span>
                    <select v-model="form.type" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="expense">Dépense</option>
                        <option value="income">Revenu</option>
                        <option value="transfer">Virement</option>
                        <option value="refund">Remboursement</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Date</span>
                    <input v-model="form.date" type="date" :max="today" required class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Montant (€)</span>
                    <input v-model="form.amount" type="number" step="0.01" min="0.01" required placeholder="0.00" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block sm:col-span-2 lg:col-span-1">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Description</span>
                    <input v-model="form.description" type="text" placeholder="Courses, salaire…" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>

                <!-- Champ compte selon le type -->
                <label v-if="needsFrom" class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">{{ fromLabel }}</span>
                    <select v-model="form.account_from_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Sélectionner —</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ fmtEUR(a.balance) }})</option>
                    </select>
                </label>
                <label v-if="needsTo" class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">{{ toLabel }}</span>
                    <select v-model="form.account_to_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Sélectionner —</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ fmtEUR(a.balance) }})</option>
                    </select>
                </label>

                <!-- Catégorie (dépense uniquement) -->
                <label v-if="form.type === 'expense'" class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Catégorie</span>
                    <select v-model="form.category_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Aucune —</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.icon ? c.icon + ' ' : '' }}{{ c.name }}</option>
                    </select>
                </label>
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Enregistrer</button>
        </form>

        <!-- Barre d'actions groupées (visible dès qu'une sélection existe) -->
        <section v-if="selectedIds.size" class="flex flex-wrap items-center gap-3 rounded-2xl border border-indigo-200 bg-indigo-50/60 px-4 py-3 dark:border-indigo-900 dark:bg-indigo-950/30">
            <span class="text-sm font-bold text-indigo-700 dark:text-indigo-300">{{ selectedIds.size }} transaction(s) sélectionnée(s)</span>
            <button @click="clearSelection" class="rounded-lg px-2 py-1 text-xs font-semibold text-slate-500 hover:bg-white/60 dark:hover:bg-slate-800">Tout désélectionner</button>
            <div class="flex flex-1 flex-wrap items-center justify-end gap-2">
                <!-- Attribution groupée d'une catégorie -->
                <select v-model="bulkCategory" class="rounded-lg border border-indigo-200 bg-white px-3 py-2 text-sm dark:border-indigo-800 dark:bg-slate-900">
                    <option value="">— Catégorie à attribuer —</option>
                    <optgroup v-for="g in categoryGroups" :key="g.parent.id" :label="(g.parent.icon ? g.parent.icon + ' ' : '') + g.parent.name">
                        <option :value="g.parent.id">{{ g.parent.name }}</option>
                        <option v-for="c in g.children" :key="c.id" :value="c.id">&nbsp;&nbsp;{{ c.name }}</option>
                    </optgroup>
                </select>
                <button @click="applyBulkCategory" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700 disabled:opacity-50" :disabled="busyBulk">✓ Attribuer la catégorie</button>
                <button @click="applyBulkVoid" class="rounded-lg border border-rose-300 bg-white px-4 py-2 text-sm font-bold text-rose-600 hover:bg-rose-50 dark:bg-slate-900 dark:border-rose-800 dark:text-rose-400" :disabled="busyBulk">✕ Annuler la sélection</button>
            </div>
        </section>

        <!-- Liste -->
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-800">
            <!-- En-tête : sélection de toutes les lignes -->
            <div v-if="txs.length" class="flex items-center gap-3 border-b border-slate-100 bg-slate-50 px-4 py-2.5 dark:border-slate-700 dark:bg-slate-900/40">
                <input type="checkbox" :checked="allSelected" @change="toggleAll" class="h-4 w-4 cursor-pointer rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600" title="Sélectionner / tout désélectionner">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ allSelected ? 'Toutes sélectionnées' : 'Sélectionner tout' }} ({{ txs.length }})</span>
            </div>
            <table v-if="txs.length" class="w-full text-sm">
                <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-400 dark:border-slate-700 dark:bg-slate-900/40">
                    <tr><th class="w-8 px-2 py-3"></th><th class="px-4 py-3 text-left">Date</th><th class="px-4 py-3 text-left">Libellé</th><th class="px-4 py-3 text-left hidden sm:table-cell">Type</th><th class="px-4 py-3 text-right">Montant</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    <tr v-for="t in txs" :key="t.id" class="hover:bg-slate-50 dark:hover:bg-slate-900/30" :class="{ 'bg-indigo-50/60 dark:bg-indigo-950/40': selectedIds.has(t.id) }">
                        <td class="px-2 py-3 text-center">
                            <input type="checkbox" :checked="selectedIds.has(t.id)" @change="toggleSelect(t.id)" class="h-4 w-4 cursor-pointer rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600" :disabled="t.status === 'voided'" :title="t.status === 'voided' ? 'Transaction annulée — non sélectionnable' : 'Sélectionner'">
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ t.date }}</td>
                        <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ t.description || typeLabel(t.type) }}<span v-if="t.category_id" class="ml-2 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-600 dark:bg-indigo-950/40">{{ categoryName(t.category_id) }}</span></td>
                        <td class="hidden px-4 py-3 sm:table-cell"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold" :class="badgeClass(t.type)">{{ typeLabel(t.type) }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-bold" :class="amountClass(t)">{{ signedAmount(t) }}</td>
                        <td class="px-2 py-3 text-right">
                            <button v-if="t.status !== 'voided'" @click="voidTx(t)" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" title="Annuler la transaction">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                            </button>
                            <span v-else class="text-[11px] font-bold uppercase text-slate-300">Annulée</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="p-12 text-center text-sm text-slate-400">Aucune transaction. Ajoutez votre première opération.</p>
        </section>

        <p v-if="successMsg" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">{{ successMsg }}</p>
        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';
import { useAuthStore } from '../stores/auth';

interface Account { id: string; name: string; balance: number | string; }
interface Tx { id: number; date: string; type: string; amount: string; description?: string; category_id?: string | null; status?: string; }
interface Category { id: string; name: string; icon?: string; parent_id?: string | null; }

const auth = useAuthStore();
const txs = ref<Tx[]>([]); const accounts = ref<Account[]>([]); const categories = ref<Category[]>([]);
const showForm = ref(false); const error = ref('');

// --- Sélection multiple + actions groupées ---------------------------------
const selectedIds = ref(new Set<number>());
const bulkCategory = ref('');
const busyBulk = ref(false);
const successMsg = ref('');

/** Catégories groupées par parent pour les dropdowns (optgroup). */
const categoryGroups = computed(() => {
    const byId = new Map(categories.value.map((c) => [c.id, c]));
    const parents = categories.value.filter((c) => !c.parent_id || !byId.has(c.parent_id ?? ''));
    const groups = parents.map((p) => ({ parent: p, children: categories.value.filter((c) => c.parent_id === p.id) }));
    const groupedIds = new Set(groups.flatMap((g) => [g.parent.id, ...g.children.map((c) => c.id)]));
    const orphans = categories.value.filter((c) => !groupedIds.has(c.id));
    return groups.concat(orphans.map((o) => ({ parent: o, children: [] as Category[] })));
});

const allSelected = computed(() => txs.value.length > 0 && txs.value.every((t) => t.status !== 'voided' && selectedIds.value.has(t.id)));

function toggleAll() {
    if (allSelected.value) { selectedIds.value.clear(); return; }
    selectedIds.value = new Set(txs.value.filter((t) => t.status !== 'voided').map((t) => t.id));
}

function clearSelection() { selectedIds.value.clear(); bulkCategory.value = ''; }

/** Bascule individuelle d'une ligne (Set immuable-friendly : recopie + mutation). */
function toggleSelect(id: number) {
    const next = new Set(selectedIds.value);
    if (next.has(id)) { next.delete(id); } else { next.add(id); }
    selectedIds.value = next;
}
const today = new Date().toISOString().slice(0, 10);
const filters = reactive({ type: '' });

const form = reactive({ type: 'expense', date: today, amount: '', description: '', account_from_id: '', account_to_id: '', category_id: '' });

const needsFrom = computed(() => ['expense', 'transfer', 'refund'].includes(form.type));
const needsTo = computed(() => ['income', 'transfer'].includes(form.type));
const fromLabel = computed(() => form.type === 'transfer' ? 'Compte source' : 'Compte débité');
const toLabel = computed(() => form.type === 'transfer' ? 'Compte destination' : 'Compte crédité');

const typeLabel = (t: string) => ({ income: 'Revenu', expense: 'Dépense', transfer: 'Virement', refund: 'Remboursement' }[t] ?? t);
const badgeClass = (t: string) => ({ income: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40', expense: 'bg-rose-50 text-rose-700 dark:bg-rose-950/40', transfer: 'bg-sky-50 text-sky-700 dark:bg-sky-950/40', refund: 'bg-violet-50 text-violet-700' }[t] ?? 'bg-slate-100');
const amountClass = (t: Tx) => t.type === 'income' ? 'text-emerald-600' : t.type === 'expense' ? 'text-rose-600' : 'text-sky-600';
const signedAmount = (t: Tx) => { const v = Math.abs(Number(t.amount)); return (t.type === 'income' ? '+' : '−') + fmtEUR(v); };
const categoryName = (id?: string | null) => categories.value.find((c) => c.id === id)?.name ?? '';

async function load() {
    try {
        const [txRaw, accRaw, catRaw] = await Promise.all([
            api<unknown>(`/transactions?per_page=200${filters.type ? '&type=' + filters.type : ''}&household_id=${auth.householdId ?? ''}`),
            api<unknown>('/accounts'),
            api<unknown>('/categories'),
        ]);
        txs.value = asList<Tx>((txRaw as any)?.data ?? txRaw);
        accounts.value = asList<Account>(accRaw);
        categories.value = asList<Category>(catRaw);
        // Compte par défaut pré-sélectionné : qu'une saisie ne parte jamais sans compte
        // (sinon invisible au solde total, cf. corrections du 23/12).
        if (!form.account_from_id && accounts.value.length) form.account_from_id = accounts.value[0].id;
        if (!form.account_to_id && accounts.value.length) form.account_to_id = accounts.value[0].id;
        // Purge des sélections de transactions qui n'existent plus (rechargement).
        const liveIds = new Set(txs.value.map((t) => t.id));
        selectedIds.value = new Set([...selectedIds.value].filter((id) => liveIds.has(id)));
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function onCreate() {
    error.value = '';
    const body: Record<string, unknown> = { type: form.type, date: form.date, amount: form.amount, description: form.description || undefined };
    if (needsFrom.value) body.account_from_id = form.account_from_id;
    if (needsTo.value) body.account_to_id = form.account_to_id;
    if (form.type === 'expense' && form.category_id) body.category_id = form.category_id;

    try {
        await api('/transactions', { method: 'POST', body });
        showForm.value = false; form.amount = ''; form.description = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

/** Attribution groupée d'une catégorie aux transactions sélectionnées. */
async function applyBulkCategory() {
    if (!bulkCategory.value || !selectedIds.value.size) return;
    busyBulk.value = true; error.value = ''; successMsg.value = '';
    try {
        const r = await api<{ updated: number; requested: number }>('/transactions/bulk/category', {
            method: 'POST',
            body: { transaction_ids: [...selectedIds.value], category_id: bulkCategory.value },
        });
        successMsg.value = `Catégorie attribuée à ${r.updated} transaction(s) sur ${r.requested}.`;
        clearSelection();
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Attribution groupée impossible.';
    } finally { busyBulk.value = false; }
}

/** Annulation groupée (soft-delete comptable, audit préservé). */
async function applyBulkVoid() {
    if (!selectedIds.value.size) return;
    if (!window.confirm(`Annuler ${selectedIds.value.size} transaction(s) ? Les écritures comptables seront marquées annulées (piste d\'audit préservée).`)) return;
    busyBulk.value = true; error.value = ''; successMsg.value = '';
    try {
        const r = await api<{ voided: number; requested: number }>('/transactions/bulk/void', {
            method: 'POST',
            body: { transaction_ids: [...selectedIds.value] },
        });
        successMsg.value = `${r.voided} transaction(s) annulée(s) sur ${r.requested}.`;
        clearSelection();
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Annulation groupée impossible.';
    } finally { busyBulk.value = false; }
}

async function voidTx(t: Tx) {
    if (!window.confirm('Annuler la transaction « ' + (t.description || typeLabel(t.type)) + ' » ? L\'écriture comptable sera marquée annulée (piste d\'audit préservée).')) return;
    try { await api(`/transactions/${t.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Annulation impossible.'; }
}

onMounted(load);
</script>

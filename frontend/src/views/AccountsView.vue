<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Comptes</h1>
            <div class="flex gap-2">
                <button v-if="editingId" @click="cancelEdit" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 dark:border-slate-600">✕ Annuler</button>
                <button @click="toggleForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-700">
                    {{ editingId ? 'Mettre à jour' : (showForm ? 'Fermer' : '+ Nouveau compte') }}
                </button>
            </div>
        </header>

        <!-- Formulaire de création -->
        <form v-if="showForm" @submit.prevent="onSubmit" class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-6 dark:border-indigo-900 dark:bg-indigo-950/30">
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Nom du compte</span>
                    <input v-model="form.name" type="text" required placeholder="Compte courant, Caisse…"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Type</span>
                    <select v-model="form.type" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="bank">Banque</option>
                        <option value="cash">Espèces</option>
                        <option value="savings">Épargne</option>
                        <option value="investment">Investissement</option>
                        <option value="loan_account">Crédit</option>
                    </select>
                </label>
                <label class="block sm:col-span-3">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Solde initial (€)</span>
                    <input v-model="form.initial_balance" type="number" step="0.01" placeholder="0.00"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Créer le compte</button>
        </form>

        <!-- Grille des comptes -->
        <section v-if="accounts.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="a in accounts" :key="a.id" class="rounded-2xl border p-5 shadow-sm transition hover:shadow-md"
                :class="editingId === a.id
                    ? 'border-indigo-400 bg-white ring-2 ring-indigo-300/40 dark:bg-slate-800'
                    : 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800'">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ typeLabel(a.type) }}</p>
                        <h3 class="mt-0.5 truncate font-bold text-slate-900 dark:text-white">{{ a.name }}</h3>
                    </div>
                    <div class="flex gap-1">
                        <button @click="edit(a)" title="Modifier le nom, le type ou le solde initial" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/40">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 3.487 1.684 1.684a1.75 1.75 0 0 1 0 2.474L9 14l-3 1 1-3 8.862-8.513Zm-4.862 8.013L13 12"/></svg>
                        </button>
                    <button @click="remove(a)" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-red-50 hover:text-red-600" title="Supprimer">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107.968.196m-1.687-.156-.133 3.662a3.04 3.04 0 0 1-.133 1.271M4.5 7.5l-.66 1.5c-.196.445-.292.926-.283 1.416l.052 2.786a3.75 3.75 0 0 0 3.67 3.639h7.5a3.75 3.75 0 0 0 3.67-3.64l.052-2.786c.009-.49-.087-.97-.283-1.415L19.5 7.5m-15 .75h15" /></svg>
                    </button>
                    </div>
                </div>
                <p class="mt-4 text-2xl font-bold" :class="Number(a.balance) >= 0 ? 'text-emerald-600' : 'text-rose-600'">{{ fmtEUR(a.balance) }}</p>
                <p class="mt-1 text-xs text-slate-400">Solde initial : {{ fmtEUR(a.initial_balance) }} · Devise : EUR</p>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700">
            <p class="text-sm text-slate-400">Aucun compte pour le moment. Créez votre premier compte bancaire ou espèces.</p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

interface Account { id: string; name: string; type: string; balance: number | string; initial_balance: number | string; }

const accounts = ref<Account[]>([]);
const showForm = ref(false);
const error = ref(''); const success = ref('');
const form = reactive({ name: '', type: 'bank', initial_balance: '' });

const typeLabel = (t: string) => ({ bank: 'Banque', cash: 'Espèces', savings: 'Épargne', investment: 'Investissement', loan_account: 'Crédit' }[t] ?? t);

async function load() {
    try { accounts.value = asList<Account>(await api<unknown>('/accounts')); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

const editingId = ref<string | null>(null);

function toggleForm() {
    if (editingId.value) { cancelEdit(); return; }
    showForm.value = !showForm.value;
    if (!showForm.value) resetForm();
}

function resetForm() {
    editingId.value = null;
    form.name = ''; form.type = 'bank'; form.initial_balance = '';
}

function edit(a: Account) {
    editingId.value = a.id;
    form.name = a.name; form.type = a.type;
    form.initial_balance = String(Number(a.initial_balance));
    showForm.value = true;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelEdit() { resetForm(); showForm.value = false; }

async function onSubmit() {
    error.value = ''; success.value = '';
    const body = { name: form.name, type: form.type, initial_balance: Number(form.initial_balance || 0) };
    try {
        if (editingId.value !== null) {
            await api(`/accounts/${editingId.value}`, { method: 'PUT', body });
            success.value = `Compte « ${form.name} » mis à jour.`;
        } else {
            await api('/accounts', { method: 'POST', body });
            success.value = `Compte « ${form.name} » créé.`;
        }
        resetForm(); showForm.value = false;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function remove(a: Account) {
    const msg = `⚠️ SUPPRIMER « ${a.name} » définitivement ?\n\nCela efface AUSSI les écritures comptables rattachées à ce compte du grand livre (débits/crédits), ainsi que ses liens dans vos transactions. Cette action est irréversible.`;
    if (!window.confirm(msg)) return;
    // Double confirmation pour une opération destructive sur des données financières.
    const second = window.confirm(`Dernière chance : confirmer la suppression irrécupérable de « ${a.name} » et de ses mouvements ?`);
    if (!second) return;
    try { await api(`/accounts/${a.id}`, { method: 'DELETE' }); success.value = `Compte « ${a.name} » supprimé.`; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Comptes</h1>
            <button @click="showForm = !showForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-700">
                {{ showForm ? 'Fermer' : '+ Nouveau compte' }}
            </button>
        </header>

        <!-- Formulaire de création -->
        <form v-if="showForm" @submit.prevent="onCreate" class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-6 dark:border-indigo-900 dark:bg-indigo-950/30">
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
            <article v-for="a in accounts" :key="a.id" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ typeLabel(a.type) }}</p>
                        <h3 class="mt-0.5 truncate font-bold text-slate-900 dark:text-white">{{ a.name }}</h3>
                    </div>
                    <button @click="remove(a)" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-red-50 hover:text-red-600" title="Supprimer">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107.968.196m-1.687-.156-.133 3.662a3.04 3.04 0 0 1-.133 1.271M4.5 7.5l-.66 1.5c-.196.445-.292.926-.283 1.416l.052 2.786a3.75 3.75 0 0 0 3.67 3.639h7.5a3.75 3.75 0 0 0 3.67-3.64l.052-2.786c.009-.49-.087-.97-.283-1.415L19.5 7.5m-15 .75h15" /></svg>
                    </button>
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

async function onCreate() {
    error.value = ''; success.value = '';
    try {
        await api('/accounts', { method: 'POST', body: { name: form.name, type: form.type, initial_balance: form.initial_balance || 0 } });
        success.value = `Compte « ${form.name} » créé.`;
        form.name = ''; form.initial_balance = ''; showForm.value = false;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Création impossible.'; }
}

async function remove(a: Account) {
    if (!window.confirm(`Supprimer le compte « ${a.name} » ? Cette action est refusée s\'il y a des mouvements comptables.`)) return;
    try { await api(`/accounts/${a.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

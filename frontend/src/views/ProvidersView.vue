<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Fournisseurs et organismes</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Annuaire de vos contreparties : EDF, assurances, opérateurs… rattachez-y vos charges et abonnements.</p>
            </div>
            <button @click="toggleForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-700">{{ showForm ? 'Fermer' : (editingId ? 'Modifier' : '+ Nouveau fournisseur') }}</button>
        </header>

        <!-- Formulaire -->
        <form v-if="showForm" @submit.prevent="onSubmit" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Nom du fournisseur / organisme *</span>
                    <input v-model="form.name" type="text" required placeholder="Ex : EDF, Ameli, Orange…"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Catégorie associée</span>
                    <select v-model="form.category_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Aucune —</option>
                        <option v-for="c in cats" :key="c.id" :value="c.id">{{ c.icon ? c.icon + ' ' : '' }}{{ c.name }}</option>
                    </select>
                </label>
            </div>
            <div class="mt-4 flex gap-3">
                <button type="submit" class="rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">{{ editingId ? 'Enregistrer' : 'Ajouter' }}</button>
                <button type="button" @click="resetForm" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-white dark:border-slate-700">Réinitialiser</button>
            </div>
        </form>

        <!-- Liste -->
        <section v-if="merchants.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="m in merchants" :key="m.id" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-2 flex items-start justify-between gap-2">
                    <h3 class="min-w-0 truncate font-bold text-slate-900 dark:text-white">{{ m.name }}</h3>
                    <span v-if="m.category" class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold" :style="{ backgroundColor: (m.category.color || '#6366f1') + '1a', color: m.category.color || '#6366f1' }">{{ m.category.name }}</span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400">
                    {{ m.linked_count }} charge(s) rattachée(s) · coût actif {{ fmtEUR(m.active_monthly_equivalent) }} / mois
                </p>
                <div class="mt-4 flex gap-2">
                    <button @click="editMerchant(m)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">✎ Modifier</button>
                    <button @click="removeMerchant(m)" class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 dark:border-red-900">🗑 Supprimer</button>
                </div>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700">
            <p class="text-sm text-slate-400">Aucun fournisseur enregistré. Créez votre premier organisme (EDF, mutuelle…) puis rattachez vos charges depuis la liste.</p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR, ApiError } from '../api/client';

interface Category { id: string; name: string; icon?: string; color?: string; }
interface MerchantRow {
    id: number; name: string; normalized_name?: string;
    category?: { id: string; name: string; icon?: string; color?: string } | null;
    linked_count: number; active_monthly_equivalent: number;
}

const merchants = ref<MerchantRow[]>([]);
const cats = ref<Category[]>([]);
const showForm = ref(false);
const editingId = ref<number | null>(null);
const error = ref(''); const success = ref('');
const form = reactive({ name: '', category_id: '' });

async function load() {
    error.value = '';
    try {
        const [merRaw, catRaw] = await Promise.all([api<unknown>('/merchants'), api<unknown>('/categories')]);
        merchants.value = asList<MerchantRow>(merRaw);
        cats.value = asList<Category>(catRaw);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

function toggleForm() { showForm.value = !showForm.value; if (!showForm.value) resetForm(); }
function resetForm() { editingId.value = null; form.name = ''; form.category_id = ''; }

function editMerchant(m: MerchantRow) {
    editingId.value = m.id;
    form.name = m.name;
    form.category_id = m.category?.id ?? '';
    showForm.value = true;
}

async function onSubmit() {
    error.value = ''; success.value = '';
    const body: Record<string, unknown> = { name: form.name, category_id: form.category_id || null };
    try {
        if (editingId.value !== null) {
            await api(`/merchants/${editingId.value}`, { method: 'PUT', body });
            success.value = `« ${form.name} » mis à jour.`;
        } else {
            await api('/merchants', { method: 'POST', body });
            success.value = `« ${form.name} » ajouté aux fournisseurs.`;
        }
        showForm.value = false; resetForm(); await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Enregistrement impossible.';
    }
}

async function removeMerchant(m: MerchantRow) {
    if (!window.confirm(`Supprimer le fournisseur « ${m.name} » ?`)) return;
    try {
        await api(`/merchants/${m.id}`, { method: 'DELETE' });
        success.value = `« ${m.name} » supprimé.`;
        await load();
    } catch (e) {
        // Le backend protège les fournisseurs encore rattachés (HTTP 409).
        error.value = e instanceof ApiError && e.status === 409
            ? `Impossible : des charges sont rattachées à « ${m.name} ». Dissociez-les d’abord.`
            : (e instanceof Error ? e.message : 'Suppression impossible.');
    }
}

onMounted(load);
</script>
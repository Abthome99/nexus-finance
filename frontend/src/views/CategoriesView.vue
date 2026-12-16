<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Catégories</h1>
            <div class="flex gap-2">
                <button v-if="!categories.length" @click="seedDefaults" class="rounded-lg border border-indigo-300 px-4 py-2 text-sm font-bold text-indigo-600 hover:bg-indigo-50">✨ Charger le jeu standard</button>
                <button @click="showForm = !showForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">{{ showForm ? 'Fermer' : '+ Nouvelle catégorie' }}</button>
            </div>
        </header>

        <form v-if="showForm" @submit.prevent="onCreate" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Nom</span><input v-model="form.name" type="text" required placeholder="Alimentation" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Icône (emoji)</span><input v-model="form.icon" type="text" maxlength="4" placeholder="🍎" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Couleur</span><input v-model="form.color" type="color" value="#6366f1" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 p-1 dark:border-slate-700"></label>
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Ajouter</button>
        </form>

        <section v-if="categories.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article v-for="c in categories" :key="c.id" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg" :style="{ backgroundColor: c.color + '22', color: c.color }">{{ c.icon || '🏷️' }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold text-slate-900 dark:text-white">{{ c.name }}</p>
                    <p v-if="c.is_system" class="text-[11px] text-slate-400">Système</p>
                </div>
                <button @click="remove(c)" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" title="Supprimer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107.968.196m-1.687-.156-.133 3.662a3.04 3.04 0 0 1-.133 1.271M4.5 7.5l-.66 1.5c-.196.445-.292.926-.283 1.416l.052 2.786a3.75 3.75 0 0 0 3.67 3.639h7.5a3.75 3.75 0 0 0 3.67-3.64l.052-2.786c.009-.49-.087-.97-.283-1.415L19.5 7.5m-15 .75h15" /></svg>
                </button>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700"><p class="text-sm text-slate-400">Aucune catégorie. Chargez le jeu standard ou créez les vôtres.</p></section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, asList } from '../api/client';

interface Category { id: string; name: string; icon?: string; color?: string; is_system?: boolean; }

const categories = ref<Category[]>([]); const showForm = ref(false); const error = ref('');
const form = reactive({ name: '', icon: '', color: '#6366f1' });

async function load() {
    try { categories.value = asList<Category>(await api<unknown>('/categories')); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function seedDefaults() {
    error.value = '';
    try { await api('/categories/seed-defaults', { method: 'POST', body: {} }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Seed impossible.'; }
}

async function onCreate() {
    error.value = '';
    try {
        await api('/categories', { method: 'POST', body: { name: form.name, icon: form.icon || undefined, color: form.color } });
        showForm.value = false; form.name = ''; form.icon = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Création impossible.'; }
}

async function remove(c: Category) {
    if (!window.confirm(`Supprimer la catégorie « ${c.name} » ?`)) return;
    try { await api(`/categories/${c.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression refusée.'; }
}

onMounted(load);
</script>

<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Catégories</h1>
            <div class="flex gap-2">
                <button @click="seedDefaults" class="rounded-lg border border-indigo-300 px-4 py-2 text-sm font-bold text-indigo-600 hover:bg-indigo-50" title="Ajoute le catalogue complet (parents + sous-catégories) sans écraser vos catégories existantes">✨ Charger le catalogue complet</button>
                <button @click="showForm = !showForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">{{ showForm ? 'Fermer' : '+ Nouvelle catégorie' }}</button>
            </div>
        </header>

        <!-- Recherche instantanée (nom ou sous-chaîne de la catégorie parente) -->
        <div v-if="categories.length" class="relative">
            <input v-model="search" type="text" placeholder="🔍 Rechercher une catégorie…" class="w-full rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            <button v-if="search" @click="search = ''" class="absolute right-3 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:text-slate-600" title="Effacer">✕</button>
        </div>

        <form v-if="showForm" @submit.prevent="onCreate" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Nom *</span><input v-model="form.name" type="text" required placeholder="Alimentation et courses" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Catégorie parente</span>
                    <select v-model="form.parent_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Aucune (catégorie principale) —</option>
                        <option v-for="p in parentChoices" :key="p.id" :value="p.id">{{ p.icon ? p.icon + ' ' : '' }}{{ p.name }}</option>
                    </select>
                </label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Icône (emoji)</span><input v-model="form.icon" type="text" maxlength="4" placeholder="🍎" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Couleur</span><input v-model="form.color" type="color" value="#6366f1" class="h-10 w-full cursor-pointer rounded-lg border border-slate-200 p-1 dark:border-slate-700"></label>
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">{{ editingId ? 'Enregistrer les modifications' : 'Ajouter' }}</button>
        </form>

        <section v-if="filtered.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <article v-for="c in filtered" :key="c.id" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800" :class="{ 'opacity-95': c.parent_id }">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-lg" :style="{ backgroundColor: (c.color || '#6366f1') + '22', color: c.color || '#6366f1' }">{{ c.icon || '🏷️' }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate font-bold text-slate-900 dark:text-white">{{ c.name }}</p>
                    <p v-if="parentName(c)" class="truncate text-[11px] text-slate-400">↳ {{ parentName(c) }}</p>
                    <p v-else-if="c.is_system" class="text-[11px] text-slate-400">Système</p>
                </div>
                <button @click="startEdit(c)" class="rounded-lg p-1.5 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600" title="Modifier">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 3.487 1.684 1.685a2.25 2.25 0 0 1 0 3.182L11.91 14.982a2.25 2.25 0 0 1-1.117.612l-2.442.495a.75.75 0 0 1-.873-.873l.495-2.442a2.25 2.25 0 0 1 .612-1.117l6.636-6.636Z" /></svg>
                </button>
                <button @click="remove(c)" class="rounded-lg p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" title="Supprimer">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107.968.196m-1.687-.156-.133 3.662a3.04 3.04 0 0 1-.133 1.271M4.5 7.5l-.66 1.5c-.196.445-.292.926-.283 1.416l.052 2.786a3.75 3.75 0 0 0 3.67 3.639h7.5a3.75 3.75 0 0 0 3.67-3.64l.052-2.786c.009-.49-.087-.97-.283-1.415L19.5 7.5m-15 .75h15" /></svg>
                </button>
            </article>
        </section>
        <p v-else-if="categories.length && search" class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-400 dark:border-slate-600">Aucune catégorie ne correspond à « {{ search }} ».</p>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700"><p class="text-sm text-slate-400">Aucune catégorie. Chargez le jeu standard ou créez les vôtres.</p></section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, asList } from '../api/client';

interface Category { id: string; name: string; icon?: string; color?: string; parent_id?: string | null; is_system?: boolean; }

const categories = ref<Category[]>([]); const showForm = ref(false); const error = ref('');
const successMsg = ref('');
const search = ref('');
const editingId = ref<string | null>(null);
const form = reactive({ name: '', icon: '', color: '#6366f1', parent_id: '' });

/** Catégories modifiables comme parents (exclut soi-même et ses descendants). */
const parentChoices = computed(() => categories.value.filter((c) => c.id !== editingId.value));

/** Recherche instantanée : nom, icône ou nom du parent. */
const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return categories.value;
    const byId = new Map(categories.value.map((c) => [c.id, c]));
    return categories.value.filter((c) => {
        if (c.name.toLowerCase().includes(q)) return true;
        if (c.parent_id && byId.get(c.parent_id)?.name.toLowerCase().includes(q)) return true;
        return false;
    });
});

const parentName = (c: Category) => categories.value.find((p) => p.id === c.parent_id)?.name ?? '';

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
    error.value = ''; successMsg.value = '';
    const body: Record<string, unknown> = {
        name: form.name,
        icon: form.icon || undefined,
        color: form.color,
        parent_id: form.parent_id || undefined,
    };
    try {
        if (editingId.value) {
            await api(`/categories/${editingId.value}`, { method: 'PUT', body });
            successMsg.value = 'Catégorie mise à jour ✓';
        } else {
            await api('/categories', { method: 'POST', body });
            successMsg.value = 'Catégorie créée ✓';
        }
        resetForm();
        showForm.value = false;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

function startEdit(c: Category) {
    editingId.value = c.id;
    form.name = c.name;
    form.icon = c.icon ?? '';
    form.color = c.color || '#6366f1';
    form.parent_id = c.parent_id ?? '';
    showForm.value = true;
    error.value = ''; successMsg.value = '';
}

function resetForm() {
    editingId.value = null;
    form.name = ''; form.icon = ''; form.color = '#6366f1'; form.parent_id = '';
}

async function remove(c: Category) {
    if (!window.confirm(`Supprimer la catégorie « ${c.name} » ?`)) return;
    try { await api(`/categories/${c.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression refusée.'; }
}

onMounted(load);
</script>

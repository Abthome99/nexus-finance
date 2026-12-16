<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Budgets</h1>
            <button @click="showForm = !showForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">{{ showForm ? 'Fermer' : '+ Nouveau budget' }}</button>
        </header>

        <form v-if="showForm" @submit.prevent="onCreate" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Catégorie (optionnel)</span>
                    <select v-model="form.category_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">Budget global (toutes dépenses)</option>
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Début de période</span><input v-model="form.period_start" type="date" required class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Fin de période</span><input v-model="form.period_end" type="date" required class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Limite (€)</span><input v-model="form.amount_limit" type="number" step="0.01" min="1" required placeholder="700" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
                <label class="block"><span class="mb-1 block text-sm font-medium text-slate-600">Seuil d\'alerte (%)</span><input v-model="form.warn_at_percent" type="number" min="1" max="100" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800" placeholder="80"></label>
            </div>
            <button type="submit" class="mt-4 rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">Créer le budget</button>
        </form>

        <section v-if="budgets.length" class="grid gap-4 lg:grid-cols-2">
            <article v-for="b in budgets" :key="b.id" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-2 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-slate-900 dark:text-white">{{ categoryName(b.category_id) }}</h3>
                        <p class="text-xs text-slate-400">{{ b.period_start }} → {{ b.period_end }} · alerte à {{ b.warn_at_percent }} %</p>
                    </div>
                    <span v-if="b.alert_level" class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold" :class="b.alert_level === 'exceeded' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700'">{{ b.alert_level === 'exceeded' ? 'Dépassé !' : 'Seuil atteint' }}</span>
                </div>
                <div class="mb-1 flex justify-between text-sm font-semibold"><span>{{ fmtEUR(b.consumed) }}</span><span :class="percentClass(b.percent)">{{ b.percent }} %</span></div>
                <div class="h-2.5 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-700">
                    <div class="h-full rounded-full transition-all" :class="barClass(b.percent)" :style="{ width: Math.min(100, b.percent) + '%' }"></div>
                </div>
                <p class="mt-2 text-xs text-slate-400">Reste disponible : {{ fmtEUR(Math.max(0, Number(b.amount_limit) - Number(b.consumed))) }}</p>
                <button @click="remove(b)" class="mt-3 text-xs font-semibold text-slate-400 hover:text-red-600">Supprimer ce budget</button>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700"><p class="text-sm text-slate-400">Aucun budget. Définissez vos premières enveloppes pour suivre vos dépenses.</p></section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

interface Budget { id: number; category_id?: string | null; period_start: string; period_end: string; amount_limit: string; warn_at_percent: number; consumed: number; percent: number; alert_level?: string | null; }
interface Category { id: string; name: string; }

const budgets = ref<Budget[]>([]); const categories = ref<Category[]>([]);
const showForm = ref(false); const error = ref('');
const form = reactive({ category_id: '', period_start: '', period_end: '', amount_limit: '', warn_at_percent: 80 });

const categoryName = (id?: string | null) => categories.value.find((c) => c.id === id)?.name ?? 'Budget global';
const percentClass = (p: number) => p >= 100 ? 'text-rose-600' : p >= 80 ? 'text-amber-500' : 'text-emerald-600';
const barClass = (p: number) => p >= 100 ? 'bg-rose-500' : p >= 80 ? 'bg-amber-400' : 'bg-indigo-500';

async function load() {
    try {
        const [bRaw, cRaw] = await Promise.all([api<unknown>('/budgets'), api<unknown>('/categories')]);
        budgets.value = asList<Budget>(bRaw); categories.value = asList<Category>(cRaw);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Chargement impossible.'; }
}

async function onCreate() {
    error.value = '';
    const body: Record<string, unknown> = { period_start: form.period_start, period_end: form.period_end, amount_limit: form.amount_limit, warn_at_percent: form.warn_at_percent || 80 };
    if (form.category_id) body.category_id = form.category_id;
    try { await api('/budgets', { method: 'POST', body }); showForm.value = false; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Création impossible.'; }
}

async function remove(b: Budget) {
    if (!window.confirm('Supprimer ce budget ?')) return;
    try { await api(`/budgets/${b.id}`, { method: 'DELETE' }); await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

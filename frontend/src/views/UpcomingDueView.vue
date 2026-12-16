<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Échéances à venir</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Charges et abonnements triés par urgence — les retards passent en premier.</p>
            </div>
            <select v-model.number="horizon" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                <option :value="7">Sous 7 jours</option>
                <option :value="14">Sous 14 jours</option>
                <option :value="30">Sous 30 jours</option>
                <option :value="60">Sous 60 jours</option>
                <option :value="90">Sous 90 jours</option>
                <option :value="3650">Toutes</option>
            </select>
        </header>

        <!-- En retard -->
        <section v-if="overdue.length" class="rounded-2xl border border-rose-200 bg-rose-50/60 p-5 dark:border-rose-900">
            <h2 class="mb-3 flex items-center gap-2 font-bold text-rose-700">⚠️ Échéances en retard ({{ overdue.length }})</h2>
            <ul class="space-y-2">
                <li v-for="s in overdue" :key="s.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white/70 px-3 py-2 text-sm dark:bg-slate-800/70">
                    <div>
                        <p class="font-semibold text-slate-900 dark:text-white">{{ s.name }}</p>
                        <p class="text-xs text-slate-500">Échéance {{ s.next_due_date }} · retard de {{ Math.abs(s.days_until_due) }} j · {{ fmtEUR(s.amount) }}</p>
                    </div>
                    <button @click="pay(s)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700">✓ Marquer payé</button>
                </li>
            </ul>
        </section>

        <!-- À venir -->
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <table v-if="rows.length" class="w-full text-sm">
                <thead class="border-b border-slate-100 bg-slate-50 text-xs uppercase tracking-wide text-slate-400 dark:border-slate-700 dark:bg-slate-900/40">
                    <tr><th class="px-4 py-3 text-left">Charge / abonnement</th><th class="px-4 py-3 text-left hidden sm:table-cell">Type</th><th class="px-4 py-3 text-right">Montant</th><th class="px-4 py-3 text-center">Échéance</th><th class="px-4 py-3 text-right">Action</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                    <tr v-for="s in rows" :key="s.id" class="hover:bg-slate-50 dark:hover:bg-slate-900/30">
                        <td class="px-4 py-3">
                            <p class="font-medium text-slate-800 dark:text-slate-100">{{ s.name }}</p>
                            <p v-if="s.merchant_name" class="text-xs text-slate-400">🏢 {{ s.merchant_name }}</p>
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="s.kind === 'charge' ? 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/40' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/40'">
                                {{ s.kind === 'charge' ? 'Charge fixe' : 'Abonnement' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right font-bold text-slate-900 dark:text-white">{{ fmtEUR(s.amount) }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-bold" :class="badgeClass(s)">{{ badgeText(s) }}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button @click="pay(s)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700">✓ Payé</button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="p-12 text-center text-sm text-slate-400">Aucune échéance dans l’horizon sélectionné ({{ horizonLabel }}).</p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { api, fmtEUR } from '../api/client';
import { getModule9Settings } from '../composables/module9';

interface DueItem {
    id: number; name: string; kind?: string; merchant_name?: string | null;
    amount: number; next_due_date: string | null; days_until_due: number; status: string;
}

const horizon = ref(30);
const items = ref<DueItem[]>([]);
const error = ref(''); const success = ref('');
const settings = getModule9Settings();

const overdue = computed(() => items.value.filter((s) => s.status === 'active' && s.days_until_due < 0));
const horizonLabel = horizon.value >= 3650 ? 'toutes' : `${horizon.value} jours`;

// Tri par urgence : retards d’abord, puis jours restants croissants.
const rows = computed(() => [...items.value]
    .filter((s) => s.status === 'active')
    .sort((a, b) => a.days_until_due - b.days_until_due)
    .slice(0, 40));

const badgeClass = (s: DueItem) => s.days_until_due < 0 ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/40'
    : s.days_until_due <= settings.alert_days ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40'
    : 'bg-slate-100 text-slate-600 dark:bg-slate-700';
const badgeText = (s: DueItem) => s.days_until_due < 0 ? `Retard ${Math.abs(s.days_until_due)} j`
    : s.days_until_due === 0 ? "Aujourd'hui" : `Dans ${s.days_until_due} j`;

async function load() {
    error.value = ''; success.value = '';
    try {
        const raw = await api<unknown>('/subscriptions?include_paused=1');
        const parsed = raw as { data?: DueItem[] } | DueItem[];
        items.value = Array.isArray(parsed) ? parsed : (parsed.data ?? []);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function pay(s: DueItem) {
    if (!window.confirm(`Marquer « ${s.name} » (${fmtEUR(s.amount)}) comme payé aujourd'hui ?`)) return;
    try {
        await api(`/subscriptions/${s.id}/pay`, { method: 'POST', body: {} });
        success.value = `« ${s.name} » marqué payé — échéance repoussée d’un cycle.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Action impossible.';
    }
}

onMounted(load);
</script>
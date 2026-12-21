<template>
    <div class="mx-auto max-w-5xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Simulations</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Scénarios de prêt neufs (what-if) — mensuelle, coût total, et gains d'un prépaiement éventuel.</p>
        </header>

        <!-- Formulaire -->
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Capital emprunté (€) *</span>
                    <input v-model.number="form.principal" type="number" min="100" step="1000"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Taux annuel (%) *</span>
                    <input v-model.number="form.annual_rate_pct" type="number" min="0" max="50" step="0.05"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Durée (mois) *</span>
                    <input v-model.number="form.duration_months" type="number" min="1" max="1200" step="1"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Assurance mensuelle (€) — facultatif</span>
                    <input v-model.number="form.insurance_monthly" type="number" min="0" step="1"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Prépaiement (€) — facultatif</span>
                    <input v-model.number="form.lump_amount" type="number" min="0" step="100"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Prépaiement au mois n°</span>
                    <input v-model.number="form.lump_at_month" type="number" min="1" max="1200" step="1"
                           class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <button :disabled="computing" @click="compute()" class="rounded-lg bg-violet-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-violet-700 disabled:opacity-50">{{ computing ? 'Calcul…' : '▶ Simuler' }}</button>
                <button v-if="result" @click="saveScenario()" class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900">💾 Enregistrer le scénario</button>
                <input v-if="result" v-model="scenarioName" type="text" maxlength="120"
                       placeholder="Nom du scénario (ex : Immobilier 200k)"
                       class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
            </div>
        </section>

        <!-- Résultats -->
        <section v-if="result" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div class="rounded-2xl border border-cyan-200 bg-cyan-50/60 p-5 dark:border-cyan-900">
                <p class="text-xs uppercase tracking-wide text-cyan-600">Mensualité (assurance incluse)</p>
                <p class="mt-1 text-3xl font-bold text-cyan-700 dark:text-cyan-300">{{ fmtEUR(result.monthly_payment) }}</p>
                <p v-if="Number(result.params?.insurance_monthly ?? 0) > 0" class="text-xs text-slate-500">dont {{ fmtEUR(Number(result.params?.insurance_monthly)) }} d'assurance</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Intérêts totaux</p>
                <p class="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">{{ fmtEUR(result.total_interest) }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
                <p class="text-xs uppercase tracking-wide text-slate-400">Coût total (hors capital)</p>
                <p class="mt-1 text-2xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(result.total_cost - result.principal) }}</p>
            </div>
        </section>

        <!-- Gains du prépaiement -->
        <section v-if="result?.with_prepayment" class="rounded-2xl border p-5" :class="prepayOk ? 'border-emerald-200 bg-emerald-50/60 dark:border-emerald-900' : 'border-amber-200 bg-amber-50/60 dark:border-amber-900'">
            <template v-if="prepayOk">
                <p class="mb-1 font-bold text-emerald-700">⚡ Gains du prépaiement</p>
                <p class="text-sm text-emerald-800 dark:text-emerald-300">
                    Vous économisez <strong>{{ fmtEUR(result.with_prepayment.interest_saved) }}</strong> d'intérêts et réduisez la durée de
                    <strong>{{ result.with_prepayment.duration_saved_months }} mois</strong>
                    (prêt soldé au {{ result.with_prepayment.final_months }}-ième versement).
                </p>
            </template>
            <template v-else>
                <p class="mb-1 font-bold text-amber-700">⚠️ Prépaiement insuffisant</p>
                <p class="text-sm text-amber-800 dark:text-amber-300">Ce palier ne permet pas de réduire la durée avec ce versement — augmentez le montant ou anticipez sa date.</p>
            </template>
        </section>

        <!-- Scénarios enregistrés -->
        <section v-if="saved.length" class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
            <h2 class="border-b border-slate-100 px-5 py-4 text-sm font-bold uppercase tracking-wide text-slate-500 dark:border-slate-700">📚 Scénarios enregistrés</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="s in saved" :key="s.id" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                    <div>
                        <p class="font-medium text-slate-800 dark:text-slate-100">{{ s.name }}</p>
                        <p class="text-xs text-slate-400">{{ fmtEUR(Number(s.params.principal)) }} · {{ Number(s.params.annual_rate_pct) }} % · {{ Number(s.params.duration_months) }} mois</p>
                    </div>
                    <div class="flex gap-2">
                        <button @click="applyScenario(s)" class="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-violet-700">▶ Relancer</button>
                        <button @click="removeSaved(s.id)" class="rounded-lg px-2 py-1.5 text-xs font-semibold text-rose-500 transition hover:bg-rose-50 dark:hover:bg-rose-950/40">🗑</button>
                    </div>
                </li>
            </ul>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, fmtEUR } from '../api/client';

interface SimResult {
    params: Record<string, unknown>;
    monthly_payment: number;
    total_interest: number;
    total_cost: number;
    principal: number;
    with_prepayment: { interest_saved: number; duration_saved_months: number | null; final_months: number | null } | null;
}
interface SavedSim { id: string; name: string; params: Record<string, unknown>; }

const form = reactive({
    principal: 200000, annual_rate_pct: 3.5, duration_months: 240,
    insurance_monthly: '' as number | '', lump_amount: '' as number | '', lump_at_month: 1,
});
const result = ref<SimResult | null>(null);
const saved = ref<SavedSim[]>([]);
const scenarioName = ref('');
const computing = ref(false);
const error = ref('');

const prepayOk = computed(() => {
    const w = result.value?.with_prepayment;
    return !!w && w.final_months !== null;
});

function buildParams() {
    return {
        principal: form.principal,
        annual_rate_pct: form.annual_rate_pct,
        duration_months: form.duration_months,
        ...(form.insurance_monthly ? { insurance_monthly: form.insurance_monthly } : {}),
        ...(form.lump_amount ? { lump_amount: form.lump_amount, lump_at_month: form.lump_at_month || 1 } : {}),
    };
}

async function compute() {
    computing.value = true; error.value = '';
    try {
        result.value = await api<SimResult>('/simulations/compute', { method: 'POST', body: buildParams() });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Calcul impossible.';
        result.value = null;
    } finally { computing.value = false; }
}

async function saveScenario() {
    error.value = '';
    try {
        await api('/simulations', { method: 'POST', body: { name: scenarioName.value || `Scénario du ${new Date().toLocaleDateString('fr-FR')}`, params: buildParams() } });
        await loadSaved();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function loadSaved() {
    try {
        const r = await api<{ simulations?: SavedSim[] }>('/simulations');
        saved.value = r.simulations ?? [];
    } catch { /* silencieux : liste vide par défaut */ }
}

function applyScenario(s: SavedSim) {
    form.principal = Number(s.params.principal);
    form.annual_rate_pct = Number(s.params.annual_rate_pct);
    form.duration_months = Number(s.params.duration_months);
    scenarioName.value = s.name;
    compute();
}

async function removeSaved(id: string) {
    if (!window.confirm('Supprimer ce scénario ?')) return;
    try {
        await api(`/simulations/${id}`, { method: 'DELETE' });
        saved.value = saved.value.filter((x) => x.id !== id);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(loadSaved);
</script>

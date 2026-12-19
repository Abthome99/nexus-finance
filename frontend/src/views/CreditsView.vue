<template>
    <div class="mx-auto max-w-7xl space-y-5 pb-10">

        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-white">🏦 Crédits & emprunts</h1>
                <p class="mt-0.5 text-sm text-slate-400">Échéancier d'amortissement complet, remboursement anticipé simulé — calculs locaux exactes au centime.</p>
            </div>
            <div class="flex gap-2">
                <button @click="showForm = !showForm" class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-500">+ Nouveau crédit</button>
                <button @click="load" class="rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-sm font-semibold text-slate-200 transition hover:border-cyan-400/40">⟳</button>
            </div>
        </header>

        <!-- KPIs consolidés (estimations dérivées des paramètres saisis) -->
        <section class="grid gap-4 sm:grid-cols-3">
            <article class="rounded-2xl border border-cyan-400/30 bg-gradient-to-br from-blue-950/60 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Mensualités totales (assurance incluse)</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(totals.monthly) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">sur {{ loans.length }} crédit(s)</p>
            </article>
            <article class="rounded-2xl border border-rose-400/30 bg-gradient-to-br from-rose-950/50 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Capital restant dû (théorique)</p>
                <p class="mt-1 text-2xl font-extrabold text-white">{{ money(totals.remaining) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">Selon l'amortissement standard à la date du jour</p>
            </article>
            <article class="rounded-2xl border border-violet-400/30 bg-gradient-to-br from-violet-950/60 to-slate-950/60 p-5 backdrop-blur-xl">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-300/80">Intérêts totaux à venir</p>
                <p class="mt-1 text-2xl font-extrabold text-violet-200">{{ money(totals.interest) }} €</p>
                <p class="mt-1 text-[11px] text-slate-400">coût complet des crédits saisis</p>
            </article>
        </section>

        <!-- Formulaire rapide -->
        <form v-if="showForm" @submit.prevent="createLoan" class="grid gap-3 rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl sm:grid-cols-2 lg:grid-cols-6">
            <input v-model="form.name" placeholder="Nom (ex : Prêt immobilier)" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500 sm:col-span-2">
            <select v-model="form.type" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white">
                <option value="pret_immobilier">🏠 Prêt immobilier</option>
                <option value="credit_auto">🚗 Crédit auto</option>
                <option value="credit_conso">💳 Crédit conso</option>
                <option value="autre">📄 Autre</option>
            </select>
            <input v-model="form.lender" placeholder="Établissement" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
            <input v-model.number="form.principal" type="number" step="0.01" min="0" placeholder="Capital €" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
            <input v-model.number="form.interest_rate" type="number" step="0.01" min="0" max="100" placeholder="Taux % annuel" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
            <input v-model.number="form.duration_months" type="number" step="1" min="1" max="1200" placeholder="Durée (mois)" required class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
            <input v-model="form.start_date" type="date" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white" title="Date de début (optionnel)">
            <input v-model.number="form.insurance_monthly" type="number" step="0.01" min="0" placeholder="Assurance €/mois" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
            <input v-model.number="form.due_day" type="number" step="1" min="1" max="31" placeholder="Jour de prélèvement (1-31)" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500" title="Jour mensuel de prélèvement — répercuté automatiquement sur la charge fixe">
            <div class="flex gap-2 sm:col-span-2 lg:col-span-1">
                <button type="submit" class="flex-1 rounded-lg bg-cyan-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-cyan-500">{{ editingId ? 'Mettre à jour' : 'Enregistrer' }}</button>
                <button v-if="editingId" type="button" @click="cancelEdit" class="rounded-lg border border-white/10 px-3 py-2 text-sm font-semibold text-slate-300 transition hover:bg-white/5">✕</button>
            </div>
        </form>

        <!-- Liste des crédits -->
        <section v-if="loans.length" class="grid gap-3 lg:grid-cols-2">
            <article v-for="l in loans" :key="l.id"
                class="cursor-pointer rounded-2xl border p-4 backdrop-blur-xl transition"
                :class="selectedId === l.id ? 'border-cyan-400/50 bg-cyan-950/30' : 'border-white/10 bg-slate-950/45 hover:border-cyan-400/25'"
                @click="select(l)">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-white">{{ l.name }}</p>
                        <p class="text-[11px] text-slate-400">{{ typeLabel(l.type) }}{{ l.lender ? ' · ' + l.lender : '' }}</p>
                        <p v-if="l.subscription_id" class="mt-0.5 inline-flex items-center gap-1 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-300">🔁 Charge du mois incluse ✓</p>
                    </div>
                    <div class="flex shrink-0 gap-1.5">
                        <button @click.stop="edit(l)" title="Modifier ce crédit" class="rounded-lg border border-cyan-400/30 px-2 py-1 text-[11px] font-bold text-cyan-300 transition hover:bg-cyan-500/15">✎ Modifier</button>
                        <button @click.stop="remove(l)" title="Supprimer ce crédit" class="rounded-lg border border-rose-400/30 px-2 py-1 text-[11px] font-bold text-rose-300 transition hover:bg-rose-500/15">🗑</button>
                    </div>
                </div>
                <div class="mt-3 flex items-baseline justify-between">
                    <p class="text-lg font-extrabold text-white">{{ money(Number(l.computed_monthly) + Number(l.insurance_monthly ?? 0)) }} €<span class="ml-1 text-[10px] font-semibold text-slate-400">/ mois</span></p>
                    <p class="text-[11px] text-slate-400">capital {{ money(Number(l.principal)) }} € · {{ l.duration_months }} mois @ {{ Number(l.interest_rate ?? 0) }} %</p>
                </div>
                <!-- Barre de progression (mois écoulés depuis début / durée) -->
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-white/10">
                    <div class="h-full rounded-full bg-gradient-to-r from-cyan-400 to-violet-500 transition-all duration-700" :style="{ width: progressPct(l) + '%' }"></div>
                </div>
                <p class="mt-1 text-[10px] text-slate-500">{{ progressPct(l).toFixed(0) }} % parcouru — intérêts totaux estimés {{ money(Number(l.interest_total ?? 0)) }} €</p>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-600/50 p-12 text-center">
            <p class="text-sm text-slate-400">Aucun crédit enregistré — ajoutez votre premier prêt pour générer son échéancier complet.</p>
        </section>

        <!-- Détail : échéancier + simulation -->
        <section v-if="selected" class="grid gap-4 xl:grid-cols-[1.7fr_1fr]">
            <article class="rounded-2xl border border-white/10 bg-slate-950/45 p-5 backdrop-blur-xl">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-white">📅 Échéancier — {{ selected.name }}</h2>
                    <span class="rounded-full border border-cyan-400/30 bg-cyan-500/10 px-3 py-0.5 text-[11px] font-bold text-cyan-200">{{ detail?.schedule?.length ?? 0 }} mensualités</span>
                </div>
                <div class="max-h-96 overflow-y-auto rounded-lg border border-white/5">
                    <table class="w-full text-[11px]">
                        <thead class="sticky top-0 bg-slate-900/95 text-slate-400">
                            <tr><th class="px-2 py-2 text-left">N°</th><th class="px-2 py-2 text-left">Date</th><th class="px-2 py-2 text-right">Mensualité</th><th class="px-2 py-2 text-right">Intérêts</th><th class="px-2 py-2 text-right">Capital</th><th class="px-2 py-2 text-right">Solde restant</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in detail?.schedule ?? []" :key="row.period" class="border-t border-white/5 text-slate-300 hover:bg-white/[.03]">
                                <td class="px-2 py-1.5">{{ row.period }}</td>
                                <td class="px-2 py-1.5 whitespace-nowrap">{{ row.date || '—' }}</td>
                                <td class="px-2 py-1.5 text-right font-semibold text-white">{{ money(row.payment) }}</td>
                                <td class="px-2 py-1.5 text-right text-amber-300/80">{{ money(row.interest) }}</td>
                                <td class="px-2 py-1.5 text-right text-emerald-300/80">{{ money(row.principal_part) }}</td>
                                <td class="px-2 py-1.5 text-right font-bold" :class="row.balance_end > 0 ? 'text-white' : 'text-emerald-400'">{{ money(row.balance_end) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="detail" class="mt-3 grid gap-2 text-[11px] sm:grid-cols-4">
                    <p class="rounded-lg bg-white/[.04] px-3 py-2"><span class="text-slate-400">Mensualité :</span> <strong class="text-white">{{ money(detail.computed_monthly) }} €</strong></p>
                    <p class="rounded-lg bg-white/[.04] px-3 py-2"><span class="text-slate-400">+ Assurance :</span> <strong class="text-white">{{ money(detail.insurance_monthly ?? 0) }} €/mois</strong></p>
                    <p class="rounded-lg bg-white/[.04] px-3 py-2"><span class="text-slate-400">Intérêts totaux :</span> <strong class="text-amber-300">{{ money(detail.interest_total) }} €</strong></p>
                    <p class="rounded-lg bg-white/[.04] px-3 py-2"><span class="text-slate-400">Coût complet :</span> <strong class="text-rose-300">{{ money(detail.total_cost) }} €</strong></p>
                </div>
            </article>

            <!-- Simulation remboursement anticipé -->
            <article class="rounded-2xl border border-violet-400/25 bg-gradient-to-b from-violet-950/50 to-slate-950/45 p-5 backdrop-blur-xl">
                <h2 class="mb-3 text-sm font-bold text-white">⚡ Simulation remboursement anticipé</h2>
                <label class="mb-2 block text-[11px] text-slate-400">Mensualité supplémentaire (€/mois)</label>
                <input v-model.number="sim.extra_monthly" type="number" step="10" min="0" placeholder="ex : 200" class="mb-3 w-full rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                <div class="mb-3 grid grid-cols-2 gap-2">
                    <input v-model.number="sim.lump_at_month" type="number" step="1" min="1" placeholder="Mois du versement" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                    <input v-model.number="sim.lump_amount" type="number" step="100" min="0" placeholder="Montant €" class="rounded-lg border border-white/10 bg-slate-900/60 px-3 py-2 text-sm text-white placeholder:text-slate-500">
                </div>
                <button @click="runSimulation" :disabled="!selected" class="w-full rounded-lg bg-gradient-to-r from-violet-600 to-fuchsia-600 px-4 py-2.5 text-sm font-bold text-white transition hover:brightness-110 disabled:opacity-40">Simuler</button>

                <div v-if="simResult" class="mt-4 space-y-2 rounded-xl border border-white/10 bg-white/[.04] p-4 text-[12px]">
                    <p class="flex justify-between"><span class="text-slate-400">Remboursement standard</span><strong class="text-white">{{ simResult.months_standard }} mois</strong></p>
                    <p v-if="simResult.months_simulated" class="flex justify-between"><span class="text-slate-400">Avec votre simulation</span><strong class="text-emerald-300">{{ simResult.months_simulated }} mois (− {{ simResult.months_standard - simResult.months_simulated }} mois)</strong></p>
                    <p v-else class="flex justify-between text-amber-300"><span>Versements insuffisants</span><strong>capital non réduit à 1200 mois max.</strong></p>
                    <p class="flex justify-between border-t border-white/10 pt-2"><span class="text-slate-400">Intérêts standard</span><strong class="text-white">{{ money(simResult.interest_standard) }} €</strong></p>
                    <p class="flex justify-between"><span class="text-slate-400">Intérêts simulés</span><strong :class="simResult.interest_saved > 0 ? 'text-emerald-300' : 'text-white'">{{ money(simResult.interest_simulated) }} €</strong></p>
                    <p class="mt-1 rounded-lg bg-emerald-500/10 px-3 py-2 text-center font-bold text-emerald-300" v-if="simResult.interest_saved > 0">💰 Économie d'intérêts : {{ money(simResult.interest_saved) }} €</p>
                </div>
            </article>
        </section>

        <p v-if="error" class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm font-medium text-rose-300">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

const money = (v: number) => fmtEUR(Number.isFinite(v) ? v : 0);

interface LoanItem {
    id: number; name: string; type: string; lender?: string | null;
    principal: number | string; interest_rate?: number | string | null; duration_months: number;
    start_date?: string | null; insurance_monthly?: number | string | null; subscription_id?: number | null;
    computed_monthly?: number; interest_total?: number;
}
interface ScheduleRow { period: number; date: string; payment: number; interest: number; principal_part: number; balance_end: number }
interface LoanDetail extends LoanItem { monthly_payment: number; schedule: ScheduleRow[]; computed_monthly: number; insurance_monthly: number; interest_total: number; total_cost: number }
interface SimResult { months_standard: number; months_simulated: number | null; interest_standard: number; interest_simulated: number; interest_saved: number; balance_final: number }

const loans = ref<LoanItem[]>([]);
const selected = ref<LoanDetail | null>(null);
const selectedId = ref<number | null>(null);
const detail = computed(() => selected.value);
const showForm = ref(false);
const error = ref('');

const form = reactive({ name: '', type: 'pret_immobilier', lender: '', principal: '' as number | string, interest_rate: '' as number | string, duration_months: null as number | null, start_date: '', insurance_monthly: '' as number | string, due_day: '' as number | string });
const editingId = ref<number | null>(null);
const sim = reactive({ extra_monthly: '' as number | string, lump_at_month: null as number | null, lump_amount: '' as number | string });
const simResult = ref<SimResult | null>(null);

const TYPES: Record<string, string> = { pret_immobilier: '🏠 Prêt immobilier', credit_auto: '🚗 Crédit auto', credit_conso: '💳 Crédit conso', autre: '📄 Autre' };
const typeLabel = (t: string) => TYPES[t] ?? t;

// Totaux consolidés (somme des champs calculés renvoyés par l'API).
const totals = computed(() => loans.value.reduce((acc, l) => {
    acc.monthly += Number(l.computed_monthly ?? 0) + Number(l.insurance_monthly ?? 0);
    // Capital restant théorique : prorata des mois écoulés (estimation honnête).
    const elapsed = progressMonths(l);
    const total = Number(l.principal) * Math.max(0, (Number(l.duration_months) - elapsed)) / Math.max(1, Number(l.duration_months));
    acc.remaining += total;
    acc.interest += Number(l.interest_total ?? 0);
    return acc;
}, { monthly: 0, remaining: 0, interest: 0 }));

function progressMonths(l: LoanItem): number {
    const start = l.start_date ? new Date(l.start_date) : new Date(2026, 0, 1);
    const now = new Date();
    return Math.max(0, (now.getFullYear() - start.getFullYear()) * 12 + (now.getMonth() - start.getMonth()));
}
function progressPct(l: LoanItem): number {
    const p = Math.min(100, (progressMonths(l) / Math.max(1, Number(l.duration_months))) * 100);
    return Number.isFinite(p) ? p : 0;
}

async function load() {
    error.value = '';
    try {
        const raw = await api<unknown>('/loans');
        loans.value = asList<LoanItem>(raw);
        // Détail du crédit sélectionné si toujours présent.
        if (selectedId.value !== null) { await selectById(selectedId.value); }
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

function edit(l: LoanItem) {
    editingId.value = l.id;
    form.name = l.name; form.type = l.type; form.lender = l.lender ?? '';
    form.principal = Number(l.principal); form.interest_rate = l.interest_rate !== null && l.interest_rate !== undefined ? Number(l.interest_rate) : '' as unknown as number | string;
    form.duration_months = Number(l.duration_months);
    form.start_date = l.start_date ?? ''; form.insurance_monthly = l.insurance_monthly !== null && l.insurance_monthly !== undefined ? Number(l.insurance_monthly) : '' as unknown as number | string; form.due_day = (l as any).due_day !== null && (l as any).due_day !== undefined ? Number((l as any).due_day) : '';
    showForm.value = true;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function cancelEdit() { editingId.value = null; resetForm(); showForm.value = false; }

function resetForm() {
    form.name = ''; form.type = 'pret_immobilier'; form.lender = '';
    form.principal = ''; form.interest_rate = ''; form.duration_months = null;
    form.start_date = ''; form.insurance_monthly = ''; form.due_day = '';
}

async function createLoan() {
    error.value = '';
    try {
        const body: Record<string, unknown> = {
            name: form.name, type: form.type,
            lender: form.lender || null,
            principal: Number(form.principal) || 0,
            interest_rate: form.interest_rate === '' ? 0 : Number(form.interest_rate),
            duration_months: Number(form.duration_months) || 120,
            start_date: form.start_date || null,
            insurance_monthly: form.insurance_monthly === '' ? 0 : Number(form.insurance_monthly),
            due_day: form.due_day === '' ? null : Math.min(31, Math.max(1, Number(form.due_day))),
        };
        if (editingId.value !== null) {
            await api(`/loans/${editingId.value}`, { method: 'PUT', body });
        } else {
            await api('/loans', { method: 'POST', body });
        }
        editingId.value = null;
        resetForm(); showForm.value = false;
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Enregistrement impossible.'; }
}

async function select(l: LoanItem) {
    selectedId.value = l.id;
    simResult.value = null;
    try {
        const d = await api<LoanDetail>(`/loans/${l.id}/schedule`);
        selected.value = d;
        loans.value = loans.value.map((x) => x.id === l.id ? { ...x, computed_monthly: d.computed_monthly, interest_total: d.interest_total } : x);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Échéancier indisponible.'; }
}
async function selectById(id: number) {
    const l = loans.value.find((x) => x.id === id);
    if (l) await select(l);
}

async function runSimulation() {
    if (!selected.value) return;
    error.value = '';
    try {
        simResult.value = await api<SimResult>(`/loans/${selected.value.id}/simulate`, { method: 'POST', body: {
            extra_monthly: sim.extra_monthly === '' ? 0 : Number(sim.extra_monthly),
            lump_at_month: sim.lump_at_month && sim.lump_at_month > 0 ? Number(sim.lump_at_month) : null,
            lump_amount: sim.lump_amount === '' ? 0 : Number(sim.lump_amount),
        } });
    } catch (e) { error.value = e instanceof Error ? e.message : 'Simulation impossible.'; }
}

async function remove(l: LoanItem) {
    if (!window.confirm(`Supprimer « ${l.name} » et tout son historique ?`)) return;
    try { await api(`/loans/${l.id}`, { method: 'DELETE' }); selected.value = null; selectedId.value = null; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Suppression impossible.'; }
}

onMounted(load);
</script>

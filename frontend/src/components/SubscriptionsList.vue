<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ title }}</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">{{ description }}</p>
            </div>
            <button @click="toggleForm" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-indigo-700">
                {{ showForm ? 'Fermer' : (editingId ? 'Modifier' : '+ Nouvelle') }}
            </button>
        </header>

        <!-- Formulaire ajout / édition -->
        <form v-if="showForm" @submit.prevent="onSubmit" class="rounded-2xl border border-indigo-200 bg-indigo-50/40 p-6 dark:border-indigo-900">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Nom *</span>
                    <input v-model="form.name" type="text" required placeholder="Ex : Loyer, Netflix…"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label v-if="!kind" class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Type *</span>
                    <select v-model="form.kind" required class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="charge">Charge fixe</option>
                        <option value="subscription">Abonnement</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Montant *</span>
                    <input v-model="form.amount" type="number" step="0.01" min="0.01" required placeholder="0.00"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Devise</span>
                    <select v-model="form.currency" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="EUR">EUR (€)</option>
                        <option value="CHF">CHF</option>
                        <option value="USD">USD ($)</option>
                        <option value="GBP">GBP (£)</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Fréquence *</span>
                    <select v-model="form.frequency" required class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="monthly">Mensuel</option>
                        <option value="quarterly">Trimestriel</option>
                        <option value="semi_annual">Semestriel</option>
                        <option value="yearly">Annuel</option>
                        <option value="weekly">Hebdomadaire (ancien)</option>
                        <option value="daily">Quotidien (ancien)</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Premier prélèvement</span>
                    <input v-model="form.first_charge" type="date"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Date de début</span>
                    <input v-model="form.start_date" type="date"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Date de fin (éventuelle)</span>
                    <input v-model="form.end_date" type="date"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Mode de paiement</span>
                    <select v-model="form.payment_method" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Non défini —</option>
                        <option v-for="(label, key) in PAYMENT_METHODS" :key="key" :value="key">{{ label }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Référence du contrat</span>
                    <input v-model="form.contract_reference" type="text" maxlength="80" placeholder="Ex : CT-2026-0042"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">N° client (facultatif)</span>
                    <input v-model="form.client_number" type="text" maxlength="80"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Date de souscription</span>
                    <input v-model="form.subscribed_at" type="date"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Fin de période d'essai</span>
                    <input v-model="form.trial_end_date" type="date"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Conditions de renouvellement</span>
                    <textarea v-model="form.renewal_conditions" rows="2" maxlength="1000" placeholder="Ex : reconduction tacite, résiliable à tout moment, augmentation prévue…"
                        class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Catégorie</span>
                    <select v-model="form.category_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Aucune —</option>
                        <option v-for="c in cats" :key="c.id" :value="c.id">{{ c.icon ? c.icon + ' ' : '' }}{{ c.name }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Fournisseur / organisme</span>
                    <select v-model="form.merchant_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Non rattaché —</option>
                        <option v-for="m in merchants" :key="m.id" :value="m.id">{{ m.name }}</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Compte de paiement</span>
                    <select v-model="form.account_id" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="">— Non défini —</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ fmtEUR(a.balance) }})</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Statut</span>
                    <select v-model="form.status" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <option value="active">Active</option>
                        <option value="trial">En période d'essai</option>
                        <option value="expired">Expiré(e)</option>
                        <option value="suspended">Suspendue</option>
                        <option value="cancelled">Résiliiée</option>
                        <option value="terminated">Terminée</option>
                        <option value="archived">Archivée</option>
                    </select>
                </label>
                <label v-if="editingId" class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Pièce justificative{{ currentDoc ? ` (actuel : ${currentDoc})` : '' }}</span>
                    <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" @change="onDocChange"
                        class="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                </label>
                <label v-if="currentDoc" class="flex items-end">
                    <a :href="docUrl(editingId!)" target="_blank" rel="noopener"
                        class="text-xs font-semibold text-indigo-600 hover:underline">📎 Télécharger la pièce actuelle</a>
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-600">Notes</span>
                    <input v-model="form.notes" type="text" maxlength="500" placeholder="N° contrat, rappel…"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                </label>
            </div>
            <div class="mt-4 flex gap-3">
                <button type="submit" class="rounded-lg bg-indigo-600 px-6 py-2.5 text-sm font-bold text-white hover:bg-indigo-700">{{ editingId ? 'Enregistrer' : 'Ajouter' }}</button>
                <button type="button" @click="resetForm" class="rounded-lg border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-white dark:border-slate-700">Réinitialiser</button>
            </div>
        </form>

        <!-- Cartes -->
        <section v-if="items.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <article v-for="s in items" :key="s.id" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                <div class="mb-3 flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="truncate font-bold text-slate-900 dark:text-white">{{ s.name }}</h3>
                        <p v-if="s.category" class="mt-0.5 inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold" :style="{ backgroundColor: (s.category.color || '#6366f1') + '1a', color: s.category.color || '#6366f1' }">
                            <span class="h-1.5 w-1.5 rounded-full" :style="{ backgroundColor: s.category.color || '#6366f1' }"></span>{{ s.category.name }}
                        </p>
                        <p v-else-if="s.merchant_name" class="mt-0.5 truncate text-[11px] font-medium text-slate-400">🏢 {{ s.merchant_name }}</p>
                    </div>
                    <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold" :class="statusClass(s.status)">{{ statusLabel(s.status) }}</span>
                </div>

                <div class="flex items-baseline gap-2">
                    <p class="text-xl font-bold text-slate-900 dark:text-white">{{ fmtEUR(s.amount) }}</p>
                    <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-700">{{ frequencyLabel(s.frequency) }}</span>
                </div>
                <p class="mt-1 text-xs text-slate-400">≈ {{ fmtEUR(s.monthly_equivalent) }} / mois · soit {{ fmtEUR(Math.round(s.monthly_equivalent * 12)) }} / an</p>

                <div class="mt-3 space-y-1.5 border-t border-slate-100 pt-3 text-xs dark:border-slate-700">
                    <p :class="dueClass(s)"><span class="font-semibold">Échéance :</span> {{ dueText(s) }}</p>
                    <p v-if="s.start_date || s.end_date" class="text-slate-500 dark:text-slate-400">📅 Contrat : {{ s.start_date ?? 'début inconnu' }} → {{ s.end_date ?? 'aucune fin prévue' }}</p>
                    <p v-if="s.contract_reference" class="text-slate-500 dark:text-slate-400">🔖 Réf. contrat : <span class="font-mono">{{ s.contract_reference }}</span></p>
                    <p v-if="s.client_number" class="text-slate-500 dark:text-slate-400">👤 N° client : {{ s.client_number }}</p>
                    <p v-if="s.payment_method && PAYMENT_METHODS[s.payment_method]" class="text-slate-500 dark:text-slate-400">💳 {{ PAYMENT_METHODS[s.payment_method] }}</p>
                    <p v-if="s.account" class="text-slate-500 dark:text-slate-400"><span class="font-semibold">Compte :</span> {{ s.account.name }}</p>
                    <p v-if="trialInfo(s)" class="font-semibold text-cyan-600 dark:text-cyan-400">{{ trialInfo(s) }}</p>
                    <p v-if="s.subscribed_at" class="text-slate-500 dark:text-slate-400">📆 Souscrit depuis le {{ s.subscribed_at }}</p>
                    <p v-if="s.renewal_conditions" class="truncate text-slate-400" :title="s.renewal_conditions">🔄 {{ s.renewal_conditions }}</p>
                    <p v-if="s.document_filename" class="text-indigo-500">📎 Pièce justificative disponible</p>
                    <p v-if="s.last_paid_at" class="text-emerald-600/80">Dernier paiement : {{ s.last_paid_at }}</p>
                    <p v-if="s.notes" class="truncate text-slate-400" :title="s.notes">📝 {{ s.notes }}</p>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button @click="paySub(s)" :disabled="s.status !== 'active'" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-40">✓ Payé</button>
                    <button @click="editSub(s)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300">✎ Modifier</button>
                    <template v-for="a in actionsFor(s)" :key="a.status">
                        <button @click="applyStatus(s, a.status)" class="rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                            :class="a.cls">{{ a.label }}</button>
                    </template>
                    <button @click="removeSub(s)" class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-semibold text-red-600 transition hover:bg-red-50 dark:border-red-900">🗑 Supprimer</button>
                </div>
            </article>
        </section>
        <section v-else class="rounded-2xl border border-dashed border-slate-300 p-12 text-center dark:border-slate-700">
            <p class="text-sm text-slate-400">{{ emptyMessage }}</p>
        </section>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
        <p v-else-if="success" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/30">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { api, asList, fmtEUR } from '../api/client';

interface Category { id: string; name: string; icon?: string; color?: string; }
interface Account { id: string; name: string; balance: number | string; }
interface Merchant { id: string; name: string; }
interface Sub {
    id: number; name: string; kind?: string; merchant_name?: string | null;
    frequency: string; amount: number; monthly_equivalent: number;
    next_due_date: string | null; days_until_due: number; status: string;
    last_paid_at: string | null; notes?: string | null;
    currency?: string;
    start_date?: string | null; end_date?: string | null;
    payment_method?: string | null;
    contract_reference?: string | null; client_number?: string | null;
    subscribed_at?: string | null; trial_end_date?: string | null; renewal_conditions?: string | null;
    document_filename?: string | null; document_original?: string | null;
    category?: { id: string; name: string; icon?: string; color?: string } | null;
    account?: { id: string; name: string } | null;
}

const props = withDefaults(defineProps<{
    kind?: 'charge' | 'subscription';
    title?: string;
    description?: string;
    emptyMessage?: string;
}>(), {
    kind: undefined,
    title: 'Charges & abonnements',
    description: '',
    emptyMessage: 'Aucun élément. Ajoutez votre première dépense récurrente.',
});

const items = ref<Sub[]>([]);
const cats = ref<Category[]>([]);
const accounts = ref<Account[]>([]);
const merchants = ref<Merchant[]>([]);
const showForm = ref(false);
const editingId = ref<number | null>(null);
const error = ref('');
const success = ref('');

const today = new Date().toISOString().slice(0, 10);
const form = reactive({
    name: '', kind: 'charge', frequency: 'monthly', amount: '', first_charge: today,
    category_id: '', merchant_id: '', account_id: '', status: 'active', notes: '',
    currency: 'EUR', start_date: '', end_date: '', payment_method: '',
    contract_reference: '', client_number: '', subscribed_at: '', trial_end_date: '',
    renewal_conditions: '',
});
const docFile = ref<File | null>(null);
const currentDoc = ref<string | null>(null);

const FREQUENCY_LABELS: Record<string, string> = {
    daily: 'Quotidien', weekly: 'Hebdomadaire', monthly: 'Mensuel',
    quarterly: 'Trimestriel', semi_annual: 'Semestriel', yearly: 'Annuel',
};
const frequencyLabel = (f: string) => FREQUENCY_LABELS[f] ?? f;
const PAYMENT_METHODS: Record<string, string> = {
    prelevement: 'Prélèvement automatique', carte: 'Carte bancaire',
    virement: 'Virement', cheque: 'Chèque', especes: 'Espèces', autre: 'Autre',
};
const STATUS_LABELS: Record<string, string> = {
    active: 'Active', trial: 'Essai', paused: 'Suspendue', suspended: 'Suspendue',
    cancelled: 'Résiliiée', terminated: 'Terminée', expired: 'Expiré(e)', archived: 'Archivée',
};
const statusLabel = (st: string) => STATUS_LABELS[st] ?? st;
const statusClass = (st: string) => st === 'active' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/40'
    : st === 'trial' ? 'bg-cyan-100 text-cyan-700 dark:bg-cyan-950/40'
    : st === 'expired' ? 'bg-zinc-200 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400'
    : (st === 'paused' || st === 'suspended') ? 'bg-amber-100 text-amber-700 dark:bg-amber-950/40'
    : st === 'cancelled' ? 'bg-rose-100 text-rose-700 dark:bg-rose-950/40'
    : st === 'terminated' ? 'bg-violet-100 text-violet-700 dark:bg-violet-950/40'
    : 'bg-slate-100 text-slate-500 dark:bg-slate-700';
const dueClass = (s: Sub) => s.days_until_due < 0 ? 'text-rose-600 font-semibold'
    : s.days_until_due <= 7 ? 'text-amber-500 font-semibold'
    : 'text-slate-500 dark:text-slate-400';
const dueText = (s: Sub) => {
    if (!s.next_due_date) return '— non planifiée —';
    if (s.days_until_due < 0) return `${s.next_due_date} · en retard de ${Math.abs(s.days_until_due)} j`;
    if (s.days_until_due === 0) return `Aujourd'hui (${s.next_due_date})`;
    return `${s.next_due_date} · dans ${s.days_until_due} j`;
};

function queryPath(): string {
    const hh = getHouseholdId();
    let p = '/subscriptions' + (hh ? '?household_id=' + encodeURIComponent(hh) : '');
    if (props.kind) p += (p.includes('?') ? '&' : '?') + 'kind=' + props.kind;
    return p;
}

// Petit import direct pour éviter la circularité stores↔views.
import { getHouseholdId } from '../api/client';

async function load() {
    error.value = '';
    try {
        const [subRaw, catRaw, accRaw, merRaw] = await Promise.all([
            api<unknown>(queryPath()),
            api<unknown>('/categories'),
            api<unknown>('/accounts'),
            api<unknown>('/merchants'),
        ]);
        const parsed = subRaw as { data?: Sub[] } | Sub[];
        items.value = Array.isArray(parsed) ? parsed : (parsed.data ?? []);
        cats.value = asList<Category>(catRaw);
        accounts.value = asList<Account>(accRaw);
        merchants.value = asList<Merchant>(merRaw);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

function toggleForm() { showForm.value = !showForm.value; if (!showForm.value) resetForm(); }

function resetForm() {
    editingId.value = null;
    form.name = ''; form.kind = props.kind ?? 'charge'; form.frequency = 'monthly';
    form.amount = ''; form.first_charge = today; form.category_id = '';
    form.merchant_id = ''; form.account_id = ''; form.status = 'active'; form.notes = '';
    form.currency = 'EUR'; form.start_date = ''; form.end_date = '';
    form.payment_method = ''; form.contract_reference = ''; form.client_number = '';
    form.subscribed_at = ''; form.trial_end_date = ''; form.renewal_conditions = '';
    docFile.value = null; currentDoc.value = null;
}

function editSub(s: Sub) {
    editingId.value = s.id;
    form.name = s.name; form.kind = s.kind ?? (props.kind ?? 'charge');
    form.frequency = s.frequency; form.amount = String(s.amount);
    form.first_charge = s.next_due_date ?? today; form.category_id = s.category?.id ?? '';
    form.merchant_id = ''; // id non exposé par l’index : on laisse choisir à l’édition
    form.account_id = s.account?.id ?? ''; form.status = s.status === 'paused' ? 'suspended' : s.status;
    form.notes = s.notes ?? '';
    form.currency = s.currency ?? 'EUR';
    form.start_date = s.start_date ?? ''; form.end_date = s.end_date ?? '';
    form.payment_method = s.payment_method ?? '';
    form.subscribed_at = s.subscribed_at ?? ''; form.trial_end_date = s.trial_end_date ?? '';
    form.renewal_conditions = s.renewal_conditions ?? '';
    form.contract_reference = s.contract_reference ?? ''; form.client_number = s.client_number ?? '';
    currentDoc.value = s.document_original ?? null; docFile.value = null;
    showForm.value = true;
}

/** Actions contextuelles selon le statut actuel (règle : pas de bouton inerte). */
/** Bandeau d'essai : compte à rebours tant que l'essai court, puis mention « terminé ». */
function trialInfo(s: Sub): string | null {
    if (!s.trial_end_date) return null;
    if (s.status === 'trial') {
        const days = Math.ceil((new Date(s.trial_end_date).getTime() - Date.now()) / 86400000);
        return days > 0 ? `🧪 Période d'essai · se termine dans ${days} j` : '🧪 Période d\u2019essai terminée — pensez à résilier ou convertir';
    }
    return null;
}

function actionsFor(s: Sub): { status: string; label: string; cls: string }[] {
    const base = 'border border-slate-200 text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300';
    const out: { status: string; label: string; cls: string }[] = [];
    if (s.status === 'trial' || s.status === 'expired') {
        out.push({ status: 'active', label: '▶ Passer à l\u2019actif', cls: base });
        out.push({ status: 'cancelled', label: '✖ Résilier', cls: 'border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900' });
    }
    if (s.status === 'active') {
        out.push({ status: 'suspended', label: '⏸ Suspendre', cls: base });
        out.push({ status: 'cancelled', label: '✖ Résilier', cls: 'border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900' });
    } else if (s.status === 'paused' || s.status === 'suspended') {
        out.push({ status: 'active', label: '▶ Réactiver', cls: base });
        out.push({ status: 'cancelled', label: '✖ Résilier', cls: 'border border-rose-200 text-rose-600 hover:bg-rose-50 dark:border-rose-900' });
    } else if (s.status === 'cancelled') {
        out.push({ status: 'active', label: '▶ Réactiver', cls: base });
    }
    if (s.status !== 'archived' && s.status !== 'terminated') {
        out.push({ status: 'archived', label: '🗄 Archiver', cls: base });
    }
    return out;
}

async function applyStatus(s: Sub, newStatus: string) {
    const labels = STATUS_LABELS as Record<string, string>;
    if (!window.confirm(`Confirmer le passage de « ${s.name} » au statut « ${labels[newStatus] ?? newStatus} » ?`)) return;
    error.value = ''; success.value = '';
    try {
        await api(`/subscriptions/${s.id}/status`, { method: 'PATCH', body: { status: newStatus } });
        success.value = `« ${s.name} » → ${labels[newStatus] ?? newStatus}.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Changement de statut impossible.';
    }
}

function onDocChange(e: Event) {
    const input = e.target as HTMLInputElement;
    docFile.value = input.files && input.files.length ? input.files[0] : null;
}

function docUrl(id: number): string {
    return `/api/v1/subscriptions/${id}/document`;
}

async function onSubmit() {
    error.value = ''; success.value = '';
    const body: Record<string, unknown> = {
        name: form.name, amount: form.amount, frequency: form.frequency,
        kind: props.kind ?? form.kind,
        first_charge: form.first_charge || null,
        // next_due_date pilote le calendrier/dashboard : elle doit toujours suivre la
        // date saisie, sinon l'édition de date n'a aucun effet visible.
        next_due_date: form.first_charge || null,
        category_id: form.category_id || null,
        merchant_id: form.merchant_id || null,
        account_id: form.account_id || null,
        status: form.status, notes: form.notes || null,
        currency: form.currency || 'EUR',
        start_date: form.start_date || null, end_date: form.end_date || null,
        payment_method: form.payment_method || null,
        contract_reference: form.contract_reference || null,
        client_number: form.client_number || null,
        subscribed_at: form.subscribed_at || null,
        trial_end_date: form.trial_end_date || null,
        renewal_conditions: form.renewal_conditions || null,
    };
    try {
        if (editingId.value !== null) {
            await api(`/subscriptions/${editingId.value}`, { method: 'PUT', body });
            // Pièce justificative : upload séparé (multipart) après l'enregistrement.
            if (docFile.value) {
                const fd = new FormData();
                fd.append('document', docFile.value);
                await api(`/subscriptions/${editingId.value}/document`, { method: 'POST', body: fd });
            }
            success.value = `« ${form.name} » mis à jour.`;
        } else {
            await api('/subscriptions', { method: 'POST', body });
            success.value = `« ${form.name} » ajouté.`;
        }
        showForm.value = false; resetForm(); await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Enregistrement impossible.';
    }
}

async function paySub(s: Sub) {
    if (!window.confirm(`Marquer « ${s.name} » (${fmtEUR(s.amount)}) comme payé aujourd'hui ? L'échéance sera repoussée d'un cycle complet et le paiement journalisé.`)) return;
    try {
        await api(`/subscriptions/${s.id}/pay`, { method: 'POST', body: {} });
        success.value = `« ${s.name} » marqué payé — historique mis à jour.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Action impossible.';
    }
}

async function removeSub(s: Sub) {
    if (!window.confirm(`Supprimer définitivement « ${s.name} » ?`)) return;
    try {
        await api(`/subscriptions/${s.id}`, { method: 'DELETE' });
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Suppression impossible.';
    }
}

onMounted(load);
</script>
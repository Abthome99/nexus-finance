<template>
    <div class="mx-auto max-w-6xl space-y-6">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Imports bancaires</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Relevés PDF déposés et extraits 100 % localement (aucun envoi cloud) — chaque opération est validée par vous avant d'entrer au journal.</p>
        </header>

        <!-- Dépôt d'un relevé -->
        <section class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Compte destination *</span>
                    <select v-model="accountId" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                        <option value="">— Sélectionner un compte —</option>
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} ({{ a.currency ?? 'EUR' }})</option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-medium text-slate-500">Relevé PDF * (max 20 Mo)</span>
                    <input type="file" accept="application/pdf,.pdf" @change="onFileChange" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-900">
                </label>
            </div>
            <button @click="upload" :disabled="busy || !file || !accountId" class="mt-4 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 disabled:opacity-50">
                {{ busy ? 'Extraction en cours…' : 'Importer le relevé' }}
            </button>
        </section>

        <!-- Historique des imports -->
        <section v-if="imports.length" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <h2 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Relevés importés</h2>
            <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="imp in imports" :key="imp.id" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div>
                        <p class="text-sm font-medium text-slate-800 dark:text-slate-100">{{ imp.filename }}</p>
                        <p class="text-xs text-slate-400">{{ (imp.created_at ?? '').slice(0, 16) }} · {{ imp.items_total }} ligne(s) détectée(s)</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold" :class="statusClass(imp.status)">{{ statusLabel(imp.status) }}</span>
                        <span class="text-xs text-slate-500">✓ {{ imp.items_accepted }} · ✕ {{ imp.items_rejected }}</span>
                        <button @click="openFile(imp.id, imp.filename)" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-600 dark:text-slate-300">File de validation</button>
                        <button @click="removeImport(imp)" :disabled="busyDelete === imp.id" title="Supprime le relevé, sa file de validation et les écritures comptables liées" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-semibold text-rose-600 transition hover:bg-rose-50 disabled:opacity-40 dark:border-rose-900/50 dark:text-rose-400 dark:hover:bg-rose-900/20">Supprimer</button>
                    </div>
                </li>
            </ul>
        </section>
        <p v-else-if="!busy" class="rounded-xl border border-dashed border-slate-300 p-6 text-center text-sm text-slate-400 dark:border-slate-600">Aucun relevé importé pour l'instant.</p>

        <!-- File de validation -->
        <section v-if="selectedImport" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-800">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-200">File de validation — {{ selectedName }}</h2>
                <div class="flex items-center gap-2">
                    <!-- Validation groupée : évite de cliquer 83 fois ; toujours avec confirmation explicite. -->
                    <button v-if="pendingCount > 0" @click="acceptAllPending" :disabled="busyBulkFile"
                            class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-40">
                        {{ busyBulkFile ? 'Validation…' : `✓ Tout valider (${pendingCount})` }}
                    </button>
                    <button @click="closeFile" class="rounded-lg px-3 py-1.5 text-xs font-semibold text-slate-500 transition hover:bg-slate-100 dark:hover:bg-slate-700">Fermer</button>
                </div>
            </div>
            <p v-if="!items.length" class="py-4 text-center text-sm text-slate-400">Aucune opération détectée dans ce relevé.</p>
            <ul v-else class="divide-y divide-slate-100 dark:divide-slate-700">
                <li v-for="it in items" :key="it.id" class="py-3">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="w-8 shrink-0 text-right text-xs font-bold text-slate-400">#{{ it.row_index }}</span>
                        <span class="shrink-0 rounded bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-700 dark:text-slate-300">{{ it.parsed_date ?? 'date ⚠' }}</span>
                        <span class="min-w-0 flex-1 truncate text-sm text-slate-800 dark:text-slate-100" :title="it.raw_line">{{ it.description ?? '— libellé non identifié —' }}</span>
                        <span class="shrink-0 text-sm font-bold" :class="(Number(it.amount) || 0) < 0 ? 'text-rose-600' : 'text-emerald-600'">{{ fmtSigned(it.amount) }}</span>
                        <span v-if="it.decision === 'pending' && !it.is_duplicate" @click="toggleDir(it)" class="shrink-0 cursor-pointer rounded-lg border px-2 py-0.5 text-[11px] font-bold transition hover:brightness-95" :class="dirClass(effectiveDir(it))" :title="'Sens détecté : ' + dirLabel(effectiveDir(it)) + ' — cliquer pour inverser'">{{ dirIcon(effectiveDir(it)) }} {{ dirLabel(effectiveDir(it)) }}</span>
                        <span v-else-if="effectiveDir(it)" class="shrink-0 text-[11px] font-bold" :class="dirClass(effectiveDir(it))">{{ dirIcon(effectiveDir(it)) }} {{ dirLabel(effectiveDir(it)) }}</span>
                        <span v-else class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-500 dark:bg-slate-700">? Sens à préciser</span>
                        <span v-if="it.is_duplicate && it.decision !== 'pending'" class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-700 dark:bg-amber-900/40">⚠ Doublon signalé</span>
                        <template v-if="it.decision === 'pending'">
                            <!-- Alerte doublon : simple indication, jamais bloquante (§21-5 assoupli).
                                 L'utilisateur décide lui-même entre « Conserver » et « Confirmer le doublon ». -->
                            <span v-if="it.is_duplicate" class="shrink-0 rounded-lg bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300" title="Opération similaire à une autre déjà présente : la décision vous appartient">⚠ Doublon probable — à votre discrétion</span>
                            <!-- Catégories PLATES avec recherche intégrée dans le menu (aucune sous-catégorie, aucun « principal »). -->
                            <CategorySelect v-model="categoryChoices[it.id]" :categories="categories" compact allow-none placeholder="Catégorie…" class="shrink-0" />
                            <button @click="decide(it, 'accepted')" :disabled="busyItem === it.id" class="shrink-0 rounded-lg bg-emerald-600 px-3 py-1 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-40">✓ {{ it.is_duplicate ? 'Conserver la transaction' : 'Accepter' }}</button>
                            <button @click="decide(it, 'rejected')" :disabled="busyItem === it.id" class="shrink-0 rounded-lg bg-slate-200 px-3 py-1 text-xs font-semibold text-slate-700 transition hover:bg-slate-300 dark:bg-slate-600 dark:text-slate-200">✕ Ignorer</button>
                        </template>
                        <span v-else class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-bold" :class="it.decision === 'accepted' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40' : 'bg-slate-100 text-slate-500 dark:bg-slate-700'">{{ it.decision === 'accepted' ? '✓ Acceptée' : '✕ Ignorée' }}</span>
                    </div>
                </li>
            </ul>
        </section>

        <p v-if="error" class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-900/20">{{ error }}</p>
        <p v-else-if="success" class="rounded-xl border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/20">{{ success }}</p>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import CategorySelect from '../components/CategorySelect.vue';
import { api, asList, fmtEUR } from '../api/client';

interface AccountRow { id: string; name: string; currency?: string; }
interface CategoryRow { id: string; name: string; icon?: string; }
interface ImportRow { id: number; filename: string; created_at?: string; status: string; items_total: number; items_accepted: number; items_rejected: number; }
interface ItemRow { id: number; row_index: number; raw_line: string; parsed_date: string | null; description: string | null; amount: string | null; is_duplicate: boolean; direction?: string | null; decision: string; }
type Dir = 'income' | 'expense';

const accounts = ref<AccountRow[]>([]);
const categories = ref<CategoryRow[]>([]);
const imports = ref<ImportRow[]>([]);
const items = ref<ItemRow[]>([]);
const selectedImport = ref<number | null>(null);
const selectedName = ref('');
const categoryChoices = reactive<Record<number, string | null>>({});
const accountId = ref('');
const file = ref<File | null>(null);
const busy = ref(false);
const busyItem = ref<number | null>(null);
const busyDelete = ref<number | null>(null);
const dirOverrides = ref<Record<number, Dir>>({});

function effectiveDir(it: ItemRow): Dir | null {
    const o = dirOverrides.value[it.id];
    if (o) return o;
    if (it.direction === 'income' || it.direction === 'expense') return it.direction;
    if (it.amount !== null) return Number(it.amount) < 0 ? 'expense' : 'income';
    return null;
}

function toggleDir(it: ItemRow) {
    dirOverrides.value[it.id] = effectiveDir(it) === 'income' ? 'expense' : 'income';
}

const dirLabel = (d: Dir | null): string => d === 'income' ? 'Crédit' : d === 'expense' ? 'Débit' : 'à préciser';
const dirIcon = (d: Dir | null): string => d === 'income' ? '↑' : d === 'expense' ? '↓' : '?';
const dirClass = (d: Dir | null): string => d === 'income'
    ? 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300'
    : d === 'expense'
        ? 'border-rose-200 bg-rose-50 text-rose-600 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-300'
        : 'border-slate-200 bg-slate-50 text-slate-500 dark:border-slate-600 dark:bg-slate-700';
const error = ref('');
const success = ref('');

function fmtSigned(amount: string | null): string {
    if (amount === null) return '—';
    const v = Number(amount);
    return (v >= 0 ? '+' : '') + fmtEUR(Math.abs(v));
}
const statusClass = (s: string) => ({ pending: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40', processed: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40', rejected: 'bg-slate-100 text-slate-500 dark:bg-slate-700', failed: 'bg-rose-100 text-rose-600' }[s] ?? 'bg-slate-100');
const statusLabel = (s: string) => ({ pending: 'À valider', processed: 'Traité', rejected: 'Rejeté', failed: 'Échec' }[s] ?? s);

function onFileChange(ev: Event) {
    const t = ev.target as HTMLInputElement;
    file.value = t.files && t.files.length ? t.files[0] : null;
}

async function load() {
    try {
        const [acc, cat, imp] = await Promise.all([
            api<unknown>('/accounts'),
            api<unknown>('/categories'),
            api<{ imports: ImportRow[] }>('/imports'),
        ]);
        accounts.value = asList<AccountRow>(acc);
        categories.value = asList<CategoryRow>(cat);
        imports.value = imp.imports ?? [];
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement impossible.';
    }
}

async function upload() {
    if (!file.value || !accountId.value) return;
    busy.value = true; error.value = ''; success.value = '';
    try {
        const fd = new FormData();
        fd.append('file', file.value);
        fd.append('account_id', accountId.value);
        const r = await api<{ import_id: number; items_detected: number; duplicates_flagged: number; message: string }>('/imports/pdf', { method: 'POST', body: fd });
        success.value = `Relevé déposé : ${r.items_detected} opération(s) détectée(s), dont ${r.duplicates_flagged} doublon(s). Ouvrez la file de validation.`;
        file.value = null;
        const input = document.querySelector('input[type=file]') as HTMLInputElement | null;
        if (input) input.value = '';
        await load();
        openFile(r.import_id, '');
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Import impossible.';
    } finally {
        busy.value = false;
    }
}

async function openFile(id: number, name?: string) {
    selectedImport.value = id;
    selectedName.value = name || (imports.value.find((i) => i.id === id)?.filename ?? `Import #${id}`);
    try {
        const r = await api<{ items: ItemRow[] }>(`/imports/${id}/items`);
        items.value = r.items ?? [];
        for (const k of Object.keys(categoryChoices)) { delete categoryChoices[k as unknown as number]; }
        for (const it of items.value) { categoryChoices[it.id] = null; }
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Chargement de la file impossible.';
    }
}

function closeFile() { selectedImport.value = null; items.value = []; }

// ---------- Validation groupée (file entière) ----------
const busyBulkFile = ref(false);
const pendingCount = computed(() => items.value.filter((it) => it.decision === 'pending').length);

async function reloadItems() {
    if (!selectedImport.value) return;
    try {
        const r = await api<{ import: unknown; items: ItemRow[] }>(`/imports/${selectedImport.value}/items`);
        items.value = r.items ?? [];
    } catch { /* silencieux : le rechargement global suffit */ }
}

async function acceptAllPending() {
    const pending = items.value.filter((it) => it.decision === 'pending');
    if (!pending.length) return;
    const dupCount = pending.filter((p) => p.is_duplicate).length;
    const msg = dupCount > 0
        ? `${pending.length} opération(s) en attente, dont ${dupCount} signalée(s) comme doublon probable.\nToutes seront enregistrées au journal (revenus/dépenses du mois). Confirmer ?`
        : `${pending.length} opération(s) en attente.\nToutes seront enregistrées au journal (revenus/dépenses du mois). Confirmer ?`;
    if (!window.confirm(msg)) return;

    busyBulkFile.value = true; error.value = ''; success.value = '';
    let ok = 0, ko = 0;
    for (const it of pending) {
        try {
            const body: Record<string, unknown> = { decision: 'accepted' };
            const chosen = categoryChoices[it.id] ?? null;
            if (chosen) body.category_id = chosen;
            const d = effectiveDir(it);
            if (d) body.direction = d; // sens affiché/basculé par l'utilisateur fait foi
            await api(`/imports/items/${it.id}/decision`, { method: 'POST', body });
            it.decision = 'accepted';
            ok++;
        } catch { ko++; }
    }
    busyBulkFile.value = false;
    success.value = `Validation groupée : ${ok} opération(s) acceptée(s) et comptabilisée(s)`
        + (ko > 0 ? `, ${ko} échec(s) — à retraiter individuellement.` : '') + ' ✓';
    await load();          // compteurs du relevé + historique
    await reloadItems();   // file de validation à jour
}

async function decide(it: ItemRow, decision: 'accepted' | 'rejected') {
    busyItem.value = it.id; error.value = '';
    try {
        const body: Record<string, unknown> = { decision };
        if (decision === 'accepted') {
            const chosen = categoryChoices[it.id] ?? null;
            if (chosen) body.category_id = chosen;
            const d = effectiveDir(it);
            if (d) body.direction = d; // sens affiché/basculé par l'utilisateur fait foi
        }
        await api(`/imports/items/${it.id}/decision`, { method: 'POST', body });
        it.decision = decision;
        const dupNote = (it.is_duplicate && decision === 'accepted') ? ' (doublon confirmé par vous)' : '';
        success.value = decision === 'accepted'
            ? 'Opération acceptée et enregistrée au journal ✓' + dupNote
            : 'Opération ignorée — aucun blocage automatique, votre décision prime.';
        // Rafraîchit la liste + compteurs du fichier.
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Décision impossible.';
    } finally {
        busyItem.value = null;
    }
}

/** Suppression d'un relevé : confirm renforcé si des opérations ont déjà été validées. */
async function removeImport(imp: ImportRow) {
    const warned = imp.items_accepted > 0
        ? `\n\n⚠ Attention : ${imp.items_accepted} opération(s) déjà acceptée(s) au journal seront aussi annulées (écritures comptables comprises).`
        : '';
    if (!window.confirm(`Supprimer le relevé « ${imp.filename} » ?${warned}`)) { return; }

    busyDelete.value = imp.id; error.value = ''; success.value = '';
    try {
        const r = await api<{ message: string }>(`/imports/${imp.id}`, { method: 'DELETE' });
        if (selectedImport.value === imp.id) { closeFile(); }
        success.value = r.message ?? 'Relevé supprimé.';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Suppression impossible.';
    } finally {
        busyDelete.value = null;
    }
}

onMounted(load);
</script>

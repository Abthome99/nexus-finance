<template>
    <!--
        Sélecteur de catégorie : liste PLATE (aucune hiérarchie), avec recherche
        intégrée directement dans le menu déroulant (saisie filtrante instantanée).
    -->
    <div class="relative" ref="rootRef">
        <button type="button" @click="toggleOpen"
                :class="compact ? 'px-2 py-1 text-xs' : 'px-3 py-2.5 text-sm'"
                class="flex w-full min-w-[170px] items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white text-left transition hover:border-indigo-300 dark:border-slate-600 dark:bg-slate-900">
            <span v-if="selected" class="truncate font-medium text-slate-800 dark:text-slate-100">{{ selected.icon ? selected.icon + ' ' : '' }}{{ selected.name }}</span>
            <span v-else class="truncate text-slate-400">{{ placeholder }}</span>
            <svg class="h-3.5 w-3.5 shrink-0 text-slate-400 transition-transform" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
        </button>

        <!-- Largeur minimale du panneau : le menu reste toujours lisible même si le
             bouton est écrasé par une rangée dense (sinon « Ali… » tronqué). -->
        <div v-if="open"
             class="absolute z-50 mt-1 w-full min-w-[280px] overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <!-- Recherche intégrée : tap pour filtrer par nom ou quelques lettres -->
            <div class="sticky top-0 border-b border-slate-100 p-2 dark:border-slate-800">
                <input ref="searchInput" v-model="query" type="text"
                       :placeholder="compact ? 'Rechercher…' : '🔍 Rechercher une catégorie…'"
                       :class="compact ? 'px-2 py-1 text-xs' : 'px-3 py-2 text-sm'"
                       class="w-full rounded-lg border border-slate-200 bg-white text-slate-800 placeholder:text-slate-400 focus:border-indigo-400 focus:outline-none focus:ring-1 focus:ring-indigo-400 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"/>
            </div>

            <ul class="max-h-64 overflow-y-auto py-1">
                <!-- Option « Aucune » (efface la sélection) -->
                <li v-if="allowNone" @click="choose(null)"
                    class="cursor-pointer px-3 py-2 text-sm italic text-slate-400 hover:bg-indigo-50 dark:hover:bg-slate-800">
                    — Aucune —
                </li>

                <!-- Ligne « effacer » si une catégorie est déjà choisie -->
                <li v-if="selected && allowClear" @click="choose(null)"
                    class="flex cursor-pointer items-center justify-between px-3 py-1.5 text-xs text-rose-500 hover:bg-rose-50 dark:hover:bg-slate-800">
                    <span>✕ Retirer la sélection</span>
                </li>

                <!-- Catégories plates filtrées par la recherche (insensible à la casse et aux accents) -->
                <li v-for="c in filtered" :key="c.id" @click="choose(c.id)"
                    class="flex cursor-pointer items-center gap-2 px-3 py-2 text-sm transition hover:bg-indigo-50 dark:hover:bg-slate-800"
                    :class="{ 'bg-indigo-50 font-semibold text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300': c.id === modelValue }">
                    <span class="shrink-0">{{ c.icon || '🏷️' }}</span>
                    <span class="min-w-0 flex-1 truncate" :title="c.name">{{ c.name }}</span>
                </li>

                <li v-if="filtered.length === 0" class="px-3 py-2 text-sm italic text-slate-400">
                    Aucune catégorie ne correspond à « {{ query }} »
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

export interface CategoryOption { id: string; name: string; icon?: string; }

const props = withDefaults(defineProps<{
    categories: CategoryOption[];
    modelValue: string | null;
    placeholder?: string;
    compact?: boolean;
    allowNone?: boolean;   // affiche l'entrée « — Aucune — »
    allowClear?: boolean;  // affiche « ✕ Retirer la sélection » quand une catégorie est choisie
}>(), {
    placeholder: 'Catégorie…',
    compact: false,
    allowNone: false,
    allowClear: true,
});

const emit = defineEmits<{ (e: 'update:modelValue', v: string | null): void }>();

const open = ref(false);
const query = ref('');
const rootRef = ref<HTMLElement | null>(null);
const searchInput = ref<HTMLInputElement | null>(null);

const selected = computed(() => props.categories.find((c) => c.id === props.modelValue) ?? null);

/** Normalisation anti-accents + casse insensible pour la recherche. */
function normalize(s: string): string {
    return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

const filtered = computed(() => {
    const q = query.value.trim();
    if (!q) return props.categories;
    const nq = normalize(q);
    return props.categories.filter((c) => normalize(c.name).includes(nq));
});

function toggleOpen() {
    open.value = !open.value;
    if (open.value) {
        query.value = '';
        nextTick(() => searchInput.value?.focus());
    }
}

function choose(id: string | null) {
    emit('update:modelValue', id);
    open.value = false;
}

/** Fermeture au clic extérieur et à la touche Échap. */
function onDocumentClick(ev: MouseEvent) {
    if (open.value && rootRef.value && !rootRef.value.contains(ev.target as Node)) { open.value = false; }
}
function onKeydown(ev: KeyboardEvent) {
    if (ev.key === 'Escape') { open.value = false; }
}
onMounted(() => {
    document.addEventListener('mousedown', onDocumentClick);
    document.addEventListener('keydown', onKeydown);
});
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocumentClick);
    document.removeEventListener('keydown', onKeydown);
});

// Referme le menu si la valeur change de source (ex. réinitialisation du formulaire).
watch(() => props.modelValue, () => { open.value = false; });
</script>
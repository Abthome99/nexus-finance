<template>
    <button @click="toggle" class="flex items-center gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-xs font-semibold text-slate-300 transition hover:border-indigo-400/40 hover:bg-indigo-500/15 hover:text-white" :title="`Thème : ${isDark ? 'sombre' : 'clair'} (clic pour inverser)`" aria-label="Basculer le thème">
        <span v-if="isDark">🌙</span>
        <span v-else>☀️</span>
        <span class="hidden lg:inline">{{ isDark ? 'Sombre' : 'Clair' }}</span>
    </button>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue';

const KEY = 'nexus-theme';
const isDark = ref(true);

function apply(theme: string) {
    document.documentElement.setAttribute('data-theme', theme);
    // Synchronisation avec l'ancienne mécanique .dark (vues existantes non refactorées).
    document.documentElement.classList.toggle('dark', theme === 'nexus-dark');
}

function toggle() {
    isDark.value = !isDark.value;
    apply(isDark.value ? 'nexus-dark' : 'nexus-light');
    localStorage.setItem(KEY, isDark.value ? 'nexus-dark' : 'nexus-light');
}

onMounted(() => {
    const saved = localStorage.getItem(KEY);
    // Défaut intelligent : mode système si aucune préférence enregistrée.
    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
    isDark.value = saved ? saved === 'nexus-dark' : prefersDark;
    apply(isDark.value ? 'nexus-dark' : 'nexus-light');
});
</script>

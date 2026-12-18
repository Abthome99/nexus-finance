<template>
    <div class="flex items-center justify-between gap-2 rounded-xl border border-white/10 bg-white/5 px-3 py-2" :title="`Thème : ${isDark ? 'sombre' : 'clair'} (clic sur le curseur)`">
        <span class="text-base leading-none" :class="!isDark ? 'drop-shadow-[0_0_6px_rgba(251,191,36,.8)]' : 'opacity-40'">☀️</span>
        <button @click="toggle" role="switch" :aria-checked="!isDark"
            class="relative h-6 w-12 shrink-0 rounded-full border transition-colors duration-300"
            :class="isDark ? 'border-white/15 bg-slate-800' : 'border-cyan-300/40 bg-gradient-to-r from-cyan-500 to-blue-600 shadow-[0_0_14px_rgba(56,189,248,.5)]'">
            <span class="absolute top-[2px] h-[18px] w-[18px] rounded-full bg-white shadow-md transition-all duration-300"
                :style="{ left: isDark ? '2px' : 'calc(100% - 24px)' }"></span>
        </button>
        <span class="text-base leading-none" :class="isDark ? 'drop-shadow-[0_0_6px_rgba(167,139,250,.8)]' : 'opacity-40'">🌙</span>
    </div>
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

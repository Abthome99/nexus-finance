<template>
    <div class="app-glass-bg relative flex h-screen bg-transparent">
        <!-- ===== SIDEBAR — panneau de verre givré ===== -->
        <aside class="relative z-10 hidden w-64 shrink-0 flex-col border-r border-white/10 bg-slate-950/50 text-slate-300 shadow-[8px_0_32px_rgba(2,6,23,.35)] backdrop-blur-2xl lg:flex">
            <div class="flex h-16 items-center gap-2 border-b border-white/10 px-5">
                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-cyan-400 to-violet-500 text-lg font-black text-white shadow-[0_0_18px_rgba(56,189,248,.55)]">N</div>
                <div>
                    <p class="text-sm font-bold leading-tight text-white">NEXUS Finance</p>
                    <p class="text-[11px] text-slate-400">{{ auth.household?.name ?? 'Mon foyer' }}</p>
                </div>
            </div>

            <nav class="mt-4 flex-1 space-y-1 overflow-y-auto px-3 pb-4">
                <router-link v-for="item in navItems" :key="item.name" :to="{ name: item.name }"
                    class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors"
                    :class="isActive(item.name)
                        ? 'bg-indigo-600/15 text-indigo-300 ring-1 ring-inset ring-indigo-500/30'
                        : 'text-slate-400 hover:bg-white/5 hover:text-white'">
                    <svg class="h-5 w-5 shrink-0" fill="none" :stroke="isActive(item.name) ? 'currentColor' : 'currentColor'" stroke-width="1.6" viewBox="0 0 24 24">
                        <path v-if="item.icon === 'chart'" stroke-linecap="round" stroke-linejoin="round" d="M3 13.5 9 7.5l4.5 4.5L21 4.5m0 0v6m0-6h-6M3 21h18" />
                        <path v-else-if="item.icon === 'wallet'" stroke-linecap="round" stroke-linejoin="round" d="M3.75 9V6.75A2.25 2.25 0 0 1 6 4.5h12.75A2.25 2.25 0 0 1 21 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 17.25V9Zm17.25 3h-4.5a1.5 1.5 0 0 0 0 3h4.5" />
                        <path v-else-if="item.icon === 'exchange'" stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 12 16.5 16.5 21M12 3v13.5m0 0L7.5 12M12 16.5 16.5 12" />
                        <path v-else-if="item.icon === 'pie'" stroke-linecap="round" stroke-linejoin="round" d="M21.75 12a9.75 9.75 0 1 1-9.75-9.75v9.75h9.75Z" />
                        <path v-else-if="item.icon === 'tag'" stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-6.75 12.75a2.25 2.25 0 0 1-3.9 0L4.85 7.5A2.25 2.25 0 0 1 6.75 4.5h10.5a2.25 2.25 0 0 1 1.95 3Z" />
                        <path v-else-if="item.icon === 'repeat'" stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5m11 7v-5h-5m-11-.5A8 8 0 0 1 17.65 6.35M6.35 17.65a8 8 0 0 0 11.3-2.5" />
                        <path v-else stroke-linecap="round" stroke-linejoin="round" d="M9.75 4.5h4.5m-6.75 9L4.5 18l2.25-.75m0 0 .75 2.25 2.25-3m0 0 3 .75m-3-.75V9a2.25 2.25 0 0 1 2.25-2.25h4.5A2.25 2.25 0 0 1 18 9v6a2.25 2.25 0 0 1-2.25 2.25H13.5" />
                    </svg>
                    {{ item.title }}
                </router-link>

                <!-- Menu principal : Charges fixes & abonnements (module 9) -->
                <div class="mt-1">
                    <button type="button" @click="groupOpen = !groupOpen"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors"
                        :class="isModule9Active ? 'bg-indigo-600/15 text-indigo-300 ring-1 ring-inset ring-indigo-500/30' : 'text-slate-400 hover:bg-white/5 hover:text-white'">
                        <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5m11 7v-5h-5m-11-.5A8 8 0 0 1 17.65 6.35M6.35 17.65a8 8 0 0 0 11.3-2.5" />
                        </svg>
                        <span class="flex-1 text-left">Charges fixes &amp; abonnements</span>
                        <svg class="h-4 w-4 shrink-0 transition-transform" :class="groupOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                    </button>
                    <div v-show="groupOpen" class="ml-4 mt-1 space-y-0.5 border-l border-white/10 pl-3">
                        <router-link v-for="child in module9Children" :key="child.name" :to="{ name: child.name }"
                            class="block truncate rounded-lg px-2 py-1.5 text-xs font-medium transition-colors"
                            :class="isActive(child.name) ? 'bg-indigo-600/20 text-indigo-300' : 'text-slate-400 hover:bg-white/5 hover:text-white'">
                            {{ child.title }}
                        </router-link>
                    </div>
                </div>
            </nav>

            <div class="border-t border-white/10 p-4">
                <div class="mb-3 flex justify-end"><ThemeToggle /></div>
                <p class="truncate text-xs font-semibold text-white">{{ auth.user?.name ?? 'Compte' }}</p>
                <p class="truncate text-[11px] text-slate-500">{{ auth.user?.email ?? '' }}</p>
                <button @click="onLogout" class="mt-2 flex w-full items-center justify-center gap-2 rounded-lg bg-white/5 px-3 py-2 text-xs font-semibold text-slate-300 transition hover:bg-red-500/15 hover:text-red-300">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6A2.25 2.25 0 0 0 5.25 5.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0-3 3m3-3-3-3m3 3H9" /></svg>
                    Déconnexion
                </button>
            </div>
        </aside>

        <!-- ===== CONTENU ===== -->
        <div class="relative z-10 flex min-w-0 flex-1 flex-col">
            <!-- Barre mobile (petits écrans) : menu + titre page — verre givré -->
            <header class="relative z-10 flex h-14 items-center gap-3 border-b border-white/10 bg-slate-950/45 px-4 backdrop-blur-xl lg:hidden">
                <ThemeToggle />
                <button @click="mobileOpen = !mobileOpen" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3.75 6.75h20.5M3.75 12h20.5M3.75 17.25h20.5" /></svg>
                </button>
                <p class="text-sm font-bold text-slate-800 dark:text-white">{{ route.meta.title ?? 'NEXUS Finance' }}</p>
            </header>

            <main class="flex-1 overflow-y-auto p-4 lg:p-8">
                <router-view />
            </main>
        </div>

        <!-- Drawer mobile -->
        <div v-if="mobileOpen" class="fixed inset-0 z-50 flex lg:hidden" @click.self="mobileOpen = false">
            <div class="absolute inset-0 bg-black/40"></div>
            <aside class="relative w-72 shrink-0 overflow-y-auto bg-slate-900 p-4 text-white shadow-2xl">
                <div class="mb-4 flex items-center gap-2">
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 font-black">N</div>
                    <span class="font-bold">NEXUS Finance</span>
                </div>
                <nav class="space-y-1">
                    <router-link v-for="item in navItems" :key="item.name" :to="{ name: item.name }" @click="mobileOpen = false"
                        class="block rounded-lg px-3 py-2.5 text-sm hover:bg-white/10"
                        :class="isActive(item.name) ? 'bg-indigo-600' : ''">{{ item.title }}</router-link>
                    <div class="mt-2 border-t border-white/10 pt-2">
                        <button @click="groupOpen = !groupOpen" type="button"
                            class="flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-sm font-semibold transition-colors hover:bg-white/10"
                            :class="isModule9Active ? 'text-indigo-300' : 'text-white'">
                            Charges fixes &amp; abonnements
                            <svg class="ml-auto h-4 w-4 transition-transform" :class="groupOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                        </button>
                        <div v-show="groupOpen" class="ml-3 mt-1 space-y-0.5 border-l border-white/10 pl-3">
                            <router-link v-for="child in module9Children" :key="child.name" :to="{ name: child.name }" @click="mobileOpen = false"
                                class="block truncate rounded-lg px-2 py-1.5 text-xs font-medium transition-colors"
                                :class="isActive(child.name) ? 'bg-indigo-600/25 text-indigo-300' : 'text-slate-400 hover:bg-white/10 hover:text-white'">
                                {{ child.title }}
                            </router-link>
                        </div>
                    </div>
                </nav>
                <button @click="onLogout" class="mt-6 w-full rounded-lg bg-red-500/20 px-3 py-2 text-sm font-semibold text-red-300">Déconnexion</button>
            </aside>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const route = useRoute();
const auth = useAuthStore();
const mobileOpen = ref(false);

const navItems = [
    { name: 'dashboard', title: 'Tableau de bord', icon: 'chart' },
    { name: 'accounts', title: 'Comptes', icon: 'wallet' },
    { name: 'transactions', title: 'Transactions', icon: 'exchange' },
    { name: 'budgets', title: 'Budgets', icon: 'pie' },
    { name: 'categories', title: 'Catégories', icon: 'tag' },
    { name: 'assistant', title: 'Assistant IA', icon: 'chip' },
];

/** Sous-menu du module 9 « Charges fixes & abonnements » (8 entrées). */
const module9Children = [
    { name: 'module9.dashboard', title: 'Dashboard Charges' },
    { name: 'module9.overview', title: 'Vue générale' },
    { name: 'module9.charges', title: 'Charges fixes' },
    { name: 'module9.abonnements', title: 'Abonnements' },
    { name: 'module9.upcoming', title: 'Échéances à venir' },
    { name: 'module9.calendar', title: 'Calendrier des échéances' },
    { name: 'module9.detection', title: 'Détection & rapports' },
    { name: 'module9.history', title: 'Historique des paiements' },
    { name: 'module9.providers', title: 'Fournisseurs et organismes' },
    { name: 'module9.stats', title: 'Statistiques et analyses' },
    { name: 'module9.settings', title: 'Paramètres et alertes' },
];

const isActive = (name: string) => route.name === name;
const isModule9Active = computed(() => module9Children.some((c) => c.name === String(route.name)));
const groupOpen = ref(isModule9Active.value);

import ThemeToggle from '../components/ThemeToggle.vue';

const onLogout = () => { auth.logout(); window.location.href = '/login'; };
</script>

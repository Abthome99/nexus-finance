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
                        ? 'bg-gradient-to-r from-cyan-600/25 to-indigo-600/20 text-cyan-200 ring-1 ring-inset ring-cyan-400/30 shadow-[0_0_18px_rgba(56,189,248,.22)]'
                        : 'text-slate-400 hover:bg-white/5 hover:text-white'">
                    <svg class="h-5 w-5 shrink-0" fill="none" :stroke="isActive(item.name) ? 'currentColor' : 'currentColor'" stroke-width="1.6" viewBox="0 0 24 24">
                        <path v-if="item.icon === 'chart'" stroke-linecap="round" stroke-linejoin="round" d="M3 13.5 9 7.5l4.5 4.5L21 4.5m0 0v6m0-6h-6M3 21h18" />
                        <path v-else-if="item.icon === 'wallet'" stroke-linecap="round" stroke-linejoin="round" d="M3.75 9V6.75A2.25 2.25 0 0 1 6 4.5h12.75A2.25 2.25 0 0 1 21 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 17.25V9Zm17.25 3h-4.5a1.5 1.5 0 0 0 0 3h4.5" />
                        <path v-else-if="item.icon === 'exchange'" stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 12 16.5 16.5 21M12 3v13.5m0 0L7.5 12M12 16.5 16.5 12" />
                        <path v-else-if="item.icon === 'pie'" stroke-linecap="round" stroke-linejoin="round" d="M21.75 12a9.75 9.75 0 1 1-9.75-9.75v9.75h9.75Z" />
                        <path v-else-if="item.icon === 'tag'" stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-6.75 12.75a2.25 2.25 0 0 1-3.9 0L4.85 7.5A2.25 2.25 0 0 1 6.75 4.5h10.5a2.25 2.25 0 0 1 1.95 3Z" />
                        <path v-else-if="item.icon === 'repeat'" stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h5m11 7v-5h-5m-11-.5A8 8 0 0 1 17.65 6.35M6.35 17.65a8 8 0 0 0 11.3-2.5" />
                        <path v-else-if="item.icon === 'home'" stroke-linecap="round" stroke-linejoin="round" d="m3 9.75 9-6 9 6V21a.75.75 0 0 1-.75.75H4.75A.75.75 0 0 1 4 21V9.75Zm6 11.25v-6h6v6" />
                        <path v-else-if="item.icon === 'savings'" stroke-linecap="round" stroke-linejoin="round" d="M19.5 12h.008M3.75 12H4m-.3 3.4-1.2 2.6a.75.75 0 0 0 .68 1.08h2.4c.5 0 .95-.3 1.13-.75l.6-1.58M20.25 12a8.25 8.25 0 1 0-16.5 0c0 2.4 1 4.58 2.62 6.13l.38.37h9.5l.38-.37A8.23 8.23 0 0 0 20.25 12Zm-4.5 0a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0Z" />
                        <path v-else-if="item.icon === 'building2'" stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 21V9l7.5-4.5L19.5 9v12M9 21v-4.5a1.5 1.5 0 0 1 3 0V21m3-9h.008M12 12h.008M9 16.5h.008" />
                        <path v-else-if="item.icon === 'banknotes'" stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5m-19.5 3h19.5m-16.5 3h3m4.5 0h7.5a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 18.75 4.5H5.25A2.25 2.25 0 0 0 3 6.75v9.75a2.25 2.25 0 0 0 2.25 2.25h1.5m9.75 0H3a.75.75 0 0 0-.75.75v1.5c0 .414.336.75.75.75h18a.75.75 0 0 0 .75-.75v-1.5a.75.75 0 0 0-.75-.75h-4.5m0 0a2.25 2.25 0 1 1 0-4.5 2.25 2.25 0 0 1 0 4.5Z" />
                        <path v-else-if="item.icon === 'trend'" stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75v13.5a.75.75 0 0 0 .75.75h15.75m-8.25-4.5L16.5 9.75l3 3L21 6.75M3.75 21h16.5" />
                        <path v-else-if="item.icon === 'crystal'" stroke-linecap="round" stroke-linejoin="round" d="m12 3 2.4 3.6 4.2 1.2-1.2 4.2 1.2 4.2-4.2 1.2L12 21l-2.4-3.6-4.2-1.2 1.2-4.2-1.2-4.2 4.2-1.2L12 3Zm0 5.25v5.25" />
                        <path v-else-if="item.icon === 'doc'" stroke-linecap="round" stroke-linejoin="round" d="M19.5 17.25v-2.625c0-.828-.672-1.5-1.5-1.5H4.5m0 0h1.5a.75.75 0 0 0 .75-.75V9h6a.75.75 0 0 1 .75.75v2.375c0 .414.336.75.75.75H18a.75.75 0 0 0 .75-.75V12a3 3 0 0 0-3-3h-.008" />
                        <path v-else-if="item.icon === 'gears'" stroke-linecap="round" stroke-linejoin="round" d="M9.594 19.5 8.25 21m4.781-3.75L14.25 21m-6-3h.008M4.5 9.75V6.375c0-.414.336-.75.75-.75H7.5a.75.75 0 0 0 .75-.75v-.375c0-.414.336-.75.75-.75h6c.414 0 .75.336.75.75v.375a.75.75 0 0 0 .75.75h2.25c.414 0 .75.336.75.75V9.75m-9 3.75h9M4.5 13.5v6a.75.75 0 0 0 .75.75h13.5a.75.75 0 0 0 .75-.75v-6m-6-3.75a2.25 2.25 0 1 1 0 4.5 2.25 2.25 0 0 1 0-4.5Z" />
                        <path v-else-if="item.icon === 'users'" stroke-linecap="round" stroke-linejoin="round" d="M15 19.125a6 6 0 1 1 0-12m0 12H4.5A1.5 1.5 0 0 1 3 17.625v-.75a3 3 0 0 1 3-3h3m6-1.5a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z" />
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
                <p class="mt-3 pb-1 text-center text-[10px] font-semibold tracking-widest text-slate-600">NEXUS · v1.0</p>
            </div>
        </aside>

        <!-- ===== CONTENU ===== -->
        <div class="relative z-10 flex min-w-0 flex-1 flex-col">

            <!-- Barre supérieure desktop : recherche globale + alertes + profil (verre) -->
            <div class="hidden items-center justify-between gap-3 px-6 pt-4 lg:flex">

                <!-- Recherche globale fonctionnelle (API transactions) -->
                <div class="relative w-full max-w-xl">
                    <input v-model="searchQ" @input="onSearchInput" @focus="searchOpen = true" @blur="closeSearch"
                        placeholder="Rechercher une transaction, un compte…"
                        class="w-full rounded-xl border border-white/10 bg-white/5 py-2.5 pl-10 pr-4 text-sm text-slate-200 placeholder:text-slate-500 backdrop-blur transition focus:border-cyan-400/40 focus:outline-none focus:shadow-[0_0_18px_rgba(56,189,248,.18)]">
                    <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                    <div v-if="searchOpen && (searchResults.length || searchQ.trim())"
                        class="absolute left-0 right-0 top-full z-30 mt-2 max-h-80 overflow-y-auto rounded-2xl border border-white/15 bg-slate-950/85 p-2 shadow-[0_18px_46px_rgba(2,6,23,.6)] backdrop-blur-2xl">
                        <button v-for="r in searchResults" :key="r.id" @click="pickResult()"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-left transition hover:bg-cyan-500/10">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-semibold text-white">{{ r.description || 'Transaction' }}</p>
                                <p class="text-[11px] text-slate-400">{{ r.type === 'income' ? 'Revenu' : 'Dépense' }} · {{ r.date ?? '—' }}</p>
                            </div>
                            <span class="shrink-0 text-sm font-extrabold" :class="Number(r.amount) > 0 && ['income','refund'].includes(r.type) ? 'text-emerald-300' : 'text-rose-300'">
                                {{ (['income','refund'].includes(r.type) ? '+' : '-') }}{{ fmt(Number(Math.abs(Number(r.amount)))) }} €
                            </span>
                        </button>
                        <p v-if="!searchResults.length && searchQ.trim()" class="px-3 py-2 text-xs text-slate-500">Aucun résultat pour « {{ searchQ }} »</p>
                    </div>
                </div>

                <!-- Cloche des alertes récurrentes -->
                <div class="relative">
                    <button @click="toggleNotifs" aria-label="Alertes"
                        class="relative rounded-xl border border-white/10 bg-white/5 p-2.5 text-lg leading-none text-slate-300 backdrop-blur transition hover:border-cyan-400/40 hover:bg-cyan-500/15 hover:text-white">
                        🔔
                        <span v-if="notifBadge > 0"
                            class="absolute -right-1.5 -top-1.5 grid h-5 w-5 place-items-center rounded-full bg-gradient-to-br from-rose-500 to-pink-600 text-[10px] font-black text-white shadow-[0_0_10px_rgba(244,63,94,.6)]">
                            {{ notifBadge > 9 ? '9+' : notifBadge }}
                        </span>
                    </button>
                    <div v-if="notifOpen" class="absolute right-0 top-full z-30 mt-2 w-80 rounded-2xl border border-white/15 bg-slate-950/85 p-4 shadow-[0_18px_46px_rgba(2,6,23,.6)] backdrop-blur-2xl">
                        <p class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-400">Alertes récentes</p>
                        <ul v-if="notifs.length" class="max-h-72 space-y-2.5 overflow-y-auto pr-1">
                            <li v-for="n in notifs.slice(0, 6)" :key="n.id" class="flex items-start gap-2.5 rounded-lg border border-white/5 bg-white/[.04] px-2.5 py-2">
                                <span class="mt-1 h-2 w-2 shrink-0 rounded-full shadow-[0_0_6px_currentColor]" :style="{ color: n.type === 'anomaly' ? '#fb7185' : '#fbbf24', background: 'currentColor' }"></span>
                                <div class="min-w-0">
                                    <p class="truncate text-xs font-semibold text-white">{{ n.title }}</p>
                                    <p class="line-clamp-2 text-[11px] leading-snug text-slate-400">{{ n.body }}</p>
                                </div>
                            </li>
                        </ul>
                        <p v-else class="text-xs text-slate-500">Aucune alerte — tout est en ordre ✓</p>
                    </div>
                </div>

                <!-- Profil -->
                <div class="relative">
                    <button @click="profileOpen = !profileOpen"
                        class="flex items-center gap-2.5 rounded-xl border border-white/10 bg-white/5 px-3 py-1.5 backdrop-blur transition hover:border-violet-400/40">
                        <span class="grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-cyan-500 to-violet-600 text-xs font-black text-white shadow-[0_0_12px_rgba(99,102,241,.5)]">{{ initials }}</span>
                        <span class="max-w-[140px] truncate text-sm font-semibold text-slate-200">{{ auth.user?.name ?? 'Compte' }}</span>
                        <svg class="h-3.5 w-3.5 text-slate-400 transition-transform" :class="profileOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                    </button>
                    <div v-if="profileOpen" class="absolute right-0 top-full z-30 mt-2 w-56 rounded-2xl border border-white/15 bg-slate-950/85 p-2 shadow-[0_18px_46px_rgba(2,6,23,.6)] backdrop-blur-2xl">
                        <p class="truncate px-3 py-1.5 text-xs text-slate-400">{{ auth.user?.email ?? '' }}</p>
                        <div class="my-1 border-t border-white/10"></div>
                        <button @click="onLogout" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-rose-300 transition hover:bg-rose-500/15">
                            ⎋ Déconnexion
                        </button>
                    </div>
                </div>
            </div>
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

// Ordre identique à la maquette de référence ; les modules non codés
// pointent vers une page honnête « En construction » (jamais de lien mort).
const navItems = [
    { name: 'dashboard', title: 'Accueil', icon: 'home' },
    { name: 'accounts', title: 'Comptes', icon: 'wallet' },
    { name: 'transactions', title: 'Transactions', icon: 'exchange' },
    { name: 'budgets', title: 'Budgets', icon: 'pie' },
    { name: 'module.soon.epargne', title: 'Épargne', icon: 'savings' },
    { name: 'module.soon.patrimoine', title: 'Patrimoine', icon: 'building2' },
    { name: 'module.soon.credits', title: 'Crédits', icon: 'banknotes' },
    { name: 'module.soon.investissements', title: 'Investissements', icon: 'trend' },
    { name: 'module.soon.previsions', title: 'Prévisions', icon: 'crystal' },
    { name: 'module.soon.rapports', title: 'Rapports', icon: 'doc' },
    { name: 'assistant', title: 'Assistant IA', icon: 'chip' },
    { name: 'module.soon.automations', title: 'Automations', icon: 'gears' },
    { name: 'module.soon.famille', title: 'Famille', icon: 'users' },
    { name: 'module9.settings', title: 'Paramètres', icon: 'gear' },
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
    { name: 'categories', title: 'Catégories' },
];

const isActive = (name: string) => route.name === name;
const isModule9Active = computed(() => module9Children.some((c) => c.name === String(route.name)));
const groupOpen = ref(isModule9Active.value);

import ThemeToggle from '../components/ThemeToggle.vue';
import { api } from '../api/client';

// --- Cloche d'alertes récurrentes (données réelles via API) ---
const notifOpen = ref(false);
const profileOpen = ref(false);
const notifs = ref<{ id: number; title: string; body: string; type: string }[]>([]);
const notifBadge = computed(() => Math.min(notifs.value.length, 99));

// --- Recherche globale (debounce 250 ms, API transactions) ---
const searchQ = ref('');
const searchResults = ref<{ id: number | string; description?: string; type: string; date?: string; amount: number | string }[]>([]);
const searchOpen = ref(false);
let searchTimer: ReturnType<typeof setTimeout> | null = null;

function onSearchInput() {
    if (searchTimer) clearTimeout(searchTimer);
    const q = searchQ.value.trim();
    if (!q) { searchResults.value = []; return; }
    searchTimer = setTimeout(async () => {
        try {
            const raw = await api<unknown>(`/transactions?per_page=6&search=${encodeURIComponent(q)}`);
            const parsed = raw as { data?: typeof searchResults.value } | typeof searchResults.value;
            searchResults.value = Array.isArray(parsed) ? parsed : (parsed.data ?? []);
        } catch { searchResults.value = []; }
    }, 250);
}
function closeSearch() { searchOpen.value = false; window.setTimeout(() => { searchQ.value = ''; searchResults.value = []; }, 150); }
function pickResult() { searchOpen.value = false; window.location.href = '/transactions'; }

const fmt = (n: number) => new Intl.NumberFormat('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number.isFinite(n) ? n : 0);

async function toggleNotifs() {
    notifOpen.value = !notifOpen.value;
    profileOpen.value = false;
    if (notifOpen.value && notifs.value.length === 0) {
        try {
            const raw = await api<unknown>('/recurring/notifications?limit=20');
            notifs.value = Array.isArray(raw) ? (raw as { id: number; title: string; body: string; type: string }[]) : [];
        } catch { notifs.value = []; }
    }
}

const initials = computed(() => {
    const n = auth.user?.name ?? 'U';
    return n.split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('') || 'U';
});

const onLogout = () => { auth.logout(); window.location.href = '/login'; };
</script>

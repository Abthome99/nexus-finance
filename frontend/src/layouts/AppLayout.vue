<template>
    <div class="app-glass-bg relative flex h-screen bg-transparent">
        <!-- ===== SIDEBAR premium — verre bleu nuit, rétractable, sections repliables ===== -->
        <aside :class="['relative z-10 hidden shrink-0 flex-col border-r border-white/10 bg-gradient-to-b from-[#0b1230]/80 via-slate-950/70 to-[#0e1a3a]/60 text-slate-300 shadow-[8px_0_32px_rgba(2,6,23,.45)] backdrop-blur-2xl transition-all duration-300 lg:flex', collapsed ? 'w-[72px]' : 'w-[260px]']">
            <div class="flex h-16 items-center gap-2 border-b border-white/10 px-4">
                <div class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-gradient-to-br from-cyan-400 to-violet-500 text-lg font-black text-white shadow-[0_0_18px_rgba(56,189,248,.55)]">N</div>
                <template v-if="collapsed">
                    <button type="button" @click="toggleCollapsed" aria-label="Déployer la barre latérale"
                        class="rounded-lg p-1.5 text-slate-500 transition hover:bg-white/10 hover:text-cyan-300">
                        <PanelLeftOpen class="h-4 w-4" />
                    </button>
                </template>
                <template v-else>
                    <div class="min-w-0">
                        <p class="text-sm font-bold leading-tight text-white">NEXUS Finance</p>
                        <p class="truncate text-[11px] text-slate-400">{{ auth.household?.name ?? 'Mon foyer' }}</p>
                    </div>
                    <button type="button" @click="toggleCollapsed" aria-label="Réduire la barre latérale"
                        class="ml-auto rounded-lg p-1.5 text-slate-500 transition hover:bg-white/10 hover:text-cyan-300">
                        <PanelLeftClose class="h-4 w-4" />
                    </button>
                </template>
            </div>

            <nav class="mt-3 flex-1 space-y-1.5 overflow-y-auto overflow-x-hidden px-2 pb-4">
                <section v-for="sec in navSections" :key="sec.id" class="pt-1">
                    <!-- Titres de sections en petites capitales -->
                    <button v-if="sec.label && !collapsed" type="button" @click="toggleSection(sec.id)"
                        class="flex w-full items-center gap-1 px-3 pb-1 pt-2 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500 transition hover:text-slate-300">
                        <span class="truncate">{{ sec.label }}</span>
                        <ChevronDown class="h-3 w-3 shrink-0 transition-transform duration-300" :class="sectionOpen[sec.id] ? 'rotate-180' : ''" />
                    </button>

                    <div v-show="collapsed || !sec.label || sectionOpen[sec.id]" class="mt-0.5 space-y-1">
                        <template v-for="item in sec.items" :key="item.name">
                            <!-- Entrée simple -->
                            <router-link v-if="item.kind !== 'group'" :to="{ name: item.name }"
                                @mouseenter="showTip($event, item.title)" @mouseleave="hideTip()"
                                class="group/item relative flex items-center rounded-xl transition-all duration-200"
                                :class="[collapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-2.5 py-2', isActive(item.name) ? activeCls : idleCls]">
                                <component :is="item.icon" class="h-5 w-5 shrink-0" />
                                <span v-if="!collapsed" class="truncate text-sm font-medium">{{ item.title }}</span>
                            </router-link>

                            <!-- Entrée « Charges récurrentes » avec sous-outils dépliables (module 9 existant) -->
                            <div v-else class="group/item relative">
                                <router-link :to="{ name: item.name }"
                                    @mouseenter="showTip($event, item.title)" @mouseleave="hideTip()"
                                    class="flex items-center rounded-xl pr-8 transition-all duration-200"
                                    :class="[collapsed ? 'justify-center px-2 py-2.5' : 'gap-3 px-2.5 py-2', isChargesActive ? activeCls : idleCls]">
                                    <component :is="item.icon" class="h-5 w-5 shrink-0" />
                                    <span v-if="!collapsed" class="truncate text-sm font-medium">{{ item.title }}</span>
                                </router-link>
                                <button v-if="!collapsed" type="button" @click="chargesOpen = !chargesOpen"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 rounded-md p-1 text-slate-500 transition hover:bg-white/10 hover:text-cyan-300" aria-label="Déplier les outils de charges">
                                    <ChevronDown class="h-3.5 w-3.5 transition-transform duration-300" :class="chargesOpen ? 'rotate-180' : ''" />
                                </button>
                                <div v-show="!collapsed && chargesOpen" class="ml-[34px] mt-1 space-y-0.5 border-l border-white/10 pl-2">
                                    <router-link v-for="child in chargeChildItems" :key="child.name" :to="{ name: child.name }"
                                        class="block truncate rounded-lg px-2 py-1.5 text-xs font-medium transition-colors duration-150"
                                        :class="isActive(child.name) ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-400 hover:bg-white/[.06] hover:text-white'">
                                        {{ child.title }}
                                    </router-link>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>
            </nav>

            <!-- Infobulle unique du mode compact (position fixed : échappe à tout contexte d'overflow) -->
            <transition name="fade">
                <div v-if="collapsed && tip"
                    class="pointer-events-none fixed z-[70] -translate-y-1/2 whitespace-nowrap rounded-lg border border-white/15 bg-slate-950/95 px-2.5 py-1 text-xs font-semibold text-white shadow-xl backdrop-blur"
                    :style="{ top: tip.top + 'px', left: '84px' }">
                    {{ tip.text }}
                </div>
            </transition>

            <!-- Pied de sidebar : identité du compte uniquement.
                 Réorganisation du 27/12/2026 : le thème, les paramètres et la déconnexion
                 vivent désormais dans le menu utilisateur en haut à droite (desktop ET mobile). -->
            <div class="border-t border-white/10 p-4">
                <template v-if="!collapsed">
                    <p class="truncate text-xs font-semibold text-white">{{ auth.user?.name ?? 'Compte' }}</p>
                    <p class="truncate text-[11px] text-slate-500">{{ auth.user?.email ?? '' }}</p>
                </template>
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
                    <div v-if="profileOpen" class="absolute right-0 top-full z-30 mt-2 w-64 rounded-2xl border border-white/15 bg-slate-950/85 p-2 shadow-[0_18px_46px_rgba(2,6,23,.6)] backdrop-blur-2xl">
                        <p class="truncate px-3 py-1.5 text-xs font-semibold text-slate-300">{{ auth.user?.name ?? 'Compte' }}</p>
                        <p class="truncate px-3 pb-1.5 text-[11px] text-slate-400">{{ auth.user?.email ?? '' }}</p>
                        <div class="my-1 border-t border-white/10"></div>
                        <!-- Paramètres du compte → page existante « Paramètres et alertes » (aucune fonctionnalité ajoutée ni supprimée). -->
                        <button @click="goSettings" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold text-slate-200 transition hover:bg-cyan-500/15 hover:text-white">
                            <Settings class="h-4 w-4 shrink-0 text-slate-400" /> Paramètres du compte
                        </button>
                        <!-- Sélecteur de thème : même composant unique (logique localStorage/DOM non dupliquée). -->
                        <div class="rounded-lg px-3 py-2">
                            <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Thème clair / sombre</p>
                            <ThemeToggle />
                        </div>
                        <div class="my-1 border-t border-white/10"></div>
                        <button @click="onLogout" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-rose-300 transition hover:bg-rose-500/15">
                            ⎋ Déconnexion
                        </button>
                    </div>
                </div>
            </div>
            <!-- Barre mobile (petits écrans) : menu + titre page + avatar utilisateur — verre givré.
                 Le thème a quitté la barre pour vivre dans le menu utilisateur (cohérence desktop/mobile). -->
            <header class="relative z-10 flex h-14 items-center gap-3 border-b border-white/10 bg-slate-950/45 px-4 backdrop-blur-xl lg:hidden">
                <button @click="mobileOpen = !mobileOpen" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" aria-label="Menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" d="M3.75 6.75h20.5M3.75 12h20.5M3.75 17.25h20.5" /></svg>
                </button>
                <p class="min-w-0 flex-1 truncate text-sm font-bold text-slate-800 dark:text-white">{{ route.meta.title ?? 'NEXUS Finance' }}</p>
                <div class="relative">
                    <button @click="mobileUserOpen = !mobileUserOpen" aria-label="Menu utilisateur"
                        class="grid h-9 w-9 place-items-center rounded-full bg-gradient-to-br from-cyan-500 to-violet-600 text-[11px] font-black text-white shadow-[0_0_12px_rgba(99,102,241,.5)] transition hover:brightness-110">
                        {{ initials }}
                    </button>
                    <div v-if="mobileUserOpen" class="absolute right-0 top-full z-40 mt-2 w-64 rounded-2xl border border-white/15 bg-slate-950/85 p-2 shadow-[0_18px_46px_rgba(2,6,23,.7)] backdrop-blur-2xl">
                        <p class="truncate px-3 py-1.5 text-xs font-semibold text-white">{{ auth.user?.name ?? 'Compte' }}</p>
                        <p class="truncate px-3 pb-1.5 text-[11px] text-slate-400">{{ auth.user?.email ?? '' }}</p>
                        <div class="my-1 border-t border-white/10"></div>
                        <button @click="goSettings" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold text-slate-200 transition hover:bg-cyan-500/15 hover:text-white">
                            <Settings class="h-4 w-4 shrink-0 text-slate-400" /> Paramètres du compte
                        </button>
                        <div class="rounded-lg px-3 py-2">
                            <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-500">Thème clair / sombre</p>
                            <ThemeToggle />
                        </div>
                        <div class="my-1 border-t border-white/10"></div>
                        <button @click="onLogout" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-rose-300 transition hover:bg-rose-500/15">
                            ⎋ Déconnexion
                        </button>
                    </div>
                </div>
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
                <nav class="space-y-1 pb-4">
                    <section v-for="sec in navSections" :key="'m-' + sec.id">
                        <p v-if="sec.label" class="px-3 pb-1 pt-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">{{ sec.label }}</p>
                        <template v-for="item in sec.items" :key="'m-' + item.name">
                            <router-link v-if="item.kind !== 'group'" :to="{ name: item.name }" @click="mobileOpen = false"
                                class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors duration-150"
                                :class="isActive(item.name) ? 'bg-gradient-to-r from-blue-600/40 to-cyan-500/25 text-white shadow-[0_0_18px_rgba(56,189,248,.25)]' : 'text-slate-300 hover:bg-white/10 hover:text-white'">
                                <component :is="item.icon" class="h-5 w-5 shrink-0" />{{ item.title }}
                            </router-link>
                            <div v-else class="space-y-0.5">
                                <router-link :to="{ name: item.name }" @click="mobileOpen = false"
                                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors duration-150"
                                    :class="isChargesActive ? 'bg-gradient-to-r from-blue-600/40 to-cyan-500/25 text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white'">
                                    <component :is="item.icon" class="h-5 w-5 shrink-0" />{{ item.title }}
                                </router-link>
                                <div v-show="chargesOpen || isChargesActive" class="ml-4 mt-1 space-y-0.5 border-l border-white/10 pl-3">
                                    <router-link v-for="child in chargeChildItems" :key="'m-' + child.name" :to="{ name: child.name }" @click="mobileOpen = false"
                                        class="block truncate rounded-lg px-2 py-1.5 text-xs font-medium transition-colors duration-150"
                                        :class="isActive(child.name) ? 'bg-cyan-500/15 text-cyan-300' : 'text-slate-400 hover:bg-white/10 hover:text-white'">
                                        {{ child.title }}
                                    </router-link>
                                </div>
                            </div>
                        </template>
                    </section>
                </nav>
                <!-- La déconnexion n'est plus ici : elle vit dans le menu utilisateur (avatar)
                     en haut de la barre mobile, au même titre que sur desktop. -->
            </aside>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const mobileOpen = ref(false);

// ---------- Navigation structurée par sections (cahier des charges v2) ----------
// Toutes les routes existantes sont conservées ; les modules non codés pointent vers la
// page honnête « En construction » — aucun lien mort, aucune page fictive avec fausses données.
import type { Component } from 'vue';
import {
    ArrowLeftRight, Bot, Building2, Calculator, ChartPie, ChevronDown, FileText,
    FolderKanban, Home, Landmark, PanelLeftClose, PanelLeftOpen, PiggyBank,
    Repeat, Settings, Telescope, TrendingUp, Upload, Users, Wallet, Zap,
} from 'lucide-vue-next';

const activeCls = 'bg-gradient-to-r from-blue-600/40 to-cyan-500/25 text-white shadow-[0_0_22px_rgba(56,189,248,.3)] ring-1 ring-inset ring-cyan-400/40';
const idleCls = 'text-slate-400 hover:bg-white/[.07] hover:text-white';

type NavItem = { name: string; title: string; icon: Component; kind?: 'group' };
type NavSection = { id: string; label: string | null; items: NavItem[] };

const navSections: NavSection[] = [
    { id: 'accueil', label: null, items: [{ name: 'dashboard', title: 'Accueil', icon: Home }] },
    { id: 'gestion', label: 'Gestion financière', items: [
        { name: 'accounts', title: 'Mes comptes', icon: Wallet },
        { name: 'transactions', title: 'Transactions', icon: ArrowLeftRight },
        { name: 'imports', title: 'Imports', icon: Upload },
        { name: 'module9.dashboard', title: 'Charges récurrentes', icon: Repeat, kind: 'group' },
        { name: 'budgets', title: 'Budgets', icon: ChartPie },
        { name: 'savings', title: 'Épargne', icon: PiggyBank },
        { name: 'projects', title: 'Projets', icon: FolderKanban },
        // Famille déplacée ici à la demande explicite (27/12/2026) — au même niveau que les autres rubriques,
        // route et données strictement inchangées (/famille → FamilleView).
        { name: 'family', title: 'Famille', icon: Users },
    ] },
    { id: 'patrimoine', label: 'Patrimoine & financement', items: [
        { name: 'patrimoine', title: 'Patrimoine', icon: Building2 },
        { name: 'credits', title: 'Crédits & emprunts', icon: Landmark },
        { name: 'investissements', title: 'Investissements', icon: TrendingUp },
    ] },
    { id: 'analyse', label: 'Analyse & planification', items: [
        { name: 'previsions', title: 'Prévisions', icon: Telescope },
        { name: 'simulations', title: 'Simulations', icon: Calculator },
        { name: 'reports.summary', title: 'Rapports', icon: FileText },
    ] },
    { id: 'ia', label: 'Intelligence & automatisation', items: [
        { name: 'assistant', title: 'Assistant IA', icon: Bot },
        { name: 'automations', title: 'Automatisations', icon: Zap },
    ] },
];
// Section « Espace & configuration » supprimée par réorganisation (27/12/2026) :
// Famille → Gestion financière ; Paramètres → menu utilisateur en haut à droite.

/** Sous-outils du module « Charges récurrentes » (pages module 9 existantes, toutes conservées).
 * « Paramètres » n'apparaît plus dans la sidebar : il vit dans le menu utilisateur en haut à droite. */
const chargeChildItems = [
    { name: 'module9.overview', title: 'Vue générale' },
    { name: 'module9.charges', title: 'Charges fixes' },
    { name: 'module9.abonnements', title: 'Abonnements' },
    { name: 'module9.upcoming', title: 'Échéances à venir' },
    { name: 'module9.calendar', title: 'Calendrier des échéances' },
    { name: 'module9.detection', title: 'Détection & rapports' },
    { name: 'module9.reconciliation', title: 'Rapprochement bancaire' },
    { name: 'module9.history', title: 'Historique des paiements' },
    { name: 'module9.providers', title: 'Fournisseurs et organismes' },
    { name: 'module9.stats', title: 'Statistiques et analyses' },
    { name: 'categories', title: 'Catégories' },
];

const chargesRouteNames = ['module9.dashboard', ...chargeChildItems.map((c) => c.name)];
const isChargesActive = computed(() => chargesRouteNames.includes(String(route.name)));

// ---------- État persistant : rétraction + sections repliables (localStorage) ----------
function loadFlag(key: string, fallback: boolean): boolean {
    const v = localStorage.getItem(key);
    return v === null ? fallback : v === '1';
}

const collapsed = ref(loadFlag('nexus_sidebar_collapsed', false));
function toggleCollapsed() {
    collapsed.value = !collapsed.value;
    localStorage.setItem('nexus_sidebar_collapsed', collapsed.value ? '1' : '0');
}

const chargesOpen = ref(loadFlag('nexus_charges_open', false));

const sectionOpen = ref<Record<string, boolean>>(loadSections());
function loadSections(): Record<string, boolean> {
    try {
        const parsed = JSON.parse(localStorage.getItem('nexus_sections_open') ?? 'null');
        if (parsed && typeof parsed === 'object') { return parsed as Record<string, boolean>; }
    } catch { /* état par défaut */ }
    const all: Record<string, boolean> = {};
    for (const s of navSections) { all[s.id] = true; }
    return all;
}
function toggleSection(id: string) {
    sectionOpen.value[id] = !sectionOpen.value[id];
    localStorage.setItem('nexus_sections_open', JSON.stringify(sectionOpen.value));
}

// Ouvre automatiquement la section contenant la route active (cohérence de l'état actif).
watch(() => route.name, () => {
    for (const sec of navSections) {
        if (sec.items.some((i) => i.name === String(route.name))) { sectionOpen.value[sec.id] = true; break; }
    }
    if (isChargesActive.value) { chargesOpen.value = true; }
}, { immediate: true });

const isActive = (name: string) => route.name === name;

// ---------- Infobulle compacte : élément unique en position fixed ----------
// L'infobulle par entrée était écrasée par l'overflow du conteneur de scroll ; cet élément
// global échappe à tout contexte d'overflow et se centre verticalement sur l'entrée survolée.
const tip = ref<{ text: string; top: number } | null>(null);
function showTip(event: MouseEvent, text: string) {
    if (!collapsed.value) { return; }
    const rect = (event.currentTarget as HTMLElement).getBoundingClientRect();
    tip.value = { text, top: Math.round(rect.top + rect.height / 2 - 14) };
}
function hideTip() { tip.value = null; }

import ThemeToggle from '../components/ThemeToggle.vue';import { api } from '../api/client';

// --- Cloche d'alertes récurrentes (données réelles via API) ---
const notifOpen = ref(false);
const profileOpen = ref(false);
// Menu utilisateur mobile (avatar en haut à droite de la barre mobile).
const mobileUserOpen = ref(false);

/** Paramètres du compte → page existante « Paramètres et alertes » (/subscriptions/settings).
 * Ferme les deux menus puis navigue — aucune fonctionnalité créée ni supprimée. */
function goSettings() {
    profileOpen.value = false;
    mobileUserOpen.value = false;
    void router.push({ name: 'module9.settings' });
}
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

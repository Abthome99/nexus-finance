<script setup lang="ts">
/**
 * AppShell — coquille globale de la refonte v2 « Premium Glass » (maquette validée 2027-01-02).
 * Sidebar groupée (18 routes conservées — règle 11), puce foyer, thème dark/light PERSISTÉ
 * (bug de non-réapplication au chargement corrigé), déconnexion.
 * Ajustements demandés par l'utilisateur : « Mes projets » en fin du groupe Courant ;
 * thème + déconnexion remontés EN HAUT À GAUCHE avec libellés explicites.
 * Les vues fournissent leur contenu via le slot (router-view dans App.vue).
 */
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import type { LucideIcon } from 'lucide-vue-next'
import {
  LayoutDashboard, BarChart3, TrendingUp, Calculator,
  ArrowLeftRight, Wallet, Tags, Target, FolderKanban,
  PiggyBank, CreditCard, Repeat, Building2, LineChart,
  Upload, Zap, Bot, Users, Sun, Moon, LogOut,
} from 'lucide-vue-next'

interface NavItem { name: string; label: string; icon: LucideIcon }
interface NavGroup { label: string; items: NavItem[] }

const groups: NavGroup[] = [
  {
    label: 'Pilotage',
    items: [
      { name: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
      { name: 'reports', label: 'Rapports', icon: BarChart3 },
      { name: 'forecasts', label: 'Prévisions', icon: TrendingUp },
      { name: 'simulations', label: 'Simulations', icon: Calculator },
    ],
  },
  {
    label: 'Courant',
    items: [
      { name: 'transactions', label: 'Transactions', icon: ArrowLeftRight },
      { name: 'accounts', label: 'Comptes', icon: Wallet },
      { name: 'categories', label: 'Catégories', icon: Tags },
      { name: 'budgets', label: 'Budgets', icon: Target },
      { name: 'projects', label: 'Mes projets', icon: FolderKanban },
    ],
  },
  {
    label: 'Patrimoine',
    items: [
      { name: 'savings', label: 'Épargne', icon: PiggyBank },
      { name: 'loans', label: 'Crédits', icon: CreditCard },
      { name: 'subscriptions', label: 'Abonnements', icon: Repeat },
      { name: 'assets', label: 'Biens', icon: Building2 },
      { name: 'investments', label: 'Investissements', icon: LineChart },
    ],
  },
  {
    label: 'Outils',
    items: [
      { name: 'imports', label: 'Imports', icon: Upload },
      { name: 'automations', label: 'Automatisations', icon: Zap },
      { name: 'assistant', label: 'Assistant IA', icon: Bot },
    ],
  },
  {
    label: 'Foyer',
    items: [
      { name: 'family', label: 'Famille', icon: Users },
    ],
  },
]

const auth = useAuthStore()
const router = useRouter()

/* Thème : initialisé depuis le DOM (main.ts restaure localStorage avant le montage),
   persisté à chaque bascule — corrige le bug « choix ignoré au rechargement ». */
const theme = ref<'dark' | 'light'>(
  document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark',
)

function toggleTheme(): void {
  theme.value = theme.value === 'dark' ? 'light' : 'dark'
  localStorage.setItem('nexus_theme', theme.value)
  document.documentElement.setAttribute('data-theme', theme.value)
}

async function logout(): Promise<void> {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="layout">
    <aside class="sidebar">
      <div class="brand">
        <span class="mark">◆</span>
        <b class="side-text">NEXUS</b>
        <span class="side-thin side-text">Finance</span>
      </div>

      <!-- Actions globales : EN HAUT À GAUCHE (demande utilisateur) -->
      <div class="top-actions">
        <button
          class="btn btn-ghost top-btn"
          :title="theme === 'dark' ? 'Passer en clair' : 'Passer en sombre'"
          @click="toggleTheme"
        >
          <component :is="theme === 'dark' ? Sun : Moon" class="ico" />
          <span class="side-text">{{ theme === 'dark' ? 'Passer en clair' : 'Passer en sombre' }}</span>
        </button>
        <button class="btn btn-ghost top-btn" title="Se déconnecter" @click="logout">
          <LogOut class="ico" />
          <span class="side-text">Se déconnecter</span>
        </button>
      </div>

      <nav v-for="g in groups" :key="g.label" class="nav-group">
        <div class="nav-label side-text">{{ g.label }}</div>
        <RouterLink
          v-for="it in g.items"
          :key="it.name"
          :to="{ name: it.name }"
          class="nav-item"
          :title="it.label"
        >
          <component :is="it.icon" class="ico" />
          <span class="side-text">{{ it.label }}</span>
        </RouterLink>
      </nav>

      <div class="sidebar-foot">
        <div v-if="auth.currentHousehold" class="foyer-chip" :title="auth.currentHousehold.name">
          <span class="dot"></span>
          <span class="side-text">{{ auth.currentHousehold.name }}</span>
        </div>
      </div>
    </aside>

    <main class="main">
      <slot />
    </main>
  </div>
</template>

<style scoped>
.layout { display: flex; position: relative; z-index: 1; min-height: 100vh; }

.sidebar {
  width: 248px; flex-shrink: 0; height: 100vh; position: sticky; top: 0;
  padding: 20px 12px; border-right: 1px solid var(--border);
  background: linear-gradient(180deg, var(--bg-1) 0%, rgba(11, 18, 36, .55) 100%);
  display: flex; flex-direction: column; gap: 4px; overflow-y: auto;
}
[data-theme="light"] .sidebar { background: linear-gradient(180deg, #fff 0%, #f4f7fe 100%); }

.brand { display: flex; align-items: center; gap: 9px; padding: 4px 10px 14px; font-weight: 800; letter-spacing: .2px; white-space: nowrap; }
.brand .mark { width: 34px; height: 34px; border-radius: 11px; background: var(--grad-main); display: grid; place-items: center; color: #fff; box-shadow: var(--glow); font-size: 15px; flex-shrink: 0; }
.brand b { background: var(--grad-main); -webkit-background-clip: text; background-clip: text; color: transparent; font-size: 17px; }
.side-thin { color: var(--txt-2); font-weight: 600; font-size: .95rem; }

/* Thème + déconnexion en haut à gauche */
.top-actions { display: flex; flex-direction: column; gap: 6px; padding: 0 2px 12px; }
.top-btn {
  width: 100%; justify-content: flex-start; gap: 9px;
  padding: 9px 12px; font-size: .85rem; white-space: nowrap; overflow: hidden;
}
.top-btn .ico { width: 17px; height: 17px; flex-shrink: 0; }

.nav-group { margin-top: 12px; }
.nav-label { font-size: .66rem; text-transform: uppercase; letter-spacing: .14em; color: var(--txt-3); padding: 0 12px 6px; font-weight: 700; white-space: nowrap; }

.nav-item {
  display: flex; align-items: center; gap: 11px; padding: 9px 12px; border-radius: var(--radius-sm);
  color: var(--txt-2); text-decoration: none; font-size: .9rem; font-weight: 600;
  transition: .16s; position: relative; margin-bottom: 2px; white-space: nowrap;
}
.nav-item .ico { width: 18px; height: 18px; flex-shrink: 0; }
.nav-item:hover { background: var(--panel); color: var(--txt); }
.nav-item.router-link-exact-active { background: var(--panel-strong); color: var(--txt); border: 1px solid var(--border); }
.nav-item.router-link-exact-active::before {
  content: ""; position: absolute; left: -13px; top: 8px; bottom: 8px; width: 3px;
  border-radius: 3px; background: var(--grad-main);
}

.sidebar-foot { margin-top: auto; padding: 12px 6px 4px; border-top: 1px solid var(--border); }
.foyer-chip { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: var(--radius-sm); background: var(--panel); border: 1px solid var(--border); font-size: .82rem; color: var(--txt-2); overflow: hidden; }
.foyer-chip .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--green); box-shadow: 0 0 8px rgba(52, 211, 153, .7); flex-shrink: 0; }

.main { flex: 1; min-width: 0; padding: 26px 34px 60px; }

/* Repli icônes seules sous 1200px (responsive lot 1, QA complète au lot 4) */
@media (max-width: 1200px) {
  .sidebar { width: 74px; padding: 16px 8px; }
  .side-text, .nav-label { display: none; }
  .brand { justify-content: center; padding-bottom: 10px; }
  .top-btn { justify-content: center; padding: 9px 0; }
  .nav-item { justify-content: center; padding: 10px 0; }
  .foyer-chip { justify-content: center; }
}
</style>

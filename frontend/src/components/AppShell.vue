<script setup lang="ts">
/**
 * AppShell — coquille globale de la refonte v2 « Premium Glass » (maquette validée 2027-01-02).
 * Sidebar groupée dédiée à la navigation (18 routes conservées — règle 11) + puce foyer.
 * Thème dark/light PERSISTÉ (bug de non-réapplication au chargement corrigé).
 * Correction utilisateur : thème + déconnexion ne sont plus deux boutons en haut à gauche —
 * ils forment un PETIT MENU DÉROULANT (icône engrenage) EN HAUT À DROITE de la zone de contenu.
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
  Upload, Zap, Bot, Users, Sun, Moon, LogOut, Settings,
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

/* Petit menu global (engrenage, en haut à droite) : ouvert/fermé ;
   clic hors du menu (backdrop) ou sur une entrée → fermeture. */
const menuOpen = ref(false)

function toggleTheme(): void {
  theme.value = theme.value === 'dark' ? 'light' : 'dark'
  localStorage.setItem('nexus_theme', theme.value)
  document.documentElement.setAttribute('data-theme', theme.value)
}

async function logout(): Promise<void> {
  await auth.logout()
  await router.push({ name: 'login' })
}

function pickTheme(): void {
  toggleTheme()
  menuOpen.value = false
}

async function pickLogout(): Promise<void> {
  menuOpen.value = false
  await logout()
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
      <!-- Petit menu global : EN HAUT À DROITE (correction utilisateur) -->
      <div class="topbar">
        <div class="menu-wrap">
          <button
            class="btn btn-ghost btn-icon menu-btn"
            :title="menuOpen ? 'Fermer le menu' : 'Ouvrir le menu (thème, déconnexion)'"
            :aria-expanded="menuOpen"
            aria-haspopup="menu"
            @click="menuOpen = !menuOpen"
          >
            <Settings class="ico" />
          </button>

          <div v-if="menuOpen" class="menu-panel" role="menu">
            <button class="menu-item" role="menuitem" @click="pickTheme">
              <component :is="theme === 'dark' ? Sun : Moon" class="mi-ico" />
              <span>{{ theme === 'dark' ? 'Passer en clair' : 'Passer en sombre' }}</span>
            </button>
            <div class="menu-sep"></div>
            <button class="menu-item danger" role="menuitem" @click="pickLogout">
              <LogOut class="mi-ico" />
              <span>Se déconnecter</span>
            </button>
          </div>
        </div>
      </div>

      <slot />
    </main>

    <!-- Click-outside : capte les clics hors du menu et le referme -->
    <div v-if="menuOpen" class="backdrop" @click="menuOpen = false"></div>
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

.brand { display: flex; align-items: center; gap: 9px; padding: 4px 10px 16px; font-weight: 800; letter-spacing: .2px; white-space: nowrap; }
.brand .mark { width: 34px; height: 34px; border-radius: 11px; background: var(--grad-main); display: grid; place-items: center; color: #fff; box-shadow: var(--glow); font-size: 15px; flex-shrink: 0; }
.brand b { background: var(--grad-main); -webkit-background-clip: text; background-clip: text; color: transparent; font-size: 17px; }
.side-thin { color: var(--txt-2); font-weight: 600; font-size: .95rem; }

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

.main { flex: 1; min-width: 0; padding: 22px 34px 60px; }

/* ===== Petit menu global (thème + déconnexion) — en haut à droite ===== */
.topbar { display: flex; justify-content: flex-end; align-items: center; padding-bottom: 12px; }
.menu-wrap { position: relative; z-index: 61; }
.menu-btn { width: 38px; height: 38px; border-radius: 999px; }
.menu-btn .ico { width: 18px; height: 18px; }

.menu-panel {
  position: absolute; top: 46px; right: 0; min-width: 212px; padding: 6px; z-index: 60;
  background: var(--bg-1); border: 1px solid var(--border-strong); border-radius: 12px;
  box-shadow: var(--shadow); backdrop-filter: blur(16px);
  display: flex; flex-direction: column; gap: 2px;
}
.menu-item {
  display: flex; align-items: center; gap: 10px; width: 100%;
  padding: 9px 12px; border: none; background: none; cursor: pointer;
  color: var(--txt); font-size: .87rem; font-weight: 600; font-family: inherit;
  border-radius: 8px; text-align: left; transition: .14s;
}
.menu-item:hover { background: rgba(148, 180, 255, .10); }
.menu-item.danger { color: var(--red); }
.menu-item.danger:hover { background: rgba(251, 113, 133, .12); }
.mi-ico { width: 16px; height: 16px; flex-shrink: 0; }
.menu-sep { height: 1px; background: var(--border); margin: 4px 6px; }

.backdrop { position: fixed; inset: 0; z-index: 50; }

/* Repli icônes seules sous 1200px (responsive lot 1, QA complète au lot 4) */
@media (max-width: 1200px) {
  .sidebar { width: 74px; padding: 16px 8px; }
  .side-text, .nav-label { display: none; }
  .brand { justify-content: center; padding-bottom: 10px; }
  .nav-item { justify-content: center; padding: 10px 0; }
  .foyer-chip { justify-content: center; }
}
</style>

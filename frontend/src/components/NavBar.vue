<script setup lang="ts">
import { ref } from 'vue'
import { useAuthStore } from '../stores/auth'
import { useRouter } from 'vue-router'

const auth = useAuthStore()
const router = useRouter()

const theme = ref<'dark' | 'light'>((localStorage.getItem('nexus_theme') as 'dark' | 'light') ?? 'dark')

function toggleTheme(): void {
  theme.value = theme.value === 'dark' ? 'light' : 'dark'
  localStorage.setItem('nexus_theme', theme.value)
  document.documentElement.setAttribute('data-theme', theme.value)
}

const links = [
  { name: 'dashboard', label: 'Dashboard' },
  { name: 'transactions', label: 'Transactions' },
  { name: 'budgets', label: 'Budgets' },
  { name: 'projects', label: 'Projets' },
  { name: 'savings', label: 'Épargne' },
  { name: 'loans', label: 'Crédits' },
  { name: 'subscriptions', label: 'Abonnements' },
  { name: 'accounts', label: 'Comptes' },
  { name: 'categories', label: 'Catégories' },
  { name: 'assets', label: 'Patrimoine' },
  { name: 'investments', label: 'Investissements' },
  { name: 'forecasts', label: 'Prévisions' },
  { name: 'simulations', label: 'Simulations' },
  { name: 'reports', label: 'Rapports' },
  { name: 'imports', label: 'Imports' },
  { name: 'family', label: 'Foyer' },
  { name: 'automations', label: 'Automatisations' },
  { name: 'assistant', label: 'Assistant IA' },
]

async function logout(): Promise<void> {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <header class="nav">
    <div class="brand"><span class="mark">◆</span> <b>NEXUS</b> Finance</div>
    <nav class="links">
      <router-link v-for="l in links" :key="l.name" :to="{ name: l.name }" class="link">{{ l.label }}</router-link>
    </nav>
    <div class="right">
      <span v-if="auth.currentHousehold" class="household">{{ auth.currentHousehold.name }}</span>
      <button class="btn btn-ghost" @click="toggleTheme">{{ theme === 'dark' ? '☀️' : '🌙' }}</button>
      <button class="btn btn-ghost" @click="logout">Se déconnecter</button>
    </div>
  </header>
</template>

<style scoped>
.nav { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding: 14px 0; margin-bottom: 18px; border-bottom: 1px solid var(--glass-border); }
.brand { font-weight: 800; display: flex; align-items: center; gap: 8px; white-space: nowrap; }
.brand .mark { width: 30px; height: 30px; border-radius: 9px; background: var(--grad-main); display: grid; place-items: center; color: #fff; }
.brand b { background: var(--grad-main); -webkit-background-clip: text; background-clip: text; color: transparent; }
.links { display: flex; gap: 4px; flex-wrap: wrap; }
.link { padding: 7px 12px; border-radius: 10px; font-size: 0.85rem; font-weight: 600; color: var(--txt-2); text-decoration: none; transition: 0.15s; }
.link:hover { background: var(--glass); color: var(--txt); }
.link.router-link-exact-active { background: var(--grad-main); color: #fff; }
.right { margin-left: auto; display: flex; align-items: center; gap: 10px; }
.household { padding: 6px 14px; border-radius: 999px; background: var(--glass); border: 1px solid var(--glass-border); font-size: 0.82rem; color: var(--txt-2); }
</style>
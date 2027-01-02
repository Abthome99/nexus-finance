<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

const mode = ref<'login' | 'register'>('login')
const name = ref('')
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const localError = ref<string | null>(null)

async function submit(): Promise<void> {
  localError.value = null
  try {
    if (mode.value === 'login') {
      await auth.login(email.value, password.value)
    } else {
      await auth.register(name.value, email.value, password.value, passwordConfirmation.value)
    }
    // Après connexion : premier foyer créé automatiquement si aucun existant (honnêteté : l'API exige un foyer).
    if (auth.households.length === 0) {
      await api.post('/households', { name: 'Maison de ' + (auth.user?.name ?? 'moi') })
      await auth.loadHouseholds()
    }
    await router.push({ name: 'dashboard' })
  } catch (e) {
    localError.value = e instanceof Error ? e.message : 'Échec — vérifiez les champs.'
  }
}
</script>

<template>
  <div class="login-page">
    <div class="card login-card">
      <div class="logo">
        <div class="mark">◆</div>
        <span><b>NEXUS</b> Finance</span>
      </div>

      <div class="tabs">
        <button :class="{ on: mode === 'login' }" @click="mode = 'login'">Connexion</button>
        <button :class="{ on: mode === 'register' }" @click="mode = 'register'">Inscription</button>
      </div>

      <form @submit.prevent="submit" class="form">
        <input v-if="mode === 'register'" v-model="name" class="input" placeholder="Nom" required />
        <input v-model="email" type="email" class="input" placeholder="Email" required autocomplete="email" />
        <input v-model="password" type="password" class="input" placeholder="Mot de passe" required autocomplete="current-password" />
        <input v-if="mode === 'register'" v-model="passwordConfirmation" type="password" class="input" placeholder="Confirmer le mot de passe" required autocomplete="new-password" />

        <p v-if="localError ?? auth.error" class="error-msg">{{ localError ?? auth.error }}</p>

        <button class="btn btn-main" :disabled="auth.loading" type="submit">
          {{ auth.loading ? '…' : (mode === 'login' ? 'Se connecter' : 'Créer le compte') }}
        </button>
      </form>

      <p class="note">Données 100 % locales — aucune API cloud. IA locale uniquement (Ollama).</p>
    </div>
  </div>
</template>

<style scoped>
.login-page { display: grid; place-items: center; min-height: 100vh; padding: 24px; }
.login-card { width: 100%; max-width: 420px; }
.logo { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 1.3rem; margin-bottom: 18px; }
.logo .mark { width: 36px; height: 36px; border-radius: 10px; background: var(--grad-main); display: grid; place-items: center; color: #fff; }
.logo b { background: var(--grad-main); -webkit-background-clip: text; background-clip: text; color: transparent; }
.tabs { display: flex; gap: 8px; margin-bottom: 16px; }
.tabs button { flex: 1; padding: 9px; border-radius: 11px; border: 1px solid var(--glass-border); background: var(--glass); color: var(--txt-2); cursor: pointer; font-weight: 600; }
.tabs button.on { background: var(--grad-main); color: #fff; border-color: transparent; }
.form { display: flex; flex-direction: column; gap: 10px; }
.note { margin-top: 14px; font-size: 0.75rem; color: var(--txt-3); text-align: center; }
</style>
<template>
    <div class="flex min-h-screen items-center justify-center bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 p-4">
        <div class="w-full max-w-md rounded-2xl bg-white/95 p-8 shadow-2xl dark:bg-slate-900">
            <div class="mb-6 text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-xl font-black text-white shadow-lg">N</div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">NEXUS Finance</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Gestion financière · IA locale 100 %</p>
            </div>

            <form v-if="!auth.loading" @submit.prevent="onSubmit" class="space-y-4">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Email</span>
                    <input v-model="email" type="email" required placeholder="vous@exemple.fr"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Mot de passe</span>
                    <input v-model="password" type="password" required placeholder="••••••••••••"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>

                <p v-if="auth.error" class="rounded-lg bg-red-50 px-4 py-2.5 text-sm font-medium text-red-600 dark:bg-red-900/30 dark:text-red-300">{{ auth.error }}</p>

                <button type="submit"
                    class="w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg transition hover:bg-indigo-700 active:scale-[.98]">
                    Se connecter
                </button>
            </form>

            <div v-else class="py-12 text-center">
                <svg class="mx-auto h-10 w-10 animate-spin text-indigo-500" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <p class="mt-3 text-sm text-slate-500">Connexion en cours…</p>
            </div>

            <p class="mt-6 text-center text-xs text-slate-400">
                Pas encore de compte ?
                <router-link to="/register" class="font-semibold text-indigo-500 hover:underline">Créer un compte</router-link>
            </p>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const auth = useAuthStore();
const email = ref('');
const password = ref('');

async function onSubmit() {
    try {
        await auth.login(email.value, password.value);
        router.push({ name: 'dashboard' });
    } catch { /* erreur affichée via auth.error */ }
}
</script>

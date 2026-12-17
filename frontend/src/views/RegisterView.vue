<template>
    <div class="app-glass-bg relative flex min-h-screen items-center justify-center overflow-hidden p-4">
        <span aria-hidden="true" class="pointer-events-none absolute -top-24 left-[10%] h-72 w-72 rounded-full bg-violet-600/20 blur-[90px]"></span>
        <span aria-hidden="true" class="pointer-events-none absolute -bottom-28 right-[6%] h-80 w-80 rounded-full bg-cyan-500/20 blur-[100px]"></span>

        <div class="glass-strong relative z-10 w-full max-w-md rounded-3xl p-8 shadow-[0_24px_60px_rgba(2,6,23,.5)]">
            <div class="mb-6 text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-indigo-600 text-xl font-black text-white shadow-lg">N</div>
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Créer votre compte</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Votre foyer sera créé automatiquement.</p>
            </div>

            <form v-if="!auth.loading" @submit.prevent="onSubmit" class="space-y-4">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Nom complet</span>
                    <input v-model="form.name" type="text" required placeholder="Jean Dupont"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Email</span>
                    <input v-model="form.email" type="email" required placeholder="vous@exemple.fr"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Nom du foyer</span>
                    <input v-model="form.household_name" type="text" placeholder="Maison Dupont (facultatif)"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Mot de passe</span>
                    <input v-model="form.password" type="password" required minlength="12" placeholder="12 caractères minimum"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Confirmer le mot de passe</span>
                    <input v-model="form.password_confirmation" type="password" required minlength="12" placeholder="••••••••••••"
                        class="w-full rounded-lg border border-slate-200 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                </label>

                <p v-if="error" class="rounded-lg bg-red-50 px-4 py-2.5 text-sm font-medium text-red-600 dark:bg-red-900/30 dark:text-red-300">{{ error }}</p>

                <button type="submit"
                    class="w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-bold text-white shadow-lg transition hover:bg-indigo-700 active:scale-[.98]">
                    Créer mon compte
                </button>
            </form>

            <div v-else class="py-12 text-center">
                <svg class="mx-auto h-10 w-10 animate-spin text-indigo-500" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <p class="mt-3 text-sm text-slate-500">Création de votre compte et de votre foyer…</p>
            </div>

            <p class="mt-6 text-center text-xs text-slate-400">
                Déjà inscrit ?
                <router-link to="/login" class="font-semibold text-indigo-500 hover:underline">Se connecter</router-link>
            </p>
        </div>
    </div>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const auth = useAuthStore();

const form = reactive({ name: '', email: '', household_name: '', password: '', password_confirmation: '' });
const error = ref('');

async function onSubmit() {
    error.value = '';
    try {
        await auth.register({ ...form });
        router.push({ name: 'dashboard' });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Inscription impossible.';
    }
}
</script>

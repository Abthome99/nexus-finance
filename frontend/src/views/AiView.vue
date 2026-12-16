<template>
    <div class="mx-auto flex h-full max-w-4xl flex-col space-y-4">
        <header>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Assistant IA</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Conversation locale avec Ollama · aucune donnée financière ne quitte votre serveur.</p>
        </header>

        <!-- Zone de conversation -->
        <div ref="scrollEl" class="flex-1 space-y-3 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-800">
            <p v-if="!messages.length" class="py-16 text-center text-sm text-slate-400">
                Posez une question sur vos finances : « Quel est mon solde ? », « Résume mes dépenses du mois », « Propose un budget réaliste »…
            </p>
            <div v-for="(m, i) in messages" :key="i" class="max-w-[85%] rounded-2xl px-4 py-3 text-sm shadow-sm"
                :class="m.role === 'user' ? 'ml-auto bg-indigo-600 text-white' : 'mr-auto bg-slate-100 text-slate-800 dark:bg-slate-700 dark:text-slate-100'">
                <p class="whitespace-pre-wrap">{{ m.content }}</p>
                <p v-if="m.tool_calls && m.tool_calls.length" class="mt-2 text-[11px] opacity-75">🛠️ {{ m.tool_calls.map((c: any) => c.function?.name ?? 'tool').join(', ') }}</p>
            </div>
            <div v-if="thinking" class="mr-auto flex items-center gap-2 rounded-2xl bg-slate-100 px-4 py-3 text-sm text-slate-500 dark:bg-slate-700">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" opacity=".25"/><path d="M12 2a10 10 0 0 1 10 10" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                Réflexion locale en cours… ({{ elapsed }}s).
            </div>
        </div>

        <!-- Saisie -->
        <form @submit.prevent="send" class="flex gap-2">
            <input v-model="input" type="text" :disabled="thinking" placeholder="Votre question financière…"
                class="flex-1 rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-800">
            <button type="submit" :disabled="thinking || !input.trim()" class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white transition hover:bg-indigo-700 disabled:cursor-not-allowed disabled:opacity-50">Envoyer</button>
        </form>

        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-medium text-red-600 dark:bg-red-900/30">{{ error }}</p>
    </div>
</template>

<script setup lang="ts">
import { nextTick, onMounted, onBeforeUnmount, ref } from 'vue';
import { api, getHouseholdId } from '../api/client';

interface Msg { role: 'user' | 'assistant'; content: string; tool_calls?: unknown[]; }

const messages = ref<Msg[]>([]);
const input = ref(''); const thinking = ref(false); const error = ref('');
const scrollEl = ref<HTMLElement>();
const elapsed = ref(0);
let timer: ReturnType<typeof setInterval> | null = null;

function startTimer() { elapsed.value = 0; timer = setInterval(() => { elapsed.value += 1; }, 1000); }
function stopTimer() { if (timer) clearInterval(timer); timer = null; }

async function send() {
    const question = input.value.trim();
    if (!question || thinking.value) return;

    if (!getHouseholdId()) {
        error.value = 'Aucun foyer sélectionné — reconnectez-vous pour en charger un.';
        return;
    }

    messages.value.push({ role: 'user', content: question });
    input.value = ''; error.value = '';
    thinking.value = true; startTimer();
    await nextTick(); scrollEl.value?.scrollTo({ top: scrollEl.value.scrollHeight, behavior: 'smooth' });

    try {
        const res = await api<{ content?: string; tool_calls?: unknown[] }>('/ai/chat', {
            method: 'POST',
            body: { message: question, household_id: getHouseholdId() },
        });
        messages.value.push({ role: 'assistant', content: res.content || '(réponse vide)', tool_calls: res.tool_calls });
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'L\'assistant est momentanément indisponible.';
    } finally {
        thinking.value = false; stopTimer();
        await nextTick(); scrollEl.value?.scrollTo({ top: scrollEl.value.scrollHeight, behavior: 'smooth' });
    }
}

onMounted(() => { /* pas de message système automatique : évite un appel IA coûteux dès l'ouverture */ });
onBeforeUnmount(stopTimer);
</script>

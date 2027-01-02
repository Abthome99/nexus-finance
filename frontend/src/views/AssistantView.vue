<script setup lang="ts">
import { onMounted, ref, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import NavBar from '../components/NavBar.vue'

interface ChatMessage {
  role: 'user' | 'assistant'
  content: string
  error?: boolean
}

const router = useRouter()
const messages = ref<ChatMessage[]>([])
const question = ref('')
const conversationId = ref<string | null>(null)
const busy = ref(false)
const error = ref<string | null>(null)
const listEl = ref<HTMLElement | null>(null)

const SUGGESTIONS = [
  'Résumé de ma situation financière',
  'Quelles sont mes dépenses par catégorie ?',
  'Mes budgets approchent-ils le dépassement ?',
  'Combien ai-je dépensé ce mois-ci ?',
]

function scrollBottom(): void {
  nextTick(() => listEl.value?.scrollTo({ top: listEl.value.scrollHeight, behavior: 'smooth' }))
}

async function ask(text?: string): Promise<void> {
  const q = text ?? question.value.trim()
  if (!q || busy.value) return
  busy.value = true
  error.value = null
  messages.value.push({ role: 'user', content: q })
  question.value = ''
  scrollBottom()

  try {
    const body: Record<string, string> = { question: q }
    if (conversationId.value) body.conversation_id = conversationId.value

    const res = await api.post<{
      data: { conversation_id: string; role: string; content: string; error: boolean }
    }>('/assistant/ask', body)

    conversationId.value = res.data.conversation_id
    messages.value.push({ role: 'assistant', content: res.data.content, error: res.data.error })
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Question impossible'
    messages.value.push({ role: 'assistant', content: 'Erreur — réessayez.', error: true })
  } finally {
    busy.value = false
    scrollBottom()
  }
}

async function loadHistory(): Promise<void> {
  if (!conversationId.value) return
  try {
    const res = await api.get<{ data: Array<{ role: string; content: string }> }>(
      `/assistant/conversations/${conversationId.value}`,
    )
    messages.value = res.data
      .filter((m) => m.role === 'user' || m.role === 'assistant')
      .map((m) => ({ role: m.role as 'user' | 'assistant', content: m.content }))
  } catch { /* historique absent : on démarre à neuf, jamais d'invention */ }
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void loadHistory()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Assistant IA</h1>
    <p class="sub">Moteur local Ollama uniquement — contexte lecture seule construit par le backend, aucune donnée vers le cloud. Si le moteur est absent, l'assistant le dit honnêtement au lieu d'inventer.</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="card chat">
      <div ref="listEl" class="messages">
        <p v-if="messages.length === 0" class="muted">Posez une question — ou choisissez l'une des suggestions ci-dessous.</p>
        <div v-for="(m, i) in messages" :key="i" class="bubble" :class="m.role === 'user' ? 'me' : 'ai'">
          <span class="who">{{ m.role === 'user' ? 'Vous' : 'Assistant' }}</span>
          <p :class="{ 'error-text': m.error }">{{ m.content }}</p>
        </div>
        <div v-if="busy" class="bubble ai"><span class="who">Assistant</span><p>…</p></div>
      </div>

      <div class="suggestions" v-if="messages.length === 0">
        <button v-for="s in SUGGESTIONS" :key="s" class="btn btn-ghost small" @click="ask(s)">{{ s }}</button>
      </div>

      <form class="ask-form" @submit.prevent="ask()">
        <input v-model="question" class="input" placeholder="Votre question… (max 4000 caractères)" maxlength="4000" />
        <button class="btn btn-main" type="submit" :disabled="!question.trim() || busy">Envoyer</button>
      </form>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 900px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.chat { display: flex; flex-direction: column; gap: 12px; }
.messages { display: flex; flex-direction: column; gap: 10px; min-height: 220px; max-height: 55vh; overflow-y: auto; padding: 4px; }
.bubble { max-width: 82%; padding: 10px 14px; border-radius: 14px; font-size: 0.9rem; line-height: 1.45; }
.bubble.me { align-self: flex-end; background: var(--grad-main); color: #fff; border-bottom-right-radius: 4px; }
.bubble.ai { align-self: flex-start; background: var(--glass); border: 1px solid var(--glass-border); border-bottom-left-radius: 4px; }
.who { display: block; font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; opacity: 0.7; margin-bottom: 4px; }
.error-text { color: var(--red); }
.suggestions { display: flex; gap: 8px; flex-wrap: wrap; }
.small { padding: 7px 12px; font-size: 0.78rem; }
.ask-form { display: flex; gap: 10px; align-items: stretch; }
.ask-form .input { flex: 1; }
.muted { color: var(--txt-3); font-size: 0.85rem; }
</style>
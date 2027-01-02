<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import NavBar from '../components/NavBar.vue'

interface CategoryRow {
  id: string
  name: string
  type: string
  color: string | null
  icon: string | null
}

const router = useRouter()
const categories = ref<CategoryRow[]>([])
const error = ref<string | null>(null)
const form = ref({ name: '', type: 'depense', color: '#22d3ee', icon: '' })

async function load(): Promise<void> {
  error.value = null
  try {
    const res = await api.get<unknown>('/categories')
    categories.value = asList<CategoryRow>(res)
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Chargement impossible'
  }
}

async function submit(): Promise<void> {
  error.value = null
  try {
    const body: Record<string, string> = { name: form.value.name, type: form.value.type }
    if (form.value.color) body.color = form.value.color
    if (form.value.icon) body.icon = form.value.icon
    await api.post('/categories', body)
    form.value.name = ''
    await load()
  } catch (e) {
    error.value = e instanceof Error ? e.message : 'Création impossible'
  }
}

onMounted(() => {
  if (!localStorage.getItem('nexus_token')) {
    router.push({ name: 'login' })
    return
  }
  void load()
})
</script>

<template>
  <div class="page">
    <NavBar />
    <h1>Catégories</h1>
    <p class="sub">Catégories personnelles du foyer — elles structurent budgets,rapports et classements (avec la ligne « Sans catégorie »).</p>

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid">
      <div class="card">
        <h3>Nouvelle catégorie</h3>
        <form class="form" @submit.prevent="submit">
          <input v-model="form.name" class="input" placeholder="Nom (ex : Courses)" required />
          <select v-model="form.type" class="input">
            <option value="depense">Dépense</option>
            <option value="revenu">Revenu</option>
          </select>
          <input v-model="form.color" class="input" placeholder="Couleur (hex, ex : #22d3ee)" />
          <input v-model="form.icon" class="input" placeholder="Icône (facultatif)" />
          <button class="btn btn-main" type="submit">Créer</button>
        </form>
      </div>

      <div class="card">
        <h3>Catégories ({{ categories.length }})</h3>
        <ul class="list">
          <li v-for="cat in categories" :key="cat.id" class="row">
            <span class="dot" :style="{ background: cat.color ?? 'var(--cyan)' }"></span>
            <strong>{{ cat.name }}</strong>
            <span class="muted">{{ cat.type }}{{ cat.icon ? ` · ${cat.icon}` : '' }}</span>
          </li>
          <li v-if="categories.length === 0" class="muted">Aucune catégorie — les transactions sans catégorie apparaissent sous « Sans catégorie » dans les rapports.</li>
        </ul>
      </div>
    </section>
  </div>
</template>

<style scoped>
.page { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { font-size: 1.5rem; margin-bottom: 4px; }
.sub { color: var(--txt-3); font-size: 0.82rem; margin-bottom: 18px; }
.grid { display: grid; grid-template-columns: 1fr 1.6fr; gap: 16px; }
.card h3 { font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.08em; color: var(--txt-3); margin-bottom: 12px; }
.form { display: flex; flex-direction: column; gap: 9px; }
.list { list-style: none; display: flex; flex-direction: column; gap: 8px; }
.row { display: flex; gap: 10px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--glass-border); }
.dot { width: 12px; height: 12px; border-radius: 999px; flex-shrink: 0; }
.muted { color: var(--txt-3); font-size: 0.8rem; margin-left: auto; }
@media (max-width: 900px) { .grid { grid-template-columns: 1fr; } }
</style>
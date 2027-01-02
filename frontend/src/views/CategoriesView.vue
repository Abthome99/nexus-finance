<script setup lang="ts">
/**
 * Catégories — refonte v2 lot 2 « Premium Glass ».
 * Logique STRICTEMENT conservée (règle 11) : /categories via asList, création nom/type/couleur/icône.
 * (Correction coquille au passage dans le sous-titre : « budgets,rapports » → « budgets, rapports ».)
 */
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api, asList } from '../api/client'
import PageHeader from '../components/ui/PageHeader.vue'
import EmptyState from '../components/ui/EmptyState.vue'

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
    <PageHeader
      title="Catégories"
      subtitle="Catégories personnelles du foyer — elles structurent budgets, rapports et classements (avec la ligne « Sans catégorie »)."
    />

    <p v-if="error" class="error-msg">{{ error }}</p>

    <section class="grid split">
      <div class="card">
        <div class="section-title">Nouvelle catégorie</div>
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
        <div class="section-title">Catégories ({{ categories.length }})</div>
        <ul v-if="categories.length" class="row-list cat-rows">
          <li v-for="cat in categories" :key="cat.id">
            <span class="dot" :style="{ background: cat.color ?? 'var(--cyan)' }"></span>
            <strong>{{ cat.name }}</strong>
            <span class="hint cat-meta">{{ cat.type }}{{ cat.icon ? ` · ${cat.icon}` : '' }}</span>
          </li>
        </ul>
        <EmptyState
          v-else
          icon="🏷️"
          title="Aucune catégorie"
          message="Les transactions sans catégorie apparaîtront sous « Sans catégorie » dans les rapports."
        />
      </div>
    </section>
  </div>
</template>

<style scoped>
.split { grid-template-columns: 1fr 1.6fr; }
@media (max-width: 900px) { .split { grid-template-columns: 1fr; } }

.dot { width: 12px; height: 12px; border-radius: 999px; flex-shrink: 0; }
.cat-meta { margin-left: auto; }
</style>

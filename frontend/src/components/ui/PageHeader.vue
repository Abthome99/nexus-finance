<script setup lang="ts">
/** En-tête de page standard (titre + sous-titre + actions à droite) — refonte v2. */
defineProps<{ title: string; subtitle?: string }>()
</script>

<template>
  <header class="page-head">
    <div class="titles">
      <h1>{{ title }}</h1>
      <p v-if="subtitle" class="sub">{{ subtitle }}</p>
    </div>
    <div class="actions"><slot name="actions" /></div>
  </header>
</template>

<style scoped>
.page-head { display: flex; align-items: flex-start; gap: 14px; margin-bottom: 24px; }
.titles { min-width: 0; }
h1 { font-size: 1.45rem; font-weight: 800; letter-spacing: -.02em; }
.sub { color: var(--txt-3); font-size: .85rem; margin-top: 4px; font-weight: 500; }
.actions { margin-left: auto; display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
@media (max-width: 760px) { .page-head { flex-direction: column; } .actions { margin-left: 0; } }
</style>

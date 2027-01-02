<script setup lang="ts">
/** État vide soigné (plus d'écran blanc ni spinner infini) — refonte v2. */
defineProps<{ icon?: string; title: string; message?: string }>()
</script>

<template>
  <div class="empty">
    <div class="ico">{{ icon ?? '🗒️' }}</div>
    <b>{{ title }}</b>
    <p v-if="message" class="hint">{{ message }}</p>
    <div class="mt-16"><slot name="action" /></div>
  </div>
</template>

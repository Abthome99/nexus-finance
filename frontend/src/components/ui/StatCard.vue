<script setup lang="ts">
/** Carte KPI standard (label + valeur + accent optionnel + jauge + slot contenu) — refonte v2. */
import ProgressBar from './ProgressBar.vue'

defineProps<{
  label: string
  value: string
  accent?: 'up' | 'down' | 'flat'
  percent?: number
  warn?: boolean
}>()
</script>

<template>
  <div class="card stat">
    <div class="label">{{ label }}</div>
    <div class="value" :class="accent ?? ''"><slot name="value">{{ value }}</slot></div>
    <ProgressBar v-if="percent !== undefined" :percent="percent" :tone="warn ? 'warn' : 'grad'" />
    <slot />
  </div>
</template>

<style scoped>
.stat .label { font-size: .78rem; text-transform: uppercase; letter-spacing: .1em; color: var(--txt-3); font-weight: 700; }
.stat .value { font-size: 1.7rem; font-weight: 800; letter-spacing: -.02em; margin: 8px 0 4px; }
.stat .value.up { color: var(--green); }
.stat .value.down { color: var(--red); }
</style>

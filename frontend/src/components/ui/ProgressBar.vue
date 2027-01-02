<script setup lang="ts">
/** Barre de progression global (jauge budget, avancement projet…) — valeur bornée 0–100. */
import { computed } from 'vue'

const props = withDefaults(defineProps<{ percent: number; tone?: 'grad' | 'warn' | 'green' | 'over' }>(), {
  tone: 'grad',
})
const clamped = computed(() => Math.max(0, Math.min(100, Number.isFinite(props.percent) ? props.percent : 0)))
</script>

<template>
  <div class="progress" :class="tone === 'grad' ? '' : tone">
    <span :style="{ width: clamped + '%' }"></span>
  </div>
</template>

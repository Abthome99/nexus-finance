<script setup lang="ts">
/**
 * Enveloppe ECharts « Premium Glass » — initialisation/persistance/resize/thème.
 * Les options sont fournies par la vue (données RÉELLES uniquement) ; le composant gère
 * l' Cycle de vie : init au montage, setOption à chaque changement, resize + re-thème
 * (dark/light) réactif, disposition propre au démontage. Aucune donnée inventée ici.
 */
import { onMounted, onBeforeUnmount, ref, watch, nextTick } from 'vue'
import * as echarts from 'echarts'

const props = withDefaults(defineProps<{
  option: echarts.EChartsOption | null
  height?: number
  /** Click sur une slice/bar : émet l'élément cliqué (pour navigation filtrée). */
  clickable?: boolean
}>(), {
  height: 300,
  clickable: false,
})

const emit = defineEmits<{
  (e: 'slice-click', params: { name: string; value: number; dataIndex: number }): void
}>()

const el = ref<HTMLElement | null>(null)
let chart: echarts.ECharts | null = null
let resizeObserver: ResizeObserver | null = null

/** Palette lue depuis les variables CSS du thème courant (dark/light cohérents). */
function themeColors(): { txt: string; txt2: string; border: string; cyan: string; violet: string; green: string; red: string; amber: string } {
  const cs = getComputedStyle(document.documentElement)
  const v = (name: string, fallback: string): string => cs.getPropertyValue(name).trim() || fallback
  return {
    txt: v('--txt', '#eaf0ff'),
    txt2: v('--txt-2', '#9fb0d0'),
    border: v('--border', 'rgba(148,180,255,.14)'),
    cyan: v('--cyan', '#22d3ee'),
    violet: v('--violet', '#8b5cf6'),
    green: v('--green', '#34d399'),
    red: v('--red', '#fb7185'),
    amber: v('--amber', '#fbbf24'),
  }
}

function baseOption(): echarts.EChartsOption {
  const c = themeColors()
  return {
    backgroundColor: 'transparent',
    textStyle: { color: c.txt2, fontFamily: 'inherit' },
    tooltip: {
      backgroundColor: 'rgba(11, 18, 36, .92)',
      borderColor: c.border,
      textStyle: { color: c.txt, fontSize: 12 },
    },
    grid: { left: 8, right: 8, top: 30, bottom: 24, containLabel: true },
  }
}

function render(): void {
  if (!el.value || !props.option) return
  const merged = { ...baseOption(), ...props.option }
  chart?.setOption(merged, true)
}

function initChart(): void {
  if (!el.value) return
  chart = echarts.init(el.value, undefined, { renderer: 'canvas' })
  render()

  if (props.clickable) {
    chart.on('click', (params) => {
      const raw = params.value
      const num = Array.isArray(raw) ? Number(raw[0]) : Number(raw)
      emit('slice-click', {
        name: String(params.name ?? ''),
        value: Number.isFinite(num) ? num : 0,
        dataIndex: Number(params.dataIndex ?? 0),
      })
    })
  }

  resizeObserver = new ResizeObserver(() => chart?.resize())
  resizeObserver.observe(el.value)
}

/** Thème : ré-applique les couleurs quand data-theme change (MutationObserver sur <html>). */
let themeObserver: MutationObserver | null = null;

onMounted(async () => {
  await nextTick()
  initChart()
  themeObserver = new MutationObserver(() => render())
  themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] })
})

onBeforeUnmount(() => {
  resizeObserver?.disconnect()
  themeObserver?.disconnect()
  chart?.dispose()
  chart = null
})

watch(() => props.option, () => render(), { deep: true })
</script>

<template>
  <div ref="el" class="chart" :style="{ height: height + 'px' }"></div>
</template>

<style scoped>
.chart { width: 100%; }
</style>
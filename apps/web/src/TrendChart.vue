<script setup lang="ts">
import { computed, ref } from 'vue'

// Single-series time chart (line or bars) with a hover crosshair/tooltip.
// Null values are gaps, never drawn as zero.
const props = withDefaults(defineProps<{
  points: Array<{ date: string; value: number | null; estimated?: boolean }>
  kind?: 'line' | 'bar'
  label: string
  height?: number
}>(), { kind: 'line', height: 190 })

const W = 640
const PAD = { top: 14, right: 12, bottom: 26, left: 52 }
const hover = ref<number | null>(null)
const tickFormat = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 2 })

const values = computed(() => props.points.map(p => p.value).filter((v): v is number => v !== null))
const hasData = computed(() => values.value.length > 0)
const domain = computed(() => {
  const vals = values.value
  if (!vals.length) return { min: 0, max: 1 }
  let min = props.kind === 'bar' ? Math.min(0, ...vals) : Math.min(...vals)
  let max = Math.max(...vals)
  if (min === max) { max = max + Math.max(1, Math.abs(max) * 0.1); if (props.kind === 'line') min = min - Math.max(1, Math.abs(min) * 0.1) }
  const pad = (max - min) * 0.08
  return { min: props.kind === 'bar' && min >= 0 ? 0 : min - pad, max: max + pad }
})
const innerW = W - PAD.left - PAD.right
const innerH = computed(() => props.height - PAD.top - PAD.bottom)
const step = computed(() => innerW / Math.max(1, props.points.length))
const x = (i: number) => PAD.left + step.value * i + step.value / 2
const y = (v: number) => PAD.top + innerH.value - ((v - domain.value.min) / (domain.value.max - domain.value.min)) * innerH.value

const ticks = computed(() => {
  const { min, max } = domain.value
  return [0, 0.5, 1].map(t => min + (max - min) * t)
})
const xLabels = computed(() => {
  const n = props.points.length
  if (!n) return []
  const every = Math.max(1, Math.ceil(n / 6))
  return props.points.map((p, i) => ({ i, text: new Date(p.date + 'T00:00:00').toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) }))
    .filter(l => l.i % every === 0 || l.i === n - 1)
})

// Split the line at nulls so gaps stay visible.
const segments = computed(() => {
  const out: string[] = []
  let current: string[] = []
  props.points.forEach((p, i) => {
    if (p.value === null) { if (current.length) out.push(current.join(' ')); current = []; return }
    current.push(`${current.length ? 'L' : 'M'}${x(i).toFixed(1)},${y(p.value).toFixed(1)}`)
  })
  if (current.length) out.push(current.join(' '))
  return out
})
const barWidth = computed(() => Math.max(2, Math.min(28, step.value - 2)))
const zeroY = computed(() => y(Math.max(domain.value.min, Math.min(0, domain.value.max))))

function onMove(event: MouseEvent) {
  const svg = event.currentTarget as SVGSVGElement
  const rect = svg.getBoundingClientRect()
  const px = (event.clientX - rect.left) * (W / rect.width)
  const i = Math.floor((px - PAD.left) / step.value)
  hover.value = i >= 0 && i < props.points.length ? i : null
}
const hovered = computed(() => hover.value === null ? null : props.points[hover.value])
const tooltipLeft = computed(() => hover.value === null ? 0 : (x(hover.value) / W) * 100)
</script>

<template>
<figure class="trend-chart">
  <div v-if="!hasData" class="trend-empty">Belum ada data tersimpan untuk {{ label.toLowerCase() }} pada periode ini.</div>
  <div v-else class="trend-wrap">
    <svg :viewBox="`0 0 ${W} ${height}`" role="img" :aria-label="`Grafik ${label}`" preserveAspectRatio="none" @mousemove="onMove" @mouseleave="hover=null">
      <g class="grid">
        <line v-for="t in ticks" :key="t" :x1="PAD.left" :x2="W-PAD.right" :y1="y(t)" :y2="y(t)"/>
      </g>
      <g class="axis">
        <text v-for="t in ticks" :key="'l'+t" :x="PAD.left-8" :y="y(t)+4" text-anchor="end">{{ tickFormat.format(Math.round(t)) }}</text>
        <text v-for="l in xLabels" :key="'x'+l.i" :x="x(l.i)" :y="height-8" text-anchor="middle">{{ l.text }}</text>
      </g>
      <template v-if="kind==='line'">
        <path v-for="(d,i) in segments" :key="i" :d="d" class="line"/>
        <circle v-if="hovered && hovered.value!==null" :cx="x(hover!)" :cy="y(hovered.value)" r="5" class="dot"/>
      </template>
      <template v-else>
        <template v-for="(p,i) in points" :key="p.date">
          <rect v-if="p.value!==null" :x="x(i)-barWidth/2" :width="barWidth"
            :y="p.value>=0 ? y(p.value) : zeroY" :height="Math.max(1, Math.abs(y(p.value)-zeroY))"
            rx="3" class="bar" :class="{ active: hover===i, negative: p.value<0 }"/>
        </template>
      </template>
      <line v-if="hover!==null" :x1="x(hover)" :x2="x(hover)" :y1="PAD.top" :y2="height-PAD.bottom" class="crosshair"/>
    </svg>
    <div v-if="hovered" class="trend-tooltip" :style="{ left: `clamp(70px, ${tooltipLeft}%, calc(100% - 70px))` }">
      <small>{{ new Date(hovered.date+'T00:00:00').toLocaleDateString('id-ID',{weekday:'short',day:'2-digit',month:'short',year:'numeric'}) }}</small>
      <b>{{ hovered.value===null ? 'Tidak ada data' : hovered.value.toLocaleString('id-ID') }}</b>
      <small v-if="hovered.estimated">estimasi dari pertumbuhan harian</small>
    </div>
  </div>
</figure>
</template>

<style scoped>
.trend-chart{margin:0;position:relative}
.trend-wrap{position:relative}
svg{width:100%;height:auto;display:block;overflow:visible}
.grid line{stroke:#3a2d22;stroke-width:1}
.axis text{fill:#9c8e80;font-size:11px}
.line{fill:none;stroke:#ff922b;stroke-width:2;stroke-linejoin:round;stroke-linecap:round}
.dot{fill:#ff922b;stroke:#191512;stroke-width:2}
.bar{fill:#ff922b;opacity:.85}
.bar.negative{fill:#ff8b82}
.bar.active{opacity:1}
.crosshair{stroke:#bba995;stroke-width:1;stroke-dasharray:3 3}
.trend-tooltip{position:absolute;top:-6px;transform:translate(-50%,-100%);display:grid;gap:2px;padding:8px 10px;border:1px solid #60442b;border-radius:8px;background:#120f0d;color:#f7f2ed;font-size:12px;white-space:nowrap;pointer-events:none;box-shadow:0 8px 24px #0008}
.trend-tooltip small{color:#a99b8d;font-size:11px}
.trend-empty{padding:28px 16px;border:1px dashed #61472e;border-radius:12px;color:#a99b8d;font-size:13px;text-align:center}
</style>

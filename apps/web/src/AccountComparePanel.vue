<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { analyticsApi, fmt } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null; dateRange?: string; selectedId: number | null }>()
const emit = defineEmits<{ (e: 'select', id: number): void }>()
type Row = Awaited<ReturnType<typeof analyticsApi.compare>>['data']['accounts'][number]
const rows = ref<Row[]>([])
const loading = ref(false)

const columns = [
  { key: 'followers', label: 'Pengikut' },
  { key: 'net_followers', label: 'Pertumbuhan' },
  { key: 'reach', label: 'Jangkauan' },
  { key: 'total_interactions', label: 'Interaksi' },
  { key: 'avg_engagement_rate', label: 'ER', unit: '%' },
  { key: 'posts_per_week', label: 'Konten/minggu' },
]
// Highlight the leader per column (higher is better for all of these).
const leaders = computed(() => Object.fromEntries(columns.map(c => {
  const values = rows.value.map(r => r.kpis[c.key]?.value).filter((v): v is number => v !== null && v !== undefined)
  return [c.key, values.length > 1 ? Math.max(...values) : null]
})))

async function load() {
  if (!props.workspaceId) { rows.value = []; return }
  loading.value = true
  try { rows.value = (await analyticsApi.compare(props.workspaceId, props.dateRange)).data.accounts } catch { rows.value = [] }
  finally { loading.value = false }
}
watch(() => [props.workspaceId, props.dateRange], () => void load(), { immediate: true })
</script>

<template>
<section class="cmp">
  <header><span class="eyebrow">SEMUA AKUN DI WORKSPACE</span><h3>Perbandingan Akun</h3><p>Periode yang sama untuk setiap akun. Nilai tertinggi per kolom ditandai. Klik nama akun untuk membukanya.</p></header>
  <p v-if="loading && !rows.length" class="muted">Memuat…</p>
  <div v-else class="table" role="table">
    <div class="row head" role="row"><span>Akun</span><span v-for="c in columns" :key="c.key">{{ c.label }}</span><span>Format terbaik</span><span>Belum dibalas</span></div>
    <div v-for="r in rows" :key="r.id" class="row" :class="{ on: r.id === selectedId }" role="row">
      <span><button :disabled="r.status !== 'connected' && r.id !== selectedId" @click="emit('select', r.id)">@{{ r.username }}</button><small v-if="r.status !== 'connected'">terputus</small></span>
      <span v-for="c in columns" :key="c.key" :class="{ lead: leaders[c.key] !== null && r.kpis[c.key]?.value === leaders[c.key] }">
        {{ fmt(r.kpis[c.key]?.value, c.unit) }}
        <em v-if="r.kpis[c.key]?.change_pct !== null && r.kpis[c.key]?.change_pct !== undefined" :class="(r.kpis[c.key].change_pct ?? 0) >= 0 ? 'up' : 'down'">{{ (r.kpis[c.key].change_pct ?? 0) >= 0 ? '▲' : '▼' }}{{ Math.abs(r.kpis[c.key].change_pct ?? 0) }}%</em>
      </span>
      <span>{{ r.best_format ?? '—' }}</span>
      <span>{{ r.unanswered }}</span>
    </div>
  </div>
</section>
</template>

<style scoped>
.cmp{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:20px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:4px 0;font-size:15px}header p{margin:0 0 12px;color:#a99b8d;font-size:12px}
.muted{color:#9c8e80;font-size:12px}
.table{display:grid;border:1px solid #3a2c20;border-radius:10px;overflow-x:auto}
.row{display:grid;grid-template-columns:minmax(150px,1.4fr) repeat(6,minmax(90px,1fr)) minmax(100px,1fr) minmax(80px,.7fr);gap:8px;align-items:center;padding:10px 12px;border-bottom:1px solid #2f251c;font-size:12px;min-width:960px}
.row:last-child{border-bottom:0}.row.head{background:#251c15;color:#bba995;font-weight:700}.row.on{background:#2a1f14}
.row button{background:none;border:0;padding:0;color:#ffcf9e;font:inherit;font-weight:700;cursor:pointer}.row button:disabled{color:#9c8e80;cursor:default}
.row small{display:block;color:#ff8b82;font-size:10px}
.lead{color:#8be3b0;font-weight:700}
em{display:block;font-style:normal;font-size:10px}.up{color:#7fe0a8}.down{color:#ff8b82}
</style>

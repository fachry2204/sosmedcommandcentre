<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import TrendChart from './TrendChart.vue'
import { analyticsApi, errorReason, fmt, reasonText, type AnalyticsOverview, type DailyPoint } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null; dateRange?: string; compact?: boolean }>()
const emit = defineEmits<{ (e: 'open-section', label: string): void }>()

const data = ref<AnalyticsOverview | null>(null)
const loading = ref(false)
const syncing = ref(false)
const error = ref('')
const syncMessage = ref('')
const metric = ref<keyof DailyPoint>('reach')

const kpiOrder = ['followers', 'net_followers', 'reach', 'views', 'total_interactions', 'accounts_engaged', 'profile_views', 'avg_engagement_rate', 'posts', 'posts_per_week', 'avg_interactions_per_post', 'website_clicks']
const kpis = computed(() => {
  const all = data.value?.kpis ?? {}
  const keys = props.compact ? kpiOrder.slice(0, 8) : kpiOrder
  return keys.filter(k => all[k]).map(k => ({ key: k, ...all[k] }))
})
const metricOptions: Array<{ key: keyof DailyPoint; label: string; kind: 'line' | 'bar' }> = [
  { key: 'reach', label: 'Jangkauan', kind: 'bar' },
  { key: 'views', label: 'Tayangan', kind: 'bar' },
  { key: 'total_interactions', label: 'Interaksi', kind: 'bar' },
  { key: 'profile_views', label: 'Kunjungan Profil', kind: 'bar' },
  { key: 'new_followers', label: 'Pengikut Baru', kind: 'bar' },
]
const activeMetric = computed(() => metricOptions.find(m => m.key === metric.value) ?? metricOptions[0])
const daily = computed(() => data.value?.series?.daily ?? [])
const followerPoints = computed(() => daily.value.map(p => ({ date: p.date, value: p.followers, estimated: p.followers_estimated })))
const metricPoints = computed(() => daily.value.map(p => ({ date: p.date, value: p[metric.value] as number | null })))
const recommendations = computed(() => (data.value?.recommendations ?? []).slice(0, props.compact ? 4 : 20))
const lastSync = computed(() => data.value?.data_coverage?.last_sync ? new Date(data.value.data_coverage.last_sync).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : null)
const syncGaps = computed(() => Object.values(data.value?.data_coverage?.last_sync_errors ?? {}))
const gapMessage = computed(() => syncGaps.value.length ? reasonText(syncGaps.value[0], 'Sebagian metrik belum tersedia dari Meta.') : '')

async function load(force = false) {
  if (!props.workspaceId) { data.value = null; return }
  loading.value = true; error.value = ''
  try { data.value = await analyticsApi.overview(props.workspaceId, props.dateRange, force) }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat analitik.'; data.value = null }
  finally { loading.value = false }
}

async function syncNow() {
  if (!props.workspaceId) return
  syncing.value = true; syncMessage.value = ''
  try {
    const result = (await analyticsApi.sync(props.workspaceId)).data
    syncMessage.value = `Tersinkron: ${result.days} hari metrik, ${result.media} konten.`
    analyticsApi.invalidate()
    await load(true)
    window.dispatchEvent(new CustomEvent('analytics-synced'))
  } catch (cause) {
    syncMessage.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Sinkronisasi gagal.')
  } finally { syncing.value = false }
}

function deltaClass(change: number | null, key: string) {
  if (change === null) return ''
  return change >= 0 ? 'up' : (key === 'posts' || key === 'posts_per_week' ? 'down soft' : 'down')
}
const priorityLabel: Record<string, string> = { high: 'Prioritas tinggi', medium: 'Sedang', low: 'Info' }

const onSynced = () => void load(true)
onMounted(() => { window.addEventListener('dashboard-refresh', onSynced); window.addEventListener('analytics-synced', onSynced) })
onUnmounted(() => { window.removeEventListener('dashboard-refresh', onSynced); window.removeEventListener('analytics-synced', onSynced) })
watch(() => [props.workspaceId, props.dateRange], () => void load(), { immediate: true })
</script>

<template>
<section class="ao">
  <header class="ao-head">
    <div>
      <span class="eyebrow">COMMAND CENTER · ANALITIK TERSIMPAN</span>
      <h2>Ringkasan Performa<span v-if="data?.account?.username"> · @{{ data.account.username }}</span></h2>
      <p v-if="data?.period">{{ new Date(data.period.since+'T00:00:00').toLocaleDateString('id-ID',{dateStyle:'medium'}) }} – {{ new Date(data.period.until+'T00:00:00').toLocaleDateString('id-ID',{dateStyle:'medium'}) }} · dibanding {{ data.period.days }} hari sebelumnya</p>
      <p class="muted">Sinkron terakhir: {{ lastSync ?? 'belum pernah' }}<template v-if="data?.data_coverage"> · {{ data.data_coverage.snapshot_days }} hari snapshot · {{ data.data_coverage.media_in_period }} konten</template></p>
    </div>
    <div class="ao-actions">
      <button class="primary" :disabled="syncing || !workspaceId || data?.connected===false" @click="syncNow">{{ syncing ? 'Menyinkronkan…' : '↻ Sinkronkan sekarang' }}</button>
      <small v-if="syncMessage">{{ syncMessage }}</small>
    </div>
  </header>

  <div v-if="loading && !data" class="ao-state">Memuat analitik…</div>
  <div v-else-if="error" class="ao-state error">{{ error }}</div>
  <div v-else-if="data && !data.available" class="ao-state">{{ reasonText(data.reason) }}</div>
  <template v-else-if="data?.available">
    <p v-if="data.connected===false" class="ao-note">Akun terputus — data di bawah adalah riwayat yang sudah tersimpan.</p>
    <p v-if="gapMessage" class="ao-note">Sinkron terakhir tidak lengkap: {{ gapMessage }}</p>

    <div class="kpi-grid">
      <article v-for="k in kpis" :key="k.key" class="kpi">
        <span>{{ k.label }}</span>
        <b>{{ fmt(k.value, k.unit) }}</b>
        <small v-if="k.change_pct!==null" :class="deltaClass(k.change_pct, k.key)">{{ k.change_pct>=0?'▲':'▼' }} {{ Math.abs(k.change_pct).toLocaleString('id-ID') }}% <em>vs {{ fmt(k.previous, k.unit) }}</em></small>
        <small v-else class="muted">Belum ada pembanding</small>
      </article>
    </div>

    <div class="chart-grid">
      <article class="card">
        <header><h3>Total Pengikut</h3><small v-if="data.series?.followers_estimated">Sebagian titik diestimasi dari pertumbuhan harian</small></header>
        <TrendChart :points="followerPoints" kind="line" label="Total pengikut"/>
      </article>
      <article class="card">
        <header>
          <h3>{{ activeMetric.label }} Harian</h3>
          <div class="seg" role="tablist" aria-label="Pilih metrik">
            <button v-for="m in metricOptions" :key="m.key" :class="{ on: metric===m.key }" role="tab" :aria-selected="metric===m.key" @click="metric=m.key">{{ m.label }}</button>
          </div>
        </header>
        <TrendChart :points="metricPoints" :kind="activeMetric.kind" :label="activeMetric.label"/>
      </article>
    </div>

    <article class="card">
      <header><h3>Insight & Rekomendasi Otomatis</h3><button v-if="compact" class="link" @click="emit('open-section','Insight & AI')">Lihat analisa lengkap →</button></header>
      <ul class="recs">
        <li v-for="(r,i) in recommendations" :key="i" :class="r.priority">
          <span class="badge">{{ priorityLabel[r.priority] }}</span>
          <div><b>{{ r.title }}</b><p>{{ r.detail }}</p></div>
        </li>
      </ul>
    </article>
  </template>
</section>
</template>

<style scoped>
.ao{display:grid;gap:14px;margin-bottom:20px;color:#f7f2ed}
.ao-head{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;padding:19px;border:1px solid #493321;border-radius:15px;background:#191512;flex-wrap:wrap}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
.ao-head h2{font-size:19px;margin:6px 0}
.ao-head p{margin:2px 0;color:#c9b9a8;font-size:12px}
.muted{color:#9c8e80!important}
.ao-actions{display:grid;gap:6px;justify-items:end;max-width:320px}
.ao-actions small{color:#c9b9a8;font-size:11px;text-align:right}
button{font:inherit;cursor:pointer}
.primary{background:#ff922b;color:#21150b;font-weight:800;border:0;padding:10px 14px;border-radius:9px;font-size:12px}
.primary:disabled{opacity:.5;cursor:not-allowed}
.ao-state{padding:25px;border:1px dashed #61472e;border-radius:12px;color:#c9b9a8;font-size:13px}
.ao-state.error{color:#ffb3ad;border-color:#7a3842}
.ao-note{margin:0;padding:10px 14px;border-radius:10px;background:#2a1f14;border:1px solid #60442b;color:#f1d3b3;font-size:12px}
.kpi-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}
.kpi{display:grid;gap:6px;padding:15px;border:1px solid #443326;border-radius:13px;background:#1b1713}
.kpi span{color:#bba995;font-size:12px}
.kpi b{font-size:22px;color:#fff}
.kpi small{font-size:11px}
.kpi small em{font-style:normal;color:#9c8e80;margin-left:4px}
.kpi .up{color:#7fe0a8}.kpi .down{color:#ff8b82}.kpi .down.soft{color:#f1c27d}
.chart-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:14px}
.card{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;min-width:0}
.card>header{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.card h3{margin:0;font-size:15px}
.card>header small{color:#9c8e80;font-size:11px}
.seg{display:flex;flex-wrap:wrap;gap:4px}
.seg button{background:#251c15;border:1px solid #4a3626;color:#d9c6b3;padding:5px 9px;border-radius:999px;font-size:11px}
.seg button.on{background:#ff922b;border-color:#ff922b;color:#21150b;font-weight:700}
.link{background:none;border:0;color:#ff9a35;font-size:12px;font-weight:700}
.recs{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.recs li{display:flex;gap:12px;align-items:flex-start;padding:12px;border-radius:11px;background:#221a14;border:1px solid #3a2c20}
.recs b{font-size:13px}
.recs p{margin:4px 0 0;color:#c9b9a8;font-size:12px;line-height:1.5}
.badge{flex:none;font-size:10px;font-weight:800;padding:4px 8px;border-radius:999px;background:#33271c;color:#d9c6b3;white-space:nowrap}
.recs li.high .badge{background:#4a1f22;color:#ffb3ad}
.recs li.medium .badge{background:#3f2d12;color:#f8c77e}
@media (max-width:640px){.ao-actions{justify-items:start}.ao-actions small{text-align:left}.kpi b{font-size:19px}}
</style>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { commandCenterApi, type InstagramInsightResponse } from './lib/api'

const props = defineProps<{ workspaceId: number | null; dateRange?: string }>()
const period = computed(() => 'day')
const result = ref<InstagramInsightResponse | null>(null)
const loading = ref(false)
const error = ref('')
const labels: Record<string, string> = {
  reach: 'Jangkauan', views: 'Views', follower_count: 'Pengikut',
  profile_views: 'Kunjungan profil', accounts_engaged: 'Akun berinteraksi',
  total_interactions: 'Total interaksi', likes: 'Likes', comments: 'Komentar',
  shares: 'Dibagikan', saves: 'Disimpan', replies: 'Balasan',
  website_clicks: 'Klik website', follows_and_unfollows: 'Follow & unfollow',
  profile_links_taps: 'Ketukan tautan profil',
}
function valueFor(metric: InstagramInsightResponse['metrics'][number]): string {
  const raw = metric.total_value?.value ?? metric.values?.at(-1)?.value
  if (raw === undefined || raw === null) return '—'
  if (typeof raw === 'number') return new Intl.NumberFormat('id-ID').format(raw)
  if (typeof raw === 'object') return Object.entries(raw).map(([key, value]) => key + ': ' + new Intl.NumberFormat('id-ID').format(Number(value))).join(' · ')
  return String(raw)
}
const cards = computed(() => (result.value?.metrics ?? []).map(metric => ({
  key: metric.name,
  label: labels[metric.name] ?? metric.name.replaceAll('_', ' '),
  value: valueFor(metric),
  period: metric.period,
})))
const statusMessage = computed(() => {
  const messages: Record<string, string> = {
    instagram_account_not_connected: 'Belum ada akun Instagram yang terhubung pada workspace ini.',
    instagram_account_disconnected: 'Akun Instagram terputus. Hubungkan kembali untuk membaca Insights.',
    instagram_reauthorization_required: 'Token Instagram tidak berlaku. Silakan hubungkan ulang akun.',
    instagram_insights_permission_missing: 'Meta menolak akses Insights (kode #10). Aplikasi ini memakai Facebook Login for Business. Pastikan permission instagram_manage_insights sudah diminta dan diberikan, lalu hubungkan ulang akun.',
    instagram_audience_threshold_not_met: 'Akun belum memenuhi ambang audiens minimum Meta untuk sebagian metrik Insights.',
    instagram_rate_limited: 'Meta membatasi sementara permintaan Insights untuk akun ini. Tunggu beberapa menit lalu segarkan kembali.',
    instagram_insights_unavailable: 'Meta belum menyediakan data Insights untuk permintaan ini.',
  }
  return result.value?.reason ? messages[result.value.reason] ?? 'Data Insights belum tersedia.' : ''
})
async function load() {
  if (!props.workspaceId) { result.value = null; return }
  loading.value = true
  error.value = ''
  try {
    const range = props.dateRange ?? '7 Hari Terakhir'
    const today = new Date()
    const toIso = (date: Date) => [date.getFullYear(), String(date.getMonth()+1).padStart(2,'0'), String(date.getDate()).padStart(2,'0')].join('-')
    let sinceDate: Date
    let untilDate: Date
    if (range.startsWith('custom:')) {
      const parts = range.split(':')
      sinceDate = new Date(parts[1] + 'T00:00:00')
      untilDate = new Date(parts[2] + 'T00:00:00')
    } else {
      untilDate = new Date(today.getFullYear(), today.getMonth(), today.getDate())
      const days = range === 'Tampilkan Semua' ? 30 : range === 'Hari Ini' ? 1 : range === 'Bulan Ini' ? today.getDate() : Number(range.match(/\d+/)?.[0] || 7)
      sinceDate = new Date(untilDate)
      if (range === 'Bulan Ini') sinceDate.setDate(1)
      else sinceDate.setDate(sinceDate.getDate() - Math.min(days, 30) + 1)
    }
    if (untilDate > today) untilDate = new Date(today.getFullYear(), today.getMonth(), today.getDate())
    const maxSince = new Date(untilDate)
    maxSince.setDate(maxSince.getDate() - 29)
    const rangeLimited = sinceDate < maxSince
    if (rangeLimited) sinceDate = maxSince
    const response = await commandCenterApi.instagramInsights(props.workspaceId, {
      period: period.value, since: toIso(sinceDate), until: toIso(untilDate),
    })
    result.value = { ...response.data, range_limited: rangeLimited }
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Gagal mengambil Instagram Insights.'
    result.value = null
  } finally {
    loading.value = false
  }
}
watch(() => [props.workspaceId, props.dateRange], () => void load(), { immediate: true })
</script>

<template>
  <section class="insights-panel">
    <div class="insights-toolbar">
      <div>
        <span class="insights-eyebrow">INSTAGRAM GRAPH API</span>
        <h2>Insight akun terhubung</h2>
        <p v-if="result?.account">@{{ result.account.username || 'Instagram' }} · Data dari Meta</p>
        <p v-else>Data hanya ditampilkan jika akun dan izin Insights tersedia</p>
      </div>
      <div class="insights-actions">
        <button type="button" :disabled="loading || !workspaceId" @click="load">{{ loading ? 'Memuat…' : 'Segarkan' }}</button>
      </div>
    </div>
    <div v-if="loading && !result" class="insights-state">Mengambil data dari Instagram…</div>
    <div v-else-if="error" class="insights-state insights-error">{{ error }}</div>
    <div v-else-if="result && !result.available" class="insights-state">
      <strong>Insights belum tersedia</strong>
      <p>{{ statusMessage }}</p>
      <small v-if="result.range_limited" class="insights-diagnostic">Meta membatasi Insights pada 30 hari terakhir. Rentang otomatis disesuaikan.</small>\n      <small v-if="result.diagnostic" class="insights-diagnostic">Detail Meta: {{ result.diagnostic }}</small>
    </div>
    <div v-else-if="cards.length" class="insights-grid">
      <article v-for="card in cards" :key="card.key" class="insights-card">
        <span>{{ card.label }}</span>
        <strong>{{ card.value }}</strong>
        <small>{{ card.period }}</small>
      </article>
    </div>
    <div v-else class="insights-state">Belum ada metrik yang dikembalikan Meta untuk periode ini.</div>
    <p v-if="result?.fetched_at" class="insights-footnote">Terakhir diperbarui {{ new Date(result.fetched_at).toLocaleString('id-ID') }}. Data Insights dapat mengalami keterlambatan dari Instagram.</p>
  </section>
</template>

<style scoped>
.insights-panel{display:flex;flex-direction:column;gap:18px;margin-bottom:20px}
.insights-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px;border:1px solid #493321;border-radius:16px;background:linear-gradient(135deg,#1b1713,#17130f)}
.insights-eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
.insights-toolbar h2{margin:6px 0;font-size:18px;color:#fff}
.insights-toolbar p,.insights-footnote{margin:0;color:#a99b8d;font-size:12px}
.insights-actions{display:flex;gap:8px}
.insights-actions button{border:1px solid #60442b;border-radius:9px;background:#211a14;color:#f7e9da;padding:9px 12px;font-size:12px}
.insights-actions button{background:#ff922b;color:#21150b;font-weight:800;border-color:#ff922b}
.insights-actions button:disabled{opacity:.55}
.insights-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
.insights-card{display:flex;flex-direction:column;gap:9px;padding:17px;border:1px solid #443326;border-radius:14px;background:#1b1713}
.insights-card span{color:#c1ad99;font-size:12px}
.insights-card strong{color:#fff;font-size:24px;overflow-wrap:anywhere}
.insights-card small{color:#8d7d6d;font-size:10px}
.insights-state{padding:24px;border:1px dashed #61472e;border-radius:14px;background:#1b1713;color:#d9c8b7;font-size:13px}
.insights-state strong{color:#ffad5b}
.insights-state p{margin:7px 0 0;color:#b6a493}
.insights-error{color:#ff9b9b}.insights-diagnostic{display:block;margin-top:9px;color:#d0a985;overflow-wrap:anywhere}
@media(max-width:760px){.insights-toolbar{align-items:flex-start;flex-direction:column}.insights-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.insights-card strong{font-size:20px}}
</style>

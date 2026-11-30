<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { analyticsApi, fmt, reasonText, type AnalyticsOverview } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null; dateRange?: string }>()
const data = ref<AnalyticsOverview | null>(null)
const loading = ref(false)
const downloading = ref(false)
const error = ref('')

const kpis = computed(() => Object.entries(data.value?.kpis ?? {}).map(([key, k]) => ({ key, ...k })))
const period = computed(() => data.value?.period ? `${new Date(data.value.period.since + 'T00:00:00').toLocaleDateString('id-ID', { dateStyle: 'long' })} – ${new Date(data.value.period.until + 'T00:00:00').toLocaleDateString('id-ID', { dateStyle: 'long' })}` : '')

async function load() {
  if (!props.workspaceId) { data.value = null; return }
  loading.value = true; error.value = ''
  try { data.value = await analyticsApi.overview(props.workspaceId, props.dateRange) }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat laporan.' }
  finally { loading.value = false }
}
async function csv() {
  if (!props.workspaceId) return
  downloading.value = true; error.value = ''
  try { await analyticsApi.downloadCsv(props.workspaceId, props.dateRange) }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengunduh CSV.' }
  finally { downloading.value = false }
}
function printReport() {
  document.body.classList.add('printing-report')
  window.addEventListener('afterprint', () => document.body.classList.remove('printing-report'), { once: true })
  window.print()
}
watch(() => [props.workspaceId, props.dateRange], () => void load(), { immediate: true })
</script>

<template>
<section class="rp">
  <header class="head no-print">
    <div><span class="eyebrow">LAPORAN PERFORMA · DATA TERSIMPAN</span><h2>Laporan Analitik Instagram</h2><p>Laporan periode terpilih: KPI vs periode sebelumnya, performa format, konten teratas, dan rekomendasi. Unduh CSV untuk spreadsheet atau cetak/simpan sebagai PDF untuk dikirim.</p></div>
    <div class="actions"><button :disabled="downloading || !data?.available" @click="csv">{{ downloading ? 'Mengunduh…' : '⬇ Unduh CSV' }}</button><button class="primary" :disabled="!data?.available" @click="printReport">🖨 Cetak / PDF</button></div>
  </header>
  <p v-if="error" class="note no-print">{{ error }}</p>
  <div v-if="loading && !data" class="state">Menyusun laporan…</div>
  <div v-else-if="data && !data.available" class="state">{{ reasonText(data.reason) }}</div>

  <article v-else-if="data?.available" class="report printable-report">
    <header class="r-head"><div><h1>Laporan Instagram @{{ data.account?.username }}</h1><p>{{ period }} · dibanding {{ data.period?.days }} hari sebelumnya</p></div><small>Dibuat {{ new Date().toLocaleString('id-ID') }}</small></header>
    <h3>Ringkasan KPI</h3>
    <table>
      <thead><tr><th>Metrik</th><th>Periode ini</th><th>Sebelumnya</th><th>Perubahan</th></tr></thead>
      <tbody><tr v-for="k in kpis" :key="k.key"><td>{{ k.label }}</td><td>{{ fmt(k.value, k.unit) }}</td><td>{{ fmt(k.previous, k.unit) }}</td><td :class="k.change_pct===null?'':(k.change_pct>=0?'up':'down')">{{ k.change_pct===null ? '—' : (k.change_pct>=0?'+':'')+k.change_pct.toLocaleString('id-ID')+'%' }}</td></tr></tbody>
    </table>
    <h3>Performa per Format</h3>
    <table v-if="data.formats?.length">
      <thead><tr><th>Format</th><th>Konten</th><th>Rata-rata jangkauan</th><th>Rata-rata interaksi</th><th>ER</th></tr></thead>
      <tbody><tr v-for="f in data.formats" :key="f.format"><td>{{ f.label }}</td><td>{{ f.posts }}</td><td>{{ fmt(f.avg_reach) }}</td><td>{{ fmt(f.avg_interactions) }}</td><td>{{ fmt(f.avg_engagement_rate, '%') }}</td></tr></tbody>
    </table>
    <p v-else class="muted">Tidak ada konten pada periode ini.</p>
    <h3>Konten Teratas</h3>
    <table v-if="data.top_posts?.length">
      <thead><tr><th>Tanggal</th><th>Format</th><th>Caption</th><th>Jangkauan</th><th>Interaksi</th><th>ER</th></tr></thead>
      <tbody><tr v-for="p in data.top_posts" :key="p.media_id"><td>{{ p.posted_at ? new Date(p.posted_at).toLocaleDateString('id-ID') : '—' }}</td><td>{{ p.format_label }}</td><td class="cap">{{ p.caption || '—' }}</td><td>{{ fmt(p.reach) }}</td><td>{{ fmt(p.interactions) }}</td><td>{{ fmt(p.engagement_rate, '%') }}</td></tr></tbody>
    </table>
    <p v-else class="muted">Belum ada konten dengan data jangkauan.</p>
    <h3>Rekomendasi</h3>
    <ol class="recs"><li v-for="(r,i) in data.recommendations" :key="i"><b>{{ r.title }}.</b> {{ r.detail }}</li></ol>
    <p class="foot">Sumber: Instagram Graph API (data resmi Meta) yang disimpan harian oleh Sosmed Command Center. Nilai “—” berarti Meta tidak menyediakan data tersebut.</p>
  </article>
</section>
</template>

<style scoped>
.rp{display:grid;gap:14px;color:#f7f2ed;margin-bottom:20px}
.head{display:flex;justify-content:space-between;gap:15px;align-items:flex-start;flex-wrap:wrap;padding:19px;border:1px solid #493321;border-radius:15px;background:#191512}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
.head h2{font-size:19px;margin:6px 0}.head p{margin:0;color:#a99b8d;font-size:12px;max-width:640px}
.actions{display:flex;gap:8px;flex-wrap:wrap}
button{font:inherit;cursor:pointer;background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:9px 12px;border-radius:8px;font-size:12px}
button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#ff922b;border-color:#ff922b;color:#21150b;font-weight:800}
.note{margin:0;padding:10px 12px;border-radius:9px;background:#2b151a;border:1px solid #7a3842;color:#ffd8de;font-size:12px}
.state{padding:25px;border:1px dashed #61472e;border-radius:12px;color:#c9b9a8;font-size:13px}
.report{padding:22px;border:1px solid #443326;border-radius:14px;background:#1b1713;overflow-x:auto}
.r-head{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;border-bottom:1px solid #3a2c20;padding-bottom:12px}
.r-head h1{margin:0;font-size:20px}.r-head p{margin:4px 0 0;color:#c9b9a8;font-size:12px}.r-head small{color:#9c8e80;font-size:11px}
h3{margin:20px 0 8px;font-size:14px;color:#ffb06b}
table{width:100%;border-collapse:collapse;font-size:12px}
th,td{text-align:left;padding:8px 10px;border-bottom:1px solid #2f251c}
th{color:#bba995;font-weight:700;background:#221a14}
td.up{color:#7fe0a8}td.down{color:#ff8b82}td.cap{max-width:320px}
.recs{margin:0;padding-left:18px;display:grid;gap:6px;font-size:12px;line-height:1.5;color:#e9dfd4}
.muted{color:#9c8e80;font-size:12px}.foot{margin-top:18px;color:#9c8e80;font-size:11px}
</style>

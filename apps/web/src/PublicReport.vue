<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import TrendChart from './TrendChart.vue'
import { analyticsApi, fmt, type PublicReport } from './lib/analytics'

const props = defineProps<{ token: string }>()
const data = ref<PublicReport | null>(null)
const error = ref('')

const kpiKeys = ['followers', 'net_followers', 'reach', 'views', 'total_interactions', 'profile_views', 'avg_engagement_rate', 'posts']
const kpis = computed(() => kpiKeys.filter(k => data.value?.kpis[k]).map(k => ({ key: k, ...data.value!.kpis[k] })))
const followers = computed(() => (data.value?.series.daily ?? []).map(p => ({ date: p.date, value: p.followers, estimated: p.followers_estimated })))
const reach = computed(() => (data.value?.series.daily ?? []).map(p => ({ date: p.date, value: p.reach })))
const printPage = () => window.print()
const d = (iso: string) => new Date(iso.length === 10 ? iso + 'T00:00:00' : iso).toLocaleDateString('id-ID', { dateStyle: 'long' })

onMounted(async () => {
  document.title = 'Laporan Instagram'
  try { data.value = (await analyticsApi.publicReport(props.token)).data; document.title = `Laporan @${data.value.account.username}` }
  catch { error.value = 'Tautan laporan tidak ditemukan, sudah kedaluwarsa, atau sudah dinonaktifkan.' }
})
</script>

<template>
<main class="pr">
  <div v-if="error" class="state">{{ error }}</div>
  <div v-else-if="!data" class="state">Memuat laporan…</div>
  <template v-else>
    <header>
      <span class="eyebrow">LAPORAN INSTAGRAM{{ data.label ? ' · ' + data.label.toUpperCase() : '' }}</span>
      <h1>@{{ data.account.username }}<small v-if="data.account.display_name"> · {{ data.account.display_name }}</small></h1>
      <p>{{ d(data.period.since) }} – {{ d(data.period.until) }} · dibanding {{ data.period.days }} hari sebelumnya · diperbarui {{ new Date(data.generated_at).toLocaleString('id-ID') }}</p>
      <button class="print" @click="printPage">Cetak / simpan PDF</button>
    </header>
    <section class="kpis">
      <article v-for="k in kpis" :key="k.key"><span>{{ k.label }}</span><b>{{ fmt(k.value, k.unit) }}</b>
        <small v-if="k.change_pct!==null" :class="k.change_pct>=0?'up':'down'">{{ k.change_pct>=0?'▲':'▼' }} {{ Math.abs(k.change_pct).toLocaleString('id-ID') }}%</small></article>
    </section>
    <section class="charts">
      <article><h3>Total Pengikut</h3><TrendChart :points="followers" kind="line" label="Total pengikut"/></article>
      <article><h3>Jangkauan Harian</h3><TrendChart :points="reach" kind="bar" label="Jangkauan"/></article>
    </section>
    <section class="two">
      <article><h3>Performa per Format</h3>
        <table v-if="data.formats.length"><thead><tr><th>Format</th><th>Konten</th><th>Jangkauan</th><th>ER</th></tr></thead>
          <tbody><tr v-for="f in data.formats" :key="f.format"><td>{{ f.label }}</td><td>{{ f.posts }}</td><td>{{ fmt(f.avg_reach) }}</td><td>{{ fmt(f.avg_engagement_rate, '%') }}</td></tr></tbody></table>
        <p v-else class="muted">Belum ada konten pada periode ini.</p>
        <p v-if="data.best_slots.length" class="muted">Waktu posting terbaik: {{ data.best_slots.map(s => s.day_label + ' ' + s.slot_label).join(' · ') }}</p>
      </article>
      <article><h3>Konten Teratas</h3>
        <ol v-if="data.top_posts.length" class="posts"><li v-for="(p,i) in data.top_posts" :key="i"><b>{{ p.format_label }} · {{ p.posted_at ? new Date(p.posted_at).toLocaleDateString('id-ID') : '' }}</b><span>{{ p.caption || 'Tanpa caption' }}</span><small>ER {{ fmt(p.engagement_rate, '%') }} · jangkauan {{ fmt(p.reach) }} · {{ fmt(p.interactions) }} interaksi <a v-if="p.permalink" :href="p.permalink" target="_blank" rel="noopener noreferrer">lihat ↗</a></small></li></ol>
        <p v-else class="muted">Belum ada data konten.</p>
      </article>
    </section>
    <section class="recs"><h3>Rekomendasi</h3><ul><li v-for="(r,i) in data.recommendations" :key="i"><b>{{ r.title }}</b><p>{{ r.detail }}</p></li></ul></section>
    <footer>Data resmi Instagram Graph API · dibuat dengan Sosmed Command Center</footer>
  </template>
</main>
</template>

<style scoped>
.pr{max-width:1100px;margin:0 auto;padding:28px 16px 40px;color:#f7f2ed;display:grid;gap:16px;font-family:inherit}
.state{padding:40px;text-align:center;color:#c9b9a8;border:1px dashed #61472e;border-radius:14px;margin-top:40px}
header{display:grid;gap:6px;position:relative}.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
h1{margin:0;font-size:26px}h1 small{font-size:15px;color:#c9b9a8;font-weight:500}header p{margin:0;color:#a99b8d;font-size:13px}
.print{justify-self:start;background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:8px 12px;border-radius:8px;font:inherit;font-size:12px;cursor:pointer}
.kpis{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px}
.kpis article,.charts article,.two article,.recs{padding:15px;border:1px solid #443326;border-radius:13px;background:#1b1713;min-width:0}
.kpis article{display:grid;gap:5px}.kpis span{color:#bba995;font-size:12px}.kpis b{font-size:21px}.kpis small{font-size:11px}.up{color:#7fe0a8}.down{color:#ff8b82}
.charts,.two{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:14px}
h3{margin:0 0 10px;font-size:15px}
table{width:100%;border-collapse:collapse;font-size:12px}th,td{text-align:left;padding:7px 8px;border-bottom:1px solid #2f251c}th{color:#bba995}
.muted{color:#9c8e80;font-size:12px}
.posts{margin:0;padding-left:18px;display:grid;gap:9px;font-size:12px}.posts li{display:grid;gap:2px}.posts span{color:#c9b9a8}.posts small{color:#9c8e80}.posts a{color:#ff9a35}
.recs ul{list-style:none;margin:0;padding:0;display:grid;gap:8px}.recs li{padding:10px 12px;border-radius:9px;background:#221a14}.recs b{font-size:13px}.recs p{margin:4px 0 0;color:#c9b9a8;font-size:12px;line-height:1.5}
footer{color:#7f7266;font-size:11px;text-align:center}
@media print{.pr{color:#111}.print{display:none}.kpis article,.charts article,.two article,.recs{background:#fff;border-color:#ddd}.recs li{background:#f6f6f6}}
</style>

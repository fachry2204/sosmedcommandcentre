<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { commandCenterApi, type InstagramMedia, type InstagramMediaInsights } from './lib/api'

const props = defineProps<{ workspaceId: number | null; dateRange: { since: string; until: string; label: string } }>()
const items = ref<InstagramMedia[]>([])
const insights = ref<Record<string, InstagramMediaInsights>>({})
const loading = ref(false)
const error = ref('')
const reason = ref('')
const selected = ref('Semua')
const filters = ['Semua', 'Reels / Video', 'Foto', 'Carousel']
const dayKey = (value?: string) => value ? new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date(value)) : ''
const filtered = computed(() => items.value.filter(item => {
  const day = dayKey(item.timestamp)
  if (!day || day < props.dateRange.since || day > props.dateRange.until) return false
  if (selected.value === 'Reels / Video') return item.media_type === 'VIDEO'
  if (selected.value === 'Foto') return item.media_type === 'IMAGE'
  if (selected.value === 'Carousel') return item.media_type === 'CAROUSEL_ALBUM'
  return true
}))
const metricLabels: Record<string, string> = { views: 'Views', reach: 'Jangkauan', likes: 'Likes', comments: 'Komentar', shares: 'Dibagikan', saved: 'Disimpan', total_interactions: 'Total interaksi' }
function metricValue(data: InstagramMediaInsights | undefined, key: string): string {
  const metric = data?.metrics?.find(item => item.name === key)
  const value = metric?.total_value?.value ?? metric?.values?.[0]?.value
  if (typeof value === 'number') return new Intl.NumberFormat('id-ID').format(value)
  if (value && typeof value === 'object') return '—'
  return '—'
}
function mediaType(type: string) {
  return type === 'VIDEO' ? 'Video / Reels' : type === 'CAROUSEL_ALBUM' ? 'Carousel' : 'Foto'
}
function dateLabel(value?: string) {
  if (!value) return 'Tanggal tidak tersedia'
  const date = new Date(value.replace(/([+-]\\d{2})(\\d{2})$/, '$1:$2'))
  return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}
async function load() {
  if (!props.workspaceId) { items.value = []; reason.value = 'Pilih workspace untuk melihat konten Instagram.'; return }
  loading.value = true
  error.value = ''
  reason.value = ''
  insights.value = {}
  try {
    const collected: InstagramMedia[] = []
    let after: string | undefined
    let hasMore = true
    while (hasMore) {
      const page = await commandCenterApi.instagramMedia(props.workspaceId, 50, after)
      if (!page.data.available) { reason.value = page.data.reason ?? 'instagram_media_unavailable'; items.value = []; return }
      const pageItems = page.data.items ?? []
      collected.push(...pageItems)
      const dated = pageItems.map(item => dayKey(item.timestamp)).filter(Boolean)
      const oldest = dated.sort()[0]
      if (!pageItems.length || (oldest && oldest < props.dateRange.since)) break
      hasMore = Boolean(page.data.paging?.next && page.data.paging.after)
      after = page.data.paging?.after ?? undefined
    }
    items.value = collected.filter(item => {
      const day = dayKey(item.timestamp)
      return day && day >= props.dateRange.since && day <= props.dateRange.until
    })
    const next: Record<string, InstagramMediaInsights> = {}
    for (let offset = 0; offset < items.value.length; offset += 3) {
      const batch = items.value.slice(offset, offset + 3)
      const settled = await Promise.allSettled(batch.map(item => commandCenterApi.instagramMediaInsights(props.workspaceId!, item.id)))
      settled.forEach((entry, index) => { if (entry.status === 'fulfilled') next[batch[index].id] = entry.value.data })
    }
    insights.value = next
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Gagal memuat konten Instagram.'
  } finally {
    loading.value = false
  }
}
watch(() => [props.workspaceId, props.dateRange.since, props.dateRange.until], () => void load(), { immediate: true })
</script>

<template>
  <section class="media-performance">
    <header class="media-head">
      <div><span class="media-eyebrow">INSTAGRAM · DATA LIVE</span><h2>Performa Konten</h2><p>Konten pada {{ dateRange.label }} dan metrik Insights langsung dari Meta.</p></div>
      <button class="media-refresh" :disabled="loading" @click="load">{{ loading ? 'Memuat…' : '↻ Refresh' }}</button>
    </header>
    <div class="media-filters"><button v-for="filter in filters" :key="filter" :class="{ active: selected === filter }" @click="selected = filter">{{ filter }}</button></div>
    <div v-if="loading" class="media-state">Mengambil postingan dan Insights dari Instagram…</div>
    <div v-else-if="error" class="media-state media-error">{{ error }}</div>
    <div v-else-if="reason" class="media-state"><b>Data Instagram belum tersedia</b><span>{{ reason }}</span><small>Pastikan akun profesional terhubung dan izin Instagram Business Basic serta Manage Insights telah diberikan.</small></div>
    <div v-else-if="!filtered.length" class="media-state">Belum ada konten pada filter ini.</div>
    <div v-else class="media-grid">
      <article v-for="item in filtered" :key="item.id" class="media-card">
        <a class="media-cover" :href="item.permalink || '#'" target="_blank" rel="noreferrer">
          <img v-if="item.thumbnail_url || item.media_url" :src="item.thumbnail_url || item.media_url" alt="Pratinjau konten Instagram" />
          <span v-else class="media-no-image">Pratinjau tidak tersedia</span>
          <b>{{ mediaType(item.media_type) }}</b>
        </a>
        <div class="media-card-body">
          <time>{{ dateLabel(item.timestamp) }}</time>
          <div class="media-kpis">
            <div><span>Views</span><b>{{ metricValue(insights[item.id], 'views') }}</b></div>
            <div><span>Jangkauan</span><b>{{ metricValue(insights[item.id], 'reach') }}</b></div>
            <div><span>Likes</span><b>{{ metricValue(insights[item.id], 'likes') }}</b></div>
            <div><span>Komentar</span><b>{{ metricValue(insights[item.id], 'comments') }}</b></div>
            <div><span>Dibagikan</span><b>{{ metricValue(insights[item.id], 'shares') }}</b></div>
            <div><span>Disimpan</span><b>{{ metricValue(insights[item.id], 'saved') }}</b></div>
          </div>
          <p v-if="insights[item.id] && !insights[item.id].available" class="media-unavailable">Insights konten tidak tersedia: {{ insights[item.id].reason }}</p>
          <a v-if="item.permalink" class="media-open" :href="item.permalink" target="_blank" rel="noreferrer">Buka di Instagram ↗</a>
        </div>
      </article>
    </div>
    <p class="media-footnote">Angka ditampilkan hanya jika dikembalikan oleh API Meta. Metrik tertentu dapat berbeda menurut jenis konten dan kelayakan akun.</p>
  </section>
</template>

<style scoped>
.media-performance{display:grid;gap:18px;color:#f5f1ed}.media-head{display:flex;justify-content:space-between;align-items:center;gap:16px}.media-eyebrow{font-size:10px;letter-spacing:1.8px;color:#ff9b42;font-weight:800}.media-head h2{font-size:22px;margin:7px 0}.media-head p{color:#9c9691;margin:0;font-size:13px}.media-refresh,.media-filters button{border:1px solid #49372b;background:#171412;color:#eee;border-radius:9px;padding:9px 13px;cursor:pointer}.media-refresh:disabled{opacity:.5}.media-filters{display:flex;gap:8px;flex-wrap:wrap}.media-filters button{font-size:12px}.media-filters button.active{border-color:#ff922e;color:#ffad62;background:#2b1c11}.media-state{padding:30px;border:1px dashed #49372b;border-radius:13px;color:#b8afa8;display:grid;gap:8px;text-align:center}.media-state b{color:#fff}.media-state small{color:#8f8780}.media-error{color:#ff9b8e}.media-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(245px,1fr));gap:15px}.media-card{background:#171412;border:1px solid #342a24;border-radius:13px;overflow:hidden}.media-cover{height:190px;display:block;position:relative;background:#211b17}.media-cover img{width:100%;height:100%;object-fit:cover}.media-cover>b{position:absolute;left:10px;top:10px;background:#100e0dcc;padding:5px 8px;border-radius:6px;font-size:10px}.media-no-image{display:grid;place-items:center;height:100%;color:#958a81;font-size:12px}.media-card-body{padding:13px}.media-card-body time{font-size:11px;color:#a69a90}.media-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:14px 0}.media-kpis div{display:grid;gap:4px}.media-kpis span{font-size:10px;color:#a69a90}.media-kpis b{font-size:15px;color:#fff}.media-unavailable{font-size:11px;color:#e6a36c;line-height:1.5}.media-open{font-size:12px;color:#ffab5e;text-decoration:none}.media-footnote{font-size:11px;color:#92877f;margin:0}.media-refresh:hover,.media-open:hover{color:#ffd0a1}@media(max-width:600px){.media-head{align-items:flex-start}.media-head h2{font-size:19px}.media-grid{grid-template-columns:1fr}}
</style>

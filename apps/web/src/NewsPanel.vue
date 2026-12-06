<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { analyticsApi, type NewsDigest, type NewsItem } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const digest = ref<NewsDigest | null>(null)
const loading = ref(false)
const error = ref('')
const tab = ref<'popular' | 'latest'>('popular')
const category = ref<string>('all')
let timer: ReturnType<typeof setInterval> | undefined

// Filter and sort the full list on the client: category first, then popular (most outlets) or latest (by date).
const items = computed<NewsItem[]>(() => {
  const all = digest.value?.items ?? []
  const filtered = category.value === 'all' ? all : all.filter(i => i.category_key === category.value)
  const byDate = (a: NewsItem, b: NewsItem) => (b.published_at ?? '').localeCompare(a.published_at ?? '')
  const sorted = tab.value === 'popular'
    ? [...filtered].sort((a, b) => b.coverage - a.coverage || byDate(a, b))
    : [...filtered].sort(byDate)
  return sorted.slice(0, 30)
})
const ago = (iso: string | null) => {
  if (!iso) return ''
  const m = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  return m < 60 ? `${Math.max(1, m)} mnt lalu` : m < 1440 ? `${Math.round(m / 60)} jam lalu` : new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' })
}
async function load() {
  if (!props.workspaceId) { digest.value = null; return }
  loading.value = true; error.value = ''
  try { digest.value = (await analyticsApi.news(props.workspaceId)).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat berita.' }
  finally { loading.value = false }
}
watch(() => props.workspaceId, () => void load(), { immediate: true })
onMounted(() => { timer = setInterval(load, 15 * 60_000) })
onUnmounted(() => clearInterval(timer))
</script>

<template>
<article class="news">
  <header>
    <div><span class="eyebrow">BERITA TERUPDATE · INDONESIA</span><h3>Berita Terupdate</h3></div>
    <div class="tabs" role="tablist">
      <button :class="{ on: tab === 'popular' }" role="tab" :aria-selected="tab === 'popular'" @click="tab = 'popular'">Populer</button>
      <button :class="{ on: tab === 'latest' }" role="tab" :aria-selected="tab === 'latest'" @click="tab = 'latest'">Terbaru</button>
    </div>
  </header>

  <p v-if="error" class="err">{{ error }}</p>
  <p v-else-if="loading && !digest" class="muted">Memuat berita…</p>
  <p v-else-if="digest?.status === 'error'" class="err">Berita belum bisa dimuat dari sumbernya. Coba lagi beberapa menit lagi.</p>

  <template v-else-if="digest">
    <div class="cats">
      <button :class="{ on: category === 'all' }" @click="category = 'all'">Semua</button>
      <button v-for="c in digest.categories" :key="c.key" :class="{ on: category === c.key }" @click="category = c.key">{{ c.label }} <small>{{ c.count }}</small></button>
    </div>

    <ol v-if="items.length" class="list">
      <li v-for="item in items" :key="item.link">
        <div class="meta">
          <span class="cat">{{ item.category }}</span>
          <span v-if="item.coverage >= 2" class="cov" :title="item.outlets.join(', ')">dilaporkan {{ item.coverage }} media</span>
          <span class="time">{{ ago(item.published_at) }}</span>
        </div>
        <a :href="item.link" target="_blank" rel="noopener noreferrer">{{ item.title }}</a>
        <small>{{ item.outlets.join(' · ') }}</small>
      </li>
    </ol>
    <p v-else class="muted">Belum ada berita di kategori ini.</p>

    <p class="foot">Sumber: {{ digest.sources.join(', ') || '—' }}. Diperbarui {{ ago(digest.updated_at) }}<template v-if="digest.failed_feeds.length"> · {{ digest.failed_feeds.length }} sumber belum bisa diambil</template>. Buka tautan untuk membaca beritanya di sumber aslinya.</p>
  </template>
</article>
</template>

<style scoped>
.news{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;display:grid;gap:12px}
header{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:3px 0 0;font-size:15px}
.tabs{display:flex;gap:4px}.tabs button,.cats button{background:#251c15;border:1px solid #4a3626;color:#d9c6b3;padding:6px 11px;border-radius:999px;font:inherit;font-size:12px;cursor:pointer}
.tabs button.on,.cats button.on{background:#ff922b;border-color:#ff922b;color:#21150b;font-weight:700}
.cats{display:flex;flex-wrap:wrap;gap:6px}.cats small{opacity:.7;margin-left:3px}
.list{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.list li{display:grid;gap:4px;padding:11px 12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20}
.meta{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:11px}
.cat{padding:2px 8px;border-radius:999px;background:#33271c;color:#d9c6b3;font-weight:700}
.cov{padding:2px 8px;border-radius:999px;background:#163626;color:#8be3b0}
.time{color:#9c8e80}
.list a{color:#fff;text-decoration:none;font-size:14px;line-height:1.4}.list a:hover{text-decoration:underline;color:#ffcf9e}
.list small{color:#9c8e80;font-size:11px}
.muted{color:#9c8e80;font-size:12px;margin:0}.err{color:#ffb3ad;font-size:12px;margin:0}
.foot{margin:0;color:#7f7266;font-size:11px}
</style>

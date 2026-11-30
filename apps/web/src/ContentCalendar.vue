<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { analyticsApi, fmt } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
type CalendarData = Awaited<ReturnType<typeof analyticsApi.calendar>>['data']
const data = ref<CalendarData | null>(null)
const now = new Date()
const month = ref(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`)
const error = ref('')

const label = computed(() => new Date(month.value + '-01T00:00:00').toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }))
function shift(delta: number) {
  const [y, m] = month.value.split('-').map(Number)
  const d = new Date(y, m - 1 + delta, 1)
  month.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}
const dayKey = (iso: string) => { const d = new Date(iso); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}` }
// Monday-first grid with leading/trailing blanks.
const cells = computed(() => {
  const [y, m] = month.value.split('-').map(Number)
  const first = new Date(y, m - 1, 1)
  const days = new Date(y, m, 0).getDate()
  const lead = (first.getDay() + 6) % 7
  const out: Array<{ key: string; day: number | null }> = []
  for (let i = 0; i < lead; i++) out.push({ key: 'b' + i, day: null })
  for (let d = 1; d <= days; d++) out.push({ key: `${month.value}-${String(d).padStart(2, '0')}`, day: d })
  while (out.length % 7) out.push({ key: 'a' + out.length, day: null })
  return out
})
const postsByDay = computed(() => {
  const map: Record<string, CalendarData['posts']> = {}
  for (const p of data.value?.posts ?? []) if (p.posted_at) (map[dayKey(p.posted_at)] ??= []).push(p)
  return map
})
const draftsByDay = computed(() => {
  const map: Record<string, CalendarData['drafts']> = {}
  for (const d of data.value?.drafts ?? []) (map[dayKey(d.scheduled_at)] ??= []).push(d)
  return map
})
const today = dayKey(new Date().toISOString())
// Above / around / below the month's median engagement rate.
function perf(er: number | null) {
  const median = data.value?.median_engagement_rate
  if (er === null || median === null || median === undefined) return 'na'
  return er >= median * 1.2 ? 'hi' : er <= median * 0.8 ? 'lo' : 'mid'
}
const formatLabel: Record<string, string> = { REELS: 'Reels', CAROUSEL_ALBUM: 'Carousel', IMAGE: 'Foto', VIDEO: 'Video', STORY: 'Story', reels: 'Reels', carousel: 'Carousel', photo: 'Foto', story: 'Story' }
const time = (iso: string) => new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })

async function load() {
  if (!props.workspaceId) { data.value = null; return }
  error.value = ''
  try { data.value = (await analyticsApi.calendar(props.workspaceId, month.value)).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat kalender.' }
}
watch(() => [props.workspaceId, month.value], () => void load(), { immediate: true })
</script>

<template>
<section class="cal">
  <header>
    <div><span class="eyebrow">KALENDER KONTEN</span><h3>{{ label }}</h3><p>Konten terbit (warna = performa dibanding median bulan ini) dan draft terjadwal.</p></div>
    <div class="nav"><button aria-label="Bulan sebelumnya" @click="shift(-1)">‹</button><button @click="month = `${now.getFullYear()}-${String(now.getMonth()+1).padStart(2,'0')}`">Bulan ini</button><button aria-label="Bulan berikutnya" @click="shift(1)">›</button></div>
  </header>
  <p v-if="error" class="err">{{ error }}</p>
  <div class="legend"><span><i class="hi"></i>di atas median</span><span><i class="mid"></i>sekitar median</span><span><i class="lo"></i>di bawah median</span><span><i class="draft"></i>draft terjadwal</span></div>
  <div class="grid">
    <span v-for="d in ['Sen','Sel','Rab','Kam','Jum','Sab','Min']" :key="d" class="dow">{{ d }}</span>
    <div v-for="c in cells" :key="c.key" class="day" :class="{ blank: !c.day, today: c.key === today }">
      <b v-if="c.day">{{ c.day }}</b>
      <a v-for="p in postsByDay[c.key] ?? []" :key="p.media_id" :href="p.permalink || undefined" target="_blank" rel="noopener noreferrer" class="item" :class="perf(p.engagement_rate)"
         :title="`${p.caption ?? ''}\nJangkauan ${fmt(p.reach)} · ER ${fmt(p.engagement_rate, '%')}`">{{ time(p.posted_at!) }} {{ formatLabel[p.format ?? ''] ?? p.format }} · {{ fmt(p.engagement_rate, '%') }}</a>
      <span v-for="d in draftsByDay[c.key] ?? []" :key="'d'+d.id" class="item draft" :title="d.title">{{ time(d.scheduled_at) }} {{ d.title }}</span>
    </div>
  </div>
  <p v-if="data && !data.posts.length && !data.drafts.length" class="muted">Tidak ada konten tersimpan atau draft terjadwal di bulan ini.</p>
</section>
</template>

<style scoped>
.cal{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:20px}
header{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:4px 0;font-size:15px;text-transform:capitalize}header p{margin:0;color:#a99b8d;font-size:12px}
.nav{display:flex;gap:6px}.nav button{background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:7px 11px;border-radius:8px;font:inherit;font-size:12px;cursor:pointer}
.legend{display:flex;flex-wrap:wrap;gap:12px;margin:12px 0 8px;font-size:11px;color:#a99b8d}.legend span{display:flex;align-items:center;gap:5px}.legend i{width:10px;height:10px;border-radius:3px;display:inline-block}
.grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}
.dow{font-size:11px;color:#9c8e80;text-align:center;padding:4px 0}
.day{min-height:92px;padding:6px;border-radius:8px;background:#221a14;border:1px solid #2f251c;display:flex;flex-direction:column;gap:3px;min-width:0}
.day.blank{background:transparent;border-color:transparent}.day.today{border-color:#ff922b}
.day b{font-size:11px;color:#bba995}
.item{display:block;font-size:10px;line-height:1.3;padding:3px 5px;border-radius:5px;color:#f7f2ed;text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;border-left:3px solid #6b5440;background:#2a2018}
.hi{border-left-color:#4cc98a!important}.mid{border-left-color:#f8b84e!important}.lo{border-left-color:#ff6b6b!important}.na{border-left-color:#6b5440}
.legend i.hi{background:#4cc98a}.legend i.mid{background:#f8b84e}.legend i.lo{background:#ff6b6b}.legend i.draft{background:#6aa9ff}
.item.draft{border-left-color:#6aa9ff;background:#18202b;color:#cfe3ff}
.err{color:#ffb3ad;font-size:12px}.muted{color:#9c8e80;font-size:12px;margin:10px 0 0}
/* Phones: colored bars only (details stay in the tooltip / link). */
@media (max-width:640px){.day{min-height:56px;padding:4px}.item{font-size:0;height:6px;padding:0;border-left-width:0;border-radius:3px}.item.hi{background:#4cc98a}.item.mid{background:#f8b84e}.item.lo{background:#ff6b6b}.item.na{background:#6b5440}.item.draft{background:#6aa9ff}}
</style>

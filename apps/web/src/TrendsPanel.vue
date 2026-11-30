<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { analyticsApi, errorReason, reasonText, type TrendCompetitors, type TrendTag } from './lib/analytics'
import { ApiError } from './lib/api'
import NewsPanel from './NewsPanel.vue'

const props = defineProps<{ workspaceId: number | null }>()
const comp = ref<TrendCompetitors | null>(null)
const tags = ref<TrendTag[]>([])
const limit = ref(10)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const newTag = ref('')

const statusLabel: Record<string, string> = { baru: 'Baru', naik: 'Naik', stabil: 'Stabil' }
const formatChange = (v: number) => (v > 0 ? '+' : '') + v.toLocaleString('id-ID') + ' poin'
const hasCompetitorData = computed(() => !!comp.value && comp.value.competitors > 0)
const tagReason = (reason: string | null) => reason === 'instagram_insights_permission_missing'
  ? 'Meta belum memberi izin pencarian hashtag untuk aplikasi ini (perlu disetujui di App Review).'
  : reasonText(reason, 'Data hashtag belum tersedia.')

async function load() {
  if (!props.workspaceId) { comp.value = null; tags.value = []; return }
  loading.value = true; error.value = ''
  try {
    const [c, h] = await Promise.all([analyticsApi.trendCompetitors(props.workspaceId), analyticsApi.trendHashtags(props.workspaceId)])
    comp.value = c.data; tags.value = h.data.tags; limit.value = h.data.limit
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat tren.' }
  finally { loading.value = false }
}
async function addTag() {
  if (!props.workspaceId || !newTag.value.trim()) return
  busy.value = true; error.value = ''
  try {
    const r = await analyticsApi.addTrendHashtag(props.workspaceId, newTag.value.trim())
    tags.value = r.data.tags; newTag.value = ''
  } catch (cause) {
    error.value = cause instanceof ApiError && cause.status === 422 ? (cause.message || 'Hashtag tidak valid.') : (errorReason(cause) ? reasonText(errorReason(cause)) : 'Gagal menambah hashtag.')
  }
  finally { busy.value = false }
}
async function removeTag(tag: TrendTag) {
  if (!props.workspaceId) return
  busy.value = true
  try { await analyticsApi.removeTrendHashtag(props.workspaceId, tag.tag.replace('#', '')); tags.value = tags.value.filter(t => t.tag !== tag.tag) }
  finally { busy.value = false }
}
const date = (iso: string | null) => iso ? new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) : ''
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="tr">
  <NewsPanel :workspace-id="workspaceId"/>
  <header>
    <div><span class="eyebrow">TREN · DATA RESMI</span><h2>Tren Konten</h2>
      <p>Apa yang sedang naik di akun-akun kompetitor Anda, dan hashtag Instagram yang Anda pilih. Tren TikTok FYP dan lagu viral tidak tersedia lewat API resmi, jadi tidak ditampilkan.</p></div>
    <small v-if="comp">{{ comp.posts_recent }} postingan 7 hari terakhir · {{ comp.competitors }} kompetitor</small>
  </header>
  <p v-if="error" class="err">{{ error }}</p>
  <p v-if="loading && !comp" class="muted">Memuat tren…</p>

  <!-- 1. Competitor trends -->
  <article class="card">
    <h3>Sedang naik di kompetitor</h3>
    <p v-if="!hasCompetitorData" class="muted">Belum ada kompetitor yang dilacak. Tambahkan di menu Kompetitor; tren akan terisi setelah beberapa hari data tersimpan.</p>
    <template v-else>
      <p v-if="!comp!.enough_data" class="warn">Data masih sedikit ({{ comp!.posts_recent }} postingan minggu ini). Tren akan lebih akurat setelah beberapa minggu.</p>
      <div class="grid3">
        <div>
          <h4>Hashtag</h4>
          <ul v-if="comp!.hashtags.length" class="rows">
            <li v-for="t in comp!.hashtags" :key="t.term"><span><b>{{ t.term }}</b> <em :class="t.status">{{ statusLabel[t.status] }}</em></span><small>{{ t.recent }} postingan minggu ini<template v-if="t.prior"> · {{ t.prior }} minggu lalu</template><template v-if="t.avg_engagement !== null"> · rata {{ t.avg_engagement.toLocaleString('id-ID') }} interaksi</template></small></li>
          </ul>
          <p v-else class="muted">Belum ada hashtag yang naik.</p>
        </div>
        <div>
          <h4>Format</h4>
          <ul v-if="comp!.formats.length" class="rows">
            <li v-for="f in comp!.formats" :key="f.format"><span><b>{{ f.label }}</b> {{ f.recent_share.toLocaleString('id-ID') }}%</span><small :class="f.change >= 0 ? 'up' : 'down'">{{ formatChange(f.change) }} dibanding minggu lalu</small></li>
          </ul>
        </div>
        <div>
          <h4>Kata yang sering muncul</h4>
          <div v-if="comp!.words.length" class="chips">
            <span v-for="w in comp!.words" :key="w.term" class="chip" :class="w.status"><b>{{ w.term }}</b> {{ w.recent }}×</span>
          </div>
          <p v-else class="muted">Belum ada kata yang naik.</p>
        </div>
      </div>
    </template>
  </article>

  <!-- 2. Instagram hashtag search -->
  <article class="card">
    <h3>Pantau hashtag Instagram</h3>
    <p class="muted">Lihat postingan teratas dan terbaru untuk hashtag yang Anda pilih (maks. {{ limit }}). Meta membatasi pencarian hashtag 30 hashtag unik per akun setiap 7 hari, jadi hasilnya disimpan sementara.</p>
    <form class="add" @submit.prevent="addTag">
      <input v-model="newTag" maxlength="40" placeholder="mis. musikindonesia" aria-label="Hashtag baru"/>
      <button class="primary" type="submit" :disabled="busy || !newTag.trim() || tags.length >= limit">+ Pantau</button>
    </form>
    <p v-if="tags.length >= limit" class="warn">Batas {{ limit }} hashtag tercapai. Hapus salah satu untuk menambah yang baru.</p>

    <div v-if="tags.length" class="tags">
      <div v-for="t in tags" :key="t.tag" class="tag" :class="{ bad: t.status === 'error' }">
        <header>
          <b>{{ t.tag }}</b>
          <button class="ghost sm" :disabled="busy" @click="removeTag(t)">Hapus</button>
        </header>
        <p v-if="t.status === 'error'" class="err">{{ tagReason(t.reason) }}</p>
        <template v-else>
          <div class="cols">
            <div>
              <h5>Teratas</h5>
              <ul class="posts"><li v-for="(m, i) in t.top" :key="(m.id ?? '') + i"><a v-if="m.permalink" :href="m.permalink" target="_blank" rel="noopener noreferrer">{{ (m.caption || '(tanpa caption)').slice(0, 70) }}</a><span v-else>{{ (m.caption || '(tanpa caption)').slice(0, 70) }}</span><small>{{ m.engagement.toLocaleString('id-ID') }} interaksi · {{ date(m.timestamp) }}</small></li></ul>
              <p v-if="!t.top.length" class="muted">Belum ada data.</p>
            </div>
            <div>
              <h5>Terbaru</h5>
              <ul class="posts"><li v-for="(m, i) in t.recent" :key="(m.id ?? '') + i"><a v-if="m.permalink" :href="m.permalink" target="_blank" rel="noopener noreferrer">{{ (m.caption || '(tanpa caption)').slice(0, 70) }}</a><span v-else>{{ (m.caption || '(tanpa caption)').slice(0, 70) }}</span><small>{{ m.engagement.toLocaleString('id-ID') }} interaksi · {{ date(m.timestamp) }}</small></li></ul>
              <p v-if="!t.recent.length" class="muted">Belum ada data.</p>
            </div>
          </div>
        </template>
      </div>
    </div>
    <p v-else-if="!loading" class="muted">Belum ada hashtag dipantau.</p>
  </article>
</section>
</template>

<style scoped>
.tr{display:grid;gap:14px;color:#f7f2ed;margin-bottom:20px}
header{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h2{margin:4px 0;font-size:19px}header p{margin:0;color:#a99b8d;font-size:12px;max-width:680px}
header small{color:#9c8e80;font-size:11px}
.card{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;display:grid;gap:12px}
h3{margin:0;font-size:15px}h4{margin:0 0 8px;font-size:12px;color:#ffb06b}h5{margin:0 0 6px;font-size:11px;color:#bba995}
.muted{color:#9c8e80;font-size:12px;margin:0}.warn{color:#f8c77e;font-size:12px;margin:0}.err{color:#ffb3ad;font-size:12px;margin:0}
.up{color:#7fe0a8}.down{color:#ff8b82}
.grid3{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}
.rows{list-style:none;margin:0;padding:0;display:grid;gap:8px}.rows li{display:grid;gap:2px;font-size:12px}.rows small{color:#9c8e80;font-size:11px}
.rows em{font-style:normal;font-size:10px;padding:1px 6px;border-radius:999px;background:#33271c;color:#d9c6b3;margin-left:4px}
.rows em.baru{background:#4a1f22;color:#ffb3ad}.rows em.naik{background:#163626;color:#8be3b0}
.chips{display:flex;flex-wrap:wrap;gap:6px}.chip{font-size:11px;padding:4px 9px;border-radius:999px;background:#221a14;border:1px solid #3a2c20;color:#d9c6b3}
.chip.baru{border-color:#7a3842}.chip.naik{border-color:#2c6b4a}
.add{display:flex;gap:8px;flex-wrap:wrap}.add input{flex:1;min-width:200px;background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:10px 12px;border-radius:9px;font:inherit;font-size:13px}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px;padding:9px 13px;border:1px solid transparent}
button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#ff922b;color:#21150b;font-weight:800}
.ghost{background:#251c15;border-color:#60442b;color:#f8e9da}.sm{padding:5px 9px;font-size:11px}
.tags{display:grid;gap:12px}
.tag{padding:12px;border-radius:11px;background:#221a14;border:1px solid #3a2c20;display:grid;gap:8px}
.tag.bad{border-color:#7a3842}
.tag header{align-items:center}.tag header b{font-size:14px;color:#ffcf9e}
.cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px}
.posts{list-style:none;margin:0;padding:0;display:grid;gap:8px;font-size:12px}.posts li{display:grid;gap:2px}
.posts a{color:#ffcf9e;text-decoration:none}.posts a:hover{text-decoration:underline}.posts small{color:#9c8e80;font-size:11px}
@media (max-width:640px){.cols{grid-template-columns:1fr}}
</style>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { analyticsApi, fmt, reasonText, type CompetitorOverview } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const data = ref<CompetitorOverview | null>(null)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const username = ref('')

const rows = computed(() => {
  const own = data.value?.own
  const list = (data.value?.competitors ?? []).map(c => ({
    id: c.id, username: c.username, name: c.display_name, picture: c.profile_picture_url, status: c.status, error: c.last_error,
    followers: c.latest_snapshot?.followers_count ?? null, avgLikes: c.latest_snapshot?.avg_likes ?? null, avgComments: c.latest_snapshot?.avg_comments ?? null,
    er: c.latest_snapshot?.engagement_rate ?? null, ppw: c.latest_snapshot?.posts_per_week ?? null, own: false,
    synced: c.last_synced_at,
  }))
  if (own) list.unshift({ id: 0, username: own.username ?? 'akun anda', name: 'Akun Anda', picture: null, status: 'active', error: null, followers: own.followers_count, avgLikes: own.avg_likes, avgComments: own.avg_comments, er: own.engagement_rate, ppw: own.posts_per_week, own: true, synced: null })
  return list
})
const maxEr = computed(() => Math.max(0, ...rows.value.map(r => r.er ?? 0)))

async function load() {
  if (!props.workspaceId) { data.value = null; return }
  loading.value = true; error.value = ''
  try { data.value = (await analyticsApi.competitors(props.workspaceId)).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat kompetitor.' }
  finally { loading.value = false }
}
async function add() {
  if (!props.workspaceId || !username.value.trim()) return
  busy.value = true; error.value = ''
  try { await analyticsApi.addCompetitor(props.workspaceId, username.value.trim()); username.value = ''; await load() }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menambah kompetitor.' }
  finally { busy.value = false }
}
async function refreshAll() {
  if (!props.workspaceId) return
  busy.value = true; error.value = ''
  try { await analyticsApi.refreshCompetitors(props.workspaceId); await load() }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memperbarui.' }
  finally { busy.value = false }
}
async function remove(id: number) {
  busy.value = true
  try { await analyticsApi.removeCompetitor(id); await load() } finally { busy.value = false }
}
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="cp">
  <header class="head">
    <div><span class="eyebrow">BENCHMARK · BUSINESS DISCOVERY API</span><h2>Analisa Kompetitor</h2><p>Bandingkan akun Anda dengan akun Instagram Business/Creator publik lain. Data publik diperbarui otomatis setiap hari.</p></div>
    <button :disabled="busy || !data?.can_lookup || !data?.competitors.length" @click="refreshAll">{{ busy ? 'Memproses…' : '↻ Perbarui semua' }}</button>
  </header>

  <form class="add" @submit.prevent="add">
    <input v-model="username" placeholder="@username kompetitor" maxlength="31" :disabled="!data?.can_lookup || busy" aria-label="Username kompetitor"/>
    <button type="submit" class="primary" :disabled="!data?.can_lookup || busy || !username.trim() || (data?.competitors.length ?? 0) >= (data?.limit ?? 10)">+ Tambah</button>
  </form>
  <p v-if="data && !data.can_lookup" class="note">Hubungkan akun Instagram terlebih dahulu — pencarian kompetitor memakai token akun Anda.</p>
  <p v-if="error" class="note error">{{ error }}</p>
  <div v-if="loading && !data" class="state">Memuat…</div>

  <div v-else-if="rows.length" class="table">
    <div class="row head"><span>Akun</span><span>Pengikut</span><span>Rata-rata suka</span><span>Rata-rata komentar</span><span>ER / pengikut</span><span>Posting / minggu</span><span></span></div>
    <div v-for="r in rows" :key="r.id" class="row" :class="{ own: r.own }">
      <span class="acc"><img v-if="r.picture" :src="r.picture" alt=""/><i v-else>{{ (r.username || '?').slice(0,1).toUpperCase() }}</i><span><b>@{{ r.username }}</b><small v-if="r.own">Akun Anda</small><small v-else-if="r.status==='error'" class="err">{{ reasonText(r.error) }}</small><small v-else-if="r.synced">Diperbarui {{ new Date(r.synced).toLocaleDateString('id-ID') }}</small></span></span>
      <span>{{ fmt(r.followers) }}</span>
      <span>{{ fmt(r.avgLikes) }}</span>
      <span>{{ fmt(r.avgComments) }}</span>
      <span class="er"><span class="bar"><i :style="{ width: maxEr && r.er ? (r.er/maxEr*100)+'%' : '0' }"></i></span>{{ fmt(r.er, '%') }}</span>
      <span>{{ fmt(r.ppw) }}</span>
      <span><button v-if="!r.own" class="ghost" :disabled="busy" :aria-label="`Hapus ${r.username}`" @click="remove(r.id)">Hapus</button></span>
    </div>
  </div>
  <p class="foot">ER per pengikut = (rata-rata suka + komentar 12 konten terakhir) ÷ pengikut. Metrik ini dipakai karena jangkauan kompetitor tidak tersedia secara publik.</p>
</section>
</template>

<style scoped>
.cp{display:grid;gap:14px;color:#f7f2ed;margin-bottom:20px}
.head{display:flex;justify-content:space-between;gap:15px;align-items:flex-start;flex-wrap:wrap;padding:19px;border:1px solid #493321;border-radius:15px;background:#191512}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
.head h2{font-size:19px;margin:6px 0}.head p{margin:0;color:#a99b8d;font-size:12px;max-width:620px}
button{font:inherit;cursor:pointer;background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:9px 12px;border-radius:8px;font-size:12px}
button:disabled{opacity:.5;cursor:not-allowed}
.primary{background:#ff922b;border-color:#ff922b;color:#21150b;font-weight:800}
.ghost{padding:5px 9px;font-size:11px}
.add{display:flex;gap:8px}
.add input{flex:1;min-width:0;background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:10px 12px;border-radius:9px;font:inherit;font-size:13px}
.note{margin:0;padding:10px 12px;border-radius:9px;background:#2a1f14;border:1px solid #60442b;color:#f1d3b3;font-size:12px}.note.error{background:#2b151a;border-color:#7a3842;color:#ffd8de}
.state{padding:20px;color:#a99b8d;font-size:13px}
.table{display:grid;border:1px solid #443326;border-radius:12px;overflow-x:auto;background:#1b1713}
.row{display:grid;grid-template-columns:minmax(180px,1.8fr) repeat(3,minmax(80px,1fr)) minmax(130px,1.3fr) minmax(80px,.9fr) 70px;gap:10px;align-items:center;padding:11px 14px;border-bottom:1px solid #2f251c;font-size:12px;min-width:820px}
.row:last-child{border-bottom:0}.row.head{background:#251c15;color:#bba995;font-weight:700}
.row.own{background:#2a1f14}
.acc{display:flex;gap:9px;align-items:center}.acc img,.acc i{width:32px;height:32px;border-radius:50%;object-fit:cover;background:#3a2c20;display:grid;place-items:center;font-style:normal;font-weight:700}
.acc span{display:grid}.acc small{color:#9c8e80;font-size:11px}.acc small.err{color:#ffb3ad}
.er{display:flex;align-items:center;gap:8px}.bar{flex:1;height:6px;border-radius:3px;background:#2f251c;overflow:hidden}.bar i{display:block;height:100%;background:#ff922b;border-radius:3px}
.foot{margin:0;color:#9c8e80;font-size:11px}
</style>

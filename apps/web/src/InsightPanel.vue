<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { analyticsApi, errorReason, fmt, reasonText, type AiReport, type AnalyticsOverview, type HeatCell } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null; dateRange?: string }>()

const data = ref<AnalyticsOverview | null>(null)
const loading = ref(false)
const error = ref('')
const reports = ref<AiReport[]>([])
const aiConfigured = ref(false)
const aiLoading = ref(false)
const aiError = ref('')
const activeReport = ref<AiReport | null>(null)
const hoverCell = ref<HeatCell | null>(null)
const voiceReports = ref<AiReport[]>([])
const activeVoice = ref<AiReport | null>(null)
const voiceLoading = ref(false)
const voiceError = ref('')

const days = [1, 2, 3, 4, 5, 6, 0]
const dayLabels: Record<number, string> = { 0: 'Min', 1: 'Sen', 2: 'Sel', 3: 'Rab', 4: 'Kam', 5: 'Jum', 6: 'Sab' }
const slots = [0, 1, 2, 3, 4, 5, 6, 7]
const cells = computed(() => {
  const map = new Map<string, HeatCell>()
  for (const c of data.value?.heatmap?.cells ?? []) map.set(`${c.day}-${c.slot}`, c)
  return map
})
const heatScore = (c?: HeatCell) => c ? (c.avg_engagement_rate ?? c.avg_interactions ?? 0) : 0
const maxHeat = computed(() => Math.max(0, ...[...cells.value.values()].map(c => heatScore(c))))
function cellStyle(c?: HeatCell) {
  if (!c) return {}
  const t = maxHeat.value ? heatScore(c) / maxHeat.value : 0
  // Single-hue sequential scale: light → saturated orange as engagement rises.
  return { background: `color-mix(in oklab, #ff922b ${Math.round(18 + t * 82)}%, #2a2018)` }
}
const maxCapRate = computed(() => Math.max(0, ...(data.value?.captions ?? []).flatMap(c => c.groups.map(g => g.avg_engagement_rate ?? 0))))
const capWidth = (v: number | null) => v && maxCapRate.value ? `${(v / maxCapRate.value) * 100}%` : '0'
const usesRate = computed(() => (data.value?.heatmap?.cells ?? []).some(c => c.avg_engagement_rate !== null))

async function load(force = false) {
  if (!props.workspaceId) { data.value = null; return }
  loading.value = true; error.value = ''
  try { data.value = await analyticsApi.overview(props.workspaceId, props.dateRange, force) }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat insight.' }
  finally { loading.value = false }
}
async function loadReports() {
  if (!props.workspaceId) return
  try { const r = await analyticsApi.aiReports(props.workspaceId); reports.value = r.data; aiConfigured.value = r.ai_configured; activeReport.value = r.data[0] ?? null }
  catch { reports.value = [] }
}
async function loadVoice() {
  if (!props.workspaceId) return
  try { const r = await analyticsApi.aiReports(props.workspaceId, 'audience_voice'); voiceReports.value = r.data; activeVoice.value = r.data[0] ?? null }
  catch { voiceReports.value = [] }
}
async function analyzeVoice() {
  if (!props.workspaceId) return
  voiceLoading.value = true; voiceError.value = ''
  try { const r = await analyticsApi.audienceVoice(props.workspaceId, props.dateRange); voiceReports.value = [r.data.report, ...voiceReports.value].slice(0, 10); activeVoice.value = r.data.report }
  catch (cause) { voiceError.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Gagal menganalisa komentar.') }
  finally { voiceLoading.value = false }
}
async function generate() {
  if (!props.workspaceId) return
  aiLoading.value = true; aiError.value = ''
  try { const r = await analyticsApi.aiSummary(props.workspaceId, props.dateRange); reports.value = [r.data.report, ...reports.value].slice(0, 10); activeReport.value = r.data.report }
  catch (cause) { aiError.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Gagal membuat ringkasan AI.') }
  finally { aiLoading.value = false }
}

// Minimal, safe Markdown → HTML (escapes everything first).
function renderMarkdown(text: string): string {
  const esc = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
  const inline = (s: string) => esc(s).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
  const out: string[] = []
  let list: 'ul' | 'ol' | null = null
  const close = () => { if (list) { out.push(`</${list}>`); list = null } }
  for (const raw of text.split('\n')) {
    const line = raw.trimEnd()
    let m
    if ((m = /^#{1,4}\s+(.*)$/.exec(line))) { close(); out.push(`<h4>${inline(m[1])}</h4>`) }
    else if ((m = /^\s*[-*]\s+(.*)$/.exec(line))) { if (list !== 'ul') { close(); out.push('<ul>'); list = 'ul' } out.push(`<li>${inline(m[1])}</li>`) }
    else if ((m = /^\s*\d+[.)]\s+(.*)$/.exec(line))) { if (list !== 'ol') { close(); out.push('<ol>'); list = 'ol' } out.push(`<li>${inline(m[1])}</li>`) }
    else if (line.trim() === '') close()
    else { close(); out.push(`<p>${inline(line)}</p>`) }
  }
  close()
  return out.join('')
}

const fmtDate = (iso: string | null) => iso ? new Date(iso).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—'
const onSynced = () => void load(true)
onMounted(() => window.addEventListener('analytics-synced', onSynced))
onUnmounted(() => window.removeEventListener('analytics-synced', onSynced))
watch(() => [props.workspaceId, props.dateRange], () => { void load(); void loadReports(); void loadVoice() }, { immediate: true })
</script>

<template>
<section class="ip">
  <div v-if="loading && !data" class="state">Memuat insight…</div>
  <div v-else-if="error" class="state error">{{ error }}</div>
  <div v-else-if="data && !data.available" class="state">{{ reasonText(data.reason) }}</div>
  <template v-else-if="data?.available">

    <article class="card ai">
      <header>
        <div><span class="eyebrow">AI INSIGHT · CLAUDE</span><h3>Ringkasan & Rekomendasi AI</h3><p>Analisa naratif dari data periode terpilih. Hanya angka agregat yang dikirim ke AI — tanpa token, isi DM, atau nama pengguna.</p></div>
        <button class="primary" :disabled="aiLoading || !aiConfigured" @click="generate">{{ aiLoading ? 'Menganalisa…' : '✦ Buat ringkasan AI' }}</button>
      </header>
      <p v-if="!aiConfigured" class="note">{{ reasonText('ai_not_configured') }}</p>
      <p v-if="aiError" class="note error">{{ aiError }}</p>
      <div v-if="reports.length" class="ai-history">
        <button v-for="r in reports" :key="r.id" :class="{ on: activeReport?.id===r.id }" @click="activeReport=r">{{ r.period_start }} – {{ r.period_end }} · {{ fmtDate(r.created_at) }}</button>
      </div>
      <!-- eslint-disable-next-line vue/no-v-html -- content is escaped by renderMarkdown -->
      <div v-if="activeReport" class="md" v-html="renderMarkdown(activeReport.summary)"></div>
      <p v-else-if="aiConfigured" class="muted">Belum ada ringkasan untuk akun ini. Klik “Buat ringkasan AI”.</p>
    </article>

    <article class="card ai">
      <header>
        <div><span class="eyebrow">SUARA AUDIENS · CLAUDE</span><h3>Apa yang Dibicarakan Audiens</h3><p>Sentimen, topik, pertanyaan yang sering muncul, keluhan, dan ide konten dari komentar publik periode ini. DM tidak pernah dikirim, dan nama pengguna dihapus.</p></div>
        <button class="primary" :disabled="voiceLoading || !aiConfigured" @click="analyzeVoice">{{ voiceLoading ? 'Membaca komentar…' : '✦ Analisa komentar' }}</button>
      </header>
      <p v-if="voiceError" class="note error">{{ voiceError }}</p>
      <div v-if="voiceReports.length" class="ai-history">
        <button v-for="r in voiceReports" :key="r.id" :class="{ on: activeVoice?.id===r.id }" @click="activeVoice=r">{{ r.period_start }} – {{ r.period_end }} · {{ fmtDate(r.created_at) }}</button>
      </div>
      <!-- eslint-disable-next-line vue/no-v-html -- content is escaped by renderMarkdown -->
      <div v-if="activeVoice" class="md" v-html="renderMarkdown(activeVoice.summary)"></div>
      <p v-else-if="aiConfigured" class="muted">Belum ada analisa komentar. Dibutuhkan minimal 5 komentar publik pada periode ini.</p>
    </article>

    <div class="grid2">
      <article class="card">
        <header><h3>Performa per Format</h3><small>Rata-rata per konten di periode ini</small></header>
        <div v-if="data.formats?.length" class="table">
          <div class="row head"><span>Format</span><span>Konten</span><span>Jangkauan</span><span>Interaksi</span><span>ER</span></div>
          <div v-for="f in data.formats" :key="f.format" class="row"><b>{{ f.label }}</b><span>{{ f.posts }}</span><span>{{ fmt(f.avg_reach) }}</span><span>{{ fmt(f.avg_interactions) }}</span><span>{{ fmt(f.avg_engagement_rate, '%') }}</span></div>
        </div>
        <p v-else class="muted">Belum ada konten tersimpan pada periode ini.</p>
        <p class="foot">ER = interaksi ÷ jangkauan konten.</p>
      </article>

      <article class="card">
        <header><h3>Waktu Posting Terbaik</h3><small>{{ usesRate ? 'Engagement rate rata-rata' : 'Interaksi rata-rata' }} · {{ data.heatmap?.timezone }}</small></header>
        <div v-if="data.heatmap?.cells.length" class="heat" @mouseleave="hoverCell=null">
          <span></span><span v-for="s in slots" :key="'h'+s" class="hl">{{ String(s*3).padStart(2,'0') }}</span>
          <template v-for="d in days" :key="d">
            <span class="dl">{{ dayLabels[d] }}</span>
            <span v-for="s in slots" :key="d+'-'+s" class="cell" :class="{ filled: cells.get(d+'-'+s) }" :style="cellStyle(cells.get(d+'-'+s))"
              :tabindex="cells.get(d+'-'+s) ? 0 : -1" @mouseenter="hoverCell=cells.get(d+'-'+s) ?? null" @focus="hoverCell=cells.get(d+'-'+s) ?? null"></span>
          </template>
        </div>
        <p v-else class="muted">Belum ada konten tersimpan pada periode ini.</p>
        <p v-if="hoverCell" class="foot strong">{{ hoverCell.day_label }} {{ hoverCell.slot_label }} · {{ hoverCell.posts }} konten · ER {{ fmt(hoverCell.avg_engagement_rate, '%') }} · {{ fmt(hoverCell.avg_interactions) }} interaksi</p>
        <p v-else-if="data.heatmap?.best_slots.length" class="foot">Terbaik: {{ data.heatmap.best_slots.map(s => `${s.day_label} ${s.slot_label}`).join(' · ') }}</p>
      </article>
    </div>

    <div class="grid2">
      <article class="card">
        <header><h3>Konten Teratas</h3><small>Berdasarkan engagement rate</small></header>
        <ol v-if="data.top_posts?.length" class="posts">
          <li v-for="p in data.top_posts" :key="p.media_id">
            <img v-if="p.thumbnail_url" :src="p.thumbnail_url" alt="" loading="lazy"/><span v-else class="ph">{{ p.format_label }}</span>
            <div><b>{{ p.format_label }} · {{ fmtDate(p.posted_at) }}</b><p>{{ p.caption || 'Tanpa caption' }}</p><small>ER {{ fmt(p.engagement_rate, '%') }} · Jangkauan {{ fmt(p.reach) }} · {{ fmt(p.interactions) }} interaksi · {{ fmt(p.saved) }} disimpan</small></div>
            <a v-if="p.permalink" :href="p.permalink" target="_blank" rel="noopener noreferrer">Buka ↗</a>
          </li>
        </ol>
        <p v-else class="muted">Belum ada konten dengan data jangkauan.</p>
      </article>

      <article class="card">
        <header><h3>Perlu Evaluasi</h3><small>Engagement rate terendah</small></header>
        <ol v-if="data.bottom_posts?.length" class="posts">
          <li v-for="p in data.bottom_posts" :key="p.media_id">
            <img v-if="p.thumbnail_url" :src="p.thumbnail_url" alt="" loading="lazy"/><span v-else class="ph">{{ p.format_label }}</span>
            <div><b>{{ p.format_label }} · {{ fmtDate(p.posted_at) }}</b><p>{{ p.caption || 'Tanpa caption' }}</p><small>ER {{ fmt(p.engagement_rate, '%') }} · Jangkauan {{ fmt(p.reach) }}</small></div>
            <a v-if="p.permalink" :href="p.permalink" target="_blank" rel="noopener noreferrer">Buka ↗</a>
          </li>
        </ol>
        <p v-else class="muted">Dibutuhkan minimal 6 konten dengan data jangkauan.</p>
      </article>
    </div>

    <article class="card">
      <header><h3>Stories</h3><small>Direkam tiap jam selama Stories tayang (Meta hanya menyediakan data 24 jam)</small></header>
      <template v-if="data.stories?.count">
        <div class="mini">
          <div><span>Stories</span><b>{{ data.stories.count }}</b></div>
          <div><span>Per hari</span><b>{{ fmt(data.stories.per_day) }}</b></div>
          <div><span>Rata-rata jangkauan</span><b>{{ fmt(data.stories.avg_reach) }}</b></div>
          <div><span>Rata-rata balasan</span><b>{{ fmt(data.stories.avg_replies) }}</b></div>
          <div><span>Keluar (exit)</span><b :class="{ warn: (data.stories.exit_rate ?? 0) >= 15 }">{{ fmt(data.stories.exit_rate, '%') }}</b></div>
          <div><span>Tap maju</span><b>{{ fmt(data.stories.tap_forward_rate, '%') }}</b></div>
        </div>
        <div class="story-strip">
          <a v-for="st in data.stories.items" :key="st.media_id" :href="st.permalink || undefined" target="_blank" rel="noopener noreferrer" class="story">
            <img v-if="st.thumbnail_url" :src="st.thumbnail_url" alt="" loading="lazy"/><span v-else class="ph">Story</span>
            <small>{{ fmtDate(st.posted_at) }}</small><small>{{ fmt(st.reach) }} jangkauan · {{ fmt(st.exits) }} keluar</small>
          </a>
        </div>
        <p class="foot">Persentase dihitung terhadap total tayangan Stories. Tap maju tinggi wajar; exit tinggi berarti Stories kurang menahan perhatian.</p>
      </template>
      <p v-else class="muted">Belum ada Stories tercatat pada periode ini. Data mulai terkumpul otomatis setiap jam setelah Anda mengunggah Stories.</p>
    </article>

    <article v-if="data.captions?.length" class="card">
      <header><h3>Analisa Caption</h3><small>Engagement rate rata-rata per ciri caption · bandingkan grup dengan ≥3 konten</small></header>
      <div class="caps">
        <div v-for="c in data.captions" :key="c.dimension" class="cap">
          <b>{{ c.label }}</b>
          <div v-for="g in c.groups" :key="g.label" class="cap-row">
            <span>{{ g.label }} <em>({{ g.posts }})</em></span>
            <span class="cap-bar"><i :style="{ width: capWidth(g.avg_engagement_rate) }"></i></span>
            <span class="cap-val">{{ fmt(g.avg_engagement_rate, '%') }}</span>
          </div>
        </div>
      </div>
    </article>

    <div class="grid2">
      <article class="card">
        <header><h3>Performa Hashtag</h3><small>Dari caption konten di periode ini</small></header>
        <div v-if="data.hashtags?.length" class="table">
          <div class="row head h"><span>Hashtag</span><span>Konten</span><span>Jangkauan</span><span>ER</span></div>
          <div v-for="t in data.hashtags" :key="t.tag" class="row h"><b>{{ t.tag }}</b><span>{{ t.posts }}</span><span>{{ fmt(t.avg_reach) }}</span><span>{{ fmt(t.avg_engagement_rate, '%') }}</span></div>
        </div>
        <p v-else class="muted">Tidak ada hashtag pada konten periode ini.</p>
      </article>

      <article class="card">
        <header><h3>Respons Komunitas</h3><small>Dari Inbox (komentar & DM via webhook)</small></header>
        <div class="mini">
          <div><span>Interaksi masuk</span><b>{{ fmt(data.inbox?.total) }}</b></div>
          <div><span>Komentar / DM</span><b>{{ fmt(data.inbox?.comments) }} / {{ fmt(data.inbox?.messages) }}</b></div>
          <div><span>Belum dibalas</span><b :class="{ warn: (data.inbox?.unanswered ?? 0) > 0 }">{{ fmt(data.inbox?.unanswered) }}</b></div>
          <div><span>Tingkat respons</span><b>{{ fmt(data.inbox?.response_rate, '%') }}</b></div>
          <div><span>Rata-rata waktu balas</span><b>{{ data.inbox?.avg_response_minutes != null ? fmt(data.inbox.avg_response_minutes) + ' mnt' : '—' }}</b></div>
        </div>
      </article>
    </div>

    <article class="card">
      <header><h3>Semua Rekomendasi</h3></header>
      <ul class="recs"><li v-for="(r,i) in data.recommendations" :key="i" :class="r.priority"><b>{{ r.title }}</b><p>{{ r.detail }}</p></li></ul>
    </article>
  </template>
</section>
</template>

<style scoped>
.ip{display:grid;gap:14px;color:#f7f2ed;margin-bottom:20px}
.state{padding:25px;border:1px dashed #61472e;border-radius:12px;color:#c9b9a8;font-size:13px}.state.error{color:#ffb3ad}
.card{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;min-width:0}
.card>header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.card h3{margin:0;font-size:15px}.card>header small{color:#9c8e80;font-size:11px}
.card>header p{margin:4px 0 0;color:#a99b8d;font-size:12px;max-width:640px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:14px}
.primary{font:inherit;cursor:pointer;background:#ff922b;color:#21150b;font-weight:800;border:0;padding:10px 14px;border-radius:9px;font-size:12px}.primary:disabled{opacity:.5;cursor:not-allowed}
.note{margin:0 0 10px;padding:10px 12px;border-radius:9px;background:#2a1f14;border:1px solid #60442b;color:#f1d3b3;font-size:12px}.note.error{background:#2b151a;border-color:#7a3842;color:#ffd8de}
.muted{color:#9c8e80;font-size:12px;margin:0}
.foot{margin:10px 0 0;color:#9c8e80;font-size:11px}.foot.strong{color:#f1d3b3}
.ai-history{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.ai-history button{font:inherit;cursor:pointer;background:#251c15;border:1px solid #4a3626;color:#d9c6b3;padding:5px 9px;border-radius:999px;font-size:11px}
.ai-history button.on{border-color:#ff922b;color:#ffcf9e}
.md{font-size:13px;line-height:1.6;color:#e9dfd4}
.md :deep(h4){margin:14px 0 6px;color:#ffb06b;font-size:14px}
.md :deep(ul),.md :deep(ol){margin:4px 0;padding-left:20px}
.md :deep(p){margin:6px 0}
.table{display:grid;border:1px solid #3a2c20;border-radius:10px;overflow:hidden}
.row{display:grid;grid-template-columns:1.3fr .7fr 1fr 1fr .8fr;gap:8px;padding:10px 12px;border-bottom:1px solid #2f251c;font-size:12px}
.row.h{grid-template-columns:1.6fr .7fr 1fr .8fr}
.row:last-child{border-bottom:0}.row.head{background:#251c15;color:#bba995;font-weight:700}
.heat{display:grid;grid-template-columns:34px repeat(8,minmax(0,1fr));gap:3px;align-items:center}
.hl{font-size:10px;color:#9c8e80;text-align:center}.dl{font-size:11px;color:#bba995}
.cell{aspect-ratio:1.6;border-radius:4px;background:#221a14}
.cell.filled{cursor:pointer;outline-offset:1px}.cell.filled:hover,.cell.filled:focus{outline:2px solid #f7f2ed}
.posts{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.posts li{display:grid;grid-template-columns:56px 1fr auto;gap:10px;align-items:center}
.posts img,.ph{width:56px;height:56px;border-radius:8px;object-fit:cover;background:#2a2018;display:grid;place-items:center;font-size:10px;color:#bba995}
.posts b{font-size:12px}.posts p{margin:3px 0;color:#c9b9a8;font-size:12px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.posts small{color:#9c8e80;font-size:11px}.posts a{color:#ff9a35;font-size:12px;text-decoration:none;white-space:nowrap}
.mini{display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:10px}
.mini div{display:grid;gap:4px;padding:12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20}
.mini span{color:#bba995;font-size:11px}.mini b{font-size:18px}.mini b.warn{color:#f8c77e}
.recs{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.recs li{padding:11px 12px;border-radius:10px;background:#221a14;border-left:3px solid #6b5440}
.recs li.high{border-left-color:#ff8b82}.recs li.medium{border-left-color:#f8c77e}
.recs b{font-size:13px}.recs p{margin:4px 0 0;color:#c9b9a8;font-size:12px;line-height:1.5}
.story-strip{display:flex;gap:10px;overflow-x:auto;margin-top:12px;padding-bottom:4px}.story{flex:none;width:96px;display:grid;gap:3px;text-decoration:none;color:#c9b9a8}.story img,.story .ph{width:96px;height:150px;border-radius:9px;object-fit:cover;background:#2a2018;display:grid;place-items:center;font-size:11px}.story small{font-size:10px;color:#9c8e80}
.caps{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px}
.cap{display:grid;gap:7px;padding:12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20}.cap>b{font-size:12px;color:#ffb06b}
.cap-row{display:grid;grid-template-columns:minmax(0,1.4fr) 1fr auto;gap:8px;align-items:center;font-size:12px}.cap-row em{font-style:normal;color:#9c8e80}
.cap-bar{height:6px;border-radius:3px;background:#2f251c;overflow:hidden}.cap-bar i{display:block;height:100%;background:#ff922b;border-radius:3px}
.cap-val{min-width:46px;text-align:right}
@media (max-width:640px){.row{grid-template-columns:1.2fr .6fr 1fr 1fr .8fr;font-size:11px;padding:9px}.posts li{grid-template-columns:48px 1fr}.posts a{grid-column:2}}
</style>

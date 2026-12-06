<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { CheckCheck, Search, Send, RefreshCw, MessageCircle, Instagram } from 'lucide-vue-next'
import { commandCenterApi, type InboxItem, type InboxThread, type InboxNote, type WorkspaceMember } from './lib/api'
import { analyticsApi, errorReason, reasonText } from './lib/analytics'
import InboxSyncBar from './InboxSyncBar.vue'

const props = defineProps<{ workspaceId: number | null; platform: string; lockType?: 'comment' | 'dm' }>()
const items = ref<InboxItem[]>([])
const threads = ref<InboxThread[]>([])
const threadMessages = ref<InboxItem[]>([])
const members = ref<WorkspaceMember[]>([])
const notes = ref<InboxNote[]>([])
const noteDraft = ref('')
const operatorStats = ref<Array<{ user_id: number | null; name: string; total: number; resolved: number }>>([])
const inboxSummary = ref({ total: 0, unread: 0, unread_comments: 0, unread_dms: 0, open: 0, pending: 0, resolved: 0, urgent: 0, unassigned: 0, awaiting_reply: 0, awaiting_reply_comments: 0, awaiting_reply_dms: 0, dm_window_closing: 0 })
const showThreads = ref(props.lockType === 'dm')
const selectedThread = ref<InboxThread | null>(null)
const selectedId = ref<number | null>(null)
const page = ref(1)
const lastPage = ref(1)
const filter = ref<'all'|'comment'|'dm'|'unread'|'awaiting'>(props.lockType ?? 'all')
const search = ref('')
const reply = ref('')
const busy = ref(false)
const sendingReply = ref(false)
const error = ref('')
const notice = ref('')
const lastSyncedAt = ref<Date | null>(null)
let refreshTimer: ReturnType<typeof setInterval> | undefined
const active = computed(() => items.value.find(item => item.id === selectedId.value) ?? items.value[0] ?? null)
const visible = computed(() => items.value.filter(item => {
  const matchesType = filter.value === 'all' || filter.value === 'unread' || filter.value === 'awaiting' || item.type === filter.value
  const matchesUnread = filter.value !== 'unread' || !item.is_read
  const q = search.value.trim().toLowerCase()
  return matchesType && matchesUnread && (!q || [item.sender_username, item.body].filter(Boolean).join(' ').toLowerCase().includes(q))
}))
const unreadCount = computed(() => inboxSummary.value.unread)
const commentCount = computed(() => inboxSummary.value.unread_comments)
const dmCount = computed(() => inboxSummary.value.unread_dms)

async function loadManagementData() {
  if (!props.workspaceId) return
  try {
    const [memberResult, statsResult] = await Promise.all([commandCenterApi.inboxMembers(props.workspaceId), commandCenterApi.inboxStats(props.workspaceId, props.lockType)])
    members.value = memberResult.data
    inboxSummary.value = statsResult.data.summary
    operatorStats.value = statsResult.data.operators
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat data operator.' }
}
async function loadNotes(itemId: number) {
  if (!props.workspaceId) return
  try { notes.value = (await commandCenterApi.inboxNotes(itemId, props.workspaceId)).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat catatan internal.' }
}
async function saveManagement(field: 'assigned_to' | 'priority' | 'workflow_status', value: number | null | string) {
  if (!active.value || !props.workspaceId) return
  try {
    const result = await commandCenterApi.updateInboxManagement(active.value.id, props.workspaceId, { [field]: value } as { assigned_to?: number | null; priority?: string; workflow_status?: string })
    Object.assign(active.value, result.data)
    await loadManagementData()
    notice.value = 'Pengaturan percakapan berhasil disimpan.'
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menyimpan pengaturan percakapan.' }
}
async function toggleNoReply() {
  if (!active.value) return
  const next = active.value.workflow_status === 'no_reply' ? 'open' : 'no_reply'
  await saveManagement('workflow_status', next)
  if (filter.value === 'awaiting') void load()
}
async function addNote() {
  if (!active.value || !props.workspaceId || !noteDraft.value.trim()) return
  try {
    const result = await commandCenterApi.addInboxNote(active.value.id, props.workspaceId, noteDraft.value.trim())
    notes.value.push(result.data); noteDraft.value = ''
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menyimpan catatan internal.' }
}
async function loadThreads() {
  if (!props.workspaceId) return
  try {
    const result = await commandCenterApi.inboxThreads(props.workspaceId)
    threads.value = result.data
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat percakapan DM.' }
}
async function openThread(thread: InboxThread) {
  if (!props.workspaceId) return
  selectedThread.value = thread
  showThreads.value = true
  try {
    const result = await commandCenterApi.inboxThreadMessages(props.workspaceId, thread.channel_account_id, thread.sender_id)
    threadMessages.value = [...result.data].reverse()
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat riwayat percakapan.' }
}
async function load(silent = false) {
  if (!props.workspaceId) { items.value = []; selectedId.value = null; page.value = 1; lastPage.value = 1; return }
  if (busy.value) return
  busy.value = true
  if (!silent) error.value = ''
  try {
    // 'Belum dibalas' is queried on the server so items beyond the first page are included.
    const result = await commandCenterApi.inbox(props.workspaceId, { per_page: 30, page: page.value, ...(filter.value === 'awaiting' ? { awaiting_reply: 1 } : {}), ...(props.lockType ? { type: props.lockType } : {}) })
    items.value = result.data
    page.value = result.current_page
    lastPage.value = result.last_page
    lastSyncedAt.value = new Date()
    await Promise.all([loadThreads(), loadManagementData()])
    if (!items.value.some(item => item.id === selectedId.value)) selectedId.value = items.value[0]?.id ?? null
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat inbox.' }
  finally { busy.value = false }
}
async function changePage(next: number) { if (next < 1 || next > lastPage.value || busy.value) return; page.value = next; await load() }
async function select(item: InboxItem) {
  selectedId.value = item.id
  if (!item.is_read) {
    try { await commandCenterApi.markInboxRead(item.id); item.is_read = true; await loadManagementData() }
    catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menandai pesan.' }
  }
}
async function markAllRead() {
  for (const item of items.value.filter(row => !row.is_read)) {
    try { await commandCenterApi.markInboxRead(item.id); item.is_read = true }
    catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memperbarui status baca.'; break }
  }
  await loadManagementData()
}
async function sendReply() {
  if (!active.value || !reply.value.trim() || sendingReply.value) return
  sendingReply.value = true; error.value = ''; notice.value = ''
  try {
    await commandCenterApi.sendInboxReply(active.value.id, reply.value.trim())
    active.value.status = 'answered'
    notice.value = 'Balasan berhasil dikirim ke API Instagram.'
    reply.value = ''
    await load()
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Balasan gagal dikirim.' }
  finally { sendingReply.value = false }
}
watch(() => props.workspaceId, () => { members.value = []; notes.value = []; operatorStats.value = []; inboxSummary.value = { total: 0, unread: 0, unread_comments: 0, unread_dms: 0, open: 0, pending: 0, resolved: 0, urgent: 0, unassigned: 0, awaiting_reply: 0, awaiting_reply_comments: 0, awaiting_reply_dms: 0, dm_window_closing: 0 }; void load(); void loadManagementData() })
// AI reply suggestions: fill the reply box only; sending always needs a click.
const suggestions = ref<Array<{ tone: string; text: string }>>([])
const suggestNote = ref('')
const suggestNeedsHuman = ref(false)
const suggesting = ref(false)
async function suggest() {
  if (!active.value || suggesting.value) return
  const itemId = active.value.id
  suggesting.value = true; suggestions.value = []; suggestNote.value = ''; suggestNeedsHuman.value = false
  try {
    const r = (await analyticsApi.suggestReply(itemId)).data
    if (active.value?.id !== itemId) return
    suggestions.value = r.suggestions; suggestNote.value = r.note; suggestNeedsHuman.value = r.needs_human
  } catch (cause) { suggestNote.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Gagal membuat saran balasan.') }
  finally { suggesting.value = false }
}
watch(filter, (next, prev) => { if (next === 'awaiting' || prev === 'awaiting') { page.value = 1; void load() } })
// How long an item has been waiting for a reply; DMs must be answered within Meta's 24h window.
function waiting(item: InboxItem): { text: string; urgent: boolean } | null {
  if (item.status !== 'unanswered' || !item.occurred_at) return null
  const hours = (Date.now() - new Date(item.occurred_at).getTime()) / 3_600_000
  const text = hours < 1 ? `menunggu ${Math.max(1, Math.round(hours * 60))} mnt` : hours < 48 ? `menunggu ${Math.floor(hours)} jam` : `menunggu ${Math.floor(hours / 24)} hari`
  if (item.type === 'dm' && hours >= 24) return { text: text + ' · lewat batas 24 jam DM', urgent: true }
  if (item.type === 'dm' && hours >= 18) return { text: text + ' · batas 24 jam hampir habis', urgent: true }
  return { text, urgent: hours >= 24 }
}
watch(() => active.value?.id, id => { suggestions.value = []; suggestNote.value = ''; suggestNeedsHuman.value = false; if (id) void loadNotes(id) })
onMounted(() => {
  void load()
  void loadManagementData()
  refreshTimer = setInterval(() => { if (document.visibilityState === 'visible') void load(true) }, 30000)
})
onUnmounted(() => { if (refreshTimer) clearInterval(refreshTimer) })
</script>

<template>
<section class="live-inbox">
  <InboxSyncBar :workspace-id="workspaceId" @imported="load(); loadThreads(); loadManagementData()"/>
  <div class="live-inbox-stats">
    <article class="awaiting-card" :class="{ on: filter==='awaiting' }" role="button" tabindex="0" @click="filter='awaiting'" @keyup.enter="filter='awaiting'"><span>Belum dibalas · klik untuk lihat</span><strong>{{ inboxSummary.awaiting_reply ?? 0 }}</strong><small v-if="!lockType">{{ inboxSummary.awaiting_reply_comments ?? 0 }} komentar · {{ inboxSummary.awaiting_reply_dms ?? 0 }} DM<template v-if="inboxSummary.dm_window_closing"> · <b>{{ inboxSummary.dm_window_closing }} DM hampir lewat 24 jam</b></template></small></article>
    <article><span>{{ lockType ? "Belum dibaca" : "Belum dibaca · seluruh workspace" }}</span><strong>{{ unreadCount }}</strong></article>
    <article v-if="!lockType"><span>Komentar belum dibaca</span><strong>{{ commentCount }}</strong></article>
    <article v-if="!lockType"><span>DM belum dibaca</span><strong>{{ dmCount }}</strong></article>
    <article><span>{{ lockType === "dm" ? "Pesan · periode" : lockType === "comment" ? "Komentar · periode" : "Total interaksi · periode" }}</span><strong>{{ inboxSummary.total }}</strong></article>
  </div>
  <div class="live-inbox-toolbar">
    <div v-if="lockType !== 'comment'" class="live-inbox-tabs"><button :class="{active:showThreads}" @click="showThreads=true; void loadThreads()">Percakapan DM</button><button :class="{active:!showThreads}" @click="showThreads=false">{{ lockType === 'dm' ? 'Semua pesan' : 'Semua interaksi' }}</button>
      <button :class="{active:filter==='awaiting'}" class="awaiting-filter" @click="filter='awaiting'">Belum dibalas <b v-if="inboxSummary.awaiting_reply">{{ inboxSummary.awaiting_reply }}</b></button>
      <button :class="{active:filter==='all'}" @click="filter='all'">Semua</button>
      <button v-if="!lockType" :class="{active:filter==='comment'}" @click="filter='comment'">Komentar</button>
      <button v-if="!lockType" :class="{active:filter==='dm'}" @click="filter='dm'">DM</button>
      <button :class="{active:filter==='unread'}" @click="filter='unread'">Belum dibaca</button>
    </div>
    <div class="live-inbox-actions"><span class="live-inbox-sync">Auto-refresh 30 detik · {{lastSyncedAt ? lastSyncedAt.toLocaleTimeString() : "menunggu"}}</span><button @click="markAllRead" :disabled="!unreadCount">Tandai semua dibaca</button><button @click="() => load()" :disabled="busy"><RefreshCw :size="15"/> Muat ulang</button></div>
  </div>
  <div v-if="!workspaceId" class="live-inbox-empty"><Instagram/> Masuk dan pilih workspace melalui menu Hubungkan Instagram untuk membuka inbox.</div>
  <div v-else class="live-inbox-grid">
    <aside class="live-inbox-list" v-if="showThreads"><button v-for="thread in threads" :key="thread.thread_id" class="live-inbox-row" :class="{chosen:selectedThread?.thread_id===thread.thread_id}" @click="openThread(thread)"><span class="live-inbox-avatar">{{(thread.sender_username || 'DM').slice(0,2).toUpperCase()}}</span><span class="live-inbox-copy"><b>{{thread.sender_username || 'Pengguna Instagram'}}</b><small>{{thread.latest_message?.body || 'Percakapan DM'}}</small><em>{{thread.message_count}} pesan · {{thread.unread_count}} belum dibaca</em></span></button><p v-if="!threads.length" class="live-inbox-empty">Belum ada percakapan DM tersimpan.</p></aside><aside class="live-inbox-list" v-else>
      <label class="live-inbox-search"><Search/><input v-model="search" placeholder="Cari pengirim atau pesan"/></label>
      <button v-for="item in visible" :key="item.id" class="live-inbox-row" :class="{chosen:active?.id===item.id,unread:!item.is_read}" @click="select(item)">
        <span class="live-inbox-avatar">{{(item.sender_username || item.type).slice(0,2).toUpperCase()}}</span>
        <span class="live-inbox-copy"><b>{{item.sender_username || 'Pengguna Instagram'}}</b><small>{{item.body || '(Pesan tanpa teks)'}}</small><em>{{item.type === 'dm' ? 'DM' : 'Komentar'}} · {{item.occurred_at ? new Date(item.occurred_at).toLocaleString('id-ID') : 'Waktu tidak tersedia'}}</em><em v-if="waiting(item)" class="waiting" :class="{ urgent: waiting(item)!.urgent }">⏱ {{ waiting(item)!.text }}</em></span>
        <i v-if="!item.is_read"></i>
      </button>
      <p v-if="!visible.length" class="live-inbox-empty">{{busy?'Memuat data...':(filter==='awaiting'?'Semua komentar & DM sudah dibalas. 🎉':'Belum ada interaksi untuk filter ini.')}}</p>
      <div v-if="lastPage>1" class="live-inbox-pagination"><button @click="changePage(page-1)" :disabled="page<=1||busy">Sebelumnya</button><span>Halaman {{page}} / {{lastPage}}</span><button @click="changePage(page+1)" :disabled="page>=lastPage||busy">Berikutnya</button></div>
    </aside>
    <article class="live-inbox-detail" v-if="showThreads && selectedThread"><header><b>{{selectedThread.sender_username || 'Percakapan Instagram'}}</b><span>{{selectedThread.message_count}} pesan · {{selectedThread.unread_count}} belum dibaca</span></header><div class="thread-history"><div v-for="message in threadMessages" :key="message.id" class="thread-bubble" :class="{outbound:message.context?.direction==='outbound'}"><p>{{message.body}}</p><small>{{message.context?.direction==='outbound'?'Anda':'Pengguna'}} · {{message.occurred_at ? new Date(message.occurred_at).toLocaleString('id-ID') : ''}}</small></div><p v-if="!threadMessages.length" class="live-inbox-empty">Belum ada riwayat pesan.</p></div></article><article class="live-inbox-detail" v-else-if="!showThreads && active">
      <header><b>{{active.sender_username || 'Pengguna Instagram'}}</b><span>{{active.type}} · {{active.status}}</span></header>
      <p class="live-inbox-message">{{active.body || '(Pesan tanpa teks)'}}</p>
      <div v-if="active.type==='comment'" class="inbox-post">
        <img v-if="active.post?.thumbnail_url" :src="active.post.thumbnail_url" alt="" loading="lazy"/>
        <div>
          <b>Komentar pada postingan</b>
          <p v-if="active.post">{{ (active.post.caption || '(tanpa caption)').slice(0, 160) }}</p>
          <p v-else class="muted">Postingan ini belum tersinkron ke aplikasi{{ active.context?.media_id ? ' (ID ' + active.context.media_id + ')' : '' }}.</p>
          <small v-if="active.post?.posted_at">Diposting {{ new Date(active.post.posted_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) }}</small>
          <a v-if="active.post?.permalink" :href="active.post.permalink" target="_blank" rel="noopener noreferrer">Buka postingan di Instagram ↗</a>
        </div>
      </div>
      <div class="no-reply-action">
        <button type="button" :class="{ on: active.workflow_status === 'no_reply' }" :disabled="busy" @click="toggleNoReply">
          {{ active.workflow_status === 'no_reply' ? '↺ Batalkan tanda tidak perlu dibalas' : '✓ Tandai tidak perlu dibalas' }}
        </button>
        <small>{{ active.workflow_status === 'no_reply' ? 'Tidak dihitung sebagai belum dibalas.' : 'Komentar ini tidak dihitung sebagai belum dibalas.' }}</small>
      </div>
      <section class="conversation-management">
        <h4>Penanganan percakapan</h4>
        <div class="management-fields">
          <label>Ditugaskan kepada
            <select :value="active.assigned_to ?? ''" @change="saveManagement('assigned_to', ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null)">
              <option value="">Belum ditugaskan</option><option v-for="member in members" :key="member.id" :value="member.id">{{member.name}} · {{member.role}}</option>
            </select>
          </label>
          <label>Prioritas
            <select :value="active.priority || 'normal'" @change="saveManagement('priority', ($event.target as HTMLSelectElement).value)">
              <option value="normal">Normal</option><option value="important">Penting</option><option value="urgent">Mendesak</option>
            </select>
          </label>
          <label>Status penanganan
            <select :value="active.workflow_status || 'open'" @change="saveManagement('workflow_status', ($event.target as HTMLSelectElement).value)">
              <option value="open">Open</option><option value="pending">Pending</option><option value="resolved">Resolved</option><option value="no_reply">Tidak perlu dibalas</option>
            </select>
          </label>
        </div>
        <div class="internal-notes"><b>Catatan internal (hanya tim)</b>
          <div v-for="note in notes" :key="note.id" class="internal-note"><p>{{note.body}}</p><small>{{note.user_name}} · {{new Date(note.created_at).toLocaleString('id-ID')}}</small></div>
          <p v-if="!notes.length" class="notes-empty">Belum ada catatan internal.</p>
          <textarea v-model="noteDraft" placeholder="Tulis catatan untuk operator lain..."></textarea>
          <button @click="addNote" :disabled="!noteDraft.trim()">Simpan catatan internal</button>
        </div>
        <div v-if="operatorStats.length" class="operator-performance"><b>Ringkasan operator</b><span v-for="operator in operatorStats" :key="operator.user_id ?? 'unassigned'">{{operator.name}}: {{operator.total}} ditangani · {{operator.resolved}} selesai</span></div>
      </section>
      <small v-if="active.context?.media_id">Media ID: {{active.context.media_id}}</small>
      <div class="ai-suggest">
        <button type="button" :disabled="suggesting" @click="suggest">{{ suggesting ? 'Menyusun saran…' : '✦ Saran balasan AI' }}</button>
        <p v-if="suggestNeedsHuman" class="ai-warn">Perlu ditangani manusia: {{ suggestNote }}</p>
        <p v-else-if="suggestNote && !suggestions.length" class="ai-warn">{{ suggestNote }}</p>
        <button v-for="(s, i) in suggestions" :key="i" type="button" class="ai-chip" @click="reply = s.text"><em>{{ s.tone }}</em>{{ s.text }}</button>
        <small v-if="suggestions.length">Klik saran untuk menyalin ke kotak balasan, edit bila perlu, lalu kirim.</small>
      </div>
      <div class="live-inbox-reply">
        <textarea v-model="reply" :placeholder="active.type==='comment'?'Balas komentar...':'Balas DM...'"/>
        <button @click="sendReply" :disabled="busy || sendingReply || !reply.trim()"><Send :size="16"/> {{sendingReply ? 'Mengirim…' : 'Kirim balasan'}}</button>
      </div>
    </article>
    <article v-else class="live-inbox-detail live-inbox-empty">{{showThreads ? 'Pilih percakapan untuk melihat riwayat DM.' : 'Pilih interaksi untuk melihat detail.'}}</article>
  </div>
  <p v-if="error" class="live-inbox-error">{{error}}</p><p v-if="notice" class="live-inbox-notice">{{notice}}</p>
  <p class="live-inbox-footnote">Data diambil dari database workspace. Balasan hanya akan terkirim jika akun Instagram sudah terhubung, izin Meta aktif, dan jendela pesan masih memenuhi kebijakan Instagram.</p>
</section>
</template>

<style scoped>
.live-inbox{color:#e8edf4}.live-inbox-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:18px 0}.live-inbox-stats article,.live-inbox-detail,.live-inbox-list{background:#111923;border:1px solid #293746;border-radius:14px}.live-inbox-stats article{padding:16px}.live-inbox-stats span,.live-inbox-row em,.live-inbox-footnote{display:block;color:#93a2b4;font-size:12px}.live-inbox-stats strong{display:block;font-size:26px;margin-top:8px}.live-inbox-sync{align-self:center;color:#93a2b4;font-size:11px}.live-inbox-toolbar{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}.live-inbox-tabs,.live-inbox-actions{display:flex;gap:8px;flex-wrap:wrap}.live-inbox button{border:1px solid #354657;background:#172330;color:#dce5ef;border-radius:8px;padding:9px 12px;cursor:pointer;display:inline-flex;align-items:center;gap:7px}.live-inbox button:disabled{opacity:.45;cursor:not-allowed}.live-inbox-tabs button.active{border-color:#ff922e;color:#ffb56e;background:#ff922e16}.live-inbox-grid{display:grid;grid-template-columns:minmax(280px, .9fr) minmax(300px,1.1fr);gap:14px;min-height:460px}.live-inbox-list{padding:12px;overflow:auto;max-height:650px}.live-inbox-search{display:flex;align-items:center;gap:8px;padding:10px;border:1px solid #344252;border-radius:9px;margin-bottom:10px}.live-inbox-search input{background:none;border:0;outline:0;color:white;width:100%}.live-inbox-row{width:100%;display:flex!important;text-align:left;align-items:center;margin:4px 0;padding:11px!important;border-color:transparent!important;background:transparent!important}.live-inbox-row.chosen{background:#ff922e15!important;border-color:#ff922e55!important}.live-inbox-row.unread .live-inbox-copy b{color:#fff}.live-inbox-avatar{flex:0 0 38px;width:38px;height:38px;border-radius:50%;display:grid;place-items:center;background:#26394c;color:#ffb56e;font-size:12px}.live-inbox-copy{min-width:0;flex:1}.live-inbox-copy b,.live-inbox-copy small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.live-inbox-copy small{font-size:12px;color:#aab7c6;margin:4px 0}.live-inbox-row>i{width:7px;height:7px;border-radius:50%;background:#ff9b3d}.live-inbox-detail{padding:20px}.live-inbox-detail header{display:flex;justify-content:space-between;gap:10px;border-bottom:1px solid #293746;padding-bottom:14px}.live-inbox-detail header span,.live-inbox-detail>small{font-size:12px;color:#96a6b8}.thread-history{display:flex;flex-direction:column;gap:10px;max-height:470px;overflow:auto;padding:16px 0}.thread-bubble{align-self:flex-start;max-width:85%;padding:10px 13px;border-radius:12px;background:#1a2735}.thread-bubble.outbound{align-self:flex-end;background:#49301d}.thread-bubble p{margin:0;white-space:pre-wrap;line-height:1.5}.thread-bubble small{display:block;color:#aab7c6;font-size:10px;margin-top:6px}.conversation-management{margin:18px 0;padding:15px;background:#0d1620;border:1px solid #293746;border-radius:12px}.conversation-management h4{margin:0 0 12px}.management-fields{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.management-fields label{display:grid;gap:6px;color:#aab7c6;font-size:12px}.management-fields select,.internal-notes textarea{width:100%;background:#111923;border:1px solid #344252;border-radius:8px;color:#fff;padding:9px}.internal-notes{display:grid;gap:9px;margin-top:18px}.internal-note{padding:10px;background:#172330;border-radius:8px}.internal-note p{margin:0 0 5px;white-space:pre-wrap}.internal-note small,.notes-empty,.operator-performance{color:#9aabba;font-size:11px}.internal-notes textarea{min-height:75px}.internal-notes button{justify-self:end}.operator-performance{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}.operator-performance b{width:100%;color:#dce5ef}.live-inbox-message{padding:18px;background:#1a2735;border-radius:12px;line-height:1.6;white-space:pre-wrap}.live-inbox-reply{margin-top:24px;display:grid;gap:10px}.live-inbox-reply textarea{min-height:110px;resize:vertical;background:#0b1119;border:1px solid #344252;border-radius:9px;color:#fff;padding:12px}.live-inbox-reply button{justify-self:end;background:#ff922e;color:#1a120a;border:0;font-weight:700}.live-inbox-empty{padding:35px;text-align:center;color:#9aabba;display:grid;place-items:center;gap:10px}.live-inbox-pagination{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 2px;font-size:11px;color:#9aabba}.live-inbox-pagination button{padding:6px 9px;font-size:11px}.live-inbox-error{color:#ff9aa6}.live-inbox-notice{color:#8ee5bb}.live-inbox-footnote{margin-top:14px;line-height:1.6}@media(max-width:760px){.management-fields{grid-template-columns:1fr}.live-inbox-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.live-inbox-grid{grid-template-columns:1fr}.live-inbox-list{max-height:380px}}
.ai-suggest{display:grid;gap:6px;margin:10px 0}.ai-suggest>button:first-child{justify-self:start;background:#16202b;border:1px solid #ff922b;color:#ffcf9e;padding:7px 11px;border-radius:8px;font:inherit;font-size:12px;font-weight:700;cursor:pointer}.ai-suggest>button:first-child:disabled{opacity:.6}
.ai-chip{display:grid;gap:3px;text-align:left;background:#111923;border:1px solid #293746;color:#e8edf4;padding:9px 11px;border-radius:9px;font:inherit;font-size:12px;cursor:pointer}.ai-chip:hover{border-color:#ff922b}.ai-chip em{font-style:normal;color:#ff9a35;font-size:10px;text-transform:uppercase;letter-spacing:.5px}
.ai-warn{margin:0;padding:8px 10px;border-radius:8px;background:#2b1f14;color:#f8c77e;font-size:12px}.ai-suggest small{color:#8796a8;font-size:11px}
.live-inbox-stats{grid-template-columns:repeat(5,minmax(0,1fr))!important}
.inbox-post{display:flex;gap:12px;align-items:flex-start;margin:10px 0;padding:10px;border:1px solid #3a2c20;border-radius:10px;background:#1b1510}
.inbox-post img{width:64px;height:64px;object-fit:cover;border-radius:8px;flex:none}
.inbox-post div{display:grid;gap:4px;font-size:12px}.inbox-post p{margin:0;color:#e6d8c8}.inbox-post small{color:#9c8e80}
.inbox-post a{color:#ffcf9e;text-decoration:none}.inbox-post a:hover{text-decoration:underline}
.no-reply-action{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:8px 0}.no-reply-action small{color:#9c8e80;font-size:11px}
.no-reply-action button{background:#251c15;border:1px solid #60442b;color:#f8e9da;border-radius:8px;padding:8px 12px;font:inherit;font-size:12px;cursor:pointer}
.no-reply-action button.on{background:#163626;border-color:#2c6b4a;color:#8be3b0}
.no-reply-action button:disabled{opacity:.5;cursor:not-allowed}
.awaiting-card{cursor:pointer;border-color:#7a4a1d!important;background:#1d150d!important}.awaiting-card.on{border-color:#ff922b!important}
.awaiting-card strong{color:#ffb06b}.awaiting-card small{display:block;margin-top:6px;color:#b9c6d6;font-size:11px}.awaiting-card small b{color:#ff8b82}
.awaiting-filter b{margin-left:6px;padding:1px 7px;border-radius:999px;background:#ff922b;color:#21150b;font-size:11px}
.waiting{color:#f8c77e!important;font-style:normal}.waiting.urgent{color:#ff8b82!important;font-weight:700}
@media (max-width:900px){.live-inbox-stats{grid-template-columns:repeat(2,minmax(0,1fr))!important}.awaiting-card{grid-column:1/-1}}
</style>
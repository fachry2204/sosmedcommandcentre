<script setup lang="ts">
import { ref, watch } from 'vue'
import { onUnmounted } from 'vue'
import { ApiError, request, type ApiEnvelope } from './lib/api'
import { errorReason, reasonText } from './lib/analytics'

type Diagnostics = {
  webhook_configured: boolean
  webhook_url: string
  accounts: Array<{ id: number; username: string | null; status: string; permissions_known: boolean; missing_permissions: string[]; webhook_events_7d: number; last_webhook_at: string | null; inbox_items: number; last_backfill: { ran_at?: string; started_at?: string; finished?: boolean; failed?: boolean; comments?: number; messages?: number; errors?: Record<string, string> } | null }>
}

const props = defineProps<{ workspaceId: number | null }>()
const emit = defineEmits<{ (e: 'imported'): void }>()
const busy = ref(false)
const message = ref('')
const error = ref('')
const diag = ref<Diagnostics | null>(null)
const open = ref(false)

// Opening the Inbox imports automatically when the last import is older than 10 minutes.
const AUTO_IMPORT_AFTER_MS = 10 * 60_000
let autoTried = false
async function loadDiagnostics() {
  if (!props.workspaceId) { diag.value = null; return }
  try {
    diag.value = (await request<ApiEnvelope<Diagnostics>>(`/inbox/diagnostics?workspace_id=${props.workspaceId}`)).data
    const connected = diag.value.accounts.filter(a => a.status === 'connected')
    const stale = connected.some(a => !a.last_backfill?.ran_at || Date.now() - new Date(a.last_backfill.ran_at).getTime() > AUTO_IMPORT_AFTER_MS)
    if (!autoTried && connected.length && stale) { autoTried = true; void importNow(true) }
    // Open the checklist automatically when something needs attention.
    open.value = !!diag.value && (diag.value.accounts.every(a => a.inbox_items === 0) || !diag.value.webhook_configured)
  } catch { diag.value = null }
}
async function importNow(silent = false) {
  if (!props.workspaceId || busy.value) return
  busy.value = true; if (!silent) { message.value = ''; error.value = '' }
  try {
    const r = (await request<ApiEnvelope<{ comments: number; messages: number; errors: Record<string, string> }>>('/inbox/backfill', { method: 'POST', body: JSON.stringify({ workspace_id: props.workspaceId }) })).data
    const gaps = Object.entries(r.errors).map(([k, v]) => `${k === 'messages' ? 'DM' : 'komentar'}: ${reasonText(v)}`)
    if (!silent || r.comments || r.messages) message.value = `${r.comments} komentar dan ${r.messages} DM baru diambil${silent ? ' otomatis' : ''}.` + (gaps.length ? ' Sebagian gagal — ' + gaps.join(' · ') : '')
    if (r.comments || r.messages || !silent) emit('imported')
  } catch (cause) {
    if (cause instanceof ApiError && cause.status === 409) { message.value = 'Sinkronisasi sedang berjalan… hasilnya akan muncul otomatis.'; startPolling() }
    else if (!silent) error.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Gagal mengambil data dari Instagram.')
  }
  finally { busy.value = false; void loadDiagnostics() }
}
// While another import runs (e.g. the automatic one), poll until it finishes.
let poll: number | undefined
function startPolling() {
  window.clearInterval(poll)
  let tries = 0
  poll = window.setInterval(async () => {
    tries++
    await loadDiagnostics()
    const running = diag.value?.accounts.some(a => a.last_backfill?.finished === false)
    if (!running || tries > 30) {
      window.clearInterval(poll)
      if (!running) { message.value = 'Sinkronisasi selesai.'; emit('imported') }
    }
  }, 5000)
}
onUnmounted(() => window.clearInterval(poll))
const when = (iso?: string | null) => iso ? new Date(String(iso).replace(' ', 'T')).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'belum pernah'
watch(() => props.workspaceId, () => void loadDiagnostics(), { immediate: true })
</script>

<template>
<section class="isb">
  <div class="row">
    <button class="primary" :disabled="busy || !workspaceId" @click="importNow()">{{ busy ? 'Menyinkronkan dengan Instagram…' : '↻ Sinkronkan sekarang' }}</button>
    <small class="auto">Otomatis: real-time via webhook + sinkron tiap 15 menit.</small>
    <button class="link" @click="open=!open">{{ open ? 'Tutup pemeriksaan' : 'Inbox kosong? Periksa koneksi' }}</button>
  </div>
  <p v-if="message" class="ok">{{ message }}</p><p v-if="error" class="err">{{ error }}</p>
  <div v-if="open && diag" class="diag">
    <p class="intro">Komentar & DM <b>baru</b> masuk otomatis lewat webhook Meta. Selain itu sistem menyinkronkan otomatis setiap 15 menit dan saat Inbox dibuka, sehingga komentar/DM lama dan yang terlewat juga masuk.</p>
    <ul>
      <li :class="diag.webhook_configured ? 'ok' : 'bad'">{{ diag.webhook_configured ? '✓' : '✗' }} Webhook dikonfigurasi di server (META_WEBHOOK_VERIFY_TOKEN & META_APP_SECRET)</li>
      <li class="info">Callback URL di Meta App Dashboard → Webhooks → Instagram: <code>{{ diag.webhook_url }}</code>, subscribe field <code>comments</code> dan <code>messages</code>.</li>
    </ul>
    <article v-for="a in diag.accounts" :key="a.id">
      <b>@{{ a.username }}</b>
      <ul>
        <li :class="a.status === 'connected' ? 'ok' : 'bad'">{{ a.status === 'connected' ? '✓ Terhubung' : '✗ Terputus — hubungkan ulang akun' }}</li>
        <li v-if="!a.permissions_known" class="info">? Daftar izin belum diketahui — hubungkan ulang akun agar izin tercatat.</li>
        <li v-else :class="a.missing_permissions.length ? 'bad' : 'ok'">{{ a.missing_permissions.length ? '✗ Izin belum diberikan: ' + a.missing_permissions.join(', ') + ' — tambahkan di Login Configuration lalu hubungkan ulang.' : '✓ Izin komentar & pesan diberikan' }}</li>
        <li :class="a.webhook_events_7d ? 'ok' : 'bad'">{{ a.webhook_events_7d ? `✓ ${a.webhook_events_7d} event webhook diterima 7 hari terakhir` : '✗ Belum ada event webhook 7 hari terakhir' }} · terakhir {{ when(a.last_webhook_at) }}</li>
        <li v-if="a.last_backfill?.finished === false" class="info">⏳ Sinkronisasi sedang berjalan sejak {{ when(a.last_backfill.started_at) }}</li>
        <li v-else-if="a.last_backfill?.failed" class="bad">✗ Sinkronisasi terakhir gagal ({{ when(a.last_backfill.ran_at) }}) — Meta tidak dapat dihubungi atau token bermasalah.</li>
        <li class="info">Item di Inbox: {{ a.inbox_items }} · sinkron terakhir: {{ a.last_backfill?.ran_at ? when(a.last_backfill.ran_at) + ` (${a.last_backfill.comments ?? 0} komentar & ${a.last_backfill.messages ?? 0} DM baru)` : 'belum pernah selesai' }}</li>
        <li v-for="(reason, key) in (a.last_backfill?.finished ? a.last_backfill?.errors ?? {} : {})" :key="key" class="bad">✗ {{ key === 'messages' ? 'DM' : 'Komentar' }}: {{ reasonText(reason) }}</li>
      </ul>
    </article>
    <p class="hint">Jika app Meta masih mode <b>Development</b>, webhook hanya dikirim untuk akun yang punya peran di app (admin/developer/tester). Untuk akun lain, app harus <b>Live</b> dengan Advanced Access yang disetujui.</p>
  </div>
</section>
</template>

<style scoped>
.isb{display:grid;gap:8px;margin:14px 0 4px;padding:12px 14px;border:1px solid #293746;border-radius:12px;background:#111923;color:#e8edf4}
.row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
button{font:inherit;cursor:pointer;font-size:12px;border-radius:8px}
.primary{background:#ff922b;border:0;color:#21150b;font-weight:800;padding:9px 13px}.primary:disabled{opacity:.6}
.link{background:none;border:0;color:#8fb8ff;padding:0}
.auto{color:#8796a8;font-size:11px}
.ok{color:#8be3b0}.err,.bad{color:#ffb3ad}.info{color:#b9c6d6}
p{margin:0;font-size:12px}
.diag{display:grid;gap:10px;padding-top:6px;border-top:1px solid #23303d}
.diag ul{list-style:none;margin:4px 0 0;padding:0;display:grid;gap:4px;font-size:12px}
.diag article{padding:10px;border-radius:9px;background:#0d141c;border:1px solid #23303d}.diag article b{font-size:13px}
code{background:#0d141c;padding:1px 5px;border-radius:4px;font-size:11px;word-break:break-all}
.intro,.hint{color:#b9c6d6}
</style>

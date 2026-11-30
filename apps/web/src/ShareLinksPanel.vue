<script setup lang="ts">
import { ref, watch } from 'vue'
import { analyticsApi, type SharedReportLink } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const links = ref<SharedReportLink[]>([])
const busy = ref(false)
const error = ref('')
const newLink = ref('')
const copied = ref(false)
const form = ref({ label: '', range_days: 30, expires_in_days: 30 as number | '' })

const url = (token: string) => `${window.location.origin}/laporan/${token}`
async function load() {
  if (!props.workspaceId) { links.value = []; return }
  try { links.value = (await analyticsApi.sharedReports(props.workspaceId)).data } catch { links.value = [] }
}
async function create() {
  if (!props.workspaceId) return
  busy.value = true; error.value = ''; newLink.value = ''; copied.value = false
  try {
    const r = (await analyticsApi.createSharedReport(props.workspaceId, { label: form.value.label || undefined, range_days: form.value.range_days, expires_in_days: form.value.expires_in_days || undefined })).data
    newLink.value = url(r.token)
    form.value.label = ''
    await load()
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal membuat tautan.' }
  finally { busy.value = false }
}
async function copy() {
  try { await navigator.clipboard.writeText(newLink.value); copied.value = true } catch { copied.value = false }
}
async function revoke(link: SharedReportLink) {
  if (!confirm('Nonaktifkan tautan ini? Orang yang memegang tautan tidak bisa membukanya lagi.')) return
  busy.value = true
  try { await analyticsApi.revokeSharedReport(link.id); await load() } finally { busy.value = false }
}
const date = (iso: string | null) => iso ? new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '—'
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="sl">
  <header><div><span class="eyebrow">BAGIKAN TANPA LOGIN</span><h3>Tautan Laporan Publik</h3><p>Buat tautan baca-saja untuk klien atau manajemen. Isinya KPI, tren, format, konten teratas, dan rekomendasi, dan selalu memakai data terbaru. Isi Inbox/DM tidak pernah ditampilkan.</p></div></header>
  <form class="form" @submit.prevent="create">
    <label>Nama (opsional)<input v-model="form.label" maxlength="120" placeholder="mis. Laporan untuk label"/></label>
    <label>Periode<select v-model.number="form.range_days"><option :value="7">7 hari terakhir</option><option :value="30">30 hari terakhir</option><option :value="90">90 hari terakhir</option></select></label>
    <label>Berlaku<select v-model="form.expires_in_days"><option :value="7">7 hari</option><option :value="30">30 hari</option><option :value="90">90 hari</option><option value="">Sampai dinonaktifkan</option></select></label>
    <button class="primary" type="submit" :disabled="busy || !workspaceId">Buat tautan</button>
  </form>
  <div v-if="newLink" class="new">
    <p><b>Salin tautan sekarang.</b> Demi keamanan, tautan lengkap hanya ditampilkan sekali.</p>
    <div><input :value="newLink" readonly aria-label="Tautan laporan" @focus="($event.target as HTMLInputElement).select()"/><button class="primary" @click="copy">{{ copied ? 'Tersalin ✓' : 'Salin' }}</button></div>
  </div>
  <p v-if="error" class="err">{{ error }}</p>
  <ul v-if="links.length" class="links">
    <li v-for="l in links" :key="l.id" :class="{ off: !l.active }">
      <div><b>{{ l.label || 'Tanpa nama' }}</b><small>@{{ l.channel_account?.username }} · {{ l.range_days }} hari · kode {{ l.token_prefix }}… · dibuat {{ date(l.created_at) }}</small>
        <small>{{ l.active ? (l.expires_at ? 'Berlaku sampai ' + date(l.expires_at) : 'Berlaku sampai dinonaktifkan') : (l.revoked_at ? 'Dinonaktifkan' : 'Kedaluwarsa') }} · dilihat {{ l.view_count }}× {{ l.last_viewed_at ? '· terakhir ' + date(l.last_viewed_at) : '' }}</small></div>
      <button v-if="l.active" class="ghost" :disabled="busy" @click="revoke(l)">Nonaktifkan</button>
    </li>
  </ul>
</section>
</template>

<style scoped>
.sl{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:20px;display:grid;gap:12px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:4px 0;font-size:15px}header p{margin:0;color:#a99b8d;font-size:12px;max-width:720px}
.form{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end}
label{display:grid;gap:5px;font-size:11px;color:#bba995}
input,select{background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:9px 10px;border-radius:8px;font:inherit;font-size:13px;min-width:0}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px}
.primary{background:#ff922b;color:#21150b;font-weight:800;border:0;padding:9px 13px}.primary:disabled{opacity:.5}
.ghost{background:none;border:1px solid #60442b;color:#f8e9da;padding:6px 10px}
.new{padding:12px;border-radius:10px;background:#163626;border:1px solid #2c6b4a}.new p{margin:0 0 8px;font-size:12px;color:#c8ffe6}.new div{display:flex;gap:8px}.new input{flex:1}
.err{color:#ffb3ad;font-size:12px;margin:0}
.links{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.links li{display:flex;justify-content:space-between;gap:10px;align-items:center;padding:11px 12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20}
.links li.off{opacity:.55}.links div{display:grid;gap:3px}.links b{font-size:13px}.links small{color:#9c8e80;font-size:11px}
</style>

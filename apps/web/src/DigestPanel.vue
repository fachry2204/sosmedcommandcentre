<script setup lang="ts">
import { ref, watch } from 'vue'
import { analyticsApi, type DigestSettings } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const settings = ref<DigestSettings | null>(null)
const emails = ref('')
const chatId = ref('')
const enabled = ref(false)
const busy = ref(false)
const message = ref('')
const error = ref('')

async function load() {
  if (!props.workspaceId) { settings.value = null; return }
  try {
    const s = (await analyticsApi.digest(props.workspaceId)).data
    settings.value = s; enabled.value = s.enabled; emails.value = s.emails.join(', '); chatId.value = s.telegram_chat_id ?? ''
  } catch { settings.value = null }
}
async function save() {
  if (!props.workspaceId) return
  busy.value = true; error.value = ''; message.value = ''
  try {
    const list = emails.value.split(/[\s,;]+/).map(e => e.trim()).filter(Boolean)
    settings.value = (await analyticsApi.saveDigest(props.workspaceId, { enabled: enabled.value, emails: list, telegram_chat_id: chatId.value.trim() || null })).data
    message.value = enabled.value ? 'Tersimpan. Laporan dikirim setiap Senin pagi.' : 'Tersimpan. Pengiriman otomatis nonaktif.'
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menyimpan.' }
  finally { busy.value = false }
}
async function test() {
  if (!props.workspaceId) return
  busy.value = true; error.value = ''; message.value = ''
  try {
    const r = (await analyticsApi.testDigest(props.workspaceId)).data
    const part = (label: string, v: boolean | null) => v === null ? '' : `${label}: ${v ? 'terkirim' : 'gagal'}`
    // With no SMTP configured the server only writes the email to its log.
    const email = r.email && settings.value && !settings.value.email_configured ? 'Email: hanya dicatat di log server (SMTP belum dikonfigurasi)' : part('Email', r.email)
    message.value = [email, part('Telegram', r.telegram)].filter(Boolean).join(' · ')
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengirim tes.' }
  finally { busy.value = false }
}
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="dg">
  <header><span class="eyebrow">OTOMATIS SETIAP SENIN</span><h3>Laporan Mingguan</h3><p>Ringkasan 7 hari terakhir dibanding minggu sebelumnya: KPI, konten terbaik, interaksi belum dibalas, dan 3 rekomendasi teratas. Tidak memuat isi DM.</p></header>
  <form @submit.prevent="save">
    <label class="toggle"><input v-model="enabled" type="checkbox"/> Kirim otomatis setiap Senin pagi</label>
    <label>Email penerima (pisahkan dengan koma)<input v-model="emails" placeholder="manajer@contoh.com, tim@contoh.com"/>
      <small v-if="settings && !settings.email_configured" class="warn">Server belum dikonfigurasi untuk mengirim email (isi MAIL_* di .env).</small></label>
    <label>Chat ID Telegram<input v-model="chatId" placeholder="mis. -1001234567890 atau @namakanal"/>
      <small v-if="settings && !settings.telegram_configured" class="warn">Bot Telegram belum dikonfigurasi di server (isi TELEGRAM_BOT_TOKEN di .env).</small>
      <small v-else>Tambahkan bot ke grup/kanal, lalu isi chat ID-nya.</small></label>
    <div class="actions"><button class="primary" type="submit" :disabled="busy || !workspaceId">Simpan</button><button type="button" :disabled="busy || !workspaceId" @click="test">Kirim tes sekarang</button></div>
  </form>
  <p v-if="message" class="ok">{{ message }}</p><p v-if="error" class="err">{{ error }}</p>
</section>
</template>

<style scoped>
.dg{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:20px;display:grid;gap:12px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:4px 0;font-size:15px}header p{margin:0;color:#a99b8d;font-size:12px;max-width:720px}
form{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px;align-items:start}
label{display:grid;gap:5px;font-size:11px;color:#bba995}.toggle{grid-column:1/-1;display:flex;align-items:center;gap:8px;font-size:13px;color:#f7f2ed}
input:not([type=checkbox]){background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:9px 10px;border-radius:8px;font:inherit;font-size:13px;min-width:0}
small{color:#9c8e80;font-size:11px}small.warn{color:#f8c77e}
.actions{grid-column:1/-1;display:flex;gap:8px;flex-wrap:wrap}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px;background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:9px 13px}
.primary{background:#ff922b;border-color:#ff922b;color:#21150b;font-weight:800}button:disabled{opacity:.5}
.ok{margin:0;color:#8be3b0;font-size:12px}.err{margin:0;color:#ffb3ad;font-size:12px}
</style>

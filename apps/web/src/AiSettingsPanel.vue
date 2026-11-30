<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { request, type ApiEnvelope } from './lib/api'
import { errorReason, reasonText } from './lib/analytics'

type AiSettings = { provider: 'claude' | 'gemini'; model: string; has_key: boolean; key_hint: string | null; source: 'workspace' | 'server' | 'none'; active: boolean; updated_at: string | null; claude_models: string[]; can_manage: boolean }

const props = defineProps<{ workspaceId: number | null }>()
const s = ref<AiSettings | null>(null)
const provider = ref<'claude' | 'gemini'>('claude')
const model = ref('claude-opus-5-5')
const apiKey = ref('')
const busy = ref(false)
// Gemini models offered by Google for this key (free tier included).
const geminiModels = ref<Array<{ id: string; name: string; description: string | null }>>([])
const modelsLoading = ref(false)
const modelsError = ref('')
const manualModel = ref(false)
const message = ref('')
const error = ref('')

const claudeLabels: Record<string, string> = {
  'claude-opus-5-5': 'Claude Opus 5.5 — paling cerdas (default)',
  'claude-sonnet-5-5': 'Claude Sonnet 5.5 — seimbang, ±½ harga Opus',
  'claude-haiku-5-5': 'Claude Haiku 5.5 — paling hemat & cepat',
}
const providerChanged = computed(() => !!s.value?.has_key && s.value.provider !== provider.value)
const status = computed(() => {
  if (!s.value) return ''
  if (s.value.source === 'workspace') return `Aktif · ${s.value.provider === 'gemini' ? 'Gemini' : 'Claude'} · key ${s.value.key_hint ?? ''}`
  if (s.value.source === 'server') return 'Aktif memakai key bawaan server (Claude)'
  return 'Belum aktif — isi API key di bawah'
})

async function load() {
  if (!props.workspaceId) { s.value = null; return }
  try {
    s.value = (await request<ApiEnvelope<AiSettings>>(`/ai-settings?workspace_id=${props.workspaceId}`)).data
    provider.value = s.value.provider; model.value = s.value.model || (s.value.provider === 'claude' ? 'claude-opus-5-5' : '')
    if (s.value.can_manage && s.value.provider === 'gemini' && s.value.has_key) void loadGeminiModels()
  } catch { s.value = null }
}
function pickProvider(p: 'claude' | 'gemini') {
  provider.value = p
  model.value = p === 'claude' ? 'claude-opus-5-5' : (s.value?.provider === 'gemini' ? s.value.model : '')
  if (p === 'gemini' && s.value?.has_key && s.value.provider === 'gemini' && !geminiModels.value.length) void loadGeminiModels()
}
async function loadGeminiModels() {
  if (!props.workspaceId || provider.value !== 'gemini') return
  if (!apiKey.value.trim() && !(s.value?.has_key && s.value.provider === 'gemini')) { modelsError.value = 'Isi API key Gemini dulu untuk memuat daftar model.'; return }
  modelsLoading.value = true; modelsError.value = ''
  try {
    geminiModels.value = (await request<ApiEnvelope<{ models: Array<{ id: string; name: string; description: string | null }> }>>('/ai-settings/models', { method: 'POST', body: JSON.stringify({ workspace_id: props.workspaceId, api_key: apiKey.value.trim() || undefined }) })).data.models
    if (!geminiModels.value.length) modelsError.value = 'Tidak ada model teks yang tersedia untuk key ini.'
    else if (!model.value || !geminiModels.value.some(m => m.id === model.value)) {
      // Prefer a "flash" model (usually included in the free tier) when nothing valid is selected.
      if (!model.value) model.value = (geminiModels.value.find(m => /flash/i.test(m.id) && !/lite/i.test(m.id)) ?? geminiModels.value[0]).id
    }
    manualModel.value = false
  } catch (cause) { modelsError.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Gagal memuat daftar model.') }
  finally { modelsLoading.value = false }
}
async function save(clearKey = false) {
  if (!props.workspaceId) return
  busy.value = true; message.value = ''; error.value = ''
  try {
    s.value = (await request<ApiEnvelope<AiSettings>>('/ai-settings', { method: 'PUT', body: JSON.stringify({ workspace_id: props.workspaceId, provider: provider.value, model: model.value.trim(), api_key: apiKey.value.trim() || undefined, clear_key: clearKey || undefined }) })).data
    apiKey.value = ''
    message.value = clearKey ? 'API key dihapus.' : 'Tersimpan. Klik "Tes koneksi" untuk memastikan key dan model berfungsi.'
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menyimpan.' }
  finally { busy.value = false }
}
async function test() {
  if (!props.workspaceId) return
  busy.value = true; message.value = ''; error.value = ''
  try {
    const r = (await request<ApiEnvelope<{ ok: boolean; provider: string; model: string }>>('/ai-settings/test', { method: 'POST', body: JSON.stringify({ workspace_id: props.workspaceId }) })).data
    message.value = `Koneksi berhasil: ${r.provider === 'gemini' ? 'Gemini' : 'Claude'} (${r.model}).`
  } catch (cause) { error.value = reasonText(errorReason(cause), cause instanceof Error ? cause.message : 'Tes gagal.') }
  finally { busy.value = false }
}
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="ai">
  <header><h2>Asisten AI</h2><p>Dipakai untuk ringkasan insight, Suara Audiens, caption AI, dan saran balasan. Pengaturan berlaku per workspace.</p></header>
  <div v-if="s" class="status" :class="{ on: s.active }"><i></i>{{ status }}</div>

  <template v-if="s?.can_manage">
    <div class="providers" role="radiogroup" aria-label="Penyedia AI">
      <button type="button" role="radio" :aria-checked="provider==='claude'" :class="{ on: provider==='claude' }" @click="pickProvider('claude')"><b>Claude</b><small>Anthropic · console di platform.claude.com</small></button>
      <button type="button" role="radio" :aria-checked="provider==='gemini'" :class="{ on: provider==='gemini' }" @click="pickProvider('gemini')"><b>Gemini</b><small>Google · key dari Google AI Studio</small></button>
    </div>

    <label>Model
      <select v-if="provider==='claude'" v-model="model"><option v-for="m in s.claude_models" :key="m" :value="m">{{ claudeLabels[m] ?? m }}</option></select>
      <template v-else>
        <div class="model-row">
          <select v-if="geminiModels.length && !manualModel" v-model="model" aria-label="Model Gemini">
            <option v-if="model && !geminiModels.some(m => m.id === model)" :value="model">{{ model }} (tersimpan)</option>
            <option v-for="m in geminiModels" :key="m.id" :value="m.id">{{ m.name }} — {{ m.id }}</option>
          </select>
          <input v-else v-model="model" maxlength="100" placeholder="Klik 'Muat daftar model' atau ketik nama model" autocomplete="off"/>
          <button type="button" class="ghost" :disabled="modelsLoading" @click="loadGeminiModels">{{ modelsLoading ? 'Memuat…' : (geminiModels.length ? '↻ Muat ulang' : 'Muat daftar model') }}</button>
        </div>
        <small v-if="modelsError" class="warn">{{ modelsError }}</small>
        <small v-else-if="geminiModels.length">Daftar diambil langsung dari Google sesuai API key Anda. Untuk key gratis, model <b>Flash</b> biasanya paling aman dari batas kuota. <a href="#" @click.prevent="manualModel = !manualModel">{{ manualModel ? 'Pilih dari daftar' : 'Ketik manual' }}</a></small>
        <small v-else>Isi API key di bawah, lalu klik <b>Muat daftar model</b> untuk memilih dari model yang tersedia.</small>
      </template>
    </label>

    <label>API key {{ provider==='gemini' ? 'Gemini' : 'Claude' }}
      <input v-model="apiKey" type="password" autocomplete="new-password" :placeholder="s.has_key && !providerChanged ? `Tersimpan (${s.key_hint}) — kosongkan jika tidak ingin mengganti` : (provider==='gemini' ? 'AIza…' : 'sk-ant-…')"/>
      <small v-if="providerChanged" class="warn">Mengganti penyedia akan memakai key baru; key lama tidak dipakai lagi.</small>
      <small>Key disimpan terenkripsi di server dan tidak pernah ditampilkan kembali.</small>
    </label>

    <div class="actions">
      <button class="primary" :disabled="busy || !model.trim() || (!apiKey.trim() && (!s.has_key || providerChanged))" @click="save()">Simpan</button>
      <button class="ghost" :disabled="busy || !s.active" @click="test">Tes koneksi</button>
      <button v-if="s.has_key" class="danger" :disabled="busy" @click="save(true)">Hapus key</button>
    </div>
  </template>
  <p v-else-if="s" class="muted">Hanya pemilik workspace yang dapat mengubah penyedia AI dan API key.</p>

  <p v-if="message" class="ok">{{ message }}</p><p v-if="error" class="err">{{ error }}</p>
  <p class="muted">Biaya API ditagih langsung oleh penyedia (terpisah dari langganan Claude/Gemini Anda). Pasang batas pengeluaran di console penyedia. DM tidak pernah dikirim ke AI, dan nama pengguna dihapus.</p>
</section>
</template>

<style scoped>
.ai{display:grid;gap:14px;color:#f7f2ed}
header h2{margin:0;font-size:18px}header p{margin:4px 0 0;color:#a99b8d;font-size:13px}
.status{display:flex;align-items:center;gap:8px;font-size:13px;color:#ffb3ad}.status i{width:9px;height:9px;border-radius:50%;background:#ff6b6b}
.status.on{color:#8be3b0}.status.on i{background:#4cc98a}
.providers{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}
.providers button{display:grid;gap:3px;text-align:left;padding:13px 14px;border-radius:12px;background:#1b1713;border:1px solid #3a2c20;color:#f7f2ed;font:inherit;cursor:pointer}
.providers button.on{border-color:#ff922b;background:#21180f}.providers b{font-size:14px}.providers small{color:#9c8e80;font-size:11px}
label{display:grid;gap:6px;font-size:12px;color:#bba995;max-width:560px}
.model-row{display:flex;gap:8px}.model-row select,.model-row input{flex:1}
small a{color:#8fb8ff}
input,select{background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:10px 12px;border-radius:9px;font:inherit;font-size:13px;min-width:0}
small{color:#9c8e80;font-size:11px}small.warn{color:#f8c77e}code{font-size:11px}
.actions{display:flex;gap:8px;flex-wrap:wrap}
button.primary,button.ghost,button.danger{font:inherit;cursor:pointer;border-radius:8px;font-size:12px;padding:9px 13px;border:1px solid transparent}
.primary{background:#ff922b;color:#21150b;font-weight:800}.ghost{background:#251c15;border-color:#60442b!important;color:#f8e9da}.danger{background:#3a1a1e;border-color:#7a3842!important;color:#ffd8de}
button:disabled{opacity:.5;cursor:not-allowed}
.ok{margin:0;color:#8be3b0;font-size:12px}.err{margin:0;color:#ffb3ad;font-size:12px}.muted{margin:0;color:#9c8e80;font-size:12px}
</style>

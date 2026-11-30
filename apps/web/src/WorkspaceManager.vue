<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { request, commandCenterApi, type ApiEnvelope } from './lib/api'

type WorkspaceRow = { id: number; name: string; slug: string; role: string; created_at?: string; members_count?: number; accounts_count?: number }

const props = defineProps<{ workspaceId: number | null }>()
const emit = defineEmits<{ (e: 'workspace-change', id: number | null): void; (e: 'workspaces-changed'): void }>()
const workspaces = ref<WorkspaceRow[]>([])
const loading = ref(false)
const error = ref('')
const notice = ref('')
const newName = ref('')
const creating = ref(false)
const editingId = ref<number | null>(null)
const editName = ref('')
const deleting = ref<WorkspaceRow | null>(null)
const confirmName = ref('')
const busy = ref(false)

const roleLabel: Record<string, string> = { owner: 'Pemilik', admin: 'Admin', member: 'Anggota' }
const sorted = computed(() => [...workspaces.value].sort((a, b) => (a.id === props.workspaceId ? -1 : b.id === props.workspaceId ? 1 : a.name.localeCompare(b.name))))

async function load() {
  loading.value = true; error.value = ''
  try { workspaces.value = (await request<ApiEnvelope<WorkspaceRow[]>>('/workspaces')).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat workspace.' }
  finally { loading.value = false }
}
async function create() {
  const name = newName.value.trim(); if (name.length < 2) return
  creating.value = true; error.value = ''; notice.value = ''
  try {
    const created = (await commandCenterApi.createWorkspace(name)).data
    newName.value = ''; notice.value = `Workspace "${created.name}" dibuat.`
    await load(); emit('workspaces-changed')
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal membuat workspace.' }
  finally { creating.value = false }
}
function startEdit(w: WorkspaceRow) { editingId.value = w.id; editName.value = w.name }
async function saveEdit(w: WorkspaceRow) {
  const name = editName.value.trim(); if (name.length < 2) return
  busy.value = true; error.value = ''
  try {
    await request(`/workspaces/${w.id}`, { method: 'PATCH', body: JSON.stringify({ name }) })
    editingId.value = null; await load(); emit('workspaces-changed')
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengganti nama.' }
  finally { busy.value = false }
}
function askDelete(w: WorkspaceRow) { deleting.value = w; confirmName.value = '' }
async function confirmDelete() {
  const w = deleting.value; if (!w || confirmName.value.trim() !== w.name) return
  busy.value = true; error.value = ''
  try {
    await request(`/workspaces/${w.id}`, { method: 'DELETE', body: JSON.stringify({ confirm_name: confirmName.value.trim() }) })
    deleting.value = null; notice.value = `Workspace "${w.name}" telah dihapus.`
    await load()
    if (w.id === props.workspaceId) emit('workspace-change', workspaces.value[0]?.id ?? null)
    emit('workspaces-changed')
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menghapus workspace.' }
  finally { busy.value = false }
}
const date = (iso?: string) => iso ? new Date(iso.replace(' ', 'T')).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : ''
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="wm">
  <header><h2>Workspace</h2><p>Pisahkan setiap brand, bisnis, atau klien ke workspace sendiri. Masing-masing punya akun Instagram, inbox, analitik, dan pengaturan sendiri.</p></header>

  <form class="create" @submit.prevent="create">
    <input v-model="newName" maxlength="120" placeholder="Nama workspace baru, mis. Soundfresh.ID" aria-label="Nama workspace baru"/>
    <button class="primary" type="submit" :disabled="creating || newName.trim().length < 2">{{ creating ? 'Membuat…' : '+ Tambah workspace' }}</button>
  </form>
  <p v-if="notice" class="ok">{{ notice }}</p><p v-if="error" class="err">{{ error }}</p>
  <p v-if="loading && !workspaces.length" class="muted">Memuat…</p>
  <p v-else-if="!workspaces.length" class="muted">Belum ada workspace. Buat workspace pertama Anda di atas.</p>

  <ul class="list">
    <li v-for="w in sorted" :key="w.id" :class="{ active: w.id === workspaceId }">
      <div class="main">
        <template v-if="editingId === w.id">
          <input v-model="editName" maxlength="120" aria-label="Nama workspace" @keyup.enter="saveEdit(w)"/>
          <div class="actions"><button class="primary sm" :disabled="busy" @click="saveEdit(w)">Simpan</button><button class="ghost sm" @click="editingId=null">Batal</button></div>
        </template>
        <template v-else>
          <div class="title"><b>{{ w.name }}</b><span v-if="w.id === workspaceId" class="badge active">Aktif</span><span class="badge">{{ roleLabel[w.role] ?? w.role }}</span></div>
          <small>{{ w.accounts_count ?? 0 }} akun terhubung · {{ w.members_count ?? 1 }} anggota<template v-if="w.created_at"> · dibuat {{ date(w.created_at) }}</template></small>
        </template>
      </div>
      <div v-if="editingId !== w.id" class="actions">
        <button v-if="w.id !== workspaceId" class="primary sm" @click="emit('workspace-change', w.id)">Gunakan</button>
        <template v-if="w.role === 'owner'">
          <button class="ghost sm" @click="startEdit(w)">Ganti nama</button>
          <button class="danger sm" @click="askDelete(w)">Hapus</button>
        </template>
      </div>
    </li>
  </ul>

  <div v-if="deleting" class="backdrop" @click.self="deleting=null">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="del-title">
      <h3 id="del-title">Hapus workspace "{{ deleting.name }}"?</h3>
      <p>Tindakan ini <b>permanen</b>. Semua isi workspace ikut terhapus: akun Instagram yang terhubung ({{ deleting.accounts_count ?? 0 }}), inbox, analitik dan riwayat, target, draft, template, tautan laporan, serta pengaturan termasuk API key AI. Data di Instagram tidak terpengaruh.</p>
      <label>Ketik <b>{{ deleting.name }}</b> untuk konfirmasi<input v-model="confirmName" autocomplete="off" :placeholder="deleting.name"/></label>
      <div class="actions"><button class="ghost" @click="deleting=null">Batal</button><button class="danger" :disabled="busy || confirmName.trim() !== deleting.name" @click="confirmDelete">{{ busy ? 'Menghapus…' : 'Hapus permanen' }}</button></div>
    </div>
  </div>
</section>
</template>

<style scoped>
.wm{display:grid;gap:14px;color:#f7f2ed}
header h2{margin:0;font-size:18px}header p{margin:4px 0 0;color:#a99b8d;font-size:13px}
.create{display:flex;gap:8px;flex-wrap:wrap}.create input{flex:1;min-width:200px}
input{background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:10px 12px;border-radius:9px;font:inherit;font-size:13px;min-width:0}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px;padding:9px 13px;border:1px solid transparent}
button:disabled{opacity:.5;cursor:not-allowed}
.primary{background:#ff922b;color:#21150b;font-weight:800}
.ghost{background:#251c15;border-color:#60442b;color:#f8e9da}
.danger{background:#3a1a1e;border-color:#7a3842;color:#ffd8de;font-weight:700}
.sm{padding:6px 10px;font-size:11px}
.ok{margin:0;color:#8be3b0;font-size:12px}.err{margin:0;color:#ffb3ad;font-size:12px}.muted{margin:0;color:#9c8e80;font-size:12px}
.list{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.list li{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:13px 14px;border-radius:12px;background:#1b1713;border:1px solid #3a2c20}
.list li.active{border-color:#ff922b;background:#21180f}
.main{display:grid;gap:4px;min-width:0;flex:1}.main input{width:100%;max-width:360px}
.title{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.title b{font-size:14px}
small{color:#9c8e80;font-size:12px}
.badge{font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;background:#33271c;color:#d9c6b3}.badge.active{background:#ff922b;color:#21150b}
.actions{display:flex;gap:6px;flex-wrap:wrap}
.backdrop{position:fixed;inset:0;z-index:4000;background:#000a;display:grid;place-items:center;padding:16px}
.modal{width:min(480px,100%);display:grid;gap:12px;padding:20px;border-radius:14px;background:#17120f;border:1px solid #7a3842}
.modal h3{margin:0;font-size:16px}.modal p{margin:0;color:#d9c6b3;font-size:13px;line-height:1.5}
.modal label{display:grid;gap:6px;font-size:12px;color:#bba995}.modal .actions{justify-content:flex-end}
</style>

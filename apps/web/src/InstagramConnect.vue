<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { Instagram, X } from 'lucide-vue-next'
import { commandCenterApi, getApiToken, type Workspace } from './lib/api'

const props = defineProps<{ showTrigger?: boolean }>()
const emit = defineEmits<{ (event: 'workspace-change', id: number | null): void; (event: 'logged-out'): void }>()
const open = ref(false)
const mode = ref<'login' | 'register'>('login')
const email = ref('')
const password = ref('')
const name = ref('')
const workspaceName = ref('Sosmed Command Center')
const newWorkspaceName = ref('')
const creatingWorkspace = ref(false)
const workspaces = ref<Workspace[]>([])
const workspaceId = ref<number | null>(null)
const connected = ref(false)
const busy = ref(false)
const error = ref('')
const notice = ref('')

async function refresh(): Promise<void> {
  if (!getApiToken()) return
  try {
    const result = await commandCenterApi.workspaces()
    workspaces.value = result.data
    if (!workspaceId.value || !workspaces.value.some((workspace) => workspace.id === workspaceId.value)) {
      workspaceId.value = workspaces.value[0]?.id ?? null
    }
    if (workspaceId.value) {
      const channels = await commandCenterApi.channels(workspaceId.value)
      connected.value = channels.data.some((channel) => channel.provider === 'instagram' && channel.status === 'connected')
    }
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Sesi tidak valid.'
  }
}

async function authenticate(): Promise<void> {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    if (mode.value === 'register') {
      const result = await commandCenterApi.register({
        name: name.value,
        email: email.value,
        password: password.value,
        password_confirmation: password.value,
        workspace_name: workspaceName.value,
      })
      workspaces.value = [result.workspace]
      workspaceId.value = result.workspace.id
    } else {
      await commandCenterApi.login(email.value, password.value)
    }
    await refresh()
    notice.value = 'Berhasil masuk. Pilih workspace lalu hubungkan Instagram.'
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Autentikasi gagal.'
  } finally {
    busy.value = false
  }
}

async function createWorkspace(): Promise<void> {
  const name = newWorkspaceName.value.trim()
  if (!name) return
  creatingWorkspace.value = true
  error.value = ''
  notice.value = ''
  try {
    const result = await commandCenterApi.createWorkspace(name)
    workspaces.value = [...workspaces.value, result.data]
    workspaceId.value = result.data.id
    newWorkspaceName.value = ''
    notice.value = 'Workspace berhasil dibuat dan dipilih.'
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Gagal membuat workspace.'
  } finally {
    creatingWorkspace.value = false
  }
}

async function connect(): Promise<void> {
  if (!workspaceId.value) return
  busy.value = true
  error.value = ''
  try {
    const url = await commandCenterApi.instagramAuthorizationUrl(workspaceId.value)
    window.location.assign(url)
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Tidak dapat memulai OAuth Instagram.'
    busy.value = false
  }
}

async function disconnect(): Promise<void> {
  if (!workspaceId.value) return
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const channels = await commandCenterApi.channels(workspaceId.value)
    const account = channels.data.find((channel) => channel.provider === 'instagram' && channel.status === 'connected')
    if (account) {
      const result = await commandCenterApi.disconnectChannel(account.id) as { disconnected?: boolean }
      if (!result?.disconnected) throw new Error('Server belum mengonfirmasi pemutusan koneksi.')
    }
    connected.value = false
    notice.value = 'Koneksi Instagram berhasil diputuskan.'
    window.dispatchEvent(new CustomEvent('app-notification', { detail: { type: 'success', message: 'Koneksi Instagram berhasil diputuskan.' } }))
    window.dispatchEvent(new CustomEvent('dashboard-refresh'))
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Gagal memutuskan koneksi.'
    window.dispatchEvent(new CustomEvent('app-notification', { detail: { type: 'error', message: error.value } }))
  } finally {
    busy.value = false
  }
}


watch(workspaceId, async (id) => {
  emit('workspace-change', id)
  if (!id || !getApiToken()) return
  try {
    const channels = await commandCenterApi.channels(id)
    connected.value = channels.data.some((channel) => channel.provider === 'instagram' && channel.status === 'connected')
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Gagal memuat status akun.'
  }
})

function openDialog(): void { open.value = true }
function selectWorkspace(id: number | null) { workspaceId.value = id }
defineExpose({ openDialog, refresh, selectWorkspace })

onMounted(() => {
  void refresh()
  const params = new URLSearchParams(window.location.search)
  const result = params.get('integration')
  if (result) {
    open.value = true
    const messages: Record<string, string> = {
      instagram_connected: 'Instagram berhasil dihubungkan ke workspace.',
      instagram_error: 'Login Meta dibatalkan atau ditolak. Periksa izin dan akses akun di Meta.',
      instagram_invalid_state: 'Sesi OAuth kedaluwarsa atau state tidak cocok. Silakan mulai koneksi dari awal.',
      instagram_token_error: 'Meta menerima login, tetapi pertukaran authorization code menjadi access token gagal. Periksa App ID, App Secret, dan log Laravel.',
      instagram_assets_error: 'Token berhasil diterima, tetapi Meta gagal mengembalikan aset Instagram. Periksa izin dan penugasan akun di Business Portfolio.',
      instagram_no_accounts: 'Login berhasil, tetapi tidak ada akun Instagram profesional yang ditugaskan ke konfigurasi Meta ini.',
    }
    notice.value = messages[result] ?? 'Proses koneksi Instagram berakhir dengan status: ' + result
    window.history.replaceState({}, '', window.location.pathname + window.location.hash)
  }
})
</script>

<template>
  <div class="instagram-connect">
    <button v-if="props.showTrigger !== false" class="connect-trigger" @click="openDialog"><Instagram :size="17"/> Hubungkan Instagram</button>
    <div v-if="open" class="connect-overlay" @click.self="open = false">
      <section class="connect-dialog">
        <button class="connect-close" aria-label="Tutup" @click="open = false"><X/></button>
        <div class="connect-title"><Instagram/><div><h2>Koneksi Instagram</h2><p>Gunakan akun Instagram Professional (Business atau Creator).</p></div></div>
        <template v-if="!getApiToken()">
          <div class="connect-tabs"><button :class="{active:mode==='login'}" @click="mode='login';error='';notice=''">Masuk</button><button :class="{active:mode==='register'}" @click="mode='register';error='';notice=''">Daftar</button></div>
          <label v-if="mode==='register'">Nama lengkap<input v-model="name" autocomplete="name" placeholder="Nama Anda"/></label>
          <label>Email<input v-model="email" type="email" autocomplete="email" placeholder="email@domain.com"/></label>
          <label v-if="mode==='register'">Nama workspace<input v-model="workspaceName" placeholder="Nama workspace"/></label>
          <label>Password<input v-model="password" type="password" autocomplete="current-password" placeholder="Password"/></label>
          <small v-if="mode==='register'">Password minimal 12 karakter.</small>
          <button class="connect-primary" :disabled="busy || !email || !password || (mode==='register' && (!name || password.length < 12))" @click="authenticate">{{busy?'Memproses...':mode==='login'?'Masuk':'Buat akun'}}</button>
        </template>
        <template v-else>
          <div class="connect-state"><i :class="{online:connected}"></i>{{connected?'Instagram sudah terhubung':'Instagram belum terhubung'}}</div>
          <label>Workspace<select v-model.number="workspaceId"><option v-for="workspace in workspaces" :key="workspace.id" :value="workspace.id">{{workspace.name}} · {{workspace.role}}</option></select></label>
          <div class="workspace-manager">
            <div class="workspace-manager-title"><b>Kelola Workspace</b><span>{{workspaces.length}} workspace</span></div>
            <div class="workspace-create-row">
              <input v-model="newWorkspaceName" maxlength="120" placeholder="Nama workspace baru" aria-label="Nama workspace baru" @keyup.enter="createWorkspace"/>
              <button type="button" :disabled="creatingWorkspace || newWorkspaceName.trim().length < 2" @click="createWorkspace">{{creatingWorkspace ? 'Membuat…' : '+ Tambah'}}</button>
            </div>
            <small>Buat workspace terpisah untuk setiap brand, bisnis, atau tim. Workspace yang dibuat otomatis menjadi milik Anda.</small>
          </div>
          <button v-if="!connected" class="connect-primary" :disabled="busy || !workspaceId" @click="connect"><Instagram/> Lanjutkan dengan Instagram</button>
          <button v-else class="connect-danger" :disabled="busy" @click="disconnect">Putuskan koneksi</button>
        </template>
        <p v-if="error" class="connect-error">{{error}}</p>
        <p v-if="notice" class="connect-notice">{{notice}}</p>
      </section>
    </div>
  </div>
</template>

<style scoped>
.instagram-connect{display:block}.connect-trigger{width:100%;display:flex;align-items:center;justify-content:center;gap:9px;padding:12px 14px;border:1px solid #ff8a24;border-radius:12px;background:#ff8a2418;color:#ffad64;font-weight:700;cursor:pointer}.connect-overlay{position:fixed;inset:0;z-index:1000;background:#05070bd9;display:grid;place-items:center;padding:20px}.connect-dialog{position:relative;width:min(100%,470px);max-height:90vh;overflow:auto;background:#111821;border:1px solid #354252;border-radius:20px;padding:28px;color:#f4f6fa;box-shadow:0 25px 90px #000b}.connect-close{position:absolute;right:18px;top:18px;background:none;border:0;color:#aab4c1;cursor:pointer}.connect-title{display:flex;gap:14px;align-items:center;margin-bottom:24px}.connect-title>svg{color:#ff9b42;width:30px;height:30px}.connect-title h2{margin:0;font-size:21px}.connect-title p{margin:5px 0 0;color:#9ca9b8;font-size:13px}.connect-dialog label{display:grid;gap:8px;margin:15px 0;color:#c8d0da;font-size:13px}.connect-dialog input,.connect-dialog select{width:100%;padding:12px;border:1px solid #354252;border-radius:9px;background:#0b1119;color:#fff}.connect-dialog small,.connect-help{color:#94a1b1;font-size:12px;line-height:1.6}.connect-tabs{display:flex;gap:8px;margin-bottom:16px}.connect-tabs button,.connect-secondary{flex:1;padding:10px;border:1px solid #354252;border-radius:9px;background:#17212d;color:#cbd5e1;cursor:pointer}.connect-tabs button.active{border-color:#ff8a24;color:#ffad64}.connect-primary,.connect-danger{width:100%;display:flex;justify-content:center;align-items:center;gap:9px;padding:13px;border:0;border-radius:10px;background:#ff8a24;color:#17100a;font-weight:800;cursor:pointer;margin-top:18px}.connect-primary:disabled,.connect-danger:disabled{opacity:.5;cursor:not-allowed}.connect-danger{background:#612d35;color:#ffd9df}.connect-secondary{margin-top:10px}.connect-state{display:flex;align-items:center;gap:9px;color:#dce5ef;padding:12px;border-radius:10px;background:#192431}.connect-state i{width:9px;height:9px;border-radius:50%;background:#e8a34b}.connect-state i.online{background:#36d399}.connect-error,.connect-notice{padding:10px 12px;border-radius:9px;font-size:13px}.connect-error{background:#612d353d;color:#ff9da9}.connect-notice{background:#1c493b;color:#a9f2d1}
.workspace-manager{margin:14px 0 4px;padding:14px;border:1px solid #354252;border-radius:12px;background:#0c131d}
.workspace-manager-title{display:flex;justify-content:space-between;align-items:center;color:#e5eaf1;font-size:13px;margin-bottom:10px}
.workspace-manager-title span,.workspace-manager small{color:#91a0b2;font-size:11px}
.workspace-create-row{display:flex;gap:8px}
.workspace-create-row input{min-width:0;flex:1}
.workspace-create-row button{border:1px solid #ff8a24;border-radius:9px;padding:0 12px;background:#ff8a24;color:#17100a;font-weight:800;white-space:nowrap;cursor:pointer}
.workspace-create-row button:disabled{opacity:.45;cursor:not-allowed}
.workspace-manager small{display:block;line-height:1.5;margin-top:9px}
</style>

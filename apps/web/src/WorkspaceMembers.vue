<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { commandCenterApi, request, type ApiEnvelope } from './lib/api'
import { reasonText, errorReason } from './lib/analytics'

type Member = { id: number; name: string; username: string | null; email: string; role: 'owner' | 'admin' | 'member'; joined_at: string | null }

const props = defineProps<{ workspaceId: number | null }>()
const members = ref<Member[]>([])
const myRole = ref<string>('member')
const canManage = ref(false)
const me = ref<number | null>(null)
const busy = ref(false)
const message = ref('')
const error = ref('')
const form = ref({ email: '', name: '', username: '', password: '', role: 'member' as 'admin' | 'member' })

const roleLabel: Record<string, string> = { owner: 'Owner', admin: 'Admin', member: 'Anggota' }
const isOwner = computed(() => myRole.value === 'owner')

async function load() {
  if (!props.workspaceId) { members.value = []; return }
  try {
    const r = (await request<ApiEnvelope<{ my_role: string; can_manage: boolean; members: Member[] }>>(`/workspaces/${props.workspaceId}/members`)).data
    members.value = r.members; myRole.value = r.my_role; canManage.value = r.can_manage
    if (me.value === null) me.value = Number(((await commandCenterApi.me()).data.user as { id: number }).id) || null
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat anggota.' }
}
async function add() {
  if (!props.workspaceId) return
  busy.value = true; message.value = ''; error.value = ''
  try {
    const body: Record<string, unknown> = { email: form.value.email.trim(), role: form.value.role }
    if (form.value.name.trim()) body.name = form.value.name.trim()
    if (form.value.username.trim()) body.username = form.value.username.trim()
    if (form.value.password) body.password = form.value.password
    const r = (await request<ApiEnvelope<{ members: Member[]; created_account: boolean }>>(`/workspaces/${props.workspaceId}/members`, { method: 'POST', body: JSON.stringify(body) })).data
    members.value = r.members
    message.value = r.created_account ? 'Akun dibuat. Berikan username dan kata sandi awal kepada orang tersebut.' : 'Anggota ditambahkan.'
    form.value = { email: '', name: '', username: '', password: '', role: 'member' }
  } catch (cause) { error.value = errorReason(cause) ? reasonText(errorReason(cause)) : (cause instanceof Error ? cause.message : 'Gagal menambah anggota.') }
  finally { busy.value = false }
}
async function changeRole(m: Member, role: string) {
  if (!props.workspaceId) return
  busy.value = true; error.value = ''; message.value = ''
  try {
    const r = (await request<ApiEnvelope<{ members: Member[] }>>(`/workspaces/${props.workspaceId}/members/${m.id}`, { method: 'PATCH', body: JSON.stringify({ role }) })).data
    members.value = r.members
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengubah peran.'; await load() }
  finally { busy.value = false }
}
async function remove(m: Member) {
  if (!props.workspaceId) return
  const self = m.id === me.value
  if (!window.confirm(self ? 'Keluar dari workspace ini?' : `Keluarkan ${m.name} dari workspace?`)) return
  busy.value = true; error.value = ''; message.value = ''
  try {
    const r = (await request<ApiEnvelope<{ members: Member[]; left: boolean }>>(`/workspaces/${props.workspaceId}/members/${m.id}`, { method: 'DELETE' })).data
    members.value = r.members
    message.value = r.left ? 'Anda sudah keluar dari workspace ini.' : `${m.name} dikeluarkan.`
    if (r.left) await load()
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengeluarkan anggota.' }
  finally { busy.value = false }
}
const canRemove = (m: Member) => m.role !== 'owner' && (m.id === me.value || (isOwner.value) || (myRole.value === 'admin' && m.role === 'member'))
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="wm2">
  <header><h3>Anggota workspace</h3><p>Orang yang bisa masuk dan bekerja di workspace ini. Owner menentukan peran; admin bisa menambah dan mengeluarkan anggota biasa.</p></header>

  <ul class="list">
    <li v-for="m in members" :key="m.id" :class="{ me: m.id === me }">
      <div class="who"><b>{{ m.name }}</b><small>@{{ m.username ?? '—' }} · {{ m.email }}</small></div>
      <div class="ctrl">
        <select v-if="isOwner && m.role !== 'owner'" :value="m.role" :disabled="busy || m.id === me" aria-label="Peran" @change="changeRole(m, ($event.target as HTMLSelectElement).value)">
          <option value="admin">Admin</option><option value="member">Anggota</option>
        </select>
        <span v-else class="badge" :class="m.role">{{ roleLabel[m.role] }}</span>
        <button v-if="canRemove(m)" class="danger sm" :disabled="busy" @click="remove(m)">{{ m.id === me ? 'Keluar' : 'Keluarkan' }}</button>
      </div>
    </li>
  </ul>

  <form v-if="canManage" class="add" @submit.prevent="add">
    <h4>Tambah anggota</h4>
    <p class="muted">Email yang sudah terdaftar langsung ditambahkan. Untuk email baru, isi nama dan kata sandi awal, lalu berikan kepada orang tersebut.</p>
    <div class="grid">
      <label>Email<input v-model="form.email" type="email" required autocomplete="off"/></label>
      <label>Nama<input v-model="form.name" maxlength="120" autocomplete="off"/></label>
      <label>Username (untuk login)<input v-model="form.username" maxlength="60" autocomplete="off" placeholder="otomatis dari email"/></label>
      <label>Kata sandi awal<input v-model="form.password" type="password" minlength="12" autocomplete="new-password"/></label>
      <label>Peran<select v-model="form.role"><option value="member">Anggota</option><option v-if="isOwner" value="admin">Admin</option></select></label>
    </div>
    <button class="primary" type="submit" :disabled="busy || !form.email.trim()">{{ busy ? 'Menyimpan…' : '+ Tambah anggota' }}</button>
  </form>

  <p v-if="message" class="ok">{{ message }}</p><p v-if="error" class="err">{{ error }}</p>
</section>
</template>

<style scoped>
.wm2{display:grid;gap:12px;color:#f7f2ed;margin-top:22px;padding-top:18px;border-top:1px solid #3a2c20}
h3{margin:0;font-size:16px}h4{margin:0 0 4px;font-size:14px}header p,.muted{margin:0;color:#a99b8d;font-size:12px}
.list{list-style:none;margin:0;padding:0;display:grid;gap:8px}
.list li{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;padding:11px 13px;border-radius:11px;background:#1b1713;border:1px solid #3a2c20}
.list li.me{border-color:#ff922b}
.who{display:grid;gap:2px}.who b{font-size:13px}.who small{color:#9c8e80;font-size:11px}
.ctrl{display:flex;gap:8px;align-items:center}
.badge{font-size:10px;font-weight:800;padding:3px 9px;border-radius:999px;background:#33271c;color:#d9c6b3}.badge.owner{background:#ff922b;color:#21150b}.badge.admin{background:#2c3f63;color:#cfe3ff}
select,input{background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:9px 11px;border-radius:9px;font:inherit;font-size:13px;min-width:0}
label{display:grid;gap:5px;font-size:11px;color:#bba995}
.add{display:grid;gap:10px;padding:14px;border-radius:12px;background:#1b1713;border:1px solid #3a2c20}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px;padding:9px 13px;border:1px solid transparent;justify-self:start}
button:disabled{opacity:.5;cursor:not-allowed}.primary{background:#ff922b;color:#21150b;font-weight:800}
.danger{background:#3a1a1e;border-color:#7a3842;color:#ffd8de;font-weight:700}.sm{padding:6px 10px;font-size:11px}
.ok{margin:0;color:#8be3b0;font-size:12px}.err{margin:0;color:#ffb3ad;font-size:12px}
</style>

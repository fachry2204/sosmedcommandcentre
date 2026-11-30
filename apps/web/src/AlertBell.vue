<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { Bell } from 'lucide-vue-next'
import { analyticsApi, type Alert } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const emit = defineEmits<{ (e: 'open-section', label: string): void }>()
const open = ref(false)
const alerts = ref<Alert[]>([])
const unread = ref(0)
const root = ref<HTMLElement | null>(null)

async function load() {
  if (!props.workspaceId) { alerts.value = []; unread.value = 0; return }
  try { const r = await analyticsApi.alerts(props.workspaceId); alerts.value = r.data; unread.value = r.unread }
  catch { /* keep last known state */ }
}
async function markAll() {
  if (!props.workspaceId || !unread.value) return
  await analyticsApi.markAlertsRead(props.workspaceId)
  alerts.value = alerts.value.map(a => ({ ...a, read_at: a.read_at ?? new Date().toISOString() })); unread.value = 0
}
async function go(alert: Alert) {
  if (props.workspaceId && !alert.read_at) { void analyticsApi.markAlertsRead(props.workspaceId, [alert.id]); alert.read_at = new Date().toISOString(); unread.value = Math.max(0, unread.value - 1) }
  if (alert.action_section) emit('open-section', alert.action_section)
  open.value = false
}
const ago = (iso: string) => { const m = Math.round((Date.now() - new Date(iso).getTime()) / 60000); return m < 60 ? `${Math.max(1, m)} mnt lalu` : m < 1440 ? `${Math.round(m / 60)} jam lalu` : new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) }
const onDoc = (e: MouseEvent) => { if (open.value && root.value && !root.value.contains(e.target as Node)) open.value = false }
let timer: number | undefined
onMounted(() => { document.addEventListener('click', onDoc); window.addEventListener('analytics-synced', load); timer = window.setInterval(load, 5 * 60_000) })
onUnmounted(() => { document.removeEventListener('click', onDoc); window.removeEventListener('analytics-synced', load); window.clearInterval(timer) })
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<div ref="root" class="ab">
  <button class="bell" :aria-label="`Notifikasi, ${unread} belum dibaca`" :aria-expanded="open" @click="open=!open; if(open) load()">
    <Bell :size="20"/><b v-if="unread" class="count">{{ unread > 9 ? '9+' : unread }}</b>
  </button>
  <div v-if="open" class="pop" role="dialog" aria-label="Notifikasi">
    <header><b>Notifikasi</b><button v-if="unread" class="link" @click="markAll">Tandai semua dibaca</button></header>
    <p v-if="!alerts.length" class="empty">Belum ada notifikasi. Alert muncul otomatis setelah sinkronisasi (jangkauan turun, DM hampir lewat 24 jam, konten viral, target berisiko, dll).</p>
    <ul v-else>
      <li v-for="a in alerts" :key="a.id" :class="[a.severity, { unread: !a.read_at }]">
        <button @click="go(a)">
          <span class="dot" aria-hidden="true"></span>
          <span class="txt"><b>{{ a.title }}</b><small>{{ a.body }}</small><em>{{ ago(a.created_at) }}<template v-if="a.action_section"> · Buka {{ a.action_section }} →</template></em></span>
        </button>
      </li>
    </ul>
  </div>
</div>
</template>

<style scoped>
.ab{position:relative}
.bell{position:relative;display:grid;place-items:center;width:48px;height:48px;border-radius:12px;border:1px solid #3a2c20;background:#141016;color:#f7f2ed;cursor:pointer}
.count{position:absolute;top:5px;right:5px;min-width:17px;height:17px;padding:0 4px;border-radius:999px;background:#ff4d6d;color:#fff;font-size:10px;line-height:17px;text-align:center}
.pop{position:absolute;right:0;top:calc(100% + 8px);z-index:50;width:min(380px,calc(100vw - 32px));max-height:70vh;overflow:auto;border:1px solid #60442b;border-radius:13px;background:#14100d;box-shadow:0 16px 42px #000a;color:#f7f2ed}
.pop header{display:flex;justify-content:space-between;align-items:center;padding:12px 14px;border-bottom:1px solid #2f251c;position:sticky;top:0;background:#14100d}
.link{background:none;border:0;color:#ff9a35;font:inherit;font-size:12px;cursor:pointer}
.empty{padding:14px;margin:0;color:#a99b8d;font-size:12px;line-height:1.5}
ul{list-style:none;margin:0;padding:0}
li button{display:flex;gap:10px;width:100%;text-align:left;padding:11px 14px;border:0;border-bottom:1px solid #241c15;background:none;color:inherit;font:inherit;cursor:pointer}
li button:hover{background:#1e1712}
li.unread button{background:#1f1813}
.dot{flex:none;width:8px;height:8px;margin-top:5px;border-radius:50%;background:#6b5440}
li.critical .dot{background:#ff5d6c}li.warning .dot{background:#f8b84e}li.success .dot{background:#4cc98a}
.txt{display:grid;gap:3px}
@media (max-width:600px){.pop{position:fixed;left:16px;right:16px;top:72px;width:auto}}.txt b{font-size:13px}.txt small{color:#c9b9a8;font-size:12px;line-height:1.45}.txt em{font-style:normal;color:#9c8e80;font-size:11px}
</style>

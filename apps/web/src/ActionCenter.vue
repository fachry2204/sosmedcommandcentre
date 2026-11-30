<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { commandCenterApi, type ActionCenter } from './lib/api'

const props = defineProps<{ workspaceId: number | null }>()
const emit = defineEmits<{ (e: 'open-section', label: string): void }>()
const data = ref<ActionCenter | null>(null)
const loading = ref(false)

async function load() {
  if (!props.workspaceId) { data.value = null; return }
  loading.value = true
  try { data.value = (await commandCenterApi.actionCenter(props.workspaceId)).data }
  catch { /* keep last known state */ }
  finally { loading.value = false }
}
function open(item: { type: 'comment' | 'dm' }) { emit('open-section', item.type === 'dm' ? 'Pesan DM' : 'Komentar') }
const waiting = (h: number | null) => h === null ? '' : h < 1 ? `${Math.max(1, Math.round(h * 60))} mnt` : h < 48 ? `${Math.floor(h)} jam` : `${Math.floor(h / 24)} hari`
const onRefresh = () => void load()
watch(() => props.workspaceId, () => void load(), { immediate: true })
onMounted(() => { window.addEventListener('dashboard-refresh', onRefresh); window.addEventListener('analytics-synced', onRefresh) })
onUnmounted(() => { window.removeEventListener('dashboard-refresh', onRefresh); window.removeEventListener('analytics-synced', onRefresh) })
</script>

<template>
<section v-if="data" class="ac" :class="{ hot: data.dm_urgent > 0 }">
  <header>
    <div><span class="eyebrow">BUTUH TINDAKAN</span><h3>Balas Sekarang</h3></div>
    <small v-if="loading">memuat…</small>
  </header>

  <div class="chips">
    <button class="chip" @click="emit('open-section', 'Komentar')"><b>{{ data.comments }}</b> komentar menunggu balasan<em v-if="data.comments_over_day"> · {{ data.comments_over_day }} lebih dari sehari</em></button>
    <button class="chip" @click="emit('open-section', 'Pesan DM')"><b>{{ data.dms }}</b> DM menunggu balasan</button>
    <button v-if="data.dm_urgent" class="chip danger" @click="emit('open-section', 'Pesan DM')"><b>{{ data.dm_urgent }}</b> DM hampir / sudah lewat 24 jam</button>
  </div>

  <ul v-if="data.items.length" class="list">
    <li v-for="item in data.items" :key="item.id" :class="{ urgent: item.dm_urgent }">
      <button @click="open(item)">
        <span class="kind">{{ item.type === 'dm' ? 'DM' : 'Komentar' }}</span>
        <span class="who"><b>{{ item.sender }}</b> <small v-if="item.account">@{{ item.account }}</small><span class="body">{{ item.body || '(tanpa teks)' }}</span></span>
        <span class="wait" :class="{ hot: item.dm_urgent }">⏱ {{ waiting(item.hours_waiting) }}</span>
      </button>
    </li>
  </ul>
  <p v-else class="done">Semua komentar dan DM sudah dibalas. 🎉</p>
</section>
</template>

<style scoped>
.ac{display:grid;gap:12px;padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:18px}
.ac.hot{border-color:#7a3842;background:#211416}
header{display:flex;justify-content:space-between;align-items:center;gap:10px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}h3{margin:3px 0 0;font-size:15px}
small{color:#9c8e80;font-size:11px}
.chips{display:flex;flex-wrap:wrap;gap:8px}
.chip{background:#251c15;border:1px solid #4a3626;color:#e9dfd4;padding:8px 12px;border-radius:999px;font:inherit;font-size:12px;cursor:pointer;text-align:left}
.chip b{color:#ffb06b;font-size:14px;margin-right:4px}.chip em{font-style:normal;color:#9c8e80}
.chip.danger{border-color:#7a3842;background:#2b151a}.chip.danger b{color:#ff8b82}
.list{list-style:none;margin:0;padding:0;display:grid;gap:6px}
.list li button{display:grid;grid-template-columns:auto 1fr auto;gap:10px;align-items:center;width:100%;text-align:left;padding:10px 12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20;color:inherit;font:inherit;cursor:pointer}
.list li.urgent button{border-color:#7a3842;background:#261619}
.kind{font-size:10px;font-weight:800;padding:3px 7px;border-radius:999px;background:#33271c;color:#d9c6b3}
.list li.urgent .kind{background:#4a1f22;color:#ffb3ad}
.who{display:grid;gap:2px;min-width:0;font-size:12px}.who small{font-size:10px}
.body{color:#c9b9a8;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wait{font-size:11px;color:#f8c77e;white-space:nowrap}.wait.hot{color:#ff8b82;font-weight:700}
.done{margin:0;color:#8be3b0;font-size:13px}
@media (max-width:640px){.list li button{grid-template-columns:1fr auto}.kind{display:none}}
</style>

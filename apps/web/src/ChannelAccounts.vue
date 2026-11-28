<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { Instagram, RefreshCw, Unplug } from 'lucide-vue-next'
import { commandCenterApi, type ChannelAccount } from './lib/api'
const props=defineProps<{workspaceId:number|null}>()
const rows=ref<ChannelAccount[]>([]),busy=ref(false),error=ref('')
async function load(){if(!props.workspaceId){rows.value=[];return}busy.value=true;error.value='';try{rows.value=(await commandCenterApi.channels(props.workspaceId)).data.filter(x=>x.provider==='instagram')}catch(e){error.value=e instanceof Error?e.message:'Gagal memuat akun'}finally{busy.value=false}}
async function disconnect(row:ChannelAccount){if(!confirm('Putuskan koneksi @'+(row.username||row.display_name||'Instagram')+'?'))return;busy.value=true;try{await commandCenterApi.disconnectChannel(row.id);await load()}catch(e){error.value=e instanceof Error?e.message:'Gagal memutuskan koneksi'}finally{busy.value=false}}
watch(()=>props.workspaceId,()=>void load());onMounted(()=>void load())
</script>
<template>
<section v-if="workspaceId" class="channel-accounts">
<header><span><Instagram :size="14"/> Akun Instagram</span><button aria-label="Segarkan akun" @click="load" :disabled="busy"><RefreshCw :size="13"/></button></header>
<div v-if="!rows.length&&!busy" class="channel-empty">Belum ada akun Instagram yang terhubung.</div>
<article v-for="row in rows" :key="row.id"><span class="channel-dot" :class="row.status"/><div><b>@{{row.username||row.display_name||row.external_account_id}}</b><small>{{row.status==='connected'?'Terhubung':row.status==='reauth_required'?'Perlu autentikasi ulang':'Terputus'}}<template v-if="row.token_expires_at"> · token sampai {{new Date(row.token_expires_at).toLocaleDateString('id-ID')}}</template></small></div><button v-if="row.status==='connected'" title="Putuskan koneksi" @click="disconnect(row)" :disabled="busy"><Unplug :size="13"/></button></article>
<p v-if="error" class="channel-error">{{error}}</p>
</section>
</template>
<style scoped>
.channel-accounts{margin:12px 0;padding:12px;border:1px solid #293746;border-radius:12px;background:#101821;color:#e9eff5}.channel-accounts header,.channel-accounts article{display:flex;align-items:center;gap:8px}.channel-accounts header{justify-content:space-between;font-size:12px;font-weight:700;color:#ffb56e;margin-bottom:8px}.channel-accounts button{background:transparent;border:0;color:#9cabbc;cursor:pointer;padding:5px}.channel-accounts article{padding:8px 0;border-top:1px solid #263341}.channel-accounts article>div{min-width:0;flex:1}.channel-accounts b,.channel-accounts small{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.channel-accounts b{font-size:12px}.channel-accounts small,.channel-empty{font-size:10px;color:#94a3b5;margin-top:3px}.channel-dot{width:7px;height:7px;flex:0 0 7px;border-radius:50%;background:#dca04d}.channel-dot.connected{background:#39d99c}.channel-dot.disconnected,.channel-dot.reauth_required{background:#ed7180}.channel-error{font-size:11px;color:#ff9aa6}
</style>
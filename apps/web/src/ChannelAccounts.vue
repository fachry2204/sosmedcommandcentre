<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import { Instagram, RefreshCw, Unplug } from 'lucide-vue-next'
import { commandCenterApi, type ChannelAccount } from './lib/api'
const props=defineProps<{workspaceId:number|null}>()
const emit=defineEmits<{(event:'disconnected'):void}>()
const rows=ref<ChannelAccount[]>([]),busy=ref(false),error=ref('')
async function load(){if(!props.workspaceId){rows.value=[];return}busy.value=true;error.value='';try{rows.value=(await commandCenterApi.channels(props.workspaceId)).data.filter(x=>x.provider==='instagram'&&x.status==='connected')}catch(e){error.value=e instanceof Error?e.message:'Gagal memuat akun'}finally{busy.value=false}}
async function disconnect(row:ChannelAccount){
 const username=row.username||row.display_name||'Instagram'
 if(!confirm('Putuskan koneksi @'+username+'?'))return
 busy.value=true;error.value=''
 try{
  const result=await commandCenterApi.disconnectChannel(row.id) as {disconnected?:boolean}
  if(!result?.disconnected)throw new Error('Server belum mengonfirmasi pemutusan koneksi.')
  rows.value=rows.value.filter(item=>item.id!==row.id)
  emit('disconnected')
  window.dispatchEvent(new CustomEvent('app-notification',{detail:{type:'success',message:'Koneksi Instagram @'+username+' berhasil diputuskan.'}}))
  await load()
 }catch(e){
  error.value=e instanceof Error?e.message:'Gagal memutuskan koneksi'
  window.dispatchEvent(new CustomEvent('app-notification',{detail:{type:'error',message:error.value}}))
 }finally{busy.value=false}
}
watch(()=>props.workspaceId,()=>void load());onMounted(()=>{void load();window.addEventListener('dashboard-refresh',load)});onUnmounted(()=>window.removeEventListener('dashboard-refresh',load))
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
.channel-accounts.topbar-channel-accounts{margin:0;padding:7px 10px;min-width:180px;max-width:230px;display:flex;align-items:center;gap:9px;border-radius:10px;background:#101821}
.topbar-channel-accounts header{margin:0;gap:5px;flex:0 0 auto;font-size:11px}
.topbar-channel-accounts header button{padding:3px}
.topbar-channel-accounts .channel-empty{margin:0;padding-left:8px;border-left:1px solid #293746;font-size:10px;line-height:1.35}
.topbar-channel-accounts article{min-width:0;flex:1;padding:0;border:0}
.topbar-channel-accounts article>div{min-width:0}
.topbar-channel-accounts article b{font-size:10px}
.topbar-channel-accounts article small{font-size:9px}
.topbar-channel-accounts .channel-dot{width:6px;height:6px;flex-basis:6px}
.topbar-channel-accounts .channel-error{display:none}
@media(max-width:1100px){.channel-accounts.topbar-channel-accounts{min-width:150px;max-width:185px}.topbar-channel-accounts header span{font-size:0}.topbar-channel-accounts header span svg{width:15px;height:15px}}

</style>
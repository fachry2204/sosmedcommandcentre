<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { commandCenterApi, type InstagramGrowthResponse } from './lib/api'
const props = defineProps<{ workspaceId: number | null; dateRange?: string }>()
const period = computed(() => { const range = props.dateRange ?? '7 Hari Terakhir'; const days = range.startsWith('custom:') ? Math.ceil((new Date(range.split(':')[2]).getTime() - new Date(range.split(':')[1]).getTime()) / 86400000) + 1 : range === 'Hari Ini' ? 1 : range === 'Bulan Ini' ? new Date().getDate() : Number(range.match(/\d+/)?.[0] || 7); return range === 'Tampilkan Semua' ? 'total_over_range' : days <= 1 ? 'day' : days <= 7 ? 'week' : days <= 28 ? 'days_28' : 'total_over_range' })
const result = ref<InstagramGrowthResponse | null>(null)
const loading = ref(false)
const error = ref('')
const rows = computed(() => {
  const metric = result.value?.metrics?.find(item => item.name === 'follows_and_unfollows')
  const values = metric?.values ?? []
  const parse = (raw: unknown) => {
    const object = raw && typeof raw === 'object' ? raw as Record<string, number> : { net: Number(raw || 0) }
    const follows = Number(object.follows ?? object.followers ?? object.follow ?? 0)
    const unfollows = Number(object.unfollows ?? object.unfollow ?? 0)
    const net = object.net !== undefined ? Number(object.net) : follows - unfollows
    return { follows, unfollows, net, raw: object }
  }
  const total = metric?.total_value?.value
  if (total !== undefined && total !== null) {
    return [{ date: 'Total periode', ...parse(total) }]
  }
  return values.map(item => ({
    date: item.end_time ? new Date(item.end_time).toLocaleDateString('id-ID',{day:'2-digit',month:'short'}) : 'Periode',
    ...parse(item.value),
  }))
})
const totals = computed(() => rows.value.reduce((acc,row)=>({follows:acc.follows+row.follows,unfollows:acc.unfollows+row.unfollows,net:acc.net+row.net}),{follows:0,unfollows:0,net:0}))
const statusMessages: Record<string,string> = {
 instagram_account_not_connected:'Hubungkan akun Instagram untuk melihat pertumbuhan pengikut.',
 instagram_account_disconnected:'Akun Instagram terputus. Hubungkan ulang untuk melanjutkan.',
 instagram_reauthorization_required:'Sesi Instagram perlu diotorisasi ulang.',
 instagram_insights_permission_missing:'Meta menolak akses Insights (kode #10). Aplikasi ini memakai Facebook Login for Business. Tambahkan permission instagram_manage_insights (bukan instagram_business_manage_insights) ke Login Configuration, lalu hubungkan ulang akun.',
 instagram_insights_unavailable:'Meta belum menyediakan data pertumbuhan untuk periode ini.',
 instagram_rate_limited:'Meta membatasi sementara permintaan Insights untuk akun ini. Tunggu beberapa menit lalu segarkan kembali.',
}
const status = computed(()=>result.value?.reason ? statusMessages[result.value.reason] ?? 'Data pertumbuhan belum tersedia.' : 'Meta belum mengembalikan deret data pertumbuhan untuk rentang tanggal ini.')
async function load(){
 if(!props.workspaceId){result.value=null;return}
 loading.value=true;error.value=''
 try{
  const range=props.dateRange??'7 Hari Terakhir'
  const today=new Date()
  const toIso=(date:Date)=>[date.getFullYear(),String(date.getMonth()+1).padStart(2,'0'),String(date.getDate()).padStart(2,'0')].join('-')
  let since:string|undefined,until:string|undefined
  if(range==='Tampilkan Semua'){since=undefined;until=undefined}
  else if(range.startsWith('custom:')){const parts=range.split(':');since=parts[1];until=parts[2]}
  else{const start=new Date(today.getFullYear(),today.getMonth(),today.getDate());const days=range==='Hari Ini'?1:range==='Bulan Ini'?today.getDate():Number(range.match(/\d+/)?.[0]||7);if(range==='Bulan Ini')start.setDate(1);else start.setDate(start.getDate()-days+1);since=toIso(start);until=toIso(today)}
  result.value=(await commandCenterApi.instagramGrowth(props.workspaceId,period.value,since,until)).data
 }catch(cause){error.value=cause instanceof Error?cause.message:'Gagal mengambil data pertumbuhan.';result.value=null}
 finally{loading.value=false}
}
watch(()=>[props.workspaceId,props.dateRange],()=>void load(),{immediate:true})
</script>
<template>
<section class="growth-panel">
<header class="growth-head"><div><span>FOLLOWER GROWTH · META API</span><h2>Pertumbuhan Pengikut</h2><p v-if="result?.account">@{{ result.account.username || 'Instagram' }} · Metrik follows_and_unfollows</p><p>Pergerakan pengikut dari akun Instagram yang terhubung</p></div><div><button :disabled="loading || !workspaceId" @click="load">{{loading?'Memuat…':'↻ Refresh'}}</button></div></header>
<div v-if="loading&&!result" class="growth-state">Mengambil pertumbuhan dari Meta…</div><div v-else-if="error" class="growth-state error">{{error}}</div><div v-else-if="result&&!result.available" class="growth-state"><b>Data pertumbuhan belum tersedia</b><p>{{status}}</p><small v-if="result.diagnostic" class="growth-diagnostic">Detail Meta: {{result.diagnostic}}</small></div>
<template v-else-if="result?.available && rows.length">
<div class="growth-kpis"><article><span>Pengikut baru</span><b>{{totals.follows.toLocaleString('id-ID')}}</b></article><article><span>Berhenti mengikuti</span><b>{{totals.unfollows.toLocaleString('id-ID')}}</b></article><article><span>Net growth</span><b :class="{negative:totals.net<0}">{{totals.net>0?'+':''}}{{totals.net.toLocaleString('id-ID')}}</b></article></div>
<div v-if="rows.length" class="growth-table"><div class="growth-row header"><span>Tanggal</span><span>Follows</span><span>Unfollows</span><span>Net</span></div><div v-for="(row,index) in rows" :key="index" class="growth-row"><span>{{row.date}}</span><b>{{row.follows.toLocaleString('id-ID')}}</b><b>{{row.unfollows.toLocaleString('id-ID')}}</b><b :class="{negative:row.net<0}">{{row.net>0?'+':''}}{{row.net.toLocaleString('id-ID')}}</b></div></div><p v-else class="growth-state">Meta belum mengembalikan deret data untuk periode ini.</p>
</template>
<p v-if="result?.range_limited" class="growth-foot">Meta membatasi data pertumbuhan hingga 30 hari terakhir. Rentang yang diminta disesuaikan ke batas yang tersedia.</p><p v-else-if="result?.available && !rows.length" class="growth-state">Meta belum mengembalikan deret data untuk periode ini. Nilai 0 tidak ditampilkan sebagai data aktual.</p><p v-if="result?.fetched_at" class="growth-foot">Diperbarui {{new Date(result.fetched_at).toLocaleString('id-ID')}}. Data mengikuti batas periode yang disediakan Meta.</p>
</section>
</template>
<style scoped>
.growth-panel{display:grid;gap:15px;margin-bottom:20px;color:#f7f2ed}.growth-head{display:flex;justify-content:space-between;align-items:center;gap:15px;padding:19px;border:1px solid #493321;border-radius:15px;background:#191512}.growth-head>div:first-child>span{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}.growth-head h2{font-size:19px;margin:6px 0}.growth-head p,.growth-foot{margin:0;color:#a99b8d;font-size:12px}.growth-head>div:last-child{display:flex;gap:8px}.growth-head button{background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:9px 11px;border-radius:8px;font-size:12px}.growth-head button{background:#ff922b;color:#21150b;font-weight:800}.growth-head button:disabled{opacity:.5}.growth-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.growth-kpis article{display:grid;gap:8px;padding:17px;border:1px solid #443326;border-radius:13px;background:#1b1713}.growth-kpis span{color:#bba995;font-size:12px}.growth-kpis b{font-size:23px;color:#fff}.growth-kpis b.negative,.growth-row b.negative{color:#ff8b82}.growth-table{border:1px solid #443326;border-radius:12px;overflow:hidden;background:#1b1713}.growth-row{display:grid;grid-template-columns:1.2fr 1fr 1fr 1fr;gap:10px;padding:12px 15px;border-bottom:1px solid #332920;font-size:12px}.growth-row:last-child{border-bottom:0}.growth-row.header{background:#251c15;color:#bba995;font-weight:700}.growth-row b{color:#fff}.growth-state{padding:25px;border:1px dashed #61472e;border-radius:13px;background:#1b1713;color:#d9c8b7;text-align:center}.growth-state p{margin:8px 0 0}.growth-state b{color:#ffad5b}.error{color:#ff9b9b}.growth-diagnostic{display:block;margin-top:9px;color:#d0a985;overflow-wrap:anywhere}.growth-foot{line-height:1.5}@media(max-width:650px){.growth-head{align-items:flex-start;flex-direction:column}.growth-kpis{grid-template-columns:1fr}.growth-row{font-size:11px;padding:10px 8px;gap:4px}}
</style>
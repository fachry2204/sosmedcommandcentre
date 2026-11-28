<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Download, RefreshCw, FileSpreadsheet } from 'lucide-vue-next'
import { commandCenterApi, type Draft, type InboxItem } from './lib/api'
const props=defineProps<{workspaceId:number|null;dateRange:{since:string;until:string;label:string}}>()
const inbox=ref<InboxItem[]>([]), drafts=ref<Draft[]>([]), busy=ref(false), error=ref(''), from=ref(props.dateRange.since), to=ref(props.dateRange.until)
const unread=computed(()=>inbox.value.filter(x=>!x.is_read).length)
const comments=computed(()=>inbox.value.filter(x=>x.type==='comment').length)
const dms=computed(()=>inbox.value.filter(x=>x.type==='dm').length)
const scheduled=computed(()=>drafts.value.filter(x=>x.status==='scheduled').length)
async function load(){if(!props.workspaceId){inbox.value=[];drafts.value=[];return}busy.value=true;error.value='';try{const [first,d]=await Promise.all([commandCenterApi.inbox(props.workspaceId,{per_page:100,page:1}),commandCenterApi.drafts(props.workspaceId)]);const all=[...first.data];for(let page=2;page<=first.last_page;page++){const next=await commandCenterApi.inbox(props.workspaceId,{per_page:100,page});all.push(...next.data)}inbox.value=all;drafts.value=d.data}catch(e){error.value=e instanceof Error?e.message:'Gagal memuat data laporan'}finally{busy.value=false}}
function withinRange(value:string|null|undefined){if(!value)return true;const date=value.slice(0,10);return (!from.value||date>=from.value)&&(!to.value||date<=to.value)}
function csvCell(value:unknown){const text=String(value??'');return '"'+text.replaceAll('"','""')+'"'}
function downloadCsv(filename:string,rows:unknown[][]){const csv='\uFEFF'+rows.map(row=>row.map(csvCell).join(',')).join('\r\n');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'}));const a=document.createElement('a');a.href=url;a.download=filename;a.click();URL.revokeObjectURL(url)}
function exportInbox(){const rows=[['ID','Tipe','Pengirim','Pesan','Status','Dibaca','Waktu'],...inbox.value.filter(x=>withinRange(x.occurred_at)).map(x=>[x.id,x.type,x.sender_username,x.body,x.status,x.is_read?'Ya':'Tidak',x.occurred_at])];downloadCsv('scc-inbox.csv',rows)}
function exportDrafts(){const rows=[['ID','Format','Judul','Caption','Status','Jadwal','Dibuat'],...drafts.value.filter(x=>withinRange(x.created_at)).map(x=>[x.id,x.format,x.title,x.caption,x.status,x.scheduled_at,x.created_at])];downloadCsv('scc-drafts.csv',rows)}
watch(()=>[props.workspaceId,props.dateRange.since,props.dateRange.until],()=>{from.value=props.dateRange.since;to.value=props.dateRange.until;void load()},{immediate:true})
</script>
<template>
<section class="report-manager">
 <div class="report-range"><label>Dari tanggal<input v-model="from" type="date"/></label><label>Sampai tanggal<input v-model="to" type="date"/></label><span>{{dateRange.label}}</span><button @click="load" :disabled="busy"><RefreshCw :size="15"/> Segarkan data</button></div>
 <div v-if="!workspaceId" class="report-empty">Masuk dan pilih workspace untuk membuat laporan berdasarkan data tersimpan.</div>
 <template v-else>
  <div class="report-kpis"><article><small>Interaksi dimuat</small><b>{{inbox.length}}</b></article><article><small>Komentar</small><b>{{comments}}</b></article><article><small>DM</small><b>{{dms}}</b></article><article><small>Belum dibaca</small><b>{{unread}}</b></article><article><small>Draft konten</small><b>{{drafts.length}}</b></article><article><small>Terjadwal</small><b>{{scheduled}}</b></article></div>
  <div class="report-export-grid"><article><FileSpreadsheet/><h3>Ekspor Inbox</h3><p>Ekspor komentar dan DM yang tersimpan di workspace, termasuk status baca dan waktu interaksi.</p><button @click="exportInbox" :disabled="busy"><Download :size="15"/> Unduh CSV Inbox</button></article><article><FileSpreadsheet/><h3>Ekspor Draft Konten</h3><p>Ekspor judul, caption, format, status, dan jadwal draft yang tersimpan.</p><button @click="exportDrafts" :disabled="busy"><Download :size="15"/> Unduh CSV Draft</button></article></div>
 </template>
 <p v-if="error" class="report-error">{{error}}</p><p class="report-footnote">Laporan ini berasal dari data yang tersimpan pada aplikasi, bukan insight analytics resmi Instagram. Seluruh halaman interaksi yang tersedia dimuat sebelum filter tanggal diterapkan. Filter tanggal mengikuti rentang global dashboard.</p>
</section>
</template>
<style scoped>
.report-manager{color:#eaf0f6}.report-range{display:flex;align-items:end;gap:12px;flex-wrap:wrap;margin:18px 0}.report-range label{display:grid;gap:6px;color:#aab8c8;font-size:12px}.report-range input{background:#0b1119;color:white;border:1px solid #344252;border-radius:8px;padding:10px}.report-manager button{display:inline-flex;align-items:center;gap:8px;background:#ff922e;color:#211407;border:0;border-radius:8px;padding:10px 13px;font-weight:700;cursor:pointer}.report-manager button:disabled{opacity:.5}.report-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:16px 0}.report-kpis article,.report-export-grid article{background:#111923;border:1px solid #293746;border-radius:13px;padding:17px}.report-kpis small{display:block;color:#98a8b8;font-size:12px}.report-kpis b{display:block;font-size:25px;margin-top:8px}.report-export-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px;margin-top:20px}.report-export-grid article>svg{color:#ffad62}.report-export-grid h3{margin:12px 0 7px}.report-export-grid p{color:#9eacbb;font-size:13px;line-height:1.6;min-height:60px}.report-empty{padding:30px;text-align:center;border:1px dashed #354657;border-radius:12px;color:#9aabba}.report-error{color:#ff9aa6}.report-footnote{font-size:12px;color:#93a2b4;line-height:1.6;margin-top:16px}@media(max-width:700px){.report-kpis{grid-template-columns:repeat(2,1fr)}.report-export-grid{grid-template-columns:1fr}}
</style>
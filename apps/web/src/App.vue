<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted, watch } from 'vue'
import SectionPage from './SectionPage.vue'
import AuthPage from './AuthPage.vue'
import InstagramConnect from './InstagramConnect.vue'
import ChannelAccounts from './ChannelAccounts.vue'
import InstagramInsightsPanel from './InstagramInsightsPanel.vue'
import InstagramAudiencePanel from './InstagramAudiencePanel.vue'
import InstagramGrowthPanel from './InstagramGrowthPanel.vue'
import InstagramMediaPanel from './InstagramMediaPanel.vue'
import AnalyticsOverview from './AnalyticsOverview.vue'
import GoalsPanel from './GoalsPanel.vue'
import AccountComparePanel from './AccountComparePanel.vue'
import AlertBell from './AlertBell.vue'
import ActionCenter from './ActionCenter.vue'
import TrendsPanel from './TrendsPanel.vue'
import { commandCenterApi, getApiToken, setApiToken, setSelectedAccountId } from './lib/api'
import { analyticsApi } from './lib/analytics'
import { LogOut, Instagram, Facebook, Youtube, Music2, LayoutDashboard, Inbox, ChartNoAxesColumnIncreasing, GalleryVerticalEnd, Users, TrendingUp, FileText, Bot, Settings, CalendarDays, RefreshCw, Bell, ChevronDown, ChevronRight, Plus, Eye, Heart, MessageCircle, Send, Play, Sparkles, Target, AtSign, X, Check, Search } from 'lucide-vue-next'
const authReady=ref(false), authenticated=ref(false)
const appToast=ref<{type:'success'|'error';message:string}|null>(null)
function handleAppNotification(event:Event){const detail=(event as CustomEvent<{type:'success'|'error';message:string}>).detail;if(detail?.message)appToast.value=detail}
const instagramConnectRef=ref<InstanceType<typeof InstagramConnect> | null>(null)
async function handleAuthenticated(){
 try{await commandCenterApi.me();authenticated.value=true}
 catch{setApiToken(null);authenticated.value=false}
}
const activePlatform=ref('instagram')
const selectedWorkspaceId=ref<number|null>(null)
const connectedInstagramProfile=ref<any>(null)
const profileLoading=ref(false)
const profileLoadError=ref('')
const instagramAccounts=ref<any[]>([])
const selectedAccountId=ref<number|null>(null)
const accountStorageKey=(workspaceId:number)=>`scc_account_${workspaceId}`
function applyAccount(id:number|null){
 selectedAccountId.value=id;setSelectedAccountId(id);analyticsApi.invalidate()
 connectedInstagramProfile.value=instagramAccounts.value.find(a=>a.id===id&&a.status==='connected')??null
 try{if(selectedWorkspaceId.value&&id)localStorage.setItem(accountStorageKey(selectedWorkspaceId.value),String(id))}catch{/* storage unavailable */}
}
async function loadConnectedInstagramProfile(){
 const workspaceId=selectedWorkspaceId.value
 if(!workspaceId){instagramAccounts.value=[];applyAccount(null);profileLoading.value=false;profileLoadError.value='';return}
 profileLoading.value=true;profileLoadError.value=''
 try{
  const result=await commandCenterApi.channels(workspaceId);if(selectedWorkspaceId.value!==workspaceId)return
  instagramAccounts.value=result.data.filter(item=>item.provider==='instagram')
  let saved:number|null=null;try{saved=Number(localStorage.getItem(accountStorageKey(workspaceId)))||null}catch{saved=null}
  const keep=instagramAccounts.value.find(a=>a.id===(selectedAccountId.value??saved)&&a.status==='connected')
  const fallback=instagramAccounts.value.find(a=>a.status==='connected')
  applyAccount((keep??fallback)?.id??null)
 }
 catch(cause){if(selectedWorkspaceId.value===workspaceId){connectedInstagramProfile.value=null;profileLoadError.value=cause instanceof Error?cause.message:'Gagal memeriksa koneksi Instagram.'}}
 finally{if(selectedWorkspaceId.value===workspaceId)profileLoading.value=false}
}
const connectedAccounts=computed(()=>instagramAccounts.value.filter(a=>a.status==='connected'))
// Remount panels when workspace or account changes so every panel reloads.
const contentKey=computed(()=>`${selectedWorkspaceId.value??0}-${selectedAccountId.value??0}`)
watch(selectedWorkspaceId,()=>{selectedAccountId.value=null;void loadConnectedInstagramProfile()},{immediate:true})
// Signs out and returns to the login page; per-account state is reset.
async function logout(){
 if(!window.confirm('Keluar dari Command Center?')) return
 try{await commandCenterApi.logout()}catch{/* token may already be invalid */}
 instagramAccounts.value=[];applyAccount(null)
 authenticated.value=false
}
const platforms=[{id:'instagram',label:'Instagram',icon:Instagram,disabled:false},{id:'tiktok',label:'TikTok',icon:Music2,disabled:true},{id:'facebook',label:'Facebook',icon:Facebook,disabled:true},{id:'youtube',label:'YouTube',icon:Youtube,disabled:true}]
const platformName=computed(()=>platforms.find(p=>p.id===activePlatform.value)?.label??'Instagram')
const platformIcon=computed(()=>platforms.find(p=>p.id===activePlatform.value)?.icon??Instagram)
function selectPlatform(id:string){if(id!=='instagram')return;activePlatform.value='instagram';activeNav.value='Dashboard';if(window.location.hash!=='#dashboard')window.location.hash='dashboard'}
const showAccounts=ref(false), range=ref('7 Hari Terakhir'), showRange=ref(false), showCustomRange=ref(false), customFrom=ref(new Date(Date.now()-6*86400000).toISOString().slice(0,10)), customTo=ref(new Date().toISOString().slice(0,10)), showNotifications=ref(false), activeNav=ref('Dashboard'), lastRefresh=ref('')
const rangeOptions=['Tampilkan Semua','Hari Ini','7 Hari Terakhir','14 Hari Terakhir','30 Hari Terakhir','90 Hari Terakhir','180 Hari Terakhir','365 Hari Terakhir','Bulan Ini']
const rangeLabel=computed(()=>range.value.startsWith('custom:')?'Rentang Kustom':range.value)
const rangeDateLabel=computed(()=>{if(range.value==='Tampilkan Semua')return 'Seluruh periode · tanpa batas tanggal';if(range.value.startsWith('custom:')){const p=range.value.split(':');return p[1]+' – '+p[2]}const end=new Date();const start=new Date(end);const days=range.value==='Hari Ini'?1:range.value==='Bulan Ini'?end.getDate():Number(range.value.match(/\d+/)?.[0]||7);if(range.value==='Bulan Ini')start.setDate(1);else start.setDate(start.getDate()-days+1);const fmt=(d:Date)=>new Intl.DateTimeFormat('id-ID',{day:'2-digit',month:'short',year:'numeric'}).format(d);return fmt(start)+' – '+fmt(end)})
function chooseRange(label:string){range.value=label;showRange.value=false;showCustomRange.value=false}
function applyCustomRange(){if(customFrom.value&&customTo.value&&customFrom.value<=customTo.value){range.value='custom:'+customFrom.value+':'+customTo.value;showRange.value=false;showCustomRange.value=false}}

const awaitingCommentCount=ref(0), awaitingDmCount=ref(0), urgentDmCount=ref(0)
const navItems=computed((): Array<{label:string;icon:any;badge?:string;urgent?:boolean}>=>[
 {label:'Dashboard',icon:LayoutDashboard},
 {label:'Komentar',icon:MessageCircle,urgent:false,...(awaitingCommentCount.value>0?{badge:String(awaitingCommentCount.value)}:{})},
 {label:'Pesan DM',icon:Send,urgent:urgentDmCount.value>0,...(awaitingDmCount.value>0?{badge:String(awaitingDmCount.value)}:{})},
 {label:'Analisa Akun',icon:ChartNoAxesColumnIncreasing},
 {label:'Insight & AI',icon:Sparkles},
 {label:'Konten & Performa',icon:GalleryVerticalEnd},
 {label:'Audiens',icon:Users},
 {label:'Pertumbuhan',icon:TrendingUp},
 {label:'Kompetitor',icon:Target},
 {label:'Tren',icon:TrendingUp},
 {label:'Laporan & Ekspor',icon:FileText},
 {label:'Automasi & Respon',icon:Bot},
 {label:'Pengaturan',icon:Settings}
])
async function refreshInboxBadge(){
 const workspaceId=selectedWorkspaceId.value
 if(!workspaceId){awaitingCommentCount.value=0;awaitingDmCount.value=0;return}
 try{
  const result=await commandCenterApi.actionCenter(workspaceId)
  if(selectedWorkspaceId.value===workspaceId){awaitingCommentCount.value=Math.max(0,Number(result.data.comments)||0);awaitingDmCount.value=Math.max(0,Number(result.data.dms)||0);urgentDmCount.value=Math.max(0,Number(result.data.dm_urgent)||0)}
 }catch{
  // Keep the last successful count; never replace a failed live request with demo data.
 }
}
function openSection(label:string){activeNav.value=label;const slug=label==='Dashboard'?'dashboard':label.toLowerCase().replaceAll(' ','-').replaceAll('&','dan');if(window.location.hash!=='#'+slug)window.location.hash=slug}
function syncHash(){const slug=window.location.hash.slice(1);const match=navItems.value.find(x=>(x.label==='Dashboard'?'dashboard':x.label.toLowerCase().replaceAll(' ','-').replaceAll('&','dan'))===(slug==='inbox'?'komentar':slug));if(match)activeNav.value=match.label}
function refreshDashboard(){lastRefresh.value=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});window.dispatchEvent(new CustomEvent('dashboard-refresh'))}
watch(selectedWorkspaceId,()=>{void refreshInboxBadge()},{immediate:true})
onMounted(()=>{
 void (async()=>{
  if(getApiToken()){
   try{await commandCenterApi.me();authenticated.value=true}
   catch{setApiToken(null);authenticated.value=false}
  }
  authReady.value=true
 })()
 syncHash()
 window.addEventListener('hashchange',syncHash)
 window.addEventListener('dashboard-refresh',refreshInboxBadge)
 window.addEventListener('dashboard-refresh',loadConnectedInstagramProfile)
 window.addEventListener('app-notification',handleAppNotification)
})
onUnmounted(()=>{
 window.removeEventListener('hashchange',syncHash)
 window.removeEventListener('dashboard-refresh',refreshInboxBadge)
 window.removeEventListener('dashboard-refresh',loadConnectedInstagramProfile)
 window.removeEventListener('app-notification',handleAppNotification)
})
</script>
<template>
<AuthPage v-if="authReady && !authenticated" @authenticated="handleAuthenticated"/>
<div v-else-if="authReady && authenticated" class="ig-dashboard">
<aside class="ig-sidebar">
  <div class="ig-brand"><div class="ig-logo"><component :is="platformIcon" :size="30"/></div><div><strong>{{platformName}}<br/>Command Center</strong><small>Analisa · Interaksi · Pertumbuhan</small></div></div>
  <nav class="ig-nav"><button v-for="item in navItems" :key="item.label" :class="{active:activeNav===item.label}" @click="openSection(item.label)"><component :is="item.icon" :size="22"/><span>{{item.label}}</span><b v-if="item.badge" class="nav-badge" :class="{urgent:item.urgent}">{{item.badge}}</b></button></nav>
  <div class="sidebar-wave"><svg viewBox="0 0 300 100" preserveAspectRatio="none"><path d="M0 64 C45 5 60 100 112 56 S190 12 230 48 S270 68 300 20" fill="none" stroke="#ff7a18" stroke-width="2"/><path d="M0 77 C45 25 70 110 120 70 S200 35 245 65 S280 76 300 42" fill="none" stroke="#ffad33" stroke-width="1.5"/></svg></div>
  <ChannelAccounts :workspace-id="selectedWorkspaceId" @disconnected="loadConnectedInstagramProfile"/><button class="manage-accounts" @click="showAccounts=!showAccounts"><Plus :size="18"/> Kelola Akun Lain</button>
</aside>
<main class="ig-main">
<header class="ig-topbar"><div class="platform-switcher" role="group" aria-label="Pilih platform media sosial"><button v-for="p in platforms" :key="p.id" class="platform-icon" :class="[p.id,{selected:activePlatform===p.id}]" :aria-label="p.label" :title="p.disabled ? p.label+' — segera hadir setelah Instagram selesai' : p.label" :disabled="p.disabled" :aria-disabled="p.disabled" @click="selectPlatform(p.id)"><component :is="p.icon" :size="19"/></button></div><label v-if="connectedAccounts.length>1" class="account-select" title="Pilih akun Instagram yang dianalisa"><Instagram :size="16"/><select :value="selectedAccountId ?? ''" aria-label="Akun Instagram" @change="applyAccount(Number(($event.target as HTMLSelectElement).value))"><option v-for="a in connectedAccounts" :key="a.id" :value="a.id">@{{a.username}}</option></select></label><InstagramConnect ref="instagramConnectRef" :show-trigger="false" @workspace-change="selectedWorkspaceId=$event" @logged-out="authenticated=false"/><div class="mobile-brand"><component :is="platformIcon" :size="20"/> {{platformName}} Command Center</div><div class="top-spacer"></div><button class="top-connect-instagram" @click="instagramConnectRef?.openDialog()"><Instagram :size="17"/> Hubungkan Instagram</button><div class="range-wrap"><button class="range-btn" @click="showRange=!showRange"><CalendarDays :size="18"/><span><b>{{rangeLabel}}</b><small>{{rangeDateLabel}}</small></span><ChevronDown :size="17"/></button><div v-if="showRange" class="range-menu"><button v-for="r in rangeOptions" :key="r" @click="chooseRange(r)">{{r}}</button><button @click="showCustomRange=!showCustomRange">Rentang Kustom…</button><div v-if="showCustomRange" class="range-custom"><label>Dari<input type="date" v-model="customFrom"/></label><label>Sampai<input type="date" v-model="customTo"/></label><button :disabled="!customFrom||!customTo||customFrom>customTo" @click="applyCustomRange">Terapkan</button></div></div></div><button class="top-icon" aria-label="Refresh" :title="lastRefresh ? 'Terakhir diperbarui '+lastRefresh : 'Perbarui tampilan'" @click="refreshDashboard"><RefreshCw :size="20"/></button><AlertBell :workspace-id="selectedWorkspaceId" @open-section="openSection"/><div class="top-avatar" :title="connectedInstagramProfile ? connectedInstagramProfile.username : 'Instagram belum terhubung'"><img v-if="connectedInstagramProfile?.metadata?.profile_picture_url" :src="connectedInstagramProfile.metadata.profile_picture_url" :alt="connectedInstagramProfile.username || 'Foto profil Instagram'" referrerpolicy="no-referrer"/><Instagram v-else :size="19"/></div><button class="top-logout" title="Keluar" aria-label="Keluar dari akun" @click="logout"><LogOut :size="18"/></button></header>
<div v-if="activeNav==='Dashboard'" :key="'dash-'+contentKey" class="ig-content">
<section class="ig-title-row"><div><div class="ig-eyebrow">SOCIAL MEDIA ANALYTICS / INSTAGRAM</div><h1>Dashboard Command Center</h1><p>Ringkasan akun dan aktivitas Instagram yang benar-benar terhubung ke workspace ini.</p></div></section>
<section v-if="profileLoading" class="dashboard-connection-state"><div class="connection-icon"><RefreshCw :size="25"/></div><div><h2>Memeriksa koneksi Instagram…</h2><p>Dashboard sedang memeriksa akun yang terhubung ke workspace ini.</p></div></section>
<section v-else-if="!connectedInstagramProfile" class="dashboard-connection-state disconnected">
<div class="connection-icon"><Instagram :size="28"/></div>
<div class="connection-copy"><span class="connection-eyebrow">INSTAGRAM BELUM TERHUBUNG</span><h2>Hubungkan akun Instagram untuk melihat dashboard</h2><p v-if="profileLoadError">{{profileLoadError}}</p><p v-else-if="selectedWorkspaceId">Workspace ini belum memiliki akun Instagram yang terhubung. Data analitik, audiens, pertumbuhan, dan konten akan muncul setelah akun berhasil diotorisasi.</p><p v-else>Belum ada workspace yang dipilih. Pilih atau buat workspace, lalu hubungkan akun Instagram Professional (Business atau Creator).</p><button @click="instagramConnectRef?.openDialog()"><Instagram :size="17"/> Hubungkan Instagram</button></div>
</section>
<template v-else>
<ActionCenter :workspace-id="selectedWorkspaceId" @open-section="openSection"/>
<AnalyticsOverview :workspace-id="selectedWorkspaceId" :date-range="range" compact @open-section="openSection"/>
<GoalsPanel :workspace-id="selectedWorkspaceId"/>
<AccountComparePanel v-if="instagramAccounts.length>1" :workspace-id="selectedWorkspaceId" :date-range="range" :selected-id="selectedAccountId" @select="applyAccount"/>
<InstagramInsightsPanel :workspace-id="selectedWorkspaceId" :date-range="range"/>
<InstagramAudiencePanel :workspace-id="selectedWorkspaceId" :date-range="range"/>
<InstagramGrowthPanel :workspace-id="selectedWorkspaceId" :date-range="range"/>
<InstagramMediaPanel :workspace-id="selectedWorkspaceId" :date-range="range"/>
</template>
<footer class="ig-footer"><span>© 2026 Instagram Command Center</span><span><i></i> Data live hanya tersedia setelah akun diotorisasi Meta</span><nav class="ig-footer-links" aria-label="Tautan legal"><a href="/privacy-policy" target="_blank" rel="noopener noreferrer">Kebijakan Privasi</a><a href="/terms" target="_blank" rel="noopener noreferrer">Ketentuan Layanan</a></nav></footer>
</div>
<SectionPage v-else :key="'sec-'+contentKey" :section="activeNav" :platform="activePlatform" :workspace-id="selectedWorkspaceId" :date-range="range" @workspace-change="id=>{selectedWorkspaceId=id;instagramConnectRef?.selectWorkspace(id)}" @workspaces-changed="instagramConnectRef?.refresh()"/>
</main>
<div v-if="appToast" class="app-toast" :class="appToast.type" role="status" aria-live="polite"><Check v-if="appToast.type==='success'"/><X v-else/><span>{{appToast.message}}</span><button aria-label="Tutup notifikasi" @click="appToast=null"><X :size="15"/></button></div>
<div v-if="showAccounts" class="account-mobile-backdrop" @click.self="showAccounts=false"><div class="account-mobile-sheet"><button class="sheet-close" aria-label="Tutup" @click="showAccounts=false"><X/></button><h3>Akun {{platformName}} terhubung</h3><ChannelAccounts :workspace-id="selectedWorkspaceId" @disconnected="loadConnectedInstagramProfile"/><button @click="showAccounts=false;instagramConnectRef?.openDialog()"><Plus :size="18"/><span><b>Hubungkan akun lain</b><small>Login melalui Meta (Instagram Business/Creator)</small></span></button></div></div>
</div>
</template>
<style>
.top-logout{display:grid;place-items:center;width:40px;height:40px;margin-left:8px;flex:none;border-radius:12px;border:1px solid #3a2c20;background:#141016;color:#ffcf9e;cursor:pointer}.top-logout:hover{border-color:#ff922b}
.nav-badge.urgent{background:#e5484d!important;box-shadow:0 0 0 3px #e5484d33}
.account-select{display:flex;align-items:center;gap:6px;height:48px;padding:0 10px;border:1px solid #3a2c20;border-radius:12px;background:#141016;color:#ffcf9e}.account-select select{background:transparent;border:0;color:#f7f2ed;font:inherit;font-size:13px;font-weight:700;max-width:170px;cursor:pointer}.account-select option{background:#141016}
@media(max-width:600px){.account-select{order:4;flex:1 1 100%;height:40px}.account-select select{max-width:none;flex:1}}
.app-toast{position:fixed;right:24px;bottom:24px;z-index:3000;display:flex;align-items:center;gap:11px;max-width:min(440px,calc(100vw - 32px));padding:14px 16px;border:1px solid #286b51;border-radius:12px;background:#10251e;color:#c8ffe6;box-shadow:0 14px 42px #0009;font-size:13px}.app-toast.error{border-color:#7a3842;background:#2b151a;color:#ffd8de}.app-toast span{flex:1}.app-toast button{display:grid;place-items:center;border:0;background:transparent;color:inherit;cursor:pointer}
</style>

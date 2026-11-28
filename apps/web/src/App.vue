<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue'
import SectionPage from './SectionPage.vue'
import InstagramConnect from './InstagramConnect.vue'
import ChannelAccounts from './ChannelAccounts.vue'
import { Instagram, Facebook, Youtube, Music2, LayoutDashboard, Inbox, ChartNoAxesColumnIncreasing, GalleryVerticalEnd, Users, TrendingUp, FileText, Bot, Settings, CalendarDays, RefreshCw, Bell, ChevronDown, ChevronRight, Plus, Eye, Heart, MessageCircle, Send, Play, Sparkles, AtSign, X, Check, Search } from 'lucide-vue-next'
type Account={id:string;name:string;handle:string;initials:string;avatar:string;followers:string;following:string;posts:string;engagement:string}
const accounts:Account[]=[
{id:'dmasiv',name:"D'MASIV",handle:'@dmasiv',initials:'DM',avatar:'https://i.pravatar.cc/120?img=12',followers:'1.284.520',following:'842',posts:'2.416',engagement:'5,82%'},
{id:'fachry',name:'Fachry Hidayat',handle:'@fachry2204',initials:'FH',avatar:'https://i.pravatar.cc/120?img=11',followers:'158.240',following:'623',posts:'1.284',engagement:'4,78%'},
{id:'soundfresh',name:'Soundfresh.ID',handle:'@soundfresh.id',initials:'SF',avatar:'https://i.pravatar.cc/120?img=47',followers:'42.860',following:'512',posts:'386',engagement:'6,24%'},
{id:'dimensi',name:'Dimensi Suara',handle:'@dimensisuara',initials:'DS',avatar:'https://i.pravatar.cc/120?img=44',followers:'18.420',following:'304',posts:'218',engagement:'5,16%'}
]
const activePlatform=ref('instagram')
const selectedWorkspaceId=ref<number|null>(null)
const platforms=[{id:'instagram',label:'Instagram',icon:Instagram,disabled:false},{id:'tiktok',label:'TikTok',icon:Music2,disabled:true},{id:'facebook',label:'Facebook',icon:Facebook,disabled:true},{id:'youtube',label:'YouTube',icon:Youtube,disabled:true}]
const platformName=computed(()=>platforms.find(p=>p.id===activePlatform.value)?.label??'Instagram')
const platformIcon=computed(()=>platforms.find(p=>p.id===activePlatform.value)?.icon??Instagram)
const audienceLabel=computed(()=>activePlatform.value==='youtube'?'Subscriber':activePlatform.value==='facebook'?'Pengikut Halaman':'Pengikut')
const postsLabel=computed(()=>activePlatform.value==='youtube'?'Video':activePlatform.value==='tiktok'?'Video':'Konten')
const platformMetrics=computed(()=>{
 const map:any={
 instagram:{reach:'Jangkauan',views:'Impresi',interaction:'Interaksi',content:'Performa Konten Terbaik',chart:'Pertumbuhan Pengikut',reachValue:'1.923.440',viewsValue:'3.845.772',interactionValue:'91.860'},
 tiktok:{reach:'Jangkauan Video',views:'Video Views',interaction:'Interaksi Video',content:'Video Berkinerja Terbaik',chart:'Pertumbuhan Pengikut',reachValue:'2.183.440',viewsValue:'4.245.772',interactionValue:'191.860'},
 facebook:{reach:'Jangkauan Halaman',views:'Tayangan',interaction:'Interaksi Halaman',content:'Konten Halaman Terbaik',chart:'Pertumbuhan Pengikut Halaman',reachValue:'923.440',viewsValue:'1.845.772',interactionValue:'51.860'},
 youtube:{reach:'Penonton Unik',views:'Views',interaction:'Waktu Tonton',content:'Video Terpopuler',chart:'Pertumbuhan Subscriber',reachValue:'823.440',viewsValue:'3.245.772',interactionValue:'18.860 jam'}
 };
 return map[activePlatform.value]??map.instagram
})
function selectPlatform(id:string){if(id!=='instagram')return;activePlatform.value='instagram';activeNav.value='Dashboard';if(window.location.hash!=='#dashboard')window.location.hash='dashboard'}
const activeId=ref('dmasiv'), showAccounts=ref(false), range=ref('7 Hari Terakhir'), showRange=ref(false), showNotifications=ref(false), activeNav=ref('Dashboard'), lastRefresh=ref('')
const account=computed(()=>accounts.find(a=>a.id===activeId.value)??accounts[0])
const comments=[
{user:'musikindonesia_id',text:'Keren banget penampilannya, sukses terus! 🔥',time:'2 menit lalu',avatar:'https://i.pravatar.cc/80?img=13'},
{user:'masivers_official',text:'Mantap abang 👏 ditunggu karya berikutnya!',time:'5 menit lalu',avatar:'https://i.pravatar.cc/80?img=14'},
{user:'dimaspratama__',text:'Boleh sharing cerita di balik lagu ini?',time:'7 menit lalu',avatar:'https://i.pravatar.cc/80?img=15'},
{user:'sarah.tech',text:'Ini pakai tools apa ya?',time:'10 menit lalu',avatar:'https://i.pravatar.cc/80?img=16'},
{user:'studio13nadi',text:'Keren! Semangat terus 🚀',time:'12 menit lalu',avatar:'https://i.pravatar.cc/80?img=17'}
]
const unreadComments=ref(67), unreadDM=ref(57)
const navItems=[{label:'Dashboard',icon:LayoutDashboard},{label:'Inbox',icon:Inbox,badge:'124'},{label:'Analisa Akun',icon:ChartNoAxesColumnIncreasing},{label:'Konten & Performa',icon:GalleryVerticalEnd},{label:'Audiens',icon:Users},{label:'Pertumbuhan',icon:TrendingUp},{label:'Laporan & Ekspor',icon:FileText},{label:'Automasi & Respon',icon:Bot},{label:'Pengaturan',icon:Settings}]
const growth=[38,47,55,54,66,76,87]
const maxGrowth=Math.max(...growth)
function selectAccount(id:string){activeId.value=id;showAccounts.value=false}
function openSection(label:string){activeNav.value=label;const slug=label==='Dashboard'?'dashboard':label.toLowerCase().replaceAll(' ','-').replaceAll('&','dan');if(window.location.hash!=='#'+slug)window.location.hash=slug}
function syncHash(){const slug=window.location.hash.slice(1);const match=navItems.find(x=>(x.label==='Dashboard'?'dashboard':x.label.toLowerCase().replaceAll(' ','-').replaceAll('&','dan'))===slug);if(match)activeNav.value=match.label}
function refreshDashboard(){lastRefresh.value=new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});window.dispatchEvent(new CustomEvent('dashboard-refresh'))}
onMounted(()=>{syncHash();window.addEventListener('hashchange',syncHash)})
onUnmounted(()=>window.removeEventListener('hashchange',syncHash))
</script>
<template>
<div class="ig-dashboard">
<aside class="ig-sidebar">
  <div class="ig-brand"><div class="ig-logo"><component :is="platformIcon" :size="30"/></div><div><strong>{{platformName}}<br/>Command Center</strong><small>Analisa · Interaksi · Pertumbuhan</small></div></div>
  <nav class="ig-nav"><button v-for="item in navItems" :key="item.label" :class="{active:activeNav===item.label}" @click="openSection(item.label)"><component :is="item.icon" :size="22"/><span>{{item.label}}</span><b v-if="item.badge" class="nav-badge">{{item.badge}}</b></button></nav>
  <div class="sidebar-wave"><svg viewBox="0 0 300 100" preserveAspectRatio="none"><path d="M0 64 C45 5 60 100 112 56 S190 12 230 48 S270 68 300 20" fill="none" stroke="#ff7a18" stroke-width="2"/><path d="M0 77 C45 25 70 110 120 70 S200 35 245 65 S280 76 300 42" fill="none" stroke="#ffad33" stroke-width="1.5"/></svg></div>
  <div class="ig-account-mini"><img :src="account.avatar"/><div><strong>{{account.handle}}</strong><small>{{account.name}}</small><span><i></i> Akun demo · belum tersinkron</span></div></div>
  <InstagramConnect @workspace-change="selectedWorkspaceId=$event"/><ChannelAccounts :workspace-id="selectedWorkspaceId"/><button class="manage-accounts" @click="showAccounts=!showAccounts"><Plus :size="18"/> Kelola Akun Lain</button>
</aside>
<main class="ig-main">
<header class="ig-topbar"><div class="platform-switcher" role="group" aria-label="Pilih platform media sosial"><button v-for="p in platforms" :key="p.id" class="platform-icon" :class="[p.id,{selected:activePlatform===p.id}]" :aria-label="p.label" :title="p.disabled ? p.label+' — segera hadir setelah Instagram selesai' : p.label" :disabled="p.disabled" :aria-disabled="p.disabled" @click="selectPlatform(p.id)"><component :is="p.icon" :size="19"/></button></div><div class="mobile-brand"><component :is="platformIcon" :size="20"/> {{platformName}} Command Center</div><div class="top-spacer"></div><div class="range-wrap"><button class="range-btn" @click="showRange=!showRange"><CalendarDays :size="18"/><span><b>{{range}}</b><small>20 Nov – 26 Nov 2026</small></span><ChevronDown :size="17"/></button><div v-if="showRange" class="range-menu"><button v-for="r in ['Hari Ini','7 Hari Terakhir','30 Hari Terakhir','90 Hari Terakhir']" @click="range=r;showRange=false">{{r}}</button></div></div><button class="top-icon" aria-label="Refresh" :title="lastRefresh ? 'Terakhir diperbarui '+lastRefresh : 'Perbarui tampilan'" @click="refreshDashboard"><RefreshCw :size="20"/></button><div class="notification-wrap"><button class="top-icon" @click="showNotifications=!showNotifications"><Bell :size="20"/><i></i></button><div v-if="showNotifications" class="notification-pop"><b>Notifikasi</b><p>Ada komentar dan DM yang perlu dibalas.</p></div></div><img class="top-avatar" :src="account.avatar"/></header>
<div v-if="activeNav==='Dashboard'" class="ig-content">
<section class="ig-title-row"><div><div class="ig-eyebrow">SOCIAL MEDIA ANALYTICS / {{platformName.toUpperCase()}}</div><h1>Dashboard Command Center</h1><p>Monitoring, analisa, dan kelola performa serta interaksi {{platformName}} dalam satu tempat.</p></div></section>
<section class="account-hero">
  <div class="account-select-area"><button class="account-current" @click="showAccounts=!showAccounts"><div class="insta-app-icon"><Instagram :size="32"/></div><img :src="account.avatar" class="hero-avatar"/><div class="hero-name"><strong>{{account.handle}} <span class="verified">✓</span></strong><small>{{account.name}}</small><em>Creator · Official Account</em></div><ChevronDown class="account-chevron" :size="18"/></button>
  <div v-if="showAccounts" class="account-dropdown"><div class="dropdown-title">Pilih akun {{platformName}}</div><button v-for="a in accounts" :key="a.id" @click="selectAccount(a.id)"><img :src="a.avatar"/><span><b>{{a.handle}}</b><small>{{a.name}}</small></span><Check v-if="a.id===activeId" :size="17"/></button><button class="add-account" @click="showAccounts=false;openSection('Pengaturan')"><Plus :size="16"/> Tambah akun {{platformName}}</button></div></div>
  <div class="hero-stat"><strong>{{account.followers}}</strong><span>{{audienceLabel}}</span><small>+4,6% ↑</small></div><div class="hero-stat"><strong>{{account.following}}</strong><span>Mengikuti</span></div><div class="hero-stat"><strong>{{account.posts}}</strong><span>{{postsLabel}}</span></div><div class="hero-engagement"><span>Engagement Rate</span><strong>{{account.engagement}}</strong><em>↑ +1,23%</em></div><div class="hero-spark"><svg viewBox="0 0 150 58"><defs><linearGradient id="spark" x1="0" x2="1"><stop stop-color="#ff7a18"/><stop offset="1" stop-color="#ffd166"/></linearGradient></defs><path d="M2 48 C20 44 20 16 40 27 S61 40 76 19 S101 7 112 22 S135 10 148 3" fill="none" stroke="url(#spark)" stroke-width="3" stroke-linecap="round"/></svg></div>
</section>
<section class="metric-grid">
<article class="metric-card cyan"><div class="metric-icon"><Play :size="29"/></div><div><span>{{platformMetrics.reach}}</span><strong>{{platformMetrics.reachValue}}</strong><small>↑ +12,8%</small></div></article>
<article class="metric-card orange"><div class="metric-icon"><Eye :size="29"/></div><div><span>{{platformMetrics.views}}</span><strong>{{platformMetrics.viewsValue}}</strong><small>↑ +18,4%</small></div></article>
<article class="metric-card amber"><div class="metric-icon"><Users :size="29"/></div><div><span>{{platformMetrics.interaction}}</span><strong>{{platformMetrics.interactionValue}}</strong><small>↑ +21,9%</small></div></article>
<article class="metric-card gold"><div class="metric-icon"><Heart :size="29"/></div><div><span>Engagement Rate</span><strong>{{account.engagement}}</strong><small>↑ +1,23%</small></div></article>
</section>
<div class="dashboard-columns">
<div class="dashboard-center">
<div class="analytics-row">
<article class="neon-panel growth-panel"><header><TrendingUp/><h2>{{platformMetrics.chart}}</h2></header><div class="growth-total">+6.980 <small>(+4,6%)</small></div><div class="growth-chart"><div class="y-labels"><span>160K</span><span>158K</span><span>156K</span><span>154K</span><span>152K</span><span>150K</span></div><svg viewBox="0 0 500 190" preserveAspectRatio="none"><defs><linearGradient id="area" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#ff861f" stop-opacity=".5"/><stop offset="1" stop-color="#ff861f" stop-opacity=".02"/></linearGradient></defs><g class="chart-grid"><path v-for="y in [15,48,81,114,147,180]" :key="y" :d="'M0 '+y+' H500'"/></g><path d="M0 158 L83 132 L166 107 L250 105 L333 78 L416 54 L498 35 L498 180 L0 180 Z" fill="url(#area)"/><polyline points="0,158 83,132 166,107 250,105 333,78 416,54 498,35" fill="none" stroke="#ff8b22" stroke-width="3"/><g v-for="p in [{x:0,y:158},{x:83,y:132},{x:166,y:107},{x:250,y:105},{x:333,y:78},{x:416,y:54},{x:498,y:35}]" :key="p.x"><circle :cx="p.x" :cy="p.y" r="4.5" fill="#fff" stroke="#ff8b22" stroke-width="3"/></g></svg></div><div class="chart-dates"><span>20 Nov</span><span>21 Nov</span><span>22 Nov</span><span>23 Nov</span><span>24 Nov</span><span>25 Nov</span><span>26 Nov</span></div></article>
<article class="neon-panel reach-panel"><header><ChartNoAxesColumnIncreasing/><h2>Sumber Jangkauan</h2></header><div class="reach-content"><div class="donut"><div><strong>1,92M</strong><small>Jangkauan</small></div></div><ul><li><i class="pink"></i>Reels <b>58,4%</b></li><li><i class="blue"></i>Postingan <b>18,7%</b></li><li><i class="yellow"></i>Story <b>12,3%</b></li><li><i class="purple"></i>Eksplor <b>7,1%</b></li><li><i class="gray"></i>Lainnya <b>3,5%</b></li></ul></div></article>
</div>
<div class="lower-row">
<article class="neon-panel performance-panel"><header><GalleryVerticalEnd/><h2>{{platformMetrics.content}}</h2><button @click="openSection('Konten & Performa')">Lihat Semua <ChevronRight :size="15"/></button></header><div class="content-cards"><div class="content-thumb thumb-one"><img src="https://i.pravatar.cc/180?img=12"/><b>LIVE PERFORMANCE</b><small>312,4K views</small></div><div class="content-thumb thumb-two"><b>D'MASIV</b><span>Single terbaru<br/>Dengarkan sekarang</span><small>248,7K views</small></div><div class="content-thumb thumb-three"><b>BEHIND THE MUSIC</b><span>Cerita di balik lagu</span><small>197,6K views</small></div></div><div class="content-stats"><span><Play/> 312,4K</span><span><Heart/> 14,2K</span><span><MessageCircle/> 528</span><span><Play/> 248,7K</span><span><Heart/> 10,3K</span></div></article>
<article class="neon-panel audience-panel"><header><Users/><h2>Insight Audiens</h2><button @click="openSection('Audiens')">Lihat Detail <ChevronRight :size="15"/></button></header><div class="audience-gender"><div><b>Jenis Kelamin</b><p><span class="gender-male">♂</span> 68,4% Laki-laki</p><p><span class="gender-female">♀</span> 31,6% Perempuan</p></div><div class="age-list"><b>Rentang Usia (Top 3)</b><span>25–34 th <i><em style="width:84%"></em></i>42,7%</span><span>18–24 th <i><em style="width:55%"></em></i>28,3%</span><span>35–44 th <i><em style="width:34%"></em></i>17,6%</span></div></div><div class="location-tags"><b>⌖ Lokasi Teratas</b><div><span>Jakarta&nbsp; 28,4%</span><span>Bandung&nbsp; 9,7%</span><span>Surabaya&nbsp; 7,9%</span><span>Lainnya&nbsp; 54,0%</span></div></div></article>
</div>
</div>
<aside class="right-rail">
<article class="unread-card comments"><div class="unread-icon"><MessageCircle :size="30"/></div><div><b>Komentar Belum Dibaca</b><strong>{{unreadComments}}</strong></div><button @click="openSection('Inbox')">Lihat <ChevronRight :size="15"/></button></article>
<article class="unread-card dms"><div class="unread-icon"><Send :size="30"/></div><div><b>DM Belum Dibaca</b><strong>{{unreadDM}}</strong></div><button @click="openSection('Inbox')">Lihat <ChevronRight :size="15"/></button></article>
<article class="neon-panel recent-comments"><header><div><MessageCircle/><h2>Komentar Terbaru</h2></div><button @click="openSection('Inbox')">Lihat Semua <ChevronRight :size="14"/></button></header><div class="comment-list"><div v-for="c in comments" :key="c.user" class="comment-row"><img :src="c.avatar"/><div><b>{{c.user}}</b><p>{{c.text}}</p></div><time>{{c.time}}</time><i></i></div></div></article>
</aside>
</div>
<footer class="ig-footer"><span>© 2026 Instagram Command Center · D'MASIV</span><span><i></i> Data simulasi · Belum terhubung ke Instagram API</span></footer>
</div>
<SectionPage v-else :section="activeNav" :platform="activePlatform" :workspace-id="selectedWorkspaceId"/>
</main>
<div v-if="showAccounts" class="account-mobile-backdrop" @click.self="showAccounts=false"><div class="account-mobile-sheet"><button class="sheet-close" @click="showAccounts=false"><X/></button><h3>Pilih akun {{platformName}}</h3><button v-for="a in accounts" :key="a.id" @click="selectAccount(a.id)"><img :src="a.avatar"/><span><b>{{a.handle}}</b><small>{{a.name}}</small></span><Check v-if="a.id===activeId"/></button><p>Mode desain · Akun belum terhubung</p></div></div>
</div>
</template>
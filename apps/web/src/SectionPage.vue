<script setup lang="ts">
import { computed, ref, onMounted, watch } from 'vue'
import InboxPanel from './InboxPanel.vue'
import DraftPanel from './DraftPanel.vue'
import TemplatePanel from './TemplatePanel.vue'
import ReportPanel from './ReportPanel.vue'
import InstagramInsightsPanel from './InstagramInsightsPanel.vue'
import InstagramMediaPanel from './InstagramMediaPanel.vue'
import { commandCenterApi } from './lib/api'
import { Facebook, Youtube, Music2, Search, Filter, CheckCheck, Send, MessageCircle, Heart, Eye, Play, MoreHorizontal, Download, CalendarDays, TrendingUp, Users, Clock, Plus, Trash2, Save, Zap, Bell, Shield, Instagram, ChevronRight, BarChart3, FileSpreadsheet, FileText, Settings2, Sparkles } from 'lucide-vue-next'
const props=defineProps<{section:string;platform?:string;workspaceId?:number|null}>()
const platformName=computed(()=>({instagram:'Instagram',tiktok:'TikTok',facebook:'Facebook',youtube:'YouTube'}[props.platform??'instagram']??'Instagram'))
const platformIcon=computed(()=>({instagram:Instagram,tiktok:Music2,facebook:Facebook,youtube:Youtube}[props.platform??'instagram']??Instagram))
const platformProfile=computed(()=>{
 const profiles:any={
 instagram:{audience:'Pengikut',reach:'Jangkauan',views:'Impresi',engagement:'Engagement Rate',content:'Reels & Postingan',inbox:'Komentar & DM',growth:'Pertumbuhan Pengikut',primary:'Reels',secondary:'Story',publish:'Konten Instagram',identity:'Akun Media Sosial',sample:'Data simulasi Instagram'},
 tiktok:{audience:'Pengikut',reach:'Jangkauan Video',views:'Video Views',engagement:'Engagement Rate',content:'Video & LIVE',inbox:'Komentar & Pesan',growth:'Pertumbuhan Pengikut',primary:'Video',secondary:'LIVE',publish:'Video TikTok',identity:'Akun TikTok',sample:'Data simulasi TikTok'},
 facebook:{audience:'Pengikut Halaman',reach:'Jangkauan Halaman',views:'Tayangan',engagement:'Interaksi Halaman',content:'Reels & Postingan',inbox:'Komentar & Messenger',growth:'Pertumbuhan Pengikut',primary:'Reels',secondary:'Postingan',publish:'Postingan Facebook',identity:'Halaman Facebook',sample:'Data simulasi Facebook'},
 youtube:{audience:'Subscriber',reach:'Penonton Unik',views:'Views',engagement:'Rasio Interaksi',content:'Video & Shorts',inbox:'Komentar & Live Chat',growth:'Pertumbuhan Subscriber',primary:'Video',secondary:'Shorts',publish:'Video YouTube',identity:'Channel YouTube',sample:'Data simulasi YouTube'}
 };
 return profiles[props.platform??'instagram']??profiles.instagram
})
const titleMap:Record<string,string>={'Inbox':'Inbox & Interaksi','Analisa Akun':'Analisa Akun','Konten & Performa':'Konten & Performa','Audiens':'Analisa Audiens','Pertumbuhan':'Pertumbuhan Akun','Laporan & Ekspor':'Laporan & Ekspor','Automasi & Respon':'Automasi & Respon','Pengaturan':'Pengaturan'}
const subtitleMap=computed<Record<string,string>>(()=>({
 Inbox:`Kelola ${platformProfile.value.inbox.toLowerCase()} dari ${platformName.value} D'MASIV.`,
 'Analisa Akun':`Pantau ${platformProfile.value.reach.toLowerCase()}, ${platformProfile.value.views.toLowerCase()}, dan ${platformProfile.value.engagement.toLowerCase()}.`,
 'Konten & Performa':`Kelola ${platformProfile.value.content.toLowerCase()} dan evaluasi performa D'MASIV.`,
 Audiens:`Kenali karakteristik, demografi, dan waktu aktif ${platformProfile.value.audience.toLowerCase()}.`,
 Pertumbuhan:`Pantau ${platformProfile.value.growth.toLowerCase()} dan target komunitas Masivers.`,
 'Laporan & Ekspor':`Buat dan unduh laporan performa ${platformName.value}.`,
 'Automasi & Respon':`Atur automasi ${platformProfile.value.inbox.toLowerCase()} dan alur moderasi.`,
 Pengaturan:`Kelola koneksi ${platformProfile.value.identity.toLowerCase()}, notifikasi, dan preferensi workspace.`
}))
const tab=ref('Komentar'), search=ref(''), selected=ref(0), reply=ref(''), sent=ref(false), period=ref('7 hari'), dateFrom=ref('2026-11-20'), dateTo=ref('2026-11-26'), showFilter=ref(false), reportReady=ref(false)
const contentFilter=ref('Semua Konten'), showCreateModal=ref(false), draftTitle=ref(''), draftType=ref('Reels'), detailPost=ref<any>(null), feedback=ref(''), showDateEditor=ref(false), settingsSection=ref('Akun Media Sosial'), showTemplateModal=ref(false), templateName=ref(''), templateText=ref('')
type CommentItem={id:number;user:string;avatar:string;time:string;post:string;text:string;unread:boolean;reply?:string}
const comments=ref<CommentItem[]>([
{id:1,user:'musikindonesia_id',avatar:'https://i.pravatar.cc/100?img=13',time:'2 menit lalu',post:'Cuplikan konser Jakarta',text:'Keren banget penampilannya! Lagu ini selalu punya tempat di hati 🔥',unread:true},
{id:2,user:'masivers_official',avatar:'https://i.pravatar.cc/100?img=14',time:'5 menit lalu',post:'Foto bersama Masivers',text:'Mantap abang! Ditunggu konser berikutnya 👏',unread:true},
{id:3,user:'dimaspratama__',avatar:'https://i.pravatar.cc/100?img=15',time:'7 menit lalu',post:'Behind the song',text:'Boleh sharing cerita di balik lagu ini?',unread:true},
{id:4,user:'sarah.tech',avatar:'https://i.pravatar.cc/100?img=16',time:'10 menit lalu',post:'Studio session',text:'Ini proses recording-nya pakai alat apa saja?',unread:false},
{id:5,user:'studio13nadi',avatar:'https://i.pravatar.cc/100?img=17',time:'12 menit lalu',post:'Promo single terbaru',text:'D’MASIV selalu keren! Semangat terus 🚀',unread:true},
{id:6,user:'raka.music',avatar:'https://i.pravatar.cc/100?img=18',time:'18 menit lalu',post:'Cuplikan konser Jakarta',text:'Setlist kemarin apa saja min?',unread:false}
])
const dms=ref([
{id:11,user:'Nadia Putri',handle:'@nadia.putri',avatar:'https://i.pravatar.cc/100?img=47',time:'1 menit lalu',text:'Halo min, kapan D’MASIV ke Surabaya lagi?',unread:true,messages:[{from:'them',text:'Halo min, kapan D’MASIV ke Surabaya lagi?'},{from:'them',text:'Aku dan teman-teman Masivers sudah kangen nonton langsung 🥹'}]},
{id:12,user:'Masivers Bandung',handle:'@masivers.bdg',avatar:'https://i.pravatar.cc/100?img=48',time:'8 menit lalu',text:'Mau tanya untuk fan meeting berikutnya.',unread:true,messages:[{from:'them',text:'Mau tanya untuk fan meeting berikutnya.'}]},
{id:13,user:'Andi Pratama',handle:'@andipratama',avatar:'https://i.pravatar.cc/100?img=49',time:'25 menit lalu',text:'Terima kasih sudah follow back!',unread:false,messages:[{from:'them',text:'Terima kasih sudah follow back!'}]}
])
const posts=ref([
{id:1,type:'Reels',title:'Live Performance — Jangan Menyerah',date:'26 Nov 2026',image:'https://images.unsplash.com/photo-1501386761578-eac5c94b800a?w=700',views:'312,4K',reach:'228,6K',likes:'14,2K',comments:'528',shares:'1.240',rate:'8,4%'},
{id:2,type:'Carousel',title:'Momen bersama Masivers',date:'24 Nov 2026',image:'https://images.unsplash.com/photo-1492684223066-81342ee5ff30?w=700',views:'248,7K',reach:'184,2K',likes:'10,3K',comments:'412',shares:'860',rate:'7,1%'},
{id:3,type:'Reels',title:'Behind The Song — Cerita Lagu',date:'22 Nov 2026',image:'https://images.unsplash.com/photo-1516280440614-37939bbacd81?w=700',views:'197,6K',reach:'152,8K',likes:'8,9K',comments:'321',shares:'720',rate:'6,8%'},
{id:4,type:'Foto',title:'Studio Session D’MASIV',date:'20 Nov 2026',image:'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?w=700',views:'156,2K',reach:'118,4K',likes:'7,4K',comments:'208',shares:'430',rate:'5,9%'}
])
const filteredPosts=computed(()=>posts.value.filter(p=>contentFilter.value==='Semua Konten'||p.type===contentFilter.value))
const filteredComments=computed(()=>comments.value.filter(c=>(tab.value==='Belum Dibaca'?c.unread:true)&&(!search.value||[c.user,c.text].join(' ').toLowerCase().includes(search.value.toLowerCase()))))
const filteredDms=computed(()=>dms.value.filter(c=>(tab.value==='Belum Dibaca'?c.unread:true)&&(!search.value||[c.user,c.text].join(' ').toLowerCase().includes(search.value.toLowerCase()))))
const activeComment=computed(()=>filteredComments.value[selected.value]??filteredComments.value[0])
const activeDm=computed(()=>filteredDms.value[selected.value]??filteredDms.value[0])
const replyTemplates=ref([{name:'Salam Masivers',text:'Halo Masivers! Terima kasih sudah selalu mendukung D’MASIV. Salam hangat! ❤️'},{name:'Info Jadwal Konser',text:'Terima kasih sudah bertanya. Pantau akun @dmasiv untuk informasi jadwal terbaru ya!'}])
const automations=ref([{name:'Sapaan DM otomatis',desc:'Kirim pesan sambutan saat seseorang mengirim DM pertama kali.',enabled:true},{name:'Balasan komentar keyword',desc:'Balas komentar yang mengandung kata tertentu secara otomatis.',enabled:true},{name:'Filter komentar spam',desc:'Sembunyikan komentar berisi tautan dan kata terlarang.',enabled:false},{name:'Notifikasi komentar prioritas',desc:'Tandai komentar dari akun komunitas dan partner.',enabled:true}])
const settings=ref<Record<string,boolean>>({push:true,email:false,weekly:true,security:true})
const reportTypes=ref(['Ringkasan akun','Performa konten','Insight audiens'])
async function loadWorkspaceSettings(){if(!props.workspaceId)return;try{const result=await commandCenterApi.settings(props.workspaceId);settings.value={...settings.value,...result.data} as Record<string,boolean>}catch(error){feedback.value=error instanceof Error?error.message:'Gagal memuat pengaturan workspace.'}}
async function saveWorkspaceSettings(){if(!props.workspaceId){feedback.value='Pilih workspace terlebih dahulu.';return}try{await commandCenterApi.updateSettings(props.workspaceId,settings.value);sent.value=true;feedback.value='Pengaturan berhasil disimpan ke database workspace.'}catch(error){feedback.value=error instanceof Error?error.message:'Gagal menyimpan pengaturan.'}}
watch(()=>[props.workspaceId,props.section],()=>{if(props.section==='Pengaturan')void loadWorkspaceSettings()})
onMounted(()=>{if(props.section==='Pengaturan')void loadWorkspaceSettings()})

function markAll(){comments.value.forEach(x=>x.unread=false);dms.value.forEach(x=>x.unread=false)}
function selectInboxItem(index:number){selected.value=index;sent.value=false;reply.value=''}
function sendReply(){
 const message=reply.value.trim()
 if(!message)return
 if(tab.value==='DM'&&activeDm.value){
  activeDm.value.messages.push({from:'me',text:message})
  activeDm.value.unread=false
 }else if(activeComment.value){
  activeComment.value.reply=message
  activeComment.value.unread=false
 }
 sent.value=true
 reply.value=''
}
function saveTemplate(){if(!templateName.value.trim()||!templateText.value.trim()){feedback.value='Nama dan isi template wajib diisi.';return}replyTemplates.value.push({name:templateName.value.trim(),text:templateText.value.trim()});showTemplateModal.value=false;templateName.value='';templateText.value='';feedback.value='Template balasan berhasil ditambahkan.'}
function createPost(){if(!draftTitle.value.trim()){feedback.value='Judul konten wajib diisi.';return}posts.value.unshift({id:Date.now(),type:draftType.value,title:draftTitle.value.trim(),date:'Draft · Baru dibuat',image:'https://images.unsplash.com/photo-1501386761578-eac5c94b800a?w=700',views:'0',reach:'0',likes:'0',comments:'0',shares:'0',rate:'0%'});contentFilter.value='Semua Konten';showCreateModal.value=false;feedback.value='Draft konten berhasil ditambahkan (simulasi).';draftTitle.value=''}
async function copyTemplate(value:string){try{await navigator.clipboard.writeText(value);feedback.value='Template berhasil disalin.'}catch{feedback.value='Template siap digunakan: '+value}}
function printReport(){reportReady.value=true;window.print()}
function exportCsv(){const rows=[['Tanggal','Jenis','Judul','Views','Reach','Likes','Komentar'],...posts.value.map(p=>[p.date,p.type,p.title,p.views,p.reach,p.likes,p.comments])];const csv=rows.map(r=>r.map(x=>'"'+x+'"').join(',')).join('\n');const url=URL.createObjectURL(new Blob([csv],{type:'text/csv'}));const a=document.createElement('a');a.href=url;a.download='laporan-dmasiv-instagram.csv';a.click();URL.revokeObjectURL(url)}
</script>
<template>
<div class="section-page">
<header class="section-heading"><div><div class="ig-eyebrow">{{platformName.toUpperCase()}} / {{section.toUpperCase()}}</div><h1>{{titleMap[section]}}</h1><p>{{subtitleMap[section]}}</p></div><div class="section-heading-actions"><select v-model="period"><option>7 hari</option><option>30 hari</option><option>90 hari</option></select><button class="section-outline-btn" @click="showDateEditor=!showDateEditor"><CalendarDays :size="16"/> {{dateFrom}} – {{dateTo}}</button></div></header>
<div v-if="showDateEditor" class="date-editor"><label>Dari <input type="date" v-model="dateFrom"/></label><label>Sampai <input type="date" v-model="dateTo"/></label><button class="section-primary-btn" @click="showDateEditor=false">Terapkan</button></div>
<template v-if="section==='Inbox'"><InboxPanel :workspace-id="workspaceId ?? null" :platform="platform ?? 'instagram'"/></template>
<template v-else-if="section==='Analisa Akun'"><InstagramInsightsPanel :workspace-id="workspaceId ?? null"/></template>
<template v-else-if="section==='Konten & Performa'"><InstagramMediaPanel :workspace-id="workspaceId ?? null"/><DraftPanel :workspace-id="workspaceId ?? null"/></template>
<!-- Legacy visual reference retained below until live media publishing and insights are available. -->
<template v-else-if="section==='Konten & Performa (demo)'">
<div class="section-stats"><div class="section-stat"><span>Total Konten</span><b>2.416</b><small>Seluruh format</small></div><div class="section-stat"><span>Dipublikasikan</span><b>18</b><small>Dalam 7 hari</small></div><div class="section-stat"><span>Total Views</span><b>915K</b><small class="positive">↑ 16,2%</small></div><div class="section-stat"><span>Rata-rata Engagement</span><b>7,05%</b><small class="positive">↑ 0,8%</small></div></div>
<div class="content-toolbar"><div class="inbox-tabs"><button v-for="t in ['Semua Konten','Reels','Carousel','Foto','Story']" :key="t" :class="{selected:contentFilter===t}" @click="contentFilter=t">{{t}}</button></div><button class="section-primary-btn" @click="showCreateModal=true"><Plus :size="16"/> Buat Konten</button></div>
<div class="post-grid"><article v-for="p in filteredPosts" :key="p.id" class="post-card"><div class="post-image"><img :src="p.image"/><span>{{p.type}}</span><button @click="detailPost=p"><MoreHorizontal/></button></div><div class="post-body"><small>{{p.date}}</small><h3>{{p.title}}</h3><div class="post-metrics"><span><Play/> {{p.views}}</span><span><Heart/> {{p.likes}}</span><span><MessageCircle/> {{p.comments}}</span></div><div class="post-performance"><span>Engagement rate</span><b>{{p.rate}}</b></div><div class="post-performance"><span>Jangkauan</span><b>{{p.reach}}</b></div><button class="post-detail-btn" @click="detailPost=p">Lihat insight <ChevronRight :size="14"/></button></div></article></div>
</template>
<template v-else-if="section==='Audiens'">
<div class="section-stats"><div class="section-stat"><span>{{platformProfile.audience}}</span><b>1.284.520</b><small class="positive">↑ 4,6%</small></div><div class="section-stat"><span>Pengikut Baru</span><b>6.980</b><small>7 hari terakhir</small></div><div class="section-stat"><span>Usia Dominan</span><b>25–34</b><small>42,7% audiens</small></div><div class="section-stat"><span>Negara Teratas</span><b>Indonesia</b><small>86,2% audiens</small></div></div>
<div class="section-grid-two"><article class="neon-panel"><header><Users/><h2>Demografi Gender</h2></header><div class="gender-visual"><div class="gender-circle"><div><b>100%</b><small>Audiens</small></div></div><div class="gender-legend"><span><i class="male-dot"/> Laki-laki <b>68,4%</b></span><span><i class="female-dot"/> Perempuan <b>31,6%</b></span></div></div></article><article class="neon-panel"><header><BarChart3/><h2>Rentang Usia</h2></header><div class="horizontal-bars age-bars"><span>13–17 tahun <b>3,2%</b></span><i><em style="width:3.2%"/></i><span>18–24 tahun <b>28,3%</b></span><i><em style="width:28.3%"/></i><span>25–34 tahun <b>42,7%</b></span><i><em style="width:42.7%"/></i><span>35–44 tahun <b>17,6%</b></span><i><em style="width:17.6%"/></i><span>45+ tahun <b>8,2%</b></span><i><em style="width:8.2%"/></i></div></article></div>
<div class="section-grid-three"><article class="neon-panel"><header><component :is="platformIcon"/><h2>Kota Teratas</h2></header><div class="mini-breakdown"><span>Jakarta <b>28,4%</b></span><span>Bandung <b>9,7%</b></span><span>Surabaya <b>7,9%</b></span><span>Yogyakarta <b>5,2%</b></span><span>Lainnya <b>48,8%</b></span></div></article><article class="neon-panel"><header><Clock/><h2>Waktu Aktif</h2></header><div class="active-time"><b>19.00 – 21.00 WIB</b><p>Jam potensial untuk publikasi berdasarkan data simulasi.</p><div class="time-pills"><span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span></div></div></article><article class="neon-panel"><header><TrendingUp/><h2>Perilaku Audiens</h2></header><div class="mini-breakdown"><span>Menonton Reels <b>74%</b></span><span>Interaksi Story <b>36%</b></span><span>Simpan konten <b>18%</b></span><span>Bagikan konten <b>12%</b></span></div></article></div>
</template>
<template v-else-if="section==='Pertumbuhan'">
<div class="growth-hero"><div><span>TOTAL PERTUMBUHAN PENGIKUT · 7 HARI</span><strong>+6.980</strong><small>↑ 4,6% dibanding minggu sebelumnya</small></div><div class="growth-target"><span>Target bulanan</span><b>78.420 / 100.000</b><i><em style="width:78.4%"/></i><small>78,4% target tercapai</small></div></div>
<div class="section-grid-two"><article class="neon-panel detail-chart-panel"><header><TrendingUp/><h2>Grafik Pertumbuhan Pengikut</h2></header><div class="big-chart"><div class="big-chart-labels"><span>160K</span><span>157K</span><span>154K</span><span>151K</span><span>148K</span></div><svg viewBox="0 0 650 250" preserveAspectRatio="none"><g stroke="#382c24" stroke-dasharray="4 5"><path v-for="y in [10,65,120,175,230]" :d="'M0 '+y+' H650'"/></g><path d="M0 205 L108 176 L216 148 L324 154 L432 105 L540 70 L650 32 L650 230 L0 230Z" fill="#ff8a1c20"/><polyline points="0,205 108,176 216,148 324,154 432,105 540,70 650,32" fill="none" stroke="#ff942b" stroke-width="4"/></svg></div><div class="chart-axis"><span>20 Nov</span><span>21 Nov</span><span>22 Nov</span><span>23 Nov</span><span>24 Nov</span><span>25 Nov</span><span>26 Nov</span></div></article><article class="neon-panel"><header><Sparkles/><h2>Rekomendasi Pertumbuhan</h2></header><div class="ai-insight"><b>Aktifkan komunitas Masivers</b><p>Gunakan konten interaktif dan repost konten penggemar untuk meningkatkan jangkauan organik.</p><b>Optimalkan Reels</b><p>Publikasikan 4–5 Reels per minggu dengan cuplikan konser, latihan, dan cerita di balik lagu.</p><b>Kolaborasi</b><p>Rencanakan kolaborasi dengan musisi dan komunitas musik di kota dengan audiens tinggi.</p></div></article></div>
<div class="section-grid-three"><article class="neon-panel"><header><Users/><h2>Pengikut Baru</h2></header><div class="big-number">6.980</div><p class="muted">Rata-rata 997 pengikut per hari.</p></article><article class="neon-panel"><header><TrendingUp/><h2>Net Growth</h2></header><div class="big-number">+5.740</div><p class="muted">Pengikut baru dikurangi unfollow.</p></article><article class="neon-panel"><header><Zap/><h2>Konversi Profil</h2></header><div class="big-number">14,48%</div><p class="muted">Kunjungan profil menjadi pengikut.</p></article></div>
</template>
<template v-else-if="section==='Laporan & Ekspor'"><ReportPanel :workspace-id="workspaceId ?? null"/></template>
<template v-else-if="section==='Automasi & Respon'">
<div class="automation-banner"><div><Zap/><span><b>Smart Response Center</b><small>Template balasan tersimpan per workspace. Automasi pengiriman menunggu integrasi Meta dan pengaturan kebijakan.</small></span></div><span class="automation-status"><i/> TEMPLATE AKTIF</span></div>
<TemplatePanel :workspace-id="workspaceId ?? null"/>
<div class="section-grid-two"><article class="neon-panel"><header><Shield/><h2>Aturan Moderasi</h2></header><div class="mini-breakdown"><span>Deteksi kata kasar <b>Belum diaktifkan</b></span><span>Filter spam link <b>Belum diaktifkan</b></span><span>Prioritas akun <b>Belum diaktifkan</b></span><span>Persetujuan admin <b>Belum diaktifkan</b></span></div><p class="muted">Kontrol ini belum mengeksekusi tindakan pada Instagram. Kami tidak akan mengklaim moderasi otomatis berjalan sebelum API dan aturan diselesaikan.</p></article></div>
</template>
<template v-else-if="section==='Pengaturan'">
<div class="settings-layout"><nav class="settings-menu"><button :class="{current:settingsSection==='Akun Media Sosial'}" @click="settingsSection='Akun Media Sosial'"><component :is="platformIcon"/> Akun Media Sosial</button><button :class="{current:settingsSection==='Notifikasi'}" @click="settingsSection='Notifikasi'"><Bell/> Notifikasi</button><button :class="{current:settingsSection==='Keamanan'}" @click="settingsSection='Keamanan'"><Shield/> Keamanan</button><button :class="{current:settingsSection==='Preferensi'}" @click="settingsSection='Preferensi'"><Settings2/> Preferensi</button></nav><div class="settings-content"><article v-if="settingsSection==='Akun Media Sosial'" class="neon-panel"><header><component :is="platformIcon"/><h2>Akun Terhubung</h2><span class="sample-pill">SIMULASI</span></header><div class="connected-account"><img src="https://i.pravatar.cc/100?img=12"/><div><b>D’MASIV</b><small>@dmasiv · {{platformProfile.identity}}</small><em><i/> Koneksi demo aktif · {{platformName}}</em></div><button class="section-outline-btn" @click="feedback='Pengelolaan akun D’MASIV tersedia setelah integrasi OAuth.'">Kelola</button></div><div class="connected-account"><img src="https://i.pravatar.cc/100?img=11"/><div><b>Fachry Hidayat</b><small>@fachry2204 · Creator</small><em><i/> Koneksi demo aktif</em></div><button class="section-outline-btn" @click="feedback='Pengelolaan akun @fachry2204 tersedia setelah integrasi OAuth.'">Kelola</button></div><button class="section-primary-btn" @click="feedback='Koneksi platform memerlukan autentikasi resmi dan persetujuan pemilik akun.'"><Plus :size="16"/> Hubungkan {{platformProfile.identity}}</button></article><article v-if="settingsSection==='Notifikasi'||settingsSection==='Preferensi'" class="neon-panel setting-options"><header><Bell/><h2>Preferensi Notifikasi</h2></header><label v-for="(v,k) in [{key:'push',title:'Notifikasi dalam aplikasi',desc:'Pemberitahuan komentar, DM, dan aktivitas akun.'},{key:'email',title:'Notifikasi email',desc:'Terima ringkasan aktivitas melalui email.'},{key:'weekly',title:'Laporan mingguan',desc:'Ringkasan performa akun setiap minggu.'},{key:'security',title:'Peringatan keamanan',desc:'Pemberitahuan aktivitas login dan perubahan akses.'}]" :key="v.key"><span><b>{{v.title}}</b><small>{{v.desc}}</small></span><input type="checkbox" v-model="settings[v.key]"/></label><button class="section-primary-btn" @click="saveWorkspaceSettings"><Save :size="16"/> Simpan Pengaturan</button><small v-if="sent" class="positive">Pengaturan berhasil disimpan.</small></article>
<article v-if="settingsSection==='Keamanan'" class="neon-panel"><header><Shield/><h2>Keamanan & Akses</h2></header><div class="mini-breakdown"><span>Autentikasi dua faktor <b class="positive">Direkomendasikan</b></span><span>Status koneksi {{platformName}} <b>Belum dihubungkan</b></span><span>Riwayat akses <b>Belum tersedia</b></span></div><p class="muted">Pengaturan keamanan akun {{platformName}} akan tersedia setelah integrasi API resmi.</p></article>
</div></div>
</template>
<div v-if="showTemplateModal" class="modal-backdrop" @click.self="showTemplateModal=false"><div class="action-modal"><button class="modal-close" @click="showTemplateModal=false">×</button><h2>Tambah Template Balasan</h2><label>Nama template</label><input v-model="templateName" placeholder="Contoh: Terima kasih Masivers"/><label>Isi balasan</label><textarea v-model="templateText" placeholder="Tulis pesan balasan..." rows="4"/><div class="modal-actions"><button class="section-outline-btn" @click="showTemplateModal=false">Batal</button><button class="section-primary-btn" @click="saveTemplate"><Plus :size="15"/> Simpan Template</button></div></div></div>
<div v-if="showCreateModal" class="modal-backdrop" @click.self="showCreateModal=false"><div class="action-modal"><button class="modal-close" @click="showCreateModal=false">×</button><h2>Buat Draft Konten</h2><p>Tambahkan contoh konten ke daftar D’MASIV.</p><label>Judul konten</label><input v-model="draftTitle" placeholder="Contoh: Teaser single terbaru"/><label>Format konten</label><select v-model="draftType"><option>Reels</option><option>Carousel</option><option>Foto</option><option>Story</option></select><div class="modal-actions"><button class="section-outline-btn" @click="showCreateModal=false">Batal</button><button class="section-primary-btn" @click="createPost"><Plus :size="15"/> Simpan Draft</button></div></div></div>
<div v-if="detailPost" class="modal-backdrop" @click.self="detailPost=null"><div class="action-modal post-modal"><button class="modal-close" @click="detailPost=null">×</button><img :src="detailPost.image"/><h2>{{detailPost.title}}</h2><p>{{detailPost.type}} · {{detailPost.date}}</p><div class="report-kpis"><div><span>Views</span><b>{{detailPost.views}}</b></div><div><span>Reach</span><b>{{detailPost.reach}}</b></div><div><span>Likes</span><b>{{detailPost.likes}}</b></div><div><span>Comments</span><b>{{detailPost.comments}}</b></div></div><button class="section-primary-btn" @click="detailPost=null">Tutup</button></div></div>
<div v-if="feedback" class="feedback-toast"><span>{{feedback}}</span><button @click="feedback=''">×</button></div>
<div v-if="['Audiens','Pertumbuhan'].includes(section)" class="sample-disclaimer"><i/> Data pada halaman ini masih simulasi dan belum berasal dari Insights live Instagram.</div>
</div>
</template>
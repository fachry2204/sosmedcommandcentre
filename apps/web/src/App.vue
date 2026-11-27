<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { Activity, Bell, CheckCheck, ChevronDown, Command, Instagram, MessageCircle, Search, Send, ShieldCheck, X, Maximize2, Minimize2 } from 'lucide-vue-next'
type Channel = 'instagram' | 'whatsapp'
type InboxItem = { id:number; channel:Channel; accountId?:string; name:string; handle:string; initials:string; color:string; message:string; time:string; unread:number; type:string; post?:string; status:'Belum dibalas'|'Menunggu'|'Selesai' }
const showNotifications=ref(false), showReply=ref(false), selectedId=ref<number|null>(null), reply=ref('')
const isFullscreen=ref(false), activeChannel=ref<Channel>('instagram'), selectedInstagramAccount=ref('soundfresh'), showAccountMenu=ref(false)
function syncFullscreen(){isFullscreen.value=!!document.fullscreenElement}
async function toggleFullscreen(){try{if(document.fullscreenElement) await document.exitFullscreen(); else await document.documentElement.requestFullscreen()}catch(e){console.error(e)}}
onMounted(()=>document.addEventListener('fullscreenchange',syncFullscreen))
onBeforeUnmount(()=>document.removeEventListener('fullscreenchange',syncFullscreen))
const inbox=ref<InboxItem[]>([
{id:1,channel:'instagram',accountId:'soundfresh',name:'Nadia Putri',handle:'@nadiaputri',initials:'NP',color:'rose',message:'Kak, untuk harga paket distribusi musiknya berapa ya?',time:'2 mnt',unread:2,type:'DM Instagram',post:'DM masuk',status:'Belum dibalas'},
{id:2,channel:'whatsapp',name:'Rizky Ramadhan',handle:'+62 812-****-2041',initials:'RR',color:'green',message:'Siap kak, saya kirim file audionya malam ini.',time:'8 mnt',unread:1,type:'WhatsApp',status:'Belum dibalas'},
{id:3,channel:'instagram',accountId:'dimensi',name:'Musik Indie ID',handle:'@musikindie.id',initials:'MI',color:'violet',message:'Boleh minta informasi program Artist Support?',time:'21 mnt',unread:0,type:'DM Instagram',post:'Artist Support 2026',status:'Belum dibalas'},
{id:4,channel:'whatsapp',name:'Dimas Saputra',handle:'+62 857-****-9912',initials:'DS',color:'blue',message:'Apakah katalog saya sudah masuk proses review?',time:'35 mnt',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:5,channel:'instagram',accountId:'soundfresh',name:'Aulia Rahma',handle:'@aulia.rh',initials:'AR',color:'amber',message:'Boleh repost karya saya di story?',time:'42 mnt',unread:0,type:'Mention',post:'Story mention',status:'Belum dibalas'},
{id:6,channel:'whatsapp',name:'Fajar Maulana',handle:'+62 813-****-1120',initials:'FM',color:'violet',message:'Saya ingin bertanya soal pembagian royalti.',time:'50 mnt',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:7,channel:'instagram',accountId:'dimensi',name:'Ruang Nada',handle:'@ruang.nada',initials:'RN',color:'green',message:'Kapan pendaftaran label dibuka kembali?',time:'1 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'},
{id:8,channel:'whatsapp',name:'Salsa Kirana',handle:'+62 878-****-3301',initials:'SK',color:'rose',message:'File artwork sudah saya kirim, mohon dicek.',time:'1 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:9,channel:'instagram',accountId:'soundfresh',name:'Indie Jakarta',handle:'@indiejkt',initials:'IJ',color:'blue',message:'Ada biaya untuk pitching playlist?',time:'2 jam',unread:0,type:'Komentar',post:'Postingan pitching',status:'Belum dibalas'},
{id:10,channel:'whatsapp',name:'Bima Pratama',handle:'+62 812-****-7742',initials:'BP',color:'amber',message:'Bagaimana cara memperbarui data artis?',time:'2 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:11,channel:'instagram',accountId:'dimensi',name:'Laras Musik',handle:'@larasmusik',initials:'LM',color:'rose',message:'Apakah menerima single untuk distribusi?',time:'3 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'},
{id:12,channel:'whatsapp',name:'Andi Wijaya',handle:'+62 857-****-4408',initials:'AW',color:'green',message:'Saya belum menerima email konfirmasi.',time:'3 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:13,channel:'instagram',accountId:'soundfresh',name:'Nada Selatan',handle:'@nadaselatan',initials:'NS',color:'violet',message:'Terima kasih, saya tertarik bergabung.',time:'4 jam',unread:0,type:'Komentar',post:'Program kemitraan',status:'Belum dibalas'},
{id:14,channel:'whatsapp',name:'Citra Amelia',handle:'+62 813-****-9012',initials:'CA',color:'blue',message:'Bisa dibantu cek status rilis lagu saya?',time:'5 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:15,channel:'instagram',accountId:'dimensi',name:'Studio Kecil',handle:'@studiokecil',initials:'SK',color:'amber',message:'Bagaimana syarat menjadi publisher?',time:'6 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'}
])
const unanswered=computed(()=>inbox.value.filter(x=>x.status==='Belum dibalas'))
const instagramAccounts=[{id:'soundfresh',label:'@soundfresh.id',name:'Soundfresh ID',avatar:'https://i.pravatar.cc/120?img=47',initials:'SF'},{id:'dimensi',label:'@dimensisuara',name:'Dimensi Suara',avatar:'https://i.pravatar.cc/120?img=44',initials:'DS'}]
const selectedAccount=computed(()=>instagramAccounts.find(account=>account.id===selectedInstagramAccount.value)??instagramAccounts[0])
function chooseInstagramAccount(id:string){selectedInstagramAccount.value=id;showAccountMenu.value=false}
const instagramInbox=computed(()=>unanswered.value.filter(x=>x.channel==='instagram' && x.accountId===selectedInstagramAccount.value))
const whatsappInbox=computed(()=>unanswered.value.filter(x=>x.channel==='whatsapp'))
const selected=computed(()=>inbox.value.find(x=>x.id===selectedId.value)??null)
const activeInbox=computed(()=>activeChannel.value==='instagram'?instagramInbox.value:whatsappInbox.value)
const activeLabel=computed(()=>activeChannel.value==='instagram'?'Instagram':'WhatsApp')
const activeTypes=computed(()=>activeChannel.value==='instagram'?['DM Instagram','Komentar','Mention']:['WhatsApp'])
const activeTypeCounts=computed(()=>activeTypes.value.map(type=>({type,count:activeInbox.value.filter(item=>item.type===type).length})))
function openReply(item:InboxItem){selectedId.value=item.id;reply.value='';showReply.value=true}
function closeReply(){showReply.value=false;selectedId.value=null;reply.value=''}
function sendReply(){if(!reply.value.trim()||!selected.value)return;selected.value.message=reply.value.trim();selected.value.time='Baru saja';selected.value.status='Menunggu';selected.value.unread=0;closeReply()}
</script>
<template>
<div class="app-shell has-sidebar">
<aside class="sidebar">
  <div class="sidebar-brand"><div class="brand-mark"><Command :size="19"/></div><div><strong>SOSMED<span>COMMAND</span></strong><small>COMMAND CENTER</small></div></div>
  <div class="workspace-switch"><div class="workspace-avatar">SF</div><div class="workspace-copy"><strong>Soundfresh Workspace</strong><small>Social media team</small></div><ChevronDown :size="16"/></div>
  <div class="nav-label">WORKSPACE</div>
  <nav class="sidebar-nav">
    <button :class="{active:activeChannel==='instagram'}" @click="activeChannel='instagram'"><Instagram :size="18"/> Instagram <span class="nav-count pink">{{instagramInbox.length}}</span></button>
    <button :class="{active:activeChannel==='whatsapp'}" @click="activeChannel='whatsapp'"><MessageCircle :size="18"/> WhatsApp <span class="nav-count green">{{whatsappInbox.length}}</span></button>
  </nav>
  <div class="nav-label channel-label">TOOLS</div>
  <nav class="sidebar-nav">
    <button class="sidebar-static"><Activity :size="18"/> Aktivitas</button>
    <button class="sidebar-static"><Bell :size="18"/> Notifikasi</button>
  </nav>
  <div class="sidebar-bottom">
    <div class="connected-card"><i class="online-dot"></i><div><strong>Mode preview</strong><small>Integrasi akun belum aktif</small></div><ShieldCheck :size="16"/></div>
    <div class="profile"><div class="profile-avatar">AB</div><div><strong>Admin Workspace</strong><small>Administrator</small></div><ChevronDown :size="15"/></div>
  </div>
</aside>
<main class="main-content">
<header class="topbar"><div class="brand"><div class="brand-mark"><Command :size="19"/></div><div><strong>SOSMED<span>COMMAND</span></strong><small>COMMAND CENTER</small></div></div><div class="top-actions"><div class="system-status"><span class="online-dot"></span> Semua sistem normal</div><button class="icon-button fullscreen-button" aria-label="Fullscreen" @click="toggleFullscreen"><Minimize2 v-if="isFullscreen" :size="18"/><Maximize2 v-else :size="18"/></button><button class="icon-button" aria-label="Notifikasi" @click="showNotifications=!showNotifications"><Bell :size="18"/></button><div v-if="showNotifications" class="notification-popover"><strong>Notifikasi</strong><p>Ada interaksi yang perlu ditinjau.</p></div></div></header>
<div class="page-wrap">
<section class="page-heading"><div><div class="eyebrow">SOCIAL CHANNEL / {{activeLabel.toUpperCase()}}</div><h1>{{activeLabel}} Command Center <span>✦</span></h1><p v-if="activeChannel==='instagram'">Kelola DM, komentar, dan mention Instagram dalam satu tempat.</p><p v-else>Kelola percakapan WhatsApp dalam satu tempat.</p></div><div class="date-filter"><Activity :size="14"/> {{activeInbox.length}} pesan belum dibalas</div></section>
<div v-if="activeChannel==='instagram'" class="account-picker"><div class="account-picker-heading"><span class="eyebrow">INSTAGRAM WORKSPACE</span><strong>Pilih akun Instagram</strong><small>Inbox akan mengikuti akun yang dipilih</small></div><div class="account-menu-wrap"><button class="selected-account-card" :aria-expanded="showAccountMenu" @click="showAccountMenu=!showAccountMenu"><img :src="selectedAccount.avatar" :alt="selectedAccount.name" class="account-avatar"/><span class="account-identity"><strong>{{selectedAccount.name}}</strong><small>{{selectedAccount.label}}</small></span><span class="account-live-dot"></span><ChevronDown :class="{rotated:showAccountMenu}" :size="18"/></button><div v-if="showAccountMenu" class="account-options"><button v-for="account in instagramAccounts" :key="account.id" class="account-option" :class="{chosen:account.id===selectedInstagramAccount}" @click="chooseInstagramAccount(account.id)"><img :src="account.avatar" :alt="account.name" class="account-avatar"/><span class="account-identity"><strong>{{account.name}}</strong><small>{{account.label}}</small></span><CheckCheck v-if="account.id===selectedInstagramAccount" :size="17"/></button><div class="account-menu-note">Akun contoh · koneksi Instagram belum aktif</div></div></div></div>
<section class="stats-grid channel-stats">
<article class="stat-card"><div class="stat-top"><span>Belum dibalas</span><span class="stat-icon purple"><MessageCircle :size="17"/></span></div><strong>{{activeInbox.length}}</strong><small>Pesan menunggu respons</small></article>
<article v-for="item in activeTypeCounts" :key="item.type" class="stat-card"><div class="stat-top"><span>{{item.type}}</span><span class="stat-icon orange"><Instagram v-if="activeChannel==='instagram'"/><MessageCircle v-else/></span></div><strong>{{item.count}}</strong><small>Data contoh</small></article>

</section>
<section class="unanswered-grid channel-inbox-grid"><template v-if="activeChannel==='instagram'"><article class="panel inbox-preview"><div class="panel-heading"><div><h2>Pesan Belum Dibalas · Instagram</h2><p>DM, komentar, dan mention · {{instagramInbox.length}} pesan</p></div><span class="inbox-count">{{instagramInbox.length}}</span></div><div class="preview-list"><button v-for="item in instagramInbox" :key="item.id" class="conversation-row" @click="openReply(item)"><div class="person-avatar" :class="item.color">{{item.initials}}<span class="instagram"></span></div><div class="conversation-copy"><div class="person-line"><strong>{{item.name}}</strong><time>{{item.time}}</time></div><div class="handle">{{item.handle}}</div><p>{{item.message}}</p><div class="conversation-meta"><span class="type-pill instagram">{{item.type}}</span><span class="unanswered-pill">Belum dibalas</span></div></div><span v-if="item.unread" class="unread-badge">{{item.unread}}</span></button></div></article></template><template v-else><article class="panel inbox-preview"><div class="panel-heading"><div><h2>Pesan Belum Dibalas · WhatsApp</h2><p>Percakapan WhatsApp · {{whatsappInbox.length}} pesan</p></div><span class="inbox-count">{{whatsappInbox.length}}</span></div><div class="preview-list"><button v-for="item in whatsappInbox" :key="item.id" class="conversation-row" @click="openReply(item)"><div class="person-avatar" :class="item.color">{{item.initials}}<span class="whatsapp"></span></div><div class="conversation-copy"><div class="person-line"><strong>{{item.name}}</strong><time>{{item.time}}</time></div><div class="handle">{{item.handle}}</div><p>{{item.message}}</p><div class="conversation-meta"><span class="type-pill whatsapp">{{item.type}}</span><span class="unanswered-pill">Belum dibalas</span></div></div><span v-if="item.unread" class="unread-badge">{{item.unread}}</span></button></div></article></template></section>
<footer class="footer"><span>© 2026 Sosmed Command Center</span><span><i class="online-dot"></i> Preview UI · Data contoh, belum terhubung ke akun sosial</span></footer>
</div>
</main>
<div v-if="showReply && selected" class="modal-backdrop" @click.self="closeReply"><section class="reply-modal" role="dialog" aria-modal="true"><header class="modal-header"><div><span class="live-label"><i></i> BALAS PESAN</span><h2>{{selected.name}}</h2><p>{{selected.handle}} · {{selected.channel==='instagram'?'Instagram':'WhatsApp'}}</p></div><button class="icon-button" aria-label="Tutup" @click="closeReply"><X :size="18"/></button></header><div class="modal-message"><div class="person-avatar" :class="selected.color">{{selected.initials}}</div><div><span class="handle">Pesan masuk · {{selected.time}}</span><p>{{selected.message}}</p><small v-if="selected.post">Referensi: {{selected.post}}</small></div></div><div class="reply-area"><div class="reply-tools"><span>Balas melalui <b>{{selected.channel==='instagram'?'Instagram':'WhatsApp'}}</b></span><span class="approval-label"><ShieldCheck :size="13"/> Kirim manual</span></div><textarea v-model="reply" autofocus placeholder="Tulis balasan kamu..." rows="4"></textarea><div class="reply-bottom"><span>Preview saja: pesan belum dikirim ke akun asli.</span><button :disabled="!reply.trim()" @click="sendReply">Simpan balasan demo <Send :size="14"/></button></div></div></section></div>
</div>
</template>
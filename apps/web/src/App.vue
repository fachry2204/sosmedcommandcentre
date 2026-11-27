<script setup lang="ts">
import { computed, onMounted, onBeforeUnmount, ref } from 'vue'
import { Activity, Bell, CheckCheck, ChevronDown, Command, Instagram, MessageCircle, Search, Send, ShieldCheck, X, Maximize2, Minimize2 } from 'lucide-vue-next'
type Channel = 'instagram' | 'whatsapp'
type InboxItem = { id:number; channel:Channel; name:string; handle:string; initials:string; color:string; message:string; time:string; unread:number; type:string; post?:string; status:'Belum dibalas'|'Menunggu'|'Selesai' }
const showNotifications=ref(false), showReply=ref(false), selectedId=ref<number|null>(null), reply=ref('')
const isFullscreen=ref(false)
function syncFullscreen(){isFullscreen.value=!!document.fullscreenElement}
async function toggleFullscreen(){try{if(document.fullscreenElement) await document.exitFullscreen(); else await document.documentElement.requestFullscreen()}catch(e){console.error(e)}}
onMounted(()=>document.addEventListener('fullscreenchange',syncFullscreen))
onBeforeUnmount(()=>document.removeEventListener('fullscreenchange',syncFullscreen))
const inbox=ref<InboxItem[]>([
{id:1,channel:'instagram',name:'Nadia Putri',handle:'@nadiaputri',initials:'NP',color:'rose',message:'Kak, untuk harga paket distribusi musiknya berapa ya?',time:'2 mnt',unread:2,type:'DM Instagram',post:'DM masuk',status:'Belum dibalas'},
{id:2,channel:'whatsapp',name:'Rizky Ramadhan',handle:'+62 812-****-2041',initials:'RR',color:'green',message:'Siap kak, saya kirim file audionya malam ini.',time:'8 mnt',unread:1,type:'WhatsApp',status:'Belum dibalas'},
{id:3,channel:'instagram',name:'Musik Indie ID',handle:'@musikindie.id',initials:'MI',color:'violet',message:'Boleh minta informasi program Artist Support?',time:'21 mnt',unread:0,type:'DM Instagram',post:'Artist Support 2026',status:'Belum dibalas'},
{id:4,channel:'whatsapp',name:'Dimas Saputra',handle:'+62 857-****-9912',initials:'DS',color:'blue',message:'Apakah katalog saya sudah masuk proses review?',time:'35 mnt',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:5,channel:'instagram',name:'Aulia Rahma',handle:'@aulia.rh',initials:'AR',color:'amber',message:'Boleh repost karya saya di story?',time:'42 mnt',unread:0,type:'Mention',post:'Story mention',status:'Belum dibalas'},
{id:6,channel:'whatsapp',name:'Fajar Maulana',handle:'+62 813-****-1120',initials:'FM',color:'violet',message:'Saya ingin bertanya soal pembagian royalti.',time:'50 mnt',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:7,channel:'instagram',name:'Ruang Nada',handle:'@ruang.nada',initials:'RN',color:'green',message:'Kapan pendaftaran label dibuka kembali?',time:'1 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'},
{id:8,channel:'whatsapp',name:'Salsa Kirana',handle:'+62 878-****-3301',initials:'SK',color:'rose',message:'File artwork sudah saya kirim, mohon dicek.',time:'1 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:9,channel:'instagram',name:'Indie Jakarta',handle:'@indiejkt',initials:'IJ',color:'blue',message:'Ada biaya untuk pitching playlist?',time:'2 jam',unread:0,type:'Komentar',post:'Postingan pitching',status:'Belum dibalas'},
{id:10,channel:'whatsapp',name:'Bima Pratama',handle:'+62 812-****-7742',initials:'BP',color:'amber',message:'Bagaimana cara memperbarui data artis?',time:'2 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:11,channel:'instagram',name:'Laras Musik',handle:'@larasmusik',initials:'LM',color:'rose',message:'Apakah menerima single untuk distribusi?',time:'3 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'},
{id:12,channel:'whatsapp',name:'Andi Wijaya',handle:'+62 857-****-4408',initials:'AW',color:'green',message:'Saya belum menerima email konfirmasi.',time:'3 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:13,channel:'instagram',name:'Nada Selatan',handle:'@nadaselatan',initials:'NS',color:'violet',message:'Terima kasih, saya tertarik bergabung.',time:'4 jam',unread:0,type:'Komentar',post:'Program kemitraan',status:'Belum dibalas'},
{id:14,channel:'whatsapp',name:'Citra Amelia',handle:'+62 813-****-9012',initials:'CA',color:'blue',message:'Bisa dibantu cek status rilis lagu saya?',time:'5 jam',unread:0,type:'WhatsApp',status:'Belum dibalas'},
{id:15,channel:'instagram',name:'Studio Kecil',handle:'@studiokecil',initials:'SK',color:'amber',message:'Bagaimana syarat menjadi publisher?',time:'6 jam',unread:0,type:'DM Instagram',status:'Belum dibalas'}
])
const unanswered=computed(()=>inbox.value.filter(x=>x.status==='Belum dibalas'))
const instagramInbox=computed(()=>unanswered.value.filter(x=>x.channel==='instagram'))
const whatsappInbox=computed(()=>unanswered.value.filter(x=>x.channel==='whatsapp'))
const selected=computed(()=>inbox.value.find(x=>x.id===selectedId.value)??null)
function openReply(item:InboxItem){selectedId.value=item.id;reply.value='';showReply.value=true}
function closeReply(){showReply.value=false;selectedId.value=null;reply.value=''}
function sendReply(){if(!reply.value.trim()||!selected.value)return;selected.value.message=reply.value.trim();selected.value.time='Baru saja';selected.value.status='Menunggu';selected.value.unread=0;closeReply()}
</script>
<template>
<div class="app-shell no-sidebar">
<main class="main-content">
<header class="topbar"><div class="brand"><div class="brand-mark"><Command :size="19"/></div><div><strong>SOSMED<span>COMMAND</span></strong><small>COMMAND CENTER</small></div></div><div class="top-actions"><div class="system-status"><span class="online-dot"></span> Semua sistem normal</div><button class="icon-button fullscreen-button" aria-label="Fullscreen" @click="toggleFullscreen"><Minimize2 v-if="isFullscreen" :size="18"/><Maximize2 v-else :size="18"/></button><button class="icon-button" aria-label="Notifikasi" @click="showNotifications=!showNotifications"><Bell :size="18"/></button><div v-if="showNotifications" class="notification-popover"><strong>Notifikasi</strong><p>Ada interaksi yang perlu ditinjau.</p></div></div></header>
<div class="page-wrap">
<section class="page-heading"><div><div class="eyebrow">JUMAT, 27 NOVEMBER 2026</div><h1>Social Inbox Command Center <span>✦</span></h1><p>Pantau dan balas semua pesan yang masih menunggu respons.</p></div><div class="date-filter"><Activity :size="14"/> {{ unanswered.length }} pesan belum dibalas</div></section>
<section class="stats-grid">
<article class="stat-card"><div class="stat-top"><span>Total belum dibalas</span><span class="stat-icon purple"><MessageCircle :size="17"/></span></div><strong>{{ unanswered.length }}</strong><small>Gabungan Instagram dan WhatsApp</small></article>
<article class="stat-card"><div class="stat-top"><span>Instagram</span><span class="stat-icon orange"><Instagram :size="17"/></span></div><strong>{{ instagramInbox.length }}</strong><small>Pesan menunggu balasan</small></article>
<article class="stat-card"><div class="stat-top"><span>WhatsApp</span><span class="stat-icon green"><MessageCircle :size="17"/></span></div><strong>{{ whatsappInbox.length }}</strong><small>Pesan menunggu balasan</small></article>
<article class="stat-card"><div class="stat-top"><span>Status respons</span><span class="stat-icon blue"><CheckCheck :size="17"/></span></div><strong>Aktif</strong><small>Mode balas manual dengan persetujuan</small></article>
</section>
<section class="unanswered-grid">

<article class="panel inbox-preview"><div class="panel-heading"><div><h2>Pesan Belum Dibalas · Instagram</h2><p>DM, komentar, dan mention · {{instagramInbox.length}} pesan</p></div><span class="inbox-count">{{instagramInbox.length}}</span></div><div class="preview-list"><button v-for="item in instagramInbox" :key="item.id" class="conversation-row" @click="openReply(item)"><div class="person-avatar" :class="item.color">{{item.initials}}<span class="instagram"></span></div><div class="conversation-copy"><div class="person-line"><strong>{{item.name}}</strong><time>{{item.time}}</time></div><div class="handle">{{item.handle}}</div><p>{{item.message}}</p><div class="conversation-meta"><span class="type-pill instagram">{{item.type}}</span><span class="unanswered-pill">Belum dibalas</span></div></div><span v-if="item.unread" class="unread-badge">{{item.unread}}</span></button></div></article>
<article class="panel inbox-preview"><div class="panel-heading"><div><h2>Pesan Belum Dibalas · WhatsApp</h2><p>Percakapan WhatsApp · {{whatsappInbox.length}} pesan</p></div><span class="inbox-count">{{whatsappInbox.length}}</span></div><div class="preview-list"><button v-for="item in whatsappInbox" :key="item.id" class="conversation-row" @click="openReply(item)"><div class="person-avatar" :class="item.color">{{item.initials}}<span class="whatsapp"></span></div><div class="conversation-copy"><div class="person-line"><strong>{{item.name}}</strong><time>{{item.time}}</time></div><div class="handle">{{item.handle}}</div><p>{{item.message}}</p><div class="conversation-meta"><span class="type-pill whatsapp">{{item.type}}</span><span class="unanswered-pill">Belum dibalas</span></div></div><span v-if="item.unread" class="unread-badge">{{item.unread}}</span></button></div></article>
</section>
<footer class="footer"><span>© 2026 Sosmed Command Center</span><span><i class="online-dot"></i> Preview UI · Data contoh, belum terhubung ke akun sosial</span></footer>
</div>
</main>
<div v-if="showReply && selected" class="modal-backdrop" @click.self="closeReply"><section class="reply-modal" role="dialog" aria-modal="true"><header class="modal-header"><div><span class="live-label"><i></i> BALAS PESAN</span><h2>{{selected.name}}</h2><p>{{selected.handle}} · {{selected.channel==='instagram'?'Instagram':'WhatsApp'}}</p></div><button class="icon-button" aria-label="Tutup" @click="closeReply"><X :size="18"/></button></header><div class="modal-message"><div class="person-avatar" :class="selected.color">{{selected.initials}}</div><div><span class="handle">Pesan masuk · {{selected.time}}</span><p>{{selected.message}}</p><small v-if="selected.post">Referensi: {{selected.post}}</small></div></div><div class="reply-area"><div class="reply-tools"><span>Balas melalui <b>{{selected.channel==='instagram'?'Instagram':'WhatsApp'}}</b></span><span class="approval-label"><ShieldCheck :size="13"/> Kirim manual</span></div><textarea v-model="reply" autofocus placeholder="Tulis balasan kamu..." rows="4"></textarea><div class="reply-bottom"><span>Preview saja: pesan belum dikirim ke akun asli.</span><button :disabled="!reply.trim()" @click="sendReply">Simpan balasan demo <Send :size="14"/></button></div></div></section></div>
</div>
</template>
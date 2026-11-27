<script setup lang="ts">
import { computed, ref } from 'vue'
import {
  Activity, Bell, CheckCheck, ChevronDown, ChevronRight, CircleHelp,
  Command, Instagram, LayoutDashboard, MessageCircle, MoreHorizontal,
  Search, Send, Settings, ShieldCheck, Sparkles, Users, X
} from 'lucide-vue-next'

type Channel = 'all' | 'instagram' | 'whatsapp'
type InboxItem = {
  id: number
  channel: 'instagram' | 'whatsapp'
  name: string
  handle: string
  initials: string
  color: string
  message: string
  time: string
  unread: number
  type: string
  post?: string
  status: 'Belum dibalas' | 'Menunggu' | 'Selesai'
}

const activeNav = ref('Overview')
const activeChannel = ref<Channel>('all')
const selectedId = ref(1)
const reply = ref('')
const search = ref('')
const showNotifications = ref(false)

const inbox = ref<InboxItem[]>([
  { id: 1, channel: 'instagram', name: 'Nadia Putri', handle: '@nadiaputri', initials: 'NP', color: 'rose', message: 'Kak, untuk harga paket distribusi musiknya berapa ya?', time: '2 mnt', unread: 2, type: 'DM Instagram', post: 'DM masuk', status: 'Belum dibalas' },
  { id: 2, channel: 'whatsapp', name: 'Rizky Ramadhan', handle: '+62 812-****-2041', initials: 'RR', color: 'green', message: 'Siap kak, saya kirim file audionya malam ini.', time: '8 mnt', unread: 1, type: 'WhatsApp', status: 'Belum dibalas' },
  { id: 3, channel: 'instagram', name: 'Musik Indie ID', handle: '@musikindie.id', initials: 'MI', color: 'violet', message: 'Keren banget programnya! 🔥', time: '21 mnt', unread: 0, type: 'Komentar', post: 'Program Artist Support 2026', status: 'Menunggu' },
  { id: 4, channel: 'whatsapp', name: 'Dimas Saputra', handle: '+62 857-****-9912', initials: 'DS', color: 'blue', message: 'Terima kasih, sudah saya pahami.', time: '1 jam', unread: 0, type: 'WhatsApp', status: 'Selesai' },
  { id: 5, channel: 'instagram', name: 'Aulia Rahma', handle: '@aulia.rh', initials: 'AR', color: 'amber', message: 'Boleh repost karya saya di story?', time: '2 jam', unread: 0, type: 'Mention', post: 'Story mention', status: 'Belum dibalas' },
])

const visibleInbox = computed(() => inbox.value.filter(item => {
  const channelMatch = activeChannel.value === 'all' || item.channel === activeChannel.value
  const query = search.value.toLowerCase()
  return channelMatch && (!query || [item.name, item.handle, item.message].some(v => v.toLowerCase().includes(query)))
}))
const selected = computed(() => inbox.value.find(item => item.id === selectedId.value) ?? inbox.value[0])
const unanswered = computed(() => inbox.value.filter(item => item.status === 'Belum dibalas').length)

function sendReply() {
  if (!reply.value.trim() || !selected.value) return
  selected.value.message = reply.value.trim()
  selected.value.time = 'Baru saja'
  selected.value.status = 'Menunggu'
  selected.value.unread = 0
  reply.value = ''
}
function chooseChannel(channel: Channel) {
  activeChannel.value = channel
  const first = visibleInbox.value[0]
  if (first) selectedId.value = first.id
}
</script>

<template>
  <div class="app-shell">
    <aside class="sidebar">
      <div class="brand">
        <div class="brand-mark"><Command :size="19" /></div>
        <div><strong>SOSMED<span>COMMAND</span></strong><small>COMMAND CENTER</small></div>
      </div>
      <div class="workspace-switch">
        <div class="workspace-avatar">SF</div>
        <div class="workspace-copy"><strong>Soundfresh.ID</strong><small>Workspace utama</small></div>
        <ChevronDown :size="15" />
      </div>
      <p class="nav-label">WORKSPACE</p>
      <nav>
        <button :class="{ active: activeNav === 'Overview' }" @click="activeNav = 'Overview'"><LayoutDashboard :size="17" /> Overview</button>
        <button :class="{ active: activeNav === 'Activity' }" @click="activeNav = 'Activity'"><Activity :size="17" /> Activity center <span class="nav-count">8</span></button>
      </nav>
      <p class="nav-label channel-label">CHANNEL INBOX</p>
      <nav>
        <button :class="{ active: activeChannel === 'instagram' }" @click="chooseChannel('instagram')"><Instagram :size="17" /> Instagram <span class="nav-count pink">5</span></button>
        <button :class="{ active: activeChannel === 'whatsapp' }" @click="chooseChannel('whatsapp')"><MessageCircle :size="17" /> WhatsApp <span class="nav-count green">3</span></button>
      </nav>
      <div class="sidebar-bottom">
        <div class="connected-card"><span class="online-dot"></span><div><strong>2 channel terhubung</strong><small>Sinkronisasi aktif</small></div><ShieldCheck :size="17" /></div>
        <button class="settings-button" @click="activeNav = 'Settings'"><Settings :size="17" /> Pengaturan</button>
        <div class="profile"><div class="profile-avatar">FH</div><div><strong>Fachry Hidayat</strong><small>Administrator</small></div><MoreHorizontal :size="18" /></div>
      </div>
    </aside>

    <main class="main-content">
      <header class="topbar">
        <div class="breadcrumb">Workspace <ChevronRight :size="14" /> <strong>{{ activeNav }}</strong></div>
        <div class="top-actions">
          <div class="system-status"><span class="online-dot"></span> Semua sistem normal</div>
          <button class="icon-button" aria-label="Bantuan"><CircleHelp :size="18" /></button>
          <div class="notification-wrap">
            <button class="icon-button notification-button" aria-label="Notifikasi" @click="showNotifications = !showNotifications"><Bell :size="18" /><i></i></button>
            <div v-if="showNotifications" class="notification-popover"><strong>Notifikasi</strong><p>Ada 3 interaksi yang perlu ditinjau.</p></div>
          </div>
        </div>
      </header>

      <div class="page-wrap">
        <section class="page-heading">
          <div><div class="eyebrow">JUMAT, 27 NOVEMBER 2026</div><h1>Good evening, Fachry <span>✦</span></h1><p>Pantau percakapan dan jaga semua interaksi tetap terhubung.</p></div>
          <button class="date-filter">7 hari terakhir <ChevronDown :size="15" /></button>
        </section>

        <section class="stats-grid">
          <article class="stat-card"><div class="stat-top"><span>Total interaksi</span><span class="stat-icon purple"><Activity :size="17" /></span></div><strong>1.284</strong><small><b class="positive">↑ 12,8%</b> dibanding minggu lalu</small><div class="sparkline purple-line"><i v-for="n in 12" :key="n" :style="{height: (15 + ((n * 13) % 24)) + 'px'}"></i></div></article>
          <article class="stat-card"><div class="stat-top"><span>Belum dibalas</span><span class="stat-icon orange"><MessageCircle :size="17" /></span></div><strong>{{ unanswered + 12 }}</strong><small><b class="warning">Perlu perhatian</b> dari tim kamu</small><div class="stat-progress"><span></span></div></article>
          <article class="stat-card"><div class="stat-top"><span>Pesan masuk</span><span class="stat-icon blue"><Send :size="17" /></span></div><strong>856</strong><small><b class="positive">↑ 8,2%</b> dibanding minggu lalu</small><div class="sparkline blue-line"><i v-for="n in 12" :key="n" :style="{height: (12 + ((n * 17) % 27)) + 'px'}"></i></div></article>
          <article class="stat-card"><div class="stat-top"><span>Rata-rata respons</span><span class="stat-icon green"><CheckCheck :size="17" /></span></div><strong>12 <em>mnt</em></strong><small><b class="positive">↓ 3 menit</b> lebih cepat</small><div class="response-bars"><i v-for="n in 10" :key="n" :style="{height: (10 + ((n * 9) % 22)) + 'px'}"></i></div></article>
        </section>

        <section class="content-grid">
          <article class="panel inbox-panel">
            <div class="panel-heading"><div><h2>Inbox terbaru</h2><p>Semua percakapan dari channel kamu</p></div><button class="text-action" @click="activeChannel = 'all'">Lihat semua <ChevronRight :size="15" /></button></div>
            <div class="inbox-tabs">
              <button :class="{ selected: activeChannel === 'all' }" @click="chooseChannel('all')">Semua <span>8</span></button>
              <button :class="{ selected: activeChannel === 'instagram' }" @click="chooseChannel('instagram')"><Instagram :size="14" /> Instagram</button>
              <button :class="{ selected: activeChannel === 'whatsapp' }" @click="chooseChannel('whatsapp')"><MessageCircle :size="14" /> WhatsApp</button>
            </div>
            <div class="search-box"><Search :size="16" /><input v-model="search" placeholder="Cari nama atau pesan..." /><kbd>⌘ K</kbd></div>
            <div class="conversation-list">
              <button v-for="item in visibleInbox" :key="item.id" class="conversation-row" :class="{ chosen: selectedId === item.id }" @click="selectedId = item.id">
                <div class="person-avatar" :class="item.color">{{ item.initials }}<span :class="item.channel"></span></div>
                <div class="conversation-copy"><div class="person-line"><strong>{{ item.name }}</strong><time>{{ item.time }}</time></div><div class="handle">{{ item.handle }}</div><p>{{ item.message }}</p><div class="conversation-meta"><span :class="['type-pill', item.channel]">{{ item.type }}</span><span v-if="item.status === 'Belum dibalas'" class="unanswered-pill">Belum dibalas</span></div></div>
                <span v-if="item.unread" class="unread-badge">{{ item.unread }}</span>
              </button>
              <div v-if="visibleInbox.length === 0" class="empty-state">Tidak ada percakapan yang cocok.</div>
            </div>
          </article>

          <article class="panel detail-panel" v-if="selected">
            <div class="detail-header"><div><span class="live-label"><i></i> DETAIL PERCAKAPAN</span><h2>{{ selected.name }}</h2><p>{{ selected.handle }}</p></div><button class="icon-button"><MoreHorizontal :size="19" /></button></div>
            <div class="channel-context"><span :class="['channel-logo', selected.channel]"><Instagram v-if="selected.channel === 'instagram'" :size="16" /><MessageCircle v-else :size="16" /></span><div><strong>{{ selected.type }}</strong><small>{{ selected.post || 'Percakapan WhatsApp' }}</small></div><span class="context-time">{{ selected.time }}</span></div>
            <div class="message-area">
              <div class="day-divider"><span>HARI INI</span></div>
              <div class="message incoming"><div class="mini-avatar" :class="selected.color">{{ selected.initials }}</div><div><div class="bubble">{{ selected.message }}</div><small>{{ selected.time }} lalu</small></div></div>
              <div class="message-note"><Sparkles :size="14" /><span>AI Assistant siap membantu menyusun balasan.</span></div>
            </div>
            <div class="reply-area"><div class="reply-tools"><span>Balas sebagai <b>{{ selected.channel === 'instagram' ? 'Instagram' : 'WhatsApp' }}</b></span><span class="approval-label"><ShieldCheck :size="13" /> Kirim manual</span></div><textarea v-model="reply" placeholder="Tulis balasan kamu di sini..." rows="3"></textarea><div class="reply-bottom"><span>AI hanya memberi saran. Pesan dikirim setelah kamu menekan tombol.</span><button :disabled="!reply.trim()" @click="sendReply">Kirim <Send :size="14" /></button></div></div>
          </article>
        </section>

        <footer class="footer"><span>© 2026 Sosmed Command Center</span><span><i class="online-dot"></i> Preview UI · Data contoh, belum terhubung ke akun sosial</span></footer>
      </div>
    </main>
  </div>
</template>

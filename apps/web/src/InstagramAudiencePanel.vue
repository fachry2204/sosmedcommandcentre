<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { commandCenterApi, type InstagramAudienceResponse } from './lib/api'
const props = defineProps<{ workspaceId: number | null; dateRange?: string }>()
const timeframe = computed(() => props.dateRange === 'Hari Ini' || props.dateRange === '7 Hari Terakhir' ? 'this_week' : 'this_month')
const result = ref<InstagramAudienceResponse | null>(null)
const loading = ref(false)
const error = ref('')
const sections = [
  { key: 'age', label: 'Rentang usia' },
  { key: 'gender', label: 'Gender' },
  { key: 'city', label: 'Kota teratas' },
  { key: 'country', label: 'Negara teratas' },
]
const cards = computed(() => sections.map(section => {
  const rows = result.value?.demographics?.[section.key] ?? []
  const total = rows.reduce((sum, row) => sum + Number(row.value || 0), 0)
  return { ...section, rows: rows.map(row => ({ label: row.dimension_values.at(-1) ?? 'Lainnya', value: Number(row.value || 0), share: total ? Number(row.value || 0) / total * 100 : 0 })).sort((a,b) => b.value-a.value).slice(0, 8) }
}))
const messages: Record<string,string> = {
 instagram_account_not_connected: 'Hubungkan akun Instagram profesional untuk membaca demografi.',
 instagram_account_disconnected: 'Akun Instagram terputus. Hubungkan ulang untuk melanjutkan.',
 instagram_reauthorization_required: 'Sesi Instagram perlu diotorisasi ulang.',
 instagram_insights_permission_missing: 'Meta menolak akses demografi (kode #10). Aplikasi ini memakai Facebook Login for Business. Tambahkan permission instagram_manage_insights (bukan instagram_business_manage_insights) ke Login Configuration, lalu hubungkan ulang akun.',
 instagram_audience_threshold_not_met: 'Meta tidak menyediakan demografi untuk akun yang belum memenuhi ambang audiens minimum.',
 instagram_insights_unavailable: 'Meta belum menyediakan data demografi untuk akun/periode ini.',
 instagram_audience_data_empty: 'Meta tidak mengirim kategori demografi. Umumnya akun perlu memiliki sedikitnya 100 pengikut agar data demografi tersedia.',
 instagram_rate_limited: 'Meta membatasi sementara permintaan Insights untuk akun ini. Tunggu beberapa menit lalu segarkan kembali.',
}
const status = computed(() => result.value?.reason ? messages[result.value.reason] ?? 'Data demografi belum tersedia.' : '')
async function load() {
  if (!props.workspaceId) { result.value = null; return }
  loading.value = true; error.value = ''
  try { result.value = (await commandCenterApi.instagramAudience(props.workspaceId, timeframe.value)).data }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal mengambil demografi Instagram.'; result.value = null }
  finally { loading.value = false }
}
watch(() => [props.workspaceId, props.dateRange], () => void load(), { immediate: true })
</script>

<template>
<section class="audience-panel">
  <header class="audience-head"><div><span>AUDIENCE INSIGHTS · META API</span><h2>Demografi Pengikut</h2><p v-if="result?.account">@{{ result.account.username || 'Instagram' }} · Data pengikut akun terhubung</p><p v-else>Usia, gender, kota, dan negara berdasarkan data Meta</p></div><div><button :disabled="loading || !workspaceId" @click="load">{{ loading ? 'Memuat…' : '↻ Refresh' }}</button></div></header>
  <div v-if="loading && !result" class="audience-state">Mengambil data demografi dari Meta…</div>
  <div v-else-if="error" class="audience-state error">{{ error }}</div>
  <div v-else-if="result && !result.available" class="audience-state"><b>Demografi belum tersedia</b><p>{{ status }}</p><small v-for="(detail,key) in result.diagnostics" :key="key" class="audience-diagnostic">{{ key }}: {{ detail }}</small></div>
  <div v-else-if="result?.available" class="audience-grid">
    <article v-for="section in cards" :key="section.key" class="audience-card"><h3>{{ section.label }}</h3><div v-if="section.rows.length" class="audience-rows"><div v-for="row in section.rows" :key="row.label" class="audience-row"><div><span>{{ row.label }}</span><b>{{ row.value.toLocaleString('id-ID') }}</b></div><i><em :style="{ width: row.share + '%' }"/></i><small>{{ row.share.toFixed(1) }}% dari data kategori yang dikembalikan</small></div></div><p v-else class="empty">Meta tidak mengembalikan kategori ini.</p></article>
  </div>
  <p v-if="result?.fetched_at" class="audience-foot">Diperbarui {{ new Date(result.fetched_at).toLocaleString('id-ID') }}. Persentase dihitung dari kategori yang dikembalikan Meta, bukan estimasi seluruh pengikut.</p>
</section>
</template>

<style scoped>
.audience-panel{display:grid;gap:16px;color:#f8f3ef;margin-bottom:20px}.audience-head{display:flex;justify-content:space-between;align-items:center;gap:15px;padding:19px;border:1px solid #493321;border-radius:15px;background:#191512}.audience-head>div:first-child>span{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}.audience-head h2{font-size:19px;margin:6px 0}.audience-head p,.audience-foot{margin:0;color:#a99b8d;font-size:12px}.audience-head>div:last-child{display:flex;gap:8px}.audience-head button{background:#251c15;border:1px solid #60442b;color:#f8e9da;padding:9px 11px;border-radius:8px;font-size:12px}.audience-head button{background:#ff922b;color:#21150b;font-weight:800}.audience-head button:disabled{opacity:.5}.audience-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.audience-card{border:1px solid #443326;background:#1b1713;border-radius:13px;padding:17px}.audience-card h3{font-size:14px;margin:0 0 16px}.audience-rows{display:grid;gap:13px}.audience-row>div{display:flex;justify-content:space-between;gap:10px;font-size:12px}.audience-row>div span{color:#c5b6a8}.audience-row>div b{color:#fff}.audience-row>i{display:block;height:6px;background:#382a20;border-radius:9px;margin:6px 0 4px;overflow:hidden}.audience-row>i em{display:block;height:100%;background:#ff922b;border-radius:9px}.audience-row small,.empty{font-size:10px;color:#948579}.audience-state{padding:25px;border:1px dashed #61472e;border-radius:13px;background:#1b1713;color:#d9c8b7;text-align:center}.audience-state p{margin:8px 0 0}.audience-state b{color:#ffad5b}.error{color:#ff9b9b}.audience-diagnostic{display:block;margin-top:8px;color:#c9aa8c;overflow-wrap:anywhere}.audience-foot{line-height:1.5}@media(max-width:650px){.audience-head{align-items:flex-start;flex-direction:column}.audience-grid{grid-template-columns:1fr}}
</style>
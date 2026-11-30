<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { analyticsApi, fmt, type Goal } from './lib/analytics'

const props = defineProps<{ workspaceId: number | null }>()
const goals = ref<Goal[]>([])
const metrics = ref<Record<string, string>>({})
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const showForm = ref(false)
const form = ref({ metric: 'followers', target: '', deadline: '', note: '' })
const minDate = computed(() => { const d = new Date(); d.setDate(d.getDate() + 1); return d.toISOString().slice(0, 10) })

const statusText: Record<Goal['status'], string> = {
  achieved: 'Tercapai', missed: 'Lewat tenggat', no_data: 'Menunggu data', on_track: 'Sesuai jalur', off_track: 'Berisiko', in_progress: 'Berjalan',
}
const unit = (g: Goal) => g.metric === 'engagement_rate' ? '%' : undefined
// Goals need exact numbers (12.300, not "12,3 rb").
const exact = (v: number | null, u?: string) => v === null ? '—' : v.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + (u ?? '')

async function load() {
  if (!props.workspaceId) { goals.value = []; return }
  loading.value = true; error.value = ''
  try { const r = await analyticsApi.goals(props.workspaceId); goals.value = r.data; metrics.value = r.metrics }
  catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal memuat target.' }
  finally { loading.value = false }
}
async function save() {
  if (!props.workspaceId || !form.value.target || !form.value.deadline) return
  busy.value = true; error.value = ''
  try {
    await analyticsApi.addGoal(props.workspaceId, { metric: form.value.metric, target_value: Number(form.value.target), deadline: form.value.deadline, note: form.value.note || undefined })
    form.value = { metric: 'followers', target: '', deadline: '', note: '' }; showForm.value = false
    await load()
  } catch (cause) { error.value = cause instanceof Error ? cause.message : 'Gagal menyimpan target.' }
  finally { busy.value = false }
}
async function remove(goal: Goal) {
  if (!confirm(`Hapus target "${goal.metric_label}"?`)) return
  busy.value = true
  try { await analyticsApi.removeGoal(goal.id); goals.value = goals.value.filter(g => g.id !== goal.id) } finally { busy.value = false }
}
function hint(g: Goal): string {
  if (g.status === 'achieved') return 'Target sudah tercapai.'
  if (g.status === 'no_data') return 'Sinkronkan data agar progres bisa dihitung.'
  if (g.metric === 'followers') {
    const parts: string[] = []
    if (g.daily_pace !== null) parts.push(`Laju saat ini ${g.daily_pace > 0 ? '+' : ''}${fmt(g.daily_pace)}/hari`)
    if (g.required_daily_pace !== null) parts.push(`butuh +${fmt(g.required_daily_pace)}/hari`)
    if (g.projected_date) parts.push(`perkiraan tercapai ${new Date(g.projected_date + 'T00:00:00').toLocaleDateString('id-ID', { dateStyle: 'medium' })}`)
    return parts.join(' · ') || 'Belum cukup data laju pertumbuhan.'
  }
  return `Saat ini ${exact(g.current_value, unit(g))} dari target ${exact(g.target_value, unit(g))}.`
}
const onSynced = () => void load()
onMounted(() => window.addEventListener('analytics-synced', onSynced))
onUnmounted(() => window.removeEventListener('analytics-synced', onSynced))
watch(() => props.workspaceId, () => void load(), { immediate: true })
</script>

<template>
<section class="gp">
  <header>
    <div><span class="eyebrow">TARGET KPI</span><h3>Target & Proyeksi</h3><p>Tetapkan target, lalu pantau apakah laju sekarang cukup untuk mencapainya sebelum tenggat.</p></div>
    <button class="primary" :disabled="!workspaceId" @click="showForm=!showForm">{{ showForm ? 'Batal' : '+ Target baru' }}</button>
  </header>
  <form v-if="showForm" class="form" @submit.prevent="save">
    <label>Metrik<select v-model="form.metric"><option v-for="(label,key) in metrics" :key="key" :value="key">{{ label }}</option></select></label>
    <label>Target<input v-model="form.target" type="number" min="0" step="any" required :placeholder="form.metric==='engagement_rate' ? 'mis. 6 (%)' : 'mis. 15000'"/></label>
    <label>Tenggat<input v-model="form.deadline" type="date" :min="minDate" required/></label>
    <label class="wide">Catatan (opsional)<input v-model="form.note" maxlength="200" placeholder="mis. Target kampanye album baru"/></label>
    <button type="submit" class="primary" :disabled="busy">Simpan target</button>
  </form>
  <p v-if="error" class="err">{{ error }}</p>
  <p v-if="loading && !goals.length" class="muted">Memuat target…</p>
  <p v-else-if="!goals.length && !showForm" class="muted">Belum ada target. Contoh: 15.000 pengikut sebelum akhir bulan, atau engagement rate 6%.</p>
  <ul v-else class="goals">
    <li v-for="g in goals" :key="g.id" :class="g.status">
      <div class="top">
        <b>{{ g.metric_label }} → {{ exact(g.target_value, unit(g)) }}</b>
        <span class="status">{{ statusText[g.status] }}</span>
      </div>
      <div class="bar" role="progressbar" :aria-valuenow="g.progress_pct ?? 0" aria-valuemin="0" aria-valuemax="100"><i :style="{ width: (g.progress_pct ?? 0) + '%' }"></i></div>
      <div class="meta">
        <span>{{ g.progress_pct !== null ? fmt(g.progress_pct) + '%' : '—' }} · sekarang {{ exact(g.current_value, unit(g)) }} · {{ g.days_left >= 0 ? g.days_left + ' hari lagi' : 'tenggat lewat' }}</span>
        <button class="ghost" :disabled="busy" @click="remove(g)">Hapus</button>
      </div>
      <small>{{ hint(g) }}<template v-if="g.note"> · {{ g.note }}</template></small>
    </li>
  </ul>
</section>
</template>

<style scoped>
.gp{padding:16px 18px;border:1px solid #443326;border-radius:14px;background:#1b1713;color:#f7f2ed;margin-bottom:20px}
header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px}
.eyebrow{font-size:10px;letter-spacing:1.5px;color:#ff9a35;font-weight:800}
h3{margin:4px 0;font-size:15px}header p{margin:0;color:#a99b8d;font-size:12px}
button{font:inherit;cursor:pointer;border-radius:8px;font-size:12px}
.primary{background:#ff922b;color:#21150b;font-weight:800;border:0;padding:9px 13px}.primary:disabled{opacity:.5}
.ghost{background:none;border:1px solid #4a3626;color:#d9c6b3;padding:4px 9px;font-size:11px}
.form{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;align-items:end;margin-bottom:12px;padding:12px;border-radius:10px;background:#221a14}
.form label{display:grid;gap:5px;font-size:11px;color:#bba995}.form .wide{grid-column:1/-1}
.form input,.form select{background:#120f0d;border:1px solid #4a3626;color:#f7f2ed;padding:9px 10px;border-radius:8px;font:inherit;font-size:13px;min-width:0}
.err{color:#ffb3ad;font-size:12px}.muted{color:#9c8e80;font-size:12px;margin:0}
.goals{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.goals li{display:grid;gap:7px;padding:12px;border-radius:10px;background:#221a14;border:1px solid #3a2c20}
.top{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}.top b{font-size:13px}
.status{font-size:10px;font-weight:800;padding:3px 8px;border-radius:999px;background:#33271c;color:#d9c6b3}
li.achieved .status,li.on_track .status{background:#163626;color:#8be3b0}
li.off_track .status,li.missed .status{background:#4a1f22;color:#ffb3ad}
.bar{height:8px;border-radius:4px;background:#2f251c;overflow:hidden}.bar i{display:block;height:100%;background:#ff922b;border-radius:4px}
li.achieved .bar i{background:#4cc98a}
.meta{display:flex;justify-content:space-between;gap:8px;align-items:center;font-size:12px;color:#c9b9a8}
small{color:#9c8e80;font-size:11px}
</style>

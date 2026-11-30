import { API_BASE_URL, ApiError, getApiToken, getSelectedAccountId, request, type ApiEnvelope } from './api'

export type Kpi = { label: string; value: number | null; previous: number | null; change_pct: number | null; unit?: string }
export type DailyPoint = { date: string; followers: number | null; followers_estimated?: boolean; new_followers: number | null; reach: number | null; views: number | null; total_interactions: number | null; profile_views: number | null }
export type FormatRow = { format: string; label: string; posts: number; avg_reach: number | null; avg_views: number | null; avg_interactions: number | null; avg_engagement_rate: number | null; avg_saves: number | null; avg_shares: number | null }
export type HeatCell = { day: number; day_label: string; slot: number; slot_label: string; posts: number; avg_engagement_rate: number | null; avg_interactions: number | null }
export type HashtagRow = { tag: string; posts: number; avg_engagement_rate: number | null; avg_interactions: number | null; avg_reach: number | null }
export type PostRow = { media_id: string; format: string; format_label: string; caption: string | null; permalink: string | null; thumbnail_url: string | null; posted_at: string | null; likes: number | null; comments: number | null; reach: number | null; views: number | null; saved: number | null; shares: number | null; interactions: number | null; engagement_rate: number | null }
export type Recommendation = { type: string; priority: 'high' | 'medium' | 'low'; title: string; detail: string }

export type AnalyticsOverview = {
  available: boolean
  reason: string | null
  connected?: boolean
  ai_configured?: boolean
  account: { id: number; username: string | null; display_name?: string | null } | null
  period?: { since: string; until: string; days: number; previous_since: string; previous_until: string }
  data_coverage?: { snapshot_days: number; media_in_period: number; first_snapshot: string | null; last_sync: string | null; last_sync_errors: Record<string, string> }
  kpis?: Record<string, Kpi>
  series?: { daily: DailyPoint[]; followers_estimated: boolean }
  formats?: FormatRow[]
  heatmap?: { cells: HeatCell[]; best_slots: HeatCell[]; timezone: string }
  hashtags?: HashtagRow[]
  top_posts?: PostRow[]
  bottom_posts?: PostRow[]
  posts?: PostRow[]
  inbox?: { total: number; comments: number; messages: number; unanswered: number; response_rate: number | null; avg_response_minutes: number | null }
  recommendations?: Recommendation[]
  stories?: { count: number; per_day: number | null; avg_reach: number | null; avg_views: number | null; avg_replies: number | null; exit_rate: number | null; tap_forward_rate: number | null; tap_back_rate: number | null; items: Array<{ media_id: string; posted_at: string | null; thumbnail_url: string | null; permalink: string | null; reach: number | null; views: number | null; replies: number | null; shares: number | null; taps_forward: number | null; taps_back: number | null; exits: number | null }> }
  captions?: Array<{ dimension: string; label: string; groups: Array<{ label: string; posts: number; avg_engagement_rate: number | null }> }>
}

export type AiReport = { id: number; period_start: string; period_end: string; model: string; summary: string; created_at: string }
export type CompetitorSnapshot = { snapshot_date: string; followers_count: number | null; follows_count: number | null; media_count: number | null; avg_likes: number | null; avg_comments: number | null; engagement_rate: number | null; posts_per_week: number | null; recent_media: Array<{ id: string; caption: string | null; likes: number | null; comments: number | null; timestamp: string | null; format: string | null; permalink: string | null }> | null }
export type Competitor = { id: number; username: string; display_name: string | null; profile_picture_url: string | null; status: string; last_error: string | null; last_synced_at: string | null; latest_snapshot: CompetitorSnapshot | null }
export type CompetitorOverview = { own: { username: string | null; followers_count: number | null; avg_likes: number | null; avg_comments: number | null; engagement_rate: number | null; posts_per_week: number | null } | null; can_lookup: boolean; limit: number; competitors: Competitor[] }

export type Goal = { id: number; metric: string; metric_label: string; target_value: number; start_value: number | null; current_value: number | null; progress_pct: number | null; start_date: string; deadline: string; days_left: number; daily_pace: number | null; required_daily_pace: number | null; projected_date: string | null; status: 'achieved' | 'missed' | 'no_data' | 'on_track' | 'off_track' | 'in_progress'; note: string | null }
export type Alert = { id: number; type: string; severity: 'info' | 'success' | 'warning' | 'critical'; title: string; body: string; action_section: string | null; read_at: string | null; created_at: string }

export type DigestSettings = { enabled: boolean; emails: string[]; telegram_chat_id: string | null; email_configured: boolean; telegram_configured: boolean }
export type CaptionOption = { hook: string; caption: string; hashtags: string[]; cta: string; why: string }
export type SharedReportLink = { id: number; label: string | null; token_prefix: string; range_days: number; expires_at: string | null; revoked_at: string | null; last_viewed_at: string | null; view_count: number; created_at: string; active: boolean; channel_account?: { id: number; username: string | null } | null }
export type PublicReport = { label: string | null; account: { username: string | null; display_name: string | null }; period: NonNullable<AnalyticsOverview['period']>; generated_at: string; kpis: Record<string, Kpi>; series: { daily: DailyPoint[] }; formats: FormatRow[]; best_slots: HeatCell[]; top_posts: PostRow[]; recommendations: Recommendation[] }

/** Next calendar occurrences of the best posting slots (local time), soonest first. */
export function nextBestSlots(slots: HeatCell[], count = 3): Date[] {
  const now = new Date()
  return slots.map(s => {
    const d = new Date(now); d.setHours(s.slot * 3 + 1, 0, 0, 0)
    let add = (s.day - d.getDay() + 7) % 7
    if (add === 0 && d <= now) add = 7
    d.setDate(d.getDate() + add)
    return d
  }).sort((a, b) => a.getTime() - b.getTime()).slice(0, count)
}

export type TrendTerm = { term: string; recent: number; prior: number; status: 'baru' | 'naik' | 'stabil'; avg_engagement: number | null }
export type TrendFormat = { format: string; label: string; recent_share: number; prior_share: number; change: number }
export type TrendCompetitors = { window_days: number; competitors: number; posts_recent: number; posts_prior: number; enough_data: boolean; hashtags: TrendTerm[]; formats: TrendFormat[]; words: TrendTerm[] }
export type TrendMedia = { id: string | null; media_type: string | null; permalink: string | null; caption: string | null; likes: number | null; comments: number | null; engagement: number; timestamp: string | null }
export type TrendTag = { tag: string; status: 'ok' | 'error'; reason: string | null; top: TrendMedia[]; recent: TrendMedia[] }

export type NewsItem = { title: string; link: string; source: string; outlets: string[]; coverage: number; category: string; category_key: string; published_at: string | null }
export type NewsDigest = { status: 'ok' | 'error'; reason: string | null; updated_at: string; failed_feeds: string[]; sources: string[]; items: NewsItem[]; latest: NewsItem[]; popular: NewsItem[]; categories: Array<{ key: string; label: string; count: number }> }

/** Converts the dashboard's range label into API query parameters. */
export function rangeQuery(range?: string): Record<string, string> {
  const label = range ?? '30 Hari Terakhir'
  if (label === 'Tampilkan Semua') return { all: '1' }
  if (label.startsWith('custom:')) { const [, since, until] = label.split(':'); return { since, until } }
  const today = new Date()
  const iso = (d: Date) => [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-')
  const start = new Date(today.getFullYear(), today.getMonth(), today.getDate())
  if (label === 'Bulan Ini') start.setDate(1)
  else start.setDate(start.getDate() - (label === 'Hari Ini' ? 1 : Number(label.match(/\d+/)?.[0] || 30)) + 1)
  return { since: iso(start), until: iso(today) }
}

function qs(params: Record<string, string | number | undefined | null>): string {
  const search = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) if (value !== undefined && value !== null && value !== '') search.set(key, String(value))
  return search.toString()
}

// Several panels read the same overview; share one in-flight request per query.
const overviewCache = new Map<string, { at: number; promise: Promise<AnalyticsOverview> }>()

export const analyticsApi = {
  overview(workspaceId: number, range?: string, force = false): Promise<AnalyticsOverview> {
    const query = qs({ workspace_id: workspaceId, account_id: getSelectedAccountId(), ...rangeQuery(range) })
    const cached = overviewCache.get(query)
    if (!force && cached && Date.now() - cached.at < 60_000) return cached.promise
    const promise = request<ApiEnvelope<AnalyticsOverview>>(`/analytics/instagram/overview?${query}`).then(r => r.data)
    promise.catch(() => overviewCache.delete(query))
    overviewCache.set(query, { at: Date.now(), promise })
    return promise
  },
  invalidate() { overviewCache.clear() },
  sync: (workspaceId: number) => request<ApiEnvelope<{ ok: boolean; days: number; media: number; errors: Record<string, string>; synced_at: string }>>('/analytics/instagram/sync', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId }) }),
  aiReports: (workspaceId: number, kind: 'summary' | 'audience_voice' = 'summary') => request<{ data: AiReport[]; ai_configured: boolean }>(`/analytics/instagram/ai-reports?${qs({ workspace_id: workspaceId, kind })}`),
  audienceVoice: (workspaceId: number, range?: string) => request<ApiEnvelope<{ available: boolean; report: AiReport }>>('/analytics/instagram/audience-voice', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ...rangeQuery(range) }) }),
  aiSummary: (workspaceId: number, range?: string) => request<ApiEnvelope<{ available: boolean; report: AiReport }>>('/analytics/instagram/ai-summary', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ...rangeQuery(range) }) }),
  competitors: (workspaceId: number) => request<ApiEnvelope<CompetitorOverview>>(`/competitors?${qs({ workspace_id: workspaceId })}`),
  addCompetitor: (workspaceId: number, username: string) => request<ApiEnvelope<Competitor>>('/competitors', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, username }) }),
  refreshCompetitors: (workspaceId: number) => request<ApiEnvelope<Competitor[]>>('/competitors/refresh', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId }) }),
  removeCompetitor: (id: number) => request<{ deleted: boolean }>(`/competitors/${id}`, { method: 'DELETE' }),
  captions: (workspaceId: number, input: { topic: string; format?: string; tone?: string; notes?: string }) => request<ApiEnvelope<{ available: boolean; options: CaptionOption[] }>>('/ai/captions', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ...input }) }),
  suggestReply: (itemId: number) => request<ApiEnvelope<{ available: boolean; suggestions: Array<{ tone: string; text: string }>; needs_human: boolean; note: string }>>(`/inbox/${itemId}/suggest-reply`, { method: 'POST' }),
  sharedReports: (workspaceId: number) => request<ApiEnvelope<SharedReportLink[]>>(`/shared-reports?${qs({ workspace_id: workspaceId })}`),
  createSharedReport: (workspaceId: number, input: { label?: string; range_days: number; expires_in_days?: number }) => request<ApiEnvelope<SharedReportLink & { token: string }>>('/shared-reports', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ...input }) }),
  revokeSharedReport: (id: number) => request<{ revoked: boolean }>(`/shared-reports/${id}`, { method: 'DELETE' }),
  publicReport: (token: string) => request<ApiEnvelope<PublicReport>>(`/public/reports/${encodeURIComponent(token)}`),
  digest: (workspaceId: number) => request<ApiEnvelope<DigestSettings>>(`/digest?${qs({ workspace_id: workspaceId })}`),
  saveDigest: (workspaceId: number, input: { enabled: boolean; emails: string[]; telegram_chat_id: string | null }) => request<ApiEnvelope<DigestSettings>>('/digest', { method: 'PUT', body: JSON.stringify({ workspace_id: workspaceId, ...input }) }),
  testDigest: (workspaceId: number) => request<ApiEnvelope<{ email: boolean | null; telegram: boolean | null }>>('/digest/test', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId }) }),
  compare: (workspaceId: number, range?: string) => request<ApiEnvelope<{ period?: { since: string; until: string }; accounts: Array<{ id: number; username: string | null; status: string; kpis: Record<string, Kpi>; best_format: string | null; best_slot: string | null; unanswered: number }> }>>(`/analytics/instagram/compare?${qs({ workspace_id: workspaceId, ...rangeQuery(range) })}`),
  calendar: (workspaceId: number, month: string) => request<ApiEnvelope<{ month: string; account: { id: number; username: string | null } | null; posts: Array<{ media_id: string; posted_at: string | null; format: string | null; caption: string | null; permalink: string | null; reach: number | null; engagement_rate: number | null }>; drafts: Array<{ id: number; title: string; format: string; scheduled_at: string }>; median_engagement_rate: number | null }>>(`/analytics/instagram/calendar?${qs({ workspace_id: workspaceId, month })}`),
  news: (workspaceId: number) => request<ApiEnvelope<NewsDigest>>(`/news?${qs({ workspace_id: workspaceId })}`),
  trendCompetitors: (workspaceId: number) => request<ApiEnvelope<TrendCompetitors>>(`/trends/competitors?${qs({ workspace_id: workspaceId })}`),
  trendHashtags: (workspaceId: number) => request<ApiEnvelope<{ tags: TrendTag[]; limit: number }>>(`/trends/hashtags?${qs({ workspace_id: workspaceId })}`),
  addTrendHashtag: (workspaceId: number, tag: string) => request<ApiEnvelope<{ tags: TrendTag[]; limit: number }>>('/trends/hashtags', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, tag }) }),
  removeTrendHashtag: (workspaceId: number, tag: string) => request<{ deleted: boolean }>(`/trends/hashtags?${qs({ workspace_id: workspaceId, tag })}`, { method: 'DELETE' }),
  goals: (workspaceId: number) => request<{ data: Goal[]; metrics: Record<string, string> }>(`/goals?${qs({ workspace_id: workspaceId })}`),
  addGoal: (workspaceId: number, input: { metric: string; target_value: number; deadline: string; note?: string }) => request<ApiEnvelope<Goal>>('/goals', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ...input }) }),
  removeGoal: (id: number) => request<{ deleted: boolean }>(`/goals/${id}`, { method: 'DELETE' }),
  alerts: (workspaceId: number) => request<{ data: Alert[]; unread: number }>(`/alerts?${qs({ workspace_id: workspaceId })}`),
  markAlertsRead: (workspaceId: number, ids?: number[]) => request<{ updated: number }>('/alerts/read', { method: 'POST', body: JSON.stringify({ workspace_id: workspaceId, ids }) }),
  async downloadCsv(workspaceId: number, range?: string): Promise<void> {
    const headers = new Headers({ Accept: 'text/csv' })
    const token = getApiToken()
    if (token) headers.set('Authorization', `Bearer ${token}`)
    const response = await fetch(`${API_BASE_URL}/analytics/instagram/export?${qs({ workspace_id: workspaceId, account_id: getSelectedAccountId(), ...rangeQuery(range) })}`, { headers })
    if (!response.ok) throw new ApiError(`Gagal mengunduh laporan (${response.status})`, response.status)
    const blob = await response.blob()
    const name = /filename="?([^";]+)"?/.exec(response.headers.get('Content-Disposition') ?? '')?.[1] ?? 'laporan-instagram.csv'
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url; link.download = name; document.body.appendChild(link); link.click(); link.remove()
    URL.revokeObjectURL(url)
  },
}

export const reasonMessages: Record<string, string> = {
  instagram_account_not_connected: 'Hubungkan akun Instagram untuk mulai menyimpan data analitik.',
  instagram_account_disconnected: 'Akun Instagram terputus. Hubungkan ulang untuk melanjutkan sinkronisasi.',
  instagram_reauthorization_required: 'Sesi Instagram perlu diotorisasi ulang.',
  instagram_insights_permission_missing: 'Izin Insights (instagram_manage_insights) belum diberikan untuk token ini.',
  instagram_rate_limited: 'Meta membatasi sementara permintaan untuk akun ini. Coba lagi beberapa menit lagi.',
  instagram_insights_unavailable: 'Meta belum menyediakan data untuk permintaan ini.',
  competitor_not_business_account: 'Akun tidak ditemukan atau bukan akun Business/Creator publik.',
  instagram_unavailable: 'Meta tidak dapat dihubungi. Coba lagi nanti.',
  ai_not_configured: 'Fitur AI belum aktif. Pemilik workspace dapat mengisi API key di Pengaturan → Asisten AI.',
  ai_unavailable: 'Layanan AI sedang tidak tersedia. Coba lagi beberapa saat lagi.',
  ai_refused: 'AI tidak dapat membuat ringkasan untuk data ini.',
  ai_auth_failed: 'API key ditolak oleh penyedia AI. Periksa kembali key di Pengaturan → Asisten AI.',
  ai_model_not_found: 'Model AI tidak ditemukan. Periksa nama model di Pengaturan → Asisten AI.',
  ai_rate_limited: 'Batas pemakaian/kuota penyedia AI tercapai. Coba lagi nanti atau cek kuota di console penyedia.',
  ai_billing: 'Saldo atau penagihan di akun penyedia AI bermasalah.',
  ai_empty_response: 'AI tidak mengembalikan jawaban. Coba lagi.',
  instagram_messages_access_disabled: 'Meta menolak akses DM. Di aplikasi Instagram akun ini buka Pengaturan → Privasi → Pesan → Alat yang terhubung, aktifkan "Izinkan akses ke pesan", lalu sinkronkan lagi.',
  hashtag_not_found: 'Hashtag ini tidak ditemukan atau belum punya postingan publik.',
  not_enough_comments: 'Minimal 5 komentar publik pada periode ini dibutuhkan. Komentar masuk melalui webhook Instagram.',
}

export function reasonText(reason?: string | null, fallback = 'Data belum tersedia.'): string {
  return reason ? reasonMessages[reason] ?? fallback : fallback
}

export function errorReason(error: unknown): string | null {
  if (error instanceof ApiError) {
    const payload = error.payload as { data?: { reason?: string } } | undefined
    return payload?.data?.reason ?? null
  }
  return null
}

const nf = new Intl.NumberFormat('id-ID')
export function fmt(value: number | null | undefined, unit?: string): string {
  if (value === null || value === undefined || Number.isNaN(value)) return '—'
  const abs = Math.abs(value)
  const text = abs >= 1_000_000 ? `${(value / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`
    : abs >= 10_000 ? `${(value / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} rb`
    : nf.format(Math.round(value * 100) / 100)
  return unit ? `${text}${unit}` : text
}

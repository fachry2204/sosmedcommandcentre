const env = import.meta.env as ImportMetaEnv
export const API_BASE_URL = (env.VITE_API_BASE_URL || `${window.location.origin}/api/v1`).replace(/\/$/, '')
const TOKEN_KEY = 'scc_access_token'

export type ApiEnvelope<T> = { data: T }
export type Workspace = { id: number; name: string; slug: string; role: string }
export type Draft = { id: number; workspace_id: number; format: string; title: string; caption: string | null; status: string; scheduled_at: string | null; created_at?: string; updated_at?: string }
export type ReplyTemplate = { id: number; workspace_id: number; name: string; body: string }
export type ChannelAccount = { id: number; workspace_id: number; provider: string; external_account_id: string; display_name: string | null; username: string | null; status: string; token_expires_at: string | null; metadata?: { profile_picture_url?: string | null; profile_name?: string | null } | null }
export type InstagramMedia = { id: string; media_type: 'IMAGE' | 'VIDEO' | 'CAROUSEL_ALBUM' | string; media_url?: string; thumbnail_url?: string; permalink?: string; timestamp?: string; like_count?: number; comments_count?: number }
export type InstagramMediaInsightsMetric = {
  name: string
  period?: string
  values?: Array<{ value: number | Record<string, unknown> }>
  total_value?: { value: number | Record<string, unknown> }
}
export type InstagramMediaInsights = { available: boolean; reason: string | null; media_id: string; metrics: InstagramMediaInsightsMetric[] }
export type InstagramAudienceResponse = { available: boolean; reason: string | null; diagnostics?: Record<string, string>; unavailable_breakdowns?: Record<string, string>; account: { id: number; username: string | null } | null; timeframe?: string; demographics?: Record<string, Array<{ dimension_values: string[]; value: number }>>; fetched_at?: string }
export type InstagramGrowthResponse = { available: boolean; reason: string | null; diagnostic?: string | null; account: { id: number; username: string | null } | null; period?: string; since?: string; until?: string; range_limited?: boolean; metrics?: Array<{ name: string; period: string; values?: Array<{ value: number | Record<string, unknown>; end_time?: string }>; total_value?: { value: number | Record<string, unknown> } }>; fetched_at?: string }
export type InstagramInsightResponse = { available: boolean; reason: string | null; diagnostic?: string | null; range_limited?: boolean; since?: string; until?: string; unavailable_metrics?: Record<string, { code: number | null; message: string }>; account: { id: number; username: string | null } | null; period?: string; metrics: Array<{ name: string; period: string; values?: Array<{ value: number | Record<string, unknown>; end_time?: string }>; total_value?: { value: number | Record<string, unknown> } }>; fetched_at?: string }
export type InboxThread = { thread_id: string; channel_account_id: number; sender_id: string; sender_username: string | null; last_message_at: string | null; message_count: number; unread_count: number; latest_message: InboxItem | null }
export type WorkspaceMember = { id: number; name: string; email: string; role: string }
export type InboxNote = { id: number; body: string; created_at: string; user_id: number; user_name: string }
export type InboxItem = { id: number; workspace_id: number; channel_account_id: number; assigned_to?: number | null; assignee?: { id: number; name: string; email: string } | null; priority?: 'normal' | 'important' | 'urgent'; workflow_status?: 'open' | 'pending' | 'resolved' | 'no_reply'; type: 'comment' | 'dm' | 'mention'; sender_username: string | null; body: string | null; status: string; is_read: boolean; occurred_at: string | null; context?: Record<string, unknown> | null; post?: InboxPost | null }

export type InboxPost = { media_id: string; caption: string | null; permalink: string | null; thumbnail_url: string | null; posted_at: string | null }

export type ActionItem = { id: number; type: 'comment' | 'dm'; sender: string; body: string; occurred_at: string | null; hours_waiting: number | null; dm_urgent: boolean; account: string | null }
export type ActionCenter = { comments: number; dms: number; dm_closing: number; dm_expired: number; dm_urgent: number; comments_over_day: number; items: ActionItem[] }

export class ApiError extends Error {
  constructor(message: string, public readonly status: number, public readonly payload?: unknown) {
    super(message)
    this.name = 'ApiError'
  }
}

export function setApiToken(token: string | null): void {
  if (typeof window === 'undefined') return
  if (token) window.sessionStorage.setItem(TOKEN_KEY, token)
  else window.sessionStorage.removeItem(TOKEN_KEY)
}

export function getApiToken(): string | null {
  if (typeof window === 'undefined') return null
  return window.sessionStorage.getItem(TOKEN_KEY)
}

// Instagram account chosen in the top bar. Sent with every workspace-scoped
// request so all panels show the same account.
let selectedAccountId: number | null = null
export function setSelectedAccountId(id: number | null): void { selectedAccountId = id }
export function getSelectedAccountId(): number | null { return selectedAccountId }

function withSelectedAccount(path: string, init: RequestInit): [string, RequestInit] {
  if (!selectedAccountId) return [path, init]
  if (path.includes('workspace_id=') && !path.includes('account_id=')) path += `&account_id=${selectedAccountId}`
  if (typeof init.body === 'string') {
    try {
      const body = JSON.parse(init.body)
      if (body && typeof body === 'object' && 'workspace_id' in body && !('account_id' in body)) init = { ...init, body: JSON.stringify({ ...body, account_id: selectedAccountId }) }
    } catch { /* not JSON */ }
  }
  return [path, init]
}

export async function request<T>(rawPath: string, rawInit: RequestInit = {}): Promise<T> {
  const [path, init] = withSelectedAccount(rawPath, rawInit)
  const headers = new Headers(init.headers)
  headers.set('Accept', 'application/json')
  if (init.body && !(init.body instanceof FormData)) headers.set('Content-Type', 'application/json')
  const token = getApiToken()
  if (token) headers.set('Authorization', `Bearer ${token}`)

  const response = await fetch(`${API_BASE_URL}${path}`, { ...init, headers })
  const payload = await response.json().catch(() => null)
  if (!response.ok) {
    const message = payload?.message || payload?.errors?.email?.[0] || `API request failed (${response.status})`
    throw new ApiError(message, response.status, payload)
  }
  return payload as T
}

const json = (value: unknown) => JSON.stringify(value)

export const commandCenterApi = {
  health: () => request<{ status: string; service: string }>('/health'),
  register: async (input: { name: string; email: string; password: string; password_confirmation: string; workspace_name: string }) => {
    const result = await request<ApiEnvelope<{ token: string; user: unknown; workspace: Workspace }>>('/auth/register', { method: 'POST', body: json(input) })
    setApiToken(result.data.token)
    return result.data
  },
  login: async (username: string, password: string) => {
    const result = await request<ApiEnvelope<{ token: string; user: unknown }>>('/auth/login', { method: 'POST', body: json({ username, password }) })
    setApiToken(result.data.token)
    return result.data
  },
  logout: async () => {
    try { await request('/auth/logout', { method: 'DELETE' }) } finally { setApiToken(null) }
  },
  me: () => request<ApiEnvelope<{ user: unknown; workspaces: Workspace[] }>>('/auth/me'),
  workspaces: () => request<ApiEnvelope<Workspace[]>>('/workspaces'),
  createWorkspace: (name: string) => request<ApiEnvelope<Workspace>>('/workspaces', { method: 'POST', body: json({ name }) }),
  instagramMedia: (workspaceId: number, limit = 20, after?: string) => request<ApiEnvelope<{ available: boolean; reason: string | null; items: InstagramMedia[]; paging?: { next: boolean; after: string | null } }>>(`/instagram/media?workspace_id=${workspaceId}&limit=${limit}${after ? `&after=${encodeURIComponent(after)}` : ''}`),
  instagramMediaInsights: (workspaceId: number, mediaId: string) => request<ApiEnvelope<InstagramMediaInsights>>(`/instagram/media/${encodeURIComponent(mediaId)}/insights?workspace_id=${workspaceId}`),
  instagramAudience: (workspaceId: number, timeframe = 'this_month') => request<ApiEnvelope<InstagramAudienceResponse>>(`/instagram/audience?workspace_id=${workspaceId}&timeframe=${timeframe}`),
  instagramGrowth: (workspaceId: number, period = 'day', since?: string, until?: string) => { const query = new URLSearchParams({ workspace_id: String(workspaceId), period, ...(since ? { since } : {}), ...(until ? { until } : {}) }); return request<ApiEnvelope<InstagramGrowthResponse>>(`/instagram/growth?${query}`) },
  instagramInsights: (workspaceId: number, params: { account_id?: number; period?: string; since?: string; until?: string } = {}) => { const query = new URLSearchParams({ workspace_id: String(workspaceId), ...Object.fromEntries(Object.entries(params).filter(([, v]) => v !== undefined).map(([k, v]) => [k, String(v)])) }); return request<ApiEnvelope<InstagramInsightResponse>>(`/insights/instagram?${query}`) },
  channels: (workspaceId: number) => request<ApiEnvelope<ChannelAccount[]>>(`/channels?workspace_id=${workspaceId}`),
  disconnectChannel: (id: number) => request(`/channels/${id}`, { method: 'DELETE' }),
  inbox: (workspaceId: number, params: { type?: string; status?: string; unread?: boolean; awaiting_reply?: number; per_page?: number; page?: number } = {}) => {
    const query = new URLSearchParams({ workspace_id: String(workspaceId), ...Object.fromEntries(Object.entries(params).filter(([, v]) => v !== undefined).map(([k, v]) => [k, String(v)])) })
    return request<{ data: InboxItem[]; current_page: number; last_page: number }>(`/inbox?${query}`)
  },
  actionCenter: (workspaceId: number) => request<ApiEnvelope<ActionCenter>>(`/inbox/action-center?workspace_id=${workspaceId}`),
  markInboxRead: (id: number) => request(`/inbox/${id}/read`, { method: 'PATCH' }),
  inboxMembers: (workspaceId: number) => request<ApiEnvelope<WorkspaceMember[]>>(`/inbox/members?workspace_id=${workspaceId}`),
  updateInboxManagement: (id: number, workspaceId: number, input: { assigned_to?: number | null; priority?: string; workflow_status?: string }) => request<ApiEnvelope<InboxItem>>(`/inbox/${id}/manage`, { method: 'PATCH', body: json({ workspace_id: workspaceId, ...input }) }),
  inboxNotes: (id: number, workspaceId: number) => request<ApiEnvelope<InboxNote[]>>(`/inbox/${id}/notes?workspace_id=${workspaceId}`),
  addInboxNote: (id: number, workspaceId: number, body: string) => request<ApiEnvelope<InboxNote>>(`/inbox/${id}/notes`, { method: 'POST', body: json({ workspace_id: workspaceId, body }) }),
  inboxStats: (workspaceId: number, type?: 'comment' | 'dm') => request<ApiEnvelope<{ summary: { total: number; unread: number; unread_comments: number; unread_dms: number; open: number; pending: number; resolved: number; urgent: number; unassigned: number; awaiting_reply: number; awaiting_reply_comments: number; awaiting_reply_dms: number; dm_window_closing: number }; operators: Array<{ user_id: number | null; name: string; total: number; resolved: number }> }>>(`/inbox/stats?workspace_id=${workspaceId}${type ? `&type=${type}` : ''}`),
  inboxThreads: (workspaceId: number) => request<{ data: InboxThread[]; current_page: number; last_page: number; total: number }>(`/inbox/threads?workspace_id=${workspaceId}&per_page=50`),
  inboxThreadMessages: (workspaceId: number, channelAccountId: number, senderId: string) => request<{ data: InboxItem[]; current_page: number; last_page: number }>(`/inbox/threads/${channelAccountId}/${encodeURIComponent(senderId)}?workspace_id=${workspaceId}&per_page=100`),
  sendInboxReply: (id: number, message: string) => request(`/inbox/${id}/reply`, { method: 'POST', body: json({ message }) }),
  drafts: (workspaceId: number) => request<ApiEnvelope<Draft[]>>(`/drafts?workspace_id=${workspaceId}`),
  createDraft: (input: { workspace_id: number; format: string; title: string; caption?: string }) => request<ApiEnvelope<Draft>>('/drafts', { method: 'POST', body: json(input) }),
  updateDraft: (id: number, input: Partial<Pick<Draft, 'format' | 'title' | 'caption' | 'status' | 'scheduled_at'>>) => request<ApiEnvelope<Draft>>(`/drafts/${id}`, { method: 'PATCH', body: json(input) }),
  deleteDraft: (id: number) => request(`/drafts/${id}`, { method: 'DELETE' }),
  templates: (workspaceId: number) => request<ApiEnvelope<ReplyTemplate[]>>(`/reply-templates?workspace_id=${workspaceId}`),
  createTemplate: (input: { workspace_id: number; name: string; body: string }) => request<ApiEnvelope<ReplyTemplate>>('/reply-templates', { method: 'POST', body: json(input) }),
  deleteTemplate: (id: number) => request(`/reply-templates/${id}`, { method: 'DELETE' }),
  updateSettings: (workspaceId: number, settings: Record<string, unknown>) => request('/settings', { method: 'PUT', body: json({ workspace_id: workspaceId, settings }) }),
  settings: (workspaceId: number) => request<ApiEnvelope<Record<string, unknown>>>(`/settings?workspace_id=${workspaceId}`),
  instagramAuthorizationUrl: async (workspaceId: number) => {
    const result = await request<ApiEnvelope<{ authorization_url: string }>>('/integrations/instagram/redirect', { method: 'POST', body: json({ workspace_id: workspaceId }) })
    return result.data.authorization_url
  },
}

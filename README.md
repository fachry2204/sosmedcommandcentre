# SOSMED COMMAND CENTER

Unified workspace for monitoring and responding to social interactions across supported channels.

## Architecture

- Repository root: Laravel 12 JSON API (Sanctum authentication, MySQL persistence, Redis queues/cache, Reverb configuration). This is the app that is deployed.
- `apps/web`: Vue 3 + Vite + TypeScript frontend.
- `docs`: product scope, architecture, local development and integration notes.
- `infra`: local development support files.

## Implemented API foundation

- Health endpoint: `GET /api/v1/health`.
- Registration/login with Laravel Sanctum personal access tokens.
- Workspace creation and workspace membership isolation.
- MySQL migrations for users, workspaces, social connections, conversations, interactions, inbox events, drafts, templates, settings and webhook idempotency.
- Instagram Business Login OAuth callback flow (requires Meta app credentials and an approved app configuration).
- Instagram webhook verification and signature validation.
- Workspace-scoped endpoints for inbox items, content drafts, reply templates and settings.

## Workspace features

- Inbox reads workspace-scoped interactions from the Laravel API, supports comment/DM/unread filters, search, read status and reply requests.
- Content workspace stores drafts in MySQL and supports internal scheduling metadata and archiving. It does not publish posts to Instagram yet.
- Reply templates are stored per workspace and can be copied for agent use. Automated moderation/auto-replies are not enabled.
- Workspace notification preferences are persisted through the settings API.
- Reports export stored inbox interactions and content drafts to CSV. These exports are not Instagram Insights reports.
- Connected Instagram accounts are listed with connection state and token expiry metadata.

## Analytics & insight (historical)

- **Daily snapshots**: `php artisan instagram:sync-analytics` stores followers, reach, views, interactions, profile views and website clicks per day, plus lifetime metrics for the latest 50 posts. Scheduled daily at 02:17 and every 6 hours (requires `* * * * * php artisan schedule:run` in cron). The first manual sync backfills 28 days. This builds history beyond Meta's 30/90-day query limits.
- **Dashboard → Ringkasan Performa**: KPIs compared with the previous period of the same length, follower trend and daily metric charts, and rule-based recommendations. "Sinkronkan sekarang" triggers a manual sync.
- **Insight & AI**: performance per format, best posting times (day × 3-hour heatmap), hashtag performance, top and lowest posts, community response stats from the Inbox, and an AI narrative summary.
- **AI provider** is chosen per workspace in **Pengaturan → Asisten AI**: Claude (Anthropic) or Gemini (Google), with model and API key. The key is stored encrypted in the database, never returned to the browser, and only the workspace owner can change it; a connection test is available. `ANTHROPIC_API_KEY` in `.env` remains an optional server-wide fallback. Only aggregated metrics and public comment text are sent; tokens, DM bodies and commenter names are never sent.
- **Kompetitor**: tracks up to 10 public Business/Creator accounts through the official Business Discovery API (followers, average likes/comments, engagement per follower, posting frequency), refreshed daily.
- **Laporan & Ekspor**: period report with KPI comparison, format performance, top posts and recommendations; download as CSV or print/save as PDF.

- **Target KPI** (Dashboard): targets for followers, engagement rate, posts per week or 30-day reach, with progress, current vs required daily pace and projected completion date.
- **Notifikasi otomatis** (bell icon): alerts for reach drops, follower loss, viral posts, DMs close to Meta's 24-hour reply window, unanswered backlog, expiring tokens, sync permission problems and goals at risk. Generated hourly by `analytics:generate-alerts` (no Meta API calls) and after every sync; each alert is created only once.
- **Analisa caption**: engagement rate by caption length, questions, call-to-action, hashtag count and emoji.
- **Suara Audiens** (AI): sentiment, recurring topics and questions, complaints and content ideas from public comments in the period. DMs are never sent and usernames are removed.

- **Draft konten**: suggested next best posting times (from the last 90 days) as one-click chips per draft, and an AI caption assistant that writes 3 options (hook, caption, CTA, hashtags) based on the account's best-performing captions and hashtags. Suggestions only; nothing is published.
- **Saran balasan AI di Inbox**: three reply suggestions per comment/DM using the message, the post caption, recent DM history and the team's reply templates. Suggestions only fill the reply box; sending always needs a click. Sensitive cases are flagged as needing a human.
- **Tautan laporan publik**: read-only, login-free report links (`/laporan/{token}`) for clients or management with 7/30/90-day rolling data and optional expiry. Only a hash of the token is stored, links can be revoked, and inbox content is never included.

- **Stories**: `instagram:sync-stories` runs hourly and records reach, views, replies, shares and navigation (taps forward/back, exits) while each story is live, because Meta only serves story data for 24 hours. The Insight page shows averages, exit rate and a strip of recent stories.
- **Laporan mingguan otomatis**: every Monday at 07:41 (`analytics:weekly-digest`) workspaces that enabled it receive a 7-day summary (KPIs vs the previous week, best post, unanswered count, top recommendations) by email and/or Telegram. Configure `MAIL_*` and/or `TELEGRAM_BOT_TOKEN` on the server; recipients and a test-send button are in Laporan & Ekspor. No DM content is included.

- **Multi-akun**: when a workspace has several Instagram accounts, a selector in the top bar chooses the account for every panel (remembered per workspace), and the Dashboard shows a side-by-side comparison of all accounts.
- **Kalender konten** (Konten & Performa): monthly calendar of published posts colored by performance versus the month's median, plus scheduled drafts.

- **Inbox import is automatic**: new comments/DMs arrive in real time through webhooks; in addition `instagram:sync-inbox` imports comments of the latest posts and DMs every 15 minutes, right after an account is connected, and when the Inbox is opened (if the last import is older than 10 minutes). The full 25-post scan runs with the 6-hourly sync. A manual **Sinkronkan sekarang** button remains. The Inbox shows a connection checklist (webhook configuration, permissions, webhook events received, last import).
- **Workspace management** (Pengaturan → Workspace): create, rename, switch and delete workspaces. Deleting is owner-only, requires typing the workspace name and permanently removes all its data.

API endpoints: `GET /api/v1/analytics/instagram/overview`, `POST /analytics/instagram/sync`, `GET /analytics/instagram/export`, `GET|POST /analytics/instagram/ai-reports|ai-summary|audience-voice`, `GET|POST|DELETE /goals`, `GET /alerts`, `POST /alerts/read`, `GET /analytics/instagram/compare`, `GET /analytics/instagram/calendar`, `GET|PUT /ai-settings`, `POST /ai-settings/test`, `POST /inbox/backfill`, `GET /inbox/diagnostics`, `PATCH|DELETE /workspaces/{id}`, `GET|PUT /digest`, `POST /digest/test`, `POST /ai/captions`, `POST /inbox/{id}/suggest-reply`, `GET|POST|DELETE /shared-reports`, public `GET /public/reports/{token}`, `GET|POST /competitors`, `POST /competitors/refresh`, `DELETE /competitors/{id}`. All are workspace-scoped (`workspace_id`) and accept `since`/`until` or `all=1`.

## Data integrity and limitations

- Stored analytics only contain values Meta actually returned; missing values are shown as "—", never as zero or sample data.
- Some account metrics (e.g. daily new followers, demographics) are only provided by Meta for accounts with at least 100 followers.
- Inbox and report data become live only after the Meta app is configured, OAuth is completed, required permissions are approved, and webhook events are received.
- The Inbox UI currently loads up to 100 latest records per workspace; pagination controls are a follow-up task.
- Internal scheduled timestamps are not a publishing scheduler. Publishing remains disabled until Meta publishing permissions and media workflows are implemented and tested.

## Product principles

- Separate Instagram and WhatsApp inboxes; unified overview is allowed.
- Track comments, DMs, mentions and unanswered conversations as distinct interaction types.
- AI suggestions are approval-based; never auto-send by default.
- Use official Meta APIs and webhooks only. Never collect or store social account passwords.
- Validate WhatsApp Business App coexistence/migration eligibility before touching a production number.
- Encrypt provider tokens, validate webhook signatures, log administrative actions, and apply least-privilege access.

## Important deployment note

Production deployment is handled by GitHub Actions directly to the existing AlmaLinux/Plesk host. The workflow builds the Vue frontend into Laravel's `public/frontend` directory, uploads the application over SSH/rsync, refreshes Laravel dependencies and caches, and verifies the production API health endpoint. No Vercel build or deployment is used.

## Local development

See [Meta App Review package](docs/META_APP_REVIEW.md), [Local development](docs/LOCAL_DEVELOPMENT.md), [Plesk deployment](docs/PLESK_DEPLOYMENT.md), [Architecture](docs/ARCHITECTURE.md), and [Product scope](docs/PRODUCT_SCOPE.md).


## Instagram Insights API

Endpoint internal `GET /api/v1/insights/instagram` membaca metrik akun profesional melalui Instagram Login Graph API. Parameter: `workspace_id` wajib, `account_id` opsional, `period` (day/week/days_28/month/lifetime/total_over_range), serta `since` dan `until` opsional. Respons selalu membedakan akun belum terhubung, token perlu otorisasi ulang, izin Insights belum tersedia, dan data yang berhasil dibaca. Token tidak pernah dikirim ke browser. Metrik yang diminta dibatasi ke daftar yang didukung endpoint akun; ketersediaan tiap metrik tetap mengikuti tipe akun, periode, versi API, dan izin Meta. Data tidak diganti angka contoh jika API belum tersedia.

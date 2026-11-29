# SOSMED COMMAND CENTER

Unified workspace for monitoring and responding to social interactions across supported channels.

## Architecture

- `apps/api`: Laravel 11 JSON API, Sanctum authentication, MySQL persistence, Redis queues/cache and Reverb configuration.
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

## Data integrity and limitations

- The dashboard's legacy overview cards, audience analytics and growth charts still contain sample/demo values and are labelled as sample data.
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

See [Local development](docs/LOCAL_DEVELOPMENT.md), [Plesk deployment](docs/PLESK_DEPLOYMENT.md), [Architecture](docs/ARCHITECTURE.md), and [Product scope](docs/PRODUCT_SCOPE.md).


## Instagram Insights API

Endpoint internal `GET /api/v1/insights/instagram` membaca metrik akun profesional melalui Instagram Login Graph API. Parameter: `workspace_id` wajib, `account_id` opsional, `period` (day/week/days_28/month/lifetime/total_over_range), serta `since` dan `until` opsional. Respons selalu membedakan akun belum terhubung, token perlu otorisasi ulang, izin Insights belum tersedia, dan data yang berhasil dibaca. Token tidak pernah dikirim ke browser. Metrik yang diminta dibatasi ke daftar yang didukung endpoint akun; ketersediaan tiap metrik tetap mengikuti tipe akun, periode, versi API, dan izin Meta. Data tidak diganti angka contoh jika API belum tersedia.

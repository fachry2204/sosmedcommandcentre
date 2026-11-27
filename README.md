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

## Product principles

- Separate Instagram and WhatsApp inboxes; unified overview is allowed.
- Track comments, DMs, mentions and unanswered conversations as distinct interaction types.
- AI suggestions are approval-based; never auto-send by default.
- Use official Meta APIs and webhooks only. Never collect or store social account passwords.
- Validate WhatsApp Business App coexistence/migration eligibility before touching a production number.
- Encrypt provider tokens, validate webhook signatures, log administrative actions, and apply least-privilege access.

## Important deployment note

The Vercel project currently deploys the Vue frontend only. The Laravel API must be deployed separately to a PHP 8.3+ host (for example, the existing VPS/Plesk environment) with MySQL and Redis. Do not point the frontend at the API until the API has been deployed, migrated and health-checked.

## Local development

See [Local development](docs/LOCAL_DEVELOPMENT.md), [Plesk deployment](docs/PLESK_DEPLOYMENT.md), [Architecture](docs/ARCHITECTURE.md), and [Product scope](docs/PRODUCT_SCOPE.md).

# SOSMED COMMAND CENTER

Unified workspace for monitoring and responding to social interactions across supported channels.

## Architecture

- `apps/api`: Laravel API (PHP 8.3+, Laravel 11+), MySQL, Redis queues/cache, Laravel Reverb for realtime events.
- `apps/web`: Vue 3 + Vite + TypeScript frontend.
- `docs`: product scope, architecture, local development and integration notes.
- `infra`: local development support files.

## Product principles

- Separate Instagram and WhatsApp inboxes; unified overview is allowed.
- Track comments, DMs, mentions and unanswered conversations as distinct interaction types.
- AI suggestions are approval-based; never auto-send by default.
- Use official Meta APIs and webhooks only. Never collect or store social account passwords.
- Validate WhatsApp Business App coexistence/migration eligibility before touching a production number.
- Encrypt provider tokens, validate webhook signatures, log administrative actions, and apply least-privilege access.

## Getting started

See [Local development](docs/LOCAL_DEVELOPMENT.md), [Architecture](docs/ARCHITECTURE.md), and [Product scope](docs/PRODUCT_SCOPE.md).

> Initial repository foundation. Laravel and Vue applications will be scaffolded in the next implementation stage. No credentials or live Meta integrations are included.

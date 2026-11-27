# Architecture

## Components
- Vue 3 + Vite + TypeScript SPA.
- Laravel JSON API.
- MySQL primary relational database.
- Redis for queues, cache and rate limiting.
- Laravel Reverb (or compatible broadcaster) for realtime UI events.
- Queue workers for webhook normalization, message ingestion, analytics and notifications.

## Domain boundaries
- Identity: users, workspaces, memberships, roles and permissions.
- Integrations: provider accounts, encrypted credentials and webhook subscriptions.
- Inbox: contacts, conversations, participants, messages and comments.
- Workflow: statuses, labels, assignments, internal notes and audit events.
- Analytics: provider metrics and operational metrics.
- Notifications: in-app and browser notification preferences.

## Tenant isolation
Every tenant-owned record must carry a workspace identifier. Enforce scoping in policies, services and database queries; never rely on frontend filtering for authorization.

## Provider integrations
Use official APIs only. Normalize provider payloads into internal events. Webhooks must verify signatures, be idempotent, acknowledge quickly and dispatch heavy work to queues.

## Security
- Encrypt access and refresh tokens at rest.
- Keep secrets out of source control and logs.
- Validate webhook signatures and idempotency keys.
- Use least-privilege OAuth scopes and role permissions.
- Apply rate limits, audit logs and retention controls.
- Never request or store Instagram/WhatsApp account passwords.

## Initial logical entities
workspaces, users, workspace_members, roles, permissions, social_connections, provider_webhook_events, contacts, conversations, conversation_participants, messages, comments, assignments, labels, activity_events, audit_logs, notification_preferences.

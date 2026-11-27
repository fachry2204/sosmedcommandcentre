# Product Scope

## Goal
A web command center for teams to monitor and respond to social interactions from one workspace.

## Channels
### Instagram
- Comment inbox with original post reference, author, timestamp and reply status.
- Direct-message inbox with conversation history and profile fields available through official APIs.
- Insights only where account eligibility and approved Meta permissions allow.
- Comments, DMs and mentions remain distinct interaction types.
- Unanswered/replied status is derived from actual events, not only client-side read state.

### WhatsApp
- Dedicated WhatsApp inbox, separate from Instagram.
- Contact number/name where available, message history, last message and response status.
- Replies through an approved WhatsApp Business Platform integration.
- Do not migrate or modify an existing WhatsApp Business App number until coexistence eligibility and impact are confirmed.

## Workspace
- Aggregate overview across connected channels.
- Separate channel inboxes.
- Card, list and conversation views.
- Recent activity ticker.
- In-app/browser notifications first; optional sound and external notifications later.

## Workflow and safety
- AI reply suggestions require human approval by default.
- Automatic sending is out of scope until explicitly enabled with safeguards.
- Role-based access, audit logs, encrypted provider tokens.
- Never store social account passwords.

## Delivery stages
1. Repository and application foundation.
2. Authentication, workspaces, roles and audit trail.
3. Inbox domain model and demo data.
4. Instagram API and webhook integration.
5. WhatsApp integration after number/coexistence review.
6. Realtime, notifications, analytics and AI-assisted drafts.
7. Security, load and end-to-end testing.

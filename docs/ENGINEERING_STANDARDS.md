# Engineering Standards

## General
- Keep business logic out of controllers and UI components.
- Prefer small, typed modules with explicit contracts.
- Record important architecture decisions in docs/adr/.
- Add dependencies only when there is a clear need.

## Backend
- Laravel Form Requests for input validation.
- Policies and service-layer authorization for workspace isolation.
- API Resources for stable response contracts.
- Database migrations for every schema change.
- Queue long-running provider and analytics work.
- Feature tests for authorization, webhook idempotency and inbox state transitions.

## Frontend
- Vue 3 Composition API with TypeScript.
- Keep API access in typed service modules.
- Build accessible reusable components.
- Implement loading, empty, error and permission-denied states.
- Never store provider secrets in browser storage.

## Quality gates
- Formatting and linting.
- Unit and feature tests.
- Dependency and secret scanning.
- Review migrations and tenant isolation.
- Verify responsive layouts and critical inbox workflows.

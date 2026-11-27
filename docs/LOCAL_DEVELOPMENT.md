# Local Development

## Prerequisites

- PHP 8.3+
- Composer 2
- Node.js 22+ and npm
- MySQL 8+
- Redis 7+
- Git

## API setup

From the repository root:

```bash
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
```

Create a MySQL database named `sosmed_command_center`, set the database credentials in `.env`, then run:

```bash
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

The API health endpoint is `http://127.0.0.1:8000/api/v1/health`.

## Frontend setup

In another terminal:

```bash
cd apps/web
npm install
```

Create `apps/web/.env.local`:

```dotenv
VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1
```

Then run:

```bash
npm run dev -- --host 0.0.0.0
```

The frontend is available at `http://127.0.0.1:5173`.

## Instagram Business Login setup

Set these values in the API `.env` file after creating/configuring a Meta developer app with the Instagram API product:

```dotenv
META_APP_ID=
META_APP_SECRET=
META_REDIRECT_URI=http://127.0.0.1:8000/api/v1/integrations/instagram/callback
META_WEBHOOK_VERIFY_TOKEN=
META_GRAPH_VERSION=v27.0
FRONTEND_URL=http://127.0.0.1:5173
CORS_ALLOWED_ORIGINS=http://127.0.0.1:5173
```

Register the exact redirect URI in the Meta app dashboard. Configure the Instagram webhook callback as `https://YOUR-API-HOST/api/v1/webhooks/instagram`, subscribe to the required Instagram webhook fields, and complete Meta App Review/Advanced Access before onboarding accounts outside app roles.

The current OAuth flow requests `instagram_business_basic`, `instagram_business_manage_comments`, and `instagram_business_manage_messages`. Only professional Instagram accounts (Business or Creator) are supported by this integration path.

## Tests

```bash
cd apps/api
php artisan test
```

## Production deployment

The Vercel project deploys only `apps/web`. Deploy `apps/api` separately to a PHP 8.3+ host with HTTPS, MySQL and Redis. Set `VITE_API_BASE_URL` in Vercel to the deployed API base URL and configure API CORS to allow the frontend domain. Never commit `.env`, Meta app secrets or access tokens.

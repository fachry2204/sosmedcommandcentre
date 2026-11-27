# Deploy Laravel API on Plesk (AlmaLinux 9)

This guide deploys the API separately from the Vue frontend. The Vercel project continues to serve the web app; Plesk serves the Laravel API and connects it to MySQL and Redis.

## 1. Create the API subdomain

In Plesk, create an HTTPS subdomain such as `api.your-domain.tld`. Enable Let's Encrypt SSL and point its document root to the Laravel public directory:

```text
apps/api/public
```

Do not expose the `apps/api` project root or its `.env` file as the public document root.

## 2. Configure PHP

Select PHP 8.3 or newer and enable at least:

- pdo_mysql
- mbstring
- openssl
- curl
- fileinfo
- tokenizer
- xml
- ctype
- json
- bcmath

Enable Composer 2 for the subscription/domain.

## 3. Deploy source and install dependencies

Clone the repository using Plesk Git or deploy it with your normal Git workflow. From the API directory:

```bash
cd /path/to/repository/apps/api
composer install --no-dev --prefer-dist --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Create a dedicated MySQL database and database user in Plesk. Use those credentials in `.env`; do not reuse the Plesk admin or root database account.

## 4. Production environment

Set the following values in `.env` and replace every placeholder:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.your-domain.tld
APP_TIMEZONE=Asia/Jakarta
ALLOW_REGISTRATION=true

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=YOUR_DATABASE
DB_USERNAME=YOUR_DATABASE_USER
DB_PASSWORD=YOUR_DATABASE_PASSWORD

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=YOUR_REDIS_PASSWORD

FRONTEND_URL=https://sosmed-command-center-preview.vercel.app
CORS_ALLOWED_ORIGINS=https://sosmed-command-center-preview.vercel.app

META_APP_ID=
META_APP_SECRET=
META_REDIRECT_URI=https://api.your-domain.tld/api/v1/integrations/instagram/callback
META_WEBHOOK_VERIFY_TOKEN=
META_GRAPH_VERSION=v27.0
```

Use the Redis connection details supplied by the server administrator. If Redis is not installed or available to this subscription, configure and test a supported database cache/queue driver before launch.

After creating the first administrator account, set `ALLOW_REGISTRATION=false` and run `php artisan config:cache` again. Never leave public registration enabled on a production workspace.

## 5. Migrate and optimize

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

Ensure the PHP-FPM subscription user can write to `storage/` and `bootstrap/cache/`. Keep `.env` outside the public document root.

## 6. Configure the frontend

In Vercel project settings, add:

```dotenv
VITE_API_BASE_URL=https://api.your-domain.tld/api/v1
```

Redeploy the frontend after setting the environment variable. The browser must be able to reach the API over HTTPS, and API CORS must allow the exact frontend origin.

## 7. Configure Meta

In Meta for Developers:

1. Add/configure the Instagram API with Instagram Login product.
2. Register the exact OAuth redirect URI from `META_REDIRECT_URI`.
3. Configure the webhook callback as `https://api.your-domain.tld/api/v1/webhooks/instagram`.
4. Use the same secret value for `META_WEBHOOK_VERIFY_TOKEN` in Plesk and the Meta webhook verification form.
5. Subscribe the Instagram webhook object to the required comment and messaging fields.
6. Complete App Review and obtain the required access level before connecting accounts outside the app's own roles/testers.

Only Instagram Professional accounts (Business or Creator) are supported. The user must authorize the requested permissions in Meta's consent screen. Do not ask for or store their Instagram password.

## 8. Verify

- Open `https://api.your-domain.tld/api/v1/health`; expected response contains `"status":"ok"`.
- Register the first administrator while `ALLOW_REGISTRATION=true`.
- Set `ALLOW_REGISTRATION=false`.
- Sign in and create a workspace.
- Connect a test Instagram Professional account.
- Verify webhook delivery and send a test reply only after Meta permissions and webhook subscriptions are active.

The Laravel API is not considered production-ready until the health endpoint, database migrations, OAuth callback, webhook signature verification, and a real test account flow have been checked on the deployed host.

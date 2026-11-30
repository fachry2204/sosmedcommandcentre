# Instagram Integration Setup

This project uses the Instagram API with Instagram Login (not the Facebook Login variant).

## 1. Application URLs

Configure a public HTTPS deployment for the Laravel API and the Vue frontend before connecting real accounts.

- OAuth redirect URI: `https://YOUR-API-DOMAIN/api/v1/integrations/instagram/callback`
- Webhook callback URL: `https://YOUR-API-DOMAIN/api/v1/webhooks/instagram`
- Frontend URL: `https://YOUR-FRONTEND-DOMAIN`

The redirect URI in Meta App settings must exactly match `META_REDIRECT_URI`.

## 2. Meta Developer App

1. Create a Meta app for the business use case.
2. Add the Instagram product and select Instagram API with Instagram Login.
3. Configure the Instagram OAuth redirect URI and allowed domains.
4. Request these permissions for the product:
   - `instagram_business_basic`
   - `instagram_business_manage_comments`
   - `instagram_business_manage_messages`, `instagram_business_manage_insights`
5. Add the Instagram accounts that will be used for development/testing as app testers, and accept the tester invitation from those accounts.
6. Before serving accounts outside app roles, complete the relevant App Review and Advanced Access requirements.

Use an Instagram Professional account (Business or Creator). Personal accounts are not supported by this integration.

## 3. Backend environment

Set these values in the API deployment environment or secret manager. Never commit real values to Git.

```dotenv
APP_URL=https://YOUR-API-DOMAIN
FRONTEND_URL=https://YOUR-FRONTEND-DOMAIN
CORS_ALLOWED_ORIGINS=https://YOUR-FRONTEND-DOMAIN
META_APP_ID=YOUR_META_APP_ID
META_APP_SECRET=YOUR_META_APP_SECRET
META_REDIRECT_URI=https://YOUR-API-DOMAIN/api/v1/integrations/instagram/callback
META_WEBHOOK_VERIFY_TOKEN=GENERATE_A_LONG_RANDOM_VALUE
META_GRAPH_VERSION=v27.0
```

After changing production environment variables, clear/rebuild Laravel configuration cache:

```bash
php artisan config:clear
php artisan config:cache
```

For automatic token maintenance, configure the Laravel scheduler on the API server with this cron entry (run every minute):

\`\`\`cron
* * * * * cd /path/to/repository && php artisan schedule:run >> /dev/null 2>&1
\`\`\`

The scheduled \`instagram:refresh-tokens\` task refreshes eligible long-lived tokens daily and marks already-expired tokens as requiring reauthorization.

The frontend build needs this environment variable:

```dotenv
VITE_API_BASE_URL=https://YOUR-API-DOMAIN/api/v1
```

## 4. Webhooks

In Meta App Dashboard, configure the Instagram webhook object and subscribe to the fields needed by the app, including `comments` and `messages`. Set the callback URL to the webhook callback URL above and use the exact value of `META_WEBHOOK_VERIFY_TOKEN` as the verify token.

Meta must be able to reach the callback over public HTTPS. Webhook delivery also depends on the app mode, granted permissions, account eligibility, and Meta's App Review/Advanced Access rules. The endpoint validates `X-Hub-Signature-256` using the Meta App Secret.

## 5. Connect an account

1. Open the dashboard and choose **Hubungkan Instagram**.
2. Sign in or create a Command Center workspace.
3. Select the workspace and continue with Instagram.
4. Review the requested Meta permissions and authorize the account.
5. Return to the frontend; the connected account is stored against the selected workspace.

## 6. Current integration boundaries

- OAuth authorization, callback, encrypted token storage, account listing/disconnect, inbox persistence, webhook signature verification, and reply API scaffolding are implemented.
- Live comments/DM delivery requires webhook configuration and approved Meta permissions.
- Account-level Insights, per-media Insights, follower demographics, and follows/unfollows growth now have live API-backed views. These views show explicit unavailable states rather than substituting demo numbers. They still require a real authorized Instagram Professional account and the appropriate Meta permission access.
- The main dashboard, Account Analysis, Audience, Growth, and Content Performance pages reuse the live Insights panels. Inbox webhook delivery still depends on Meta webhook configuration and has not been verified against a production account.
- Instagram token refresh and long-term operational monitoring must be enabled before production use. Do not assume a saved long-lived token will remain valid indefinitely.
- Audience demographics use `follower_demographics` with `period=lifetime`, `metric_type=total_value`, one `breakdown` (`age`, `gender`, `city`, or `country`), and a supported `timeframe` (`this_week` or `this_month`). Meta may withhold demographic data when the account does not meet its audience threshold; the UI does not invent missing categories.
- Growth uses the `follows_and_unfollows` account metric. Media Insights requests are throttled in small batches to reduce request bursts and rate-limit risk.
- Instagram API capabilities and access requirements are controlled by Meta and can change.

## Official references

- [Instagram API changelog](https://developers.facebook.com/docs/instagram/platform/instagram-api/changelog/)
- [Instagram account Insights reference](https://developers.facebook.com/docs/graph-api/reference/ig-user/insights/)
- [Meta Insights API overview](https://developers.facebook.com/docs/insights/overview/)
- [Instagram webhooks setup](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-instagram/)
- [Instagram webhook fields](https://developers.facebook.com/docs/graph-api/webhooks/reference/instagram/)

# Instagram API with Unified Login

Sosmed Command Center uses Meta's Instagram API with Unified Login for newly created Meta apps.

## Plesk environment variables

Set these values in the Laravel API environment (never in frontend build variables):

- `META_APP_ID`: Meta App ID from App Settings > Basic.
- `META_APP_SECRET`: Meta App Secret from App Settings > Basic. Keep secret.
- `META_LOGIN_CONFIG_ID`: Configuration ID created under Facebook Login for Business > Configurations for Instagram API (Unified Login).
- `META_REDIRECT_URI`: `https://sosmed.garudaserver.cloud/api/v1/integrations/instagram/callback`
- `META_GRAPH_VERSION`: `v27.0`
- `FRONTEND_URL`: `https://sosmed.garudaserver.cloud`

After changing environment variables, clear Laravel's cached configuration with `php artisan config:clear` (or rebuild config cache during deployment).

## Meta configuration

1. The Meta app must be owned by a Business Portfolio and include the **Manage messaging & content on Instagram** use case.
2. Open Use cases > Manage messaging & content on Instagram > Customize > API setup with Unified login.
3. Create a configuration from the Instagram API (Unified Login) template.
4. Include the permissions required by the app: `instagram_basic`, `instagram_manage_comments`, `instagram_manage_messages`, and `instagram_manage_insights` if offered for the chosen use case.
5. Select the Instagram professional account asset(s), choose the appropriate system-user token configuration if continuous access is required, and save.
6. Register the exact callback URL above in the configuration's Redirect URL, then copy its Configuration ID into `META_LOGIN_CONFIG_ID`.
7. For Development mode, add the Instagram professional account as an Instagram Tester and accept the invite. For external customers, complete App Review and obtain Advanced Access for the requested permissions, then switch the app to Live.

## Flow implemented

- Authorization: `https://www.facebook.com/dialog/oauth` with `client_id`, `config_id`, `redirect_uri`, `response_type=code`, and state.
- Code exchange: server-side GET to `https://graph.facebook.com/v27.0/oauth/access_token` using the Meta App ID and App Secret.
- Business ID: `GET /me?fields=id,client_business_id`.
- Instagram assets: `GET /me/assigned_instagram_accounts?fields=id,username`.
- The returned system-user access token is encrypted in the channel account record. The same token is stored for each Instagram account shared in that workspace.

Do not paste the App Secret or access tokens into chat, source control, or frontend configuration.

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\ChannelAccount;
use App\Services\Instagram\InboxBackfillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class InboxSyncController
{
    use ResolvesInstagramAccount;

    private const REQUIRED_PERMISSIONS = ['instagram_basic', 'instagram_manage_comments', 'instagram_manage_messages'];

    public function __construct(private readonly InboxBackfillService $backfill) {}

    public function backfill(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        if ($unavailable = $this->accountUnavailable($account)) return $unavailable;

        $lock = Cache::lock('inbox-backfill:'.$account->id, 130);
        if (!$lock->get()) return response()->json(['message' => 'Sinkronisasi sedang berjalan. Tunggu sebentar, hasilnya akan muncul otomatis.', 'data' => ['reason' => 'in_progress']], 409);

        try {
            $result = $this->backfill->run($account);
        } catch (\Throwable $exception) {
            Log::warning('Inbox backfill failed', ['channel_account_id' => $account->id, 'message' => $exception->getMessage()]);
            return response()->json(['data' => ['ok' => false, 'reason' => 'instagram_unavailable']], 502);
        } finally {
            $lock->release();
        }

        return response()->json(['data' => $result + ['ok' => true]]);
    }

    /** Explains why the inbox may be empty, per connected account. Exposes no tokens or message content. */
    public function diagnostics(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        $accounts = ChannelAccount::query()->where('workspace_id', (int) $data['workspace_id'])->where('provider', 'instagram')->get()
            ->map(function (ChannelAccount $account) {
                $granted = (array) data_get($account->metadata, 'permissions', []);
                $events = DB::table('provider_webhook_events')->where('channel_account_id', $account->id);
                return [
                    'id' => $account->id,
                    'username' => $account->username,
                    'status' => $account->status,
                    'permissions_known' => $granted !== [],
                    'missing_permissions' => $granted === [] ? [] : array_values(array_diff(self::REQUIRED_PERMISSIONS, $granted)),
                    'webhook_events_7d' => (clone $events)->where('received_at', '>=', now()->subDays(7))->count(),
                    'last_webhook_at' => (clone $events)->max('received_at'),
                    'inbox_items' => DB::table('inbox_items')->where('channel_account_id', $account->id)->count(),
                    'last_backfill' => data_get($account->metadata, 'inbox_backfill'),
                ];
            })->values();

        return response()->json(['data' => [
            'webhook_configured' => filled(config('services.meta.webhook_verify_token')) && filled(config('services.meta.app_secret')),
            'webhook_url' => rtrim((string) config('app.url'), '/').'/api/v1/webhooks/instagram',
            'accounts' => $accounts,
        ]]);
    }
}

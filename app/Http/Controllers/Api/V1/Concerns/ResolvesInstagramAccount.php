<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\ChannelAccount;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait ResolvesInstagramAccount
{
    protected function authorizeWorkspace(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    protected function authorizeOwner(Request $request, int $workspaceId): void
    {
        $role = DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->value('role');
        abort_if($role === null, 403);
        abort_unless($role === 'owner', 403, 'Hanya pemilik workspace yang dapat melakukan tindakan ini.');
    }

    protected function instagramAccount(Request $request): ?ChannelAccount
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'account_id' => ['nullable', 'integer'],
        ]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        $query = ChannelAccount::query()->where('workspace_id', (int) $data['workspace_id'])->where('provider', 'instagram');
        if (!empty($data['account_id'])) {
            $query->whereKey((int) $data['account_id']);
        } else {
            $query->orderByRaw("CASE WHEN status = 'connected' THEN 0 ELSE 1 END")->orderBy('id');
        }

        return $query->first();
    }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} */
    protected function period(Request $request, ?ChannelAccount $account = null): array
    {
        $data = $request->validate([
            'since' => ['nullable', 'date'],
            'until' => ['nullable', 'date', 'after_or_equal:since'],
            'all' => ['nullable', 'boolean'],
        ]);
        $tz = config('app.timezone', 'UTC');
        $now = CarbonImmutable::now($tz);
        $until = !empty($data['until']) ? CarbonImmutable::parse($data['until'], $tz)->endOfDay() : $now->endOfDay();
        if ($until->gt($now->endOfDay())) $until = $now->endOfDay();

        if ($request->boolean('all') && $account) {
            $first = DB::table('instagram_account_snapshots')->where('channel_account_id', $account->id)->min('snapshot_date');
            $firstMedia = DB::table('instagram_media_metrics')->where('channel_account_id', $account->id)->min('posted_at');
            $candidates = array_filter([$first, $firstMedia ? substr((string) $firstMedia, 0, 10) : null]);
            $since = $candidates !== [] ? CarbonImmutable::parse(min($candidates), $tz)->startOfDay() : $until->subDays(29)->startOfDay();
        } else {
            $since = !empty($data['since']) ? CarbonImmutable::parse($data['since'], $tz)->startOfDay() : $until->subDays(29)->startOfDay();
        }

        // Keep queries bounded.
        if ($since->lt($until->subDays(730))) $since = $until->subDays(730)->startOfDay();

        return [$since, $until];
    }

    protected function accountUnavailable(?ChannelAccount $account): ?JsonResponse
    {
        if (!$account) {
            return response()->json(['data' => ['available' => false, 'reason' => 'instagram_account_not_connected', 'account' => null]]);
        }
        if ($account->status !== 'connected' || blank($account->token_ciphertext)) {
            return response()->json(['data' => ['available' => false, 'reason' => 'instagram_account_disconnected', 'account' => ['id' => $account->id, 'username' => $account->username]]]);
        }

        return null;
    }
}

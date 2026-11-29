<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Crypt;

final class ChannelAccountController
{
    private function access(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->access($request, (int) $data['workspace_id']);

        $accounts = ChannelAccount::query()
            ->where('workspace_id', $data['workspace_id'])
            ->get(['id', 'workspace_id', 'provider', 'external_account_id', 'display_name', 'username', 'status', 'token_expires_at', 'metadata', 'created_at']);

        foreach ($accounts->where('provider', 'instagram')->where('status', 'connected') as $account) {
            if (blank($account->token_ciphertext)) continue;
            try {
                $version = config('services.meta.graph_version', 'v27.0');
                $profile = Http::acceptJson()->withToken($account->token_ciphertext)->timeout(10)
                    ->get("https://graph.facebook.com/{$version}/{$account->external_account_id}", [
                        'fields' => 'id,username,name,profile_picture_url',
                    ]);
                if ($profile->successful()) {
                    $metadata = $account->metadata ?? [];
                    $metadata['profile_picture_url'] = $profile->json('profile_picture_url');
                    $metadata['profile_name'] = $profile->json('name');
                    $account->forceFill([
                        'username' => $profile->json('username') ?: $account->username,
                        'display_name' => $profile->json('name') ?: $account->display_name,
                        'metadata' => $metadata,
                    ])->save();
                }
            } catch (\Throwable $exception) {
                // Retain previously saved profile data if Meta is temporarily unavailable.
            }
        }
        $accounts->each(fn (ChannelAccount $account) => $account->refresh());

        return response()->json(['data' => $accounts]);
    }

    public function disconnect(Request $request, ChannelAccount $account): JsonResponse
    {
        $this->access($request, (int) $account->workspace_id);
        // Update the production table directly. The encrypted token column is NOT NULL,
        // so store an encrypted empty string instead of assigning NULL through Eloquent.
        DB::table('channel_accounts')
            ->where('id', $account->id)
            ->where('workspace_id', $account->workspace_id)
            ->update([
                'status' => 'disconnected',
                'token_ciphertext' => Crypt::encryptString(''),
                'token_expires_at' => null,
                'updated_at' => now(),
            ]);

        return response()->json(['disconnected' => true]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        return response()->json(['data' => $accounts]);
    }

    public function disconnect(Request $request, ChannelAccount $account): JsonResponse
    {
        $this->access($request, (int) $account->workspace_id);
        // The encrypted token column is NOT NULL. Store an encrypted empty string
        // so the token is unusable/cleared without violating the database constraint.
        $account->forceFill([
            'status' => 'disconnected',
            'token_ciphertext' => '',
            'token_expires_at' => null,
        ])->save();

        return response()->json(['disconnected' => true]);
    }
}

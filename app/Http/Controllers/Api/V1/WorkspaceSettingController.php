<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkspaceSettingController
{
    /** Managed by dedicated, validated endpoints; never exposed or written here. */
    private const RESERVED = ['ai', 'weekly_digest', 'tracked_hashtags'];

    private function access(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->access($request, (int) $data['workspace_id']);
        $settings = DB::table('workspace_settings')->where('workspace_id', $data['workspace_id'])->whereNotIn('key', self::RESERVED)->get(['key', 'value'])->mapWithKeys(
            fn ($row) => [$row->key => json_decode($row->value, true, 512, JSON_THROW_ON_ERROR)]
        );
        return response()->json(['data' => $settings]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer'], 'settings' => ['required', 'array']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->access($request, $workspaceId);

        DB::transaction(function () use ($workspaceId, $data): void {
            foreach ($data['settings'] as $key => $value) {
                abort_unless(is_string($key) && preg_match('/^[a-z0-9_.-]{1,100}$/i', $key), 422, 'Key pengaturan tidak valid.');
                abort_if(in_array($key, self::RESERVED, true), 422, 'Pengaturan ini diubah melalui menu khusus.');
                DB::table('workspace_settings')->updateOrInsert(
                    ['workspace_id' => $workspaceId, 'key' => $key],
                    ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()]
                );
            }
        });

        return $this->index($request);
    }
}

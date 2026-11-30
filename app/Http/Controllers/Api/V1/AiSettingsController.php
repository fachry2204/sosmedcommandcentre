<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Services\Ai\AiNarrator;
use App\Services\Ai\AiSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

final class AiSettingsController
{
    use ResolvesInstagramAccount;

    public function __construct(private readonly AiSettings $settings, private readonly AiNarrator $narrator) {}

    private function workspaceId(Request $request): int
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        return (int) $data['workspace_id'];
    }

    public function show(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceId($request);
        $role = DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->value('role');

        return response()->json(['data' => $this->settings->publicView($workspaceId) + ['can_manage' => $role === 'owner']]);
    }

    public function update(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceId($request);
        $this->authorizeOwner($request, $workspaceId);
        $data = $request->validate([
            'provider' => ['required', Rule::in(AiSettings::PROVIDERS)],
            'model' => ['required', 'string', 'max:100', 'regex:/^(models\/)?[A-Za-z0-9._-]+$/'],
            'api_key' => ['nullable', 'string', 'min:20', 'max:300', 'regex:/^\S+$/'],
            'clear_key' => ['nullable', 'boolean'],
        ]);
        if ($data['provider'] === 'claude') {
            abort_unless(in_array($data['model'], AiSettings::CLAUDE_MODELS, true), 422, 'Model Claude tidak dikenal.');
        }

        $this->settings->save($workspaceId, $data['provider'], $data['model'], $data['api_key'] ?? null, (bool) ($data['clear_key'] ?? false));

        return $this->show($request);
    }

    /** Lists Gemini models for the entered key (before saving) or the saved key. */
    public function models(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceId($request);
        $this->authorizeOwner($request, $workspaceId);
        $data = $request->validate(['api_key' => ['nullable', 'string', 'min:20', 'max:300', 'regex:/^\S+$/']]);

        try {
            $models = $this->narrator->forWorkspace($workspaceId)->geminiModels($data['api_key'] ?? null);
        } catch (\Throwable $exception) {
            $reason = str_starts_with($exception->getMessage(), 'ai_') ? $exception->getMessage() : 'ai_unavailable';
            return response()->json(['data' => ['models' => [], 'reason' => $reason]], 422);
        }

        return response()->json(['data' => ['models' => $models]]);
    }

    /** Sends one tiny request with the saved settings so the owner knows the key and model work. */
    public function test(Request $request): JsonResponse
    {
        $workspaceId = $this->workspaceId($request);
        $this->authorizeOwner($request, $workspaceId);
        $narrator = $this->narrator->forWorkspace($workspaceId);
        if (!$narrator->configured()) return response()->json(['data' => ['ok' => false, 'reason' => 'ai_not_configured']], 422);

        try {
            $model = $narrator->ping();
        } catch (\Throwable $exception) {
            Log::info('AI connection test failed', ['workspace_id' => $workspaceId, 'provider' => $narrator->provider(), 'exception' => get_class($exception), 'message' => $exception->getMessage()]);
            $reason = str_starts_with($exception->getMessage(), 'ai_') ? $exception->getMessage() : 'ai_unavailable';
            return response()->json(['data' => ['ok' => false, 'reason' => $reason]], 422);
        }

        return response()->json(['data' => ['ok' => true, 'provider' => $narrator->provider(), 'model' => $model]]);
    }
}

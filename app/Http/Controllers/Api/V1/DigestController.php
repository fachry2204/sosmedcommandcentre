<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\Workspace;
use App\Services\Reports\WeeklyDigestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class DigestController
{
    use ResolvesInstagramAccount;

    public function __construct(private readonly WeeklyDigestService $digest) {}

    private function workspace(Request $request): Workspace
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $this->authorizeWorkspace($request, (int) $data['workspace_id']);

        return Workspace::findOrFail((int) $data['workspace_id']);
    }

    private function channels(): array
    {
        $mailer = (string) config('mail.default');
        return [
            'email_configured' => !in_array($mailer, ['log', 'array', ''], true),
            'telegram_configured' => filled(config('services.telegram.bot_token')),
        ];
    }

    public function show(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);

        return response()->json(['data' => $this->digest->settings($workspace->id) + $this->channels()]);
    }

    public function update(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'emails' => ['nullable', 'array', 'max:10'],
            'emails.*' => ['email:rfc', 'max:190'],
            'telegram_chat_id' => ['nullable', 'string', 'regex:/^-?[0-9]{3,20}$|^@[A-Za-z0-9_]{5,64}$/'],
        ]);
        $this->digest->saveSettings($workspace->id, [
            'enabled' => (bool) $data['enabled'],
            'emails' => array_values(array_unique(array_map('strtolower', $data['emails'] ?? []))),
            'telegram_chat_id' => $data['telegram_chat_id'] ?? null,
        ]);

        return $this->show($request);
    }

    public function sendTest(Request $request): JsonResponse
    {
        $workspace = $this->workspace($request);
        $result = $this->digest->send($workspace);
        abort_if($result['email'] === null && $result['telegram'] === null, 422, 'Belum ada penerima yang bisa dikirimi. Isi email atau chat ID Telegram, dan pastikan server sudah dikonfigurasi.');

        return response()->json(['data' => $result]);
    }
}

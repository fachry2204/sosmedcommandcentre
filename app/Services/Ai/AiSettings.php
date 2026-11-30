<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Per-workspace AI provider settings. The API key is stored encrypted in
 * workspace_settings and is never returned to the browser. When a workspace
 * has no key, the server-wide ANTHROPIC_API_KEY (if any) is used as fallback.
 */
final class AiSettings
{
    public const KEY = 'ai';

    public const PROVIDERS = ['claude', 'gemini'];

    public const CLAUDE_MODELS = ['claude-opus-5-5', 'claude-sonnet-5-5', 'claude-haiku-5-5'];

    /** @return array{provider:string, model:string, api_key:?string, source:string, key_hint:?string} */
    public function resolve(?int $workspaceId): array
    {
        $stored = $workspaceId ? $this->stored($workspaceId) : [];
        $key = null;
        if (!empty($stored['api_key'])) {
            try { $key = Crypt::decryptString($stored['api_key']); } catch (\Throwable) { $key = null; }
        }

        if ($key) {
            $provider = in_array($stored['provider'] ?? '', self::PROVIDERS, true) ? $stored['provider'] : 'claude';
            return [
                'provider' => $provider,
                'model' => (string) ($stored['model'] ?? '') ?: $this->defaultModel($provider),
                'api_key' => $key,
                'source' => 'workspace',
                'key_hint' => $stored['key_hint'] ?? null,
            ];
        }

        $serverKey = config('services.anthropic.api_key');

        return [
            'provider' => 'claude',
            'model' => (string) config('services.anthropic.model', 'claude-opus-5-5'),
            'api_key' => filled($serverKey) ? (string) $serverKey : null,
            'source' => filled($serverKey) ? 'server' : 'none',
            'key_hint' => null,
        ];
    }

    /** @return array<string,mixed> */
    public function publicView(int $workspaceId): array
    {
        $stored = $this->stored($workspaceId);
        $resolved = $this->resolve($workspaceId);

        return [
            'provider' => $stored['provider'] ?? $resolved['provider'],
            'model' => $stored['model'] ?? $resolved['model'],
            'has_key' => $resolved['source'] === 'workspace',
            'key_hint' => $resolved['key_hint'],
            'source' => $resolved['source'],
            'active' => $resolved['api_key'] !== null,
            'updated_at' => $stored['updated_at'] ?? null,
            'claude_models' => self::CLAUDE_MODELS,
        ];
    }

    public function save(int $workspaceId, string $provider, string $model, ?string $apiKey, bool $clearKey): void
    {
        $stored = $this->stored($workspaceId);
        // Changing provider invalidates the old provider's key unless a new one is given.
        $providerChanged = ($stored['provider'] ?? null) !== null && $stored['provider'] !== $provider;

        $value = ['provider' => $provider, 'model' => $model, 'updated_at' => now()->toIso8601String()];
        if ($apiKey !== null && $apiKey !== '') {
            $value['api_key'] = Crypt::encryptString($apiKey);
            $value['key_hint'] = '••••'.substr($apiKey, -4);
        } elseif (!$clearKey && !$providerChanged && !empty($stored['api_key'])) {
            $value['api_key'] = $stored['api_key'];
            $value['key_hint'] = $stored['key_hint'] ?? null;
        }

        DB::table('workspace_settings')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'key' => self::KEY],
            ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    public function defaultModel(string $provider): string
    {
        return $provider === 'gemini' ? '' : 'claude-opus-5-5';
    }

    /** @return array<string,mixed> */
    private function stored(int $workspaceId): array
    {
        $raw = DB::table('workspace_settings')->where('workspace_id', $workspaceId)->where('key', self::KEY)->value('value');

        return $raw ? (array) json_decode($raw, true) : [];
    }
}

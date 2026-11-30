<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InstagramAccountSnapshot;
use App\Models\User;
use App\Models\Workspace;
use App\Services\Ai\AiNarrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AiSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_KEY = 'AIzaFakeGeminiKeyForTests1234567890';

    /** @return array{0:User,1:Workspace,2:User} owner, workspace, member */
    private function setUpWorkspace(): array
    {
        config(['services.anthropic.api_key' => null]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'StrongPassword!2026']);
        $member = User::create(['name' => 'Member', 'email' => 'member@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);
        $workspace->members()->attach($member->id, ['role' => 'member']);

        return [$owner, $workspace, $member];
    }

    public function test_owner_saves_encrypted_key_that_is_never_returned(): void
    {
        [$owner, $workspace, $member] = $this->setUpWorkspace();

        $this->actingAs($owner)->getJson('/api/v1/ai-settings?workspace_id='.$workspace->id)
            ->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.can_manage', true);

        $response = $this->actingAs($owner)->putJson('/api/v1/ai-settings', [
            'workspace_id' => $workspace->id, 'provider' => 'gemini', 'model' => 'gemini-test-model', 'api_key' => self::GEMINI_KEY,
        ])->assertOk()
            ->assertJsonPath('data.provider', 'gemini')
            ->assertJsonPath('data.has_key', true)
            ->assertJsonPath('data.key_hint', '••••7890');
        $this->assertStringNotContainsString(self::GEMINI_KEY, $response->getContent());

        $raw = DB::table('workspace_settings')->where('workspace_id', $workspace->id)->where('key', 'ai')->value('value');
        $this->assertStringNotContainsString(self::GEMINI_KEY, $raw);

        // Saving without a new key keeps the existing one.
        $this->actingAs($owner)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'gemini', 'model' => 'gemini-other'])
            ->assertOk()->assertJsonPath('data.has_key', true);

        // Generic settings endpoint neither shows nor overwrites it.
        $this->actingAs($owner)->getJson('/api/v1/settings?workspace_id='.$workspace->id)->assertOk()->assertJsonMissingPath('data.ai');
        $this->actingAs($owner)->putJson('/api/v1/settings', ['workspace_id' => $workspace->id, 'settings' => ['ai' => ['api_key' => 'x']]])->assertUnprocessable();

        // Members can read the status but not change it or run the test.
        $this->actingAs($member)->getJson('/api/v1/ai-settings?workspace_id='.$workspace->id)->assertOk()->assertJsonPath('data.can_manage', false);
        $this->actingAs($member)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'claude', 'model' => 'claude-opus-5-5', 'clear_key' => true])->assertForbidden();
        $this->actingAs($member)->postJson('/api/v1/ai-settings/test', ['workspace_id' => $workspace->id])->assertForbidden();

        // Validation.
        $this->actingAs($owner)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'openai', 'model' => 'x'])->assertUnprocessable();
        $this->actingAs($owner)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'claude', 'model' => 'not-a-claude-model'])->assertUnprocessable();
    }

    public function test_gemini_provider_is_used_for_ai_features(): void
    {
        [$owner, $workspace] = $this->setUpWorkspace();
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-1',
            'username' => 'brand', 'status' => 'connected', 'token_ciphertext' => 't']);
        InstagramAccountSnapshot::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'snapshot_date' => now()->toDateString(), 'followers_count' => 100]);
        $this->actingAs($owner)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'gemini', 'model' => 'gemini-test-model', 'api_key' => self::GEMINI_KEY])->assertOk();

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => "## Ringkasan\nBaik."]]], 'finishReason' => 'STOP']],
            'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5],
        ])]);

        $this->actingAs($owner)->getJson('/api/v1/analytics/instagram/overview?workspace_id='.$workspace->id)->assertJsonPath('data.ai_configured', true);
        $this->actingAs($owner)->postJson('/api/v1/analytics/instagram/ai-summary', ['workspace_id' => $workspace->id])
            ->assertCreated()->assertJsonPath('data.report.model', 'gemini-test-model');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'models/gemini-test-model:generateContent')
            && $request->hasHeader('x-goog-api-key', self::GEMINI_KEY)
            && !str_contains($request->url(), self::GEMINI_KEY));

        $this->actingAs($owner)->postJson('/api/v1/ai-settings/test', ['workspace_id' => $workspace->id])
            ->assertOk()->assertJsonPath('data.ok', true)->assertJsonPath('data.provider', 'gemini');
    }

    public function test_connection_test_reports_invalid_key(): void
    {
        [$owner, $workspace] = $this->setUpWorkspace();
        $this->actingAs($owner)->putJson('/api/v1/ai-settings', ['workspace_id' => $workspace->id, 'provider' => 'gemini', 'model' => 'gemini-test-model', 'api_key' => self::GEMINI_KEY])->assertOk();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid']], 403)]);

        $this->actingAs($owner)->postJson('/api/v1/ai-settings/test', ['workspace_id' => $workspace->id])
            ->assertStatus(422)->assertJsonPath('data.reason', 'ai_auth_failed');
    }

    public function test_gemini_schema_conversion(): void
    {
        $schema = AiNarrator::geminiSchema(['type' => 'object', 'additionalProperties' => false, 'required' => ['a'], 'properties' => [
            'a' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['b' => ['type' => 'string']]]],
        ]]);

        $this->assertSame('OBJECT', $schema['type']);
        $this->assertArrayNotHasKey('additionalProperties', $schema);
        $this->assertSame('ARRAY', $schema['properties']['a']['type']);
        $this->assertSame('STRING', $schema['properties']['a']['items']['properties']['b']['type']);
        $this->assertArrayNotHasKey('additionalProperties', $schema['properties']['a']['items']);
    }

    public function test_gemini_models_are_listed_from_google_for_the_key(): void
    {
        [$owner, $workspace, $member] = $this->setUpWorkspace();
        Http::fake(['generativelanguage.googleapis.com/v1beta/models*' => Http::response(['models' => [
            ['name' => 'models/gemini-fast', 'displayName' => 'Gemini Fast', 'supportedGenerationMethods' => ['generateContent', 'countTokens']],
            ['name' => 'models/gemini-pro', 'displayName' => 'Gemini Pro', 'supportedGenerationMethods' => ['generateContent']],
            ['name' => 'models/text-embedding-x', 'displayName' => 'Embedding', 'supportedGenerationMethods' => ['embedContent']],
            ['name' => 'models/gemini-embedding-x', 'displayName' => 'Gemini Embedding', 'supportedGenerationMethods' => ['embedContent']],
        ]])]);

        // Before saving: uses the key typed in the form.
        $this->actingAs($owner)->postJson('/api/v1/ai-settings/models', ['workspace_id' => $workspace->id, 'api_key' => self::GEMINI_KEY])
            ->assertOk()->assertJsonCount(2, 'data.models')
            ->assertJsonPath('data.models.0.id', 'gemini-fast')
            ->assertJsonPath('data.models.1.name', 'Gemini Pro');
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', self::GEMINI_KEY) && !str_contains($request->url(), self::GEMINI_KEY));

        $this->actingAs($member)->postJson('/api/v1/ai-settings/models', ['workspace_id' => $workspace->id, 'api_key' => self::GEMINI_KEY])->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/ai-settings/models', ['workspace_id' => $workspace->id])
            ->assertStatus(422)->assertJsonPath('data.reason', 'ai_not_configured');
    }
}

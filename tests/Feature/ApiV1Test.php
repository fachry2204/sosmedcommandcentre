<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_returns_api_status(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_user_can_register_and_receive_workspace_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Command Center Admin',
            'username' => 'command_admin',
            'email' => 'admin@example.test',
            'password' => 'StrongPassword!2026',
            'password_confirmation' => 'StrongPassword!2026',
            'workspace_name' => 'Dmasiv Workspace',
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['data' => ['user' => ['id', 'email'], 'workspace' => ['id', 'name'], 'token']]);

        $this->assertDatabaseHas('workspace_user', ['user_id' => $response->json('data.user.id'), 'role' => 'owner']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/v1/auth/login', ['username' => 'unknown_user', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }
    public function test_authenticated_user_can_create_workspace_and_become_owner(): void
    {
        $user = User::create(['name' => 'Workspace Creator', 'email' => 'creator@example.test', 'password' => 'StrongPassword!2026']);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/workspaces', ['name' => 'Brand Baru'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Brand Baru')
            ->assertJsonPath('data.role', 'owner');

        $workspaceId = $response->json('data.id');
        $this->assertDatabaseHas('workspace_user', [
            'workspace_id' => $workspaceId,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/workspaces')
            ->assertOk()
            ->assertJsonFragment(['id' => $workspaceId, 'name' => 'Brand Baru']);
    }

    public function test_instagram_redirect_uses_meta_unified_login_configuration(): void
    {
        config([
            'services.meta.app_id' => '123456789',
            'services.meta.login_config_id' => '987654321',
            'services.meta.redirect_uri' => 'https://sosmed.garudaserver.cloud/api/v1/integrations/instagram/callback',
        ]);

        $user = User::create(['name' => 'OAuth Admin', 'email' => 'oauth@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'OAuth Workspace', 'slug' => 'oauth-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        $response = $this->actingAs($user)->postJson('/api/v1/integrations/instagram/redirect', [
            'workspace_id' => $workspace->id,
        ])->assertOk();

        $url = $response->json('data.authorization_url');
        $this->assertStringStartsWith('https://www.facebook.com/dialog/oauth?', $url);
        $this->assertStringContainsString('client_id=123456789', $url);
        $this->assertStringContainsString('config_id=987654321', $url);
        $this->assertStringContainsString('response_type=code', $url);
        $this->assertStringContainsString('override_default_response_type=true', $url);
        $this->assertStringContainsString('redirect_uri=', $url);
    }

    public function test_instagram_unified_login_callback_stores_assigned_instagram_accounts(): void
    {
        config([
            'services.meta.app_id' => '123456789',
            'services.meta.app_secret' => 'test-app-secret',
            'services.meta.redirect_uri' => 'https://sosmed.garudaserver.cloud/api/v1/integrations/instagram/callback',
            'services.meta.graph_version' => 'v27.0',
            'services.meta.frontend_url' => 'https://sosmed.garudaserver.cloud',
        ]);

        $user = User::create(['name' => 'OAuth Callback', 'email' => 'oauth-callback@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'OAuth Callback Workspace', 'slug' => 'oauth-callback-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $state = 'unified-login-test-state';
        \Illuminate\Support\Facades\Cache::put('meta_instagram_oauth:'.$state, [
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
        ], now()->addMinutes(10));

        \Illuminate\Support\Facades\Http::fake([
            'graph.facebook.com/v27.0/oauth/access_token*' => \Illuminate\Support\Facades\Http::response(['access_token' => 'test-system-user-token'], 200),
            'graph.facebook.com/v27.0/me?*' => \Illuminate\Support\Facades\Http::response(['id' => 'app-scoped-user', 'client_business_id' => 'business-123'], 200),
            'graph.facebook.com/v27.0/me/permissions*' => \Illuminate\Support\Facades\Http::response(['data' => [
                ['permission' => 'instagram_manage_insights', 'status' => 'granted'],
            ]], 200),
            'graph.facebook.com/v27.0/me/assigned_instagram_accounts*' => \Illuminate\Support\Facades\Http::response(['data' => [
                ['id' => '17840000000000001', 'username' => 'test_business_ig'],
            ]], 200),
            'graph.facebook.com/v27.0/17840000000000001/media*' => \Illuminate\Support\Facades\Http::response(['data' => []], 200),
            'graph.facebook.com/v27.0/17840000000000001/conversations*' => \Illuminate\Support\Facades\Http::response(['data' => []], 200),
            'graph.facebook.com/v27.0/17840000000000001*' => \Illuminate\Support\Facades\Http::response(['id' => '17840000000000001', 'username' => 'test_business_ig', 'name' => 'Test Business'], 200),
        ]);

        $this->get('/api/v1/integrations/instagram/callback?code=authorization-code&state='.$state)
            ->assertRedirect('https://sosmed.garudaserver.cloud/?integration=instagram_connected');

        \Illuminate\Support\Facades\Http::assertSent(function ($request): bool {
            return str_contains($request->url(), '/oauth/access_token')
                && $request['client_id'] === '123456789'
                && $request['client_secret'] === 'test-app-secret'
                && $request['redirect_uri'] === 'https://sosmed.garudaserver.cloud/api/v1/integrations/instagram/callback'
                && $request['code'] === 'authorization-code';
        });

        $account = ChannelAccount::where('workspace_id', $workspace->id)->where('external_account_id', '17840000000000001')->first();
        $this->assertNotNull($account);
        $this->assertSame('test_business_ig', $account->username);
        $this->assertSame('connected', $account->status);
        $this->assertSame('test-system-user-token', $account->token_ciphertext);
        $this->assertSame('unified_login', $account->metadata['login_method']);
        $this->assertSame('business-123', $account->metadata['client_business_id']);
        // The inbox is filled right after connecting, without pressing a button.
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '17840000000000001/media'));
        $this->assertNotNull($account->fresh()->metadata['inbox_backfill']['ran_at'] ?? null);
    }

    public function test_workspace_member_can_list_and_mark_inbox_items_read(): void
    {
        $user = User::create(['name' => 'Inbox Admin', 'email' => 'inbox@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Inbox Workspace', 'slug' => 'inbox-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id,
            'provider' => 'instagram',
            'external_account_id' => 'ig-test-1',
            'username' => 'test_account',
            'status' => 'connected',
            'token_ciphertext' => 'encrypted-test-token',
        ]);
        $item = InboxItem::create([
            'workspace_id' => $workspace->id,
            'channel_account_id' => $account->id,
            'type' => 'comment',
            'provider_item_id' => 'comment-test-1',
            'sender_username' => 'masivers',
            'body' => 'Halo Instagram',
            'status' => 'unanswered',
            'is_read' => false,
            'occurred_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/inbox?workspace_id='.$workspace->id.'&unread=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $item->id)
            ->assertJsonPath('data.0.is_read', false);

        $this->actingAs($user)
            ->patchJson('/api/v1/inbox/'.$item->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.is_read', true);
    }

    public function test_non_member_cannot_read_workspace_inbox(): void
    {
        $owner = User::create(['name' => 'Workspace Owner', 'email' => 'owner@example.test', 'password' => 'StrongPassword!2026']);
        $outsider = User::create(['name' => 'Outsider', 'email' => 'outsider@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Private Workspace', 'slug' => 'private-workspace', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($outsider)
            ->getJson('/api/v1/inbox?workspace_id='.$workspace->id)
            ->assertForbidden();
    }

    public function test_instagram_insights_explains_when_no_account_is_connected(): void
    {
        $user = User::create(['name' => 'Insights Admin', 'email' => 'insights@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Insights Workspace', 'slug' => 'insights-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)
            ->getJson('/api/v1/insights/instagram?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'instagram_account_not_connected')
            ->assertJsonPath('data.metrics', []);
    }

    public function test_non_member_cannot_read_instagram_insights(): void
    {
        $owner = User::create(['name' => 'Insights Owner', 'email' => 'insights-owner@example.test', 'password' => 'StrongPassword!2026']);
        $outsider = User::create(['name' => 'Insights Outsider', 'email' => 'insights-outsider@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Private Insights', 'slug' => 'private-insights', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);

        $this->actingAs($outsider)
            ->getJson('/api/v1/insights/instagram?workspace_id='.$workspace->id)
            ->assertForbidden();
    }

    public function test_workspace_settings_round_trip_as_json_values(): void
    {
        $user = User::create(['name' => 'Settings Admin', 'email' => 'settings@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Settings Workspace', 'slug' => 'settings-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        $this->actingAs($user)
            ->putJson('/api/v1/settings', [
                'workspace_id' => $workspace->id,
                'settings' => ['email' => true, 'weekly' => false],
            ])
            ->assertOk()
            ->assertJsonPath('data.email', true)
            ->assertJsonPath('data.weekly', false);

        $this->actingAs($user)
            ->getJson('/api/v1/settings?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.email', true);
    }

    public function test_workspace_member_can_manage_drafts_and_reply_templates(): void
    {
        $user = User::create(['name' => 'Content Admin', 'email' => 'content@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Content Workspace', 'slug' => 'content-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        $draft = $this->actingAs($user)
            ->postJson('/api/v1/drafts', [
                'workspace_id' => $workspace->id,
                'format' => 'reels',
                'title' => 'Teaser single baru',
                'caption' => 'Segera hadir.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $draftId = $draft->json('data.id');
        $this->patchJson('/api/v1/drafts/'.$draftId, ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');

        $template = $this->postJson('/api/v1/reply-templates', [
            'workspace_id' => $workspace->id,
            'name' => 'Salam',
            'body' => 'Terima kasih sudah mendukung kami!',
        ])->assertCreated()->assertJsonPath('data.name', 'Salam');

        $this->deleteJson('/api/v1/reply-templates/'.$template->json('data.id'))
            ->assertOk()
            ->assertJsonPath('deleted', true);
    }

    public function test_workspace_member_can_list_live_instagram_media(): void
    {
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*/ig-media-account/media*' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['id' => '17890000000000001', 'media_type' => 'IMAGE', 'permalink' => 'https://www.instagram.com/p/test/'],
        ]], 200)]);

        $user = User::create(['name' => 'Media Admin', 'email' => 'media@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Media Workspace', 'slug' => 'media-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-media-account',
            'username' => 'media_test', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);

        $this->actingAs($user)->getJson('/api/v1/instagram/media?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.items.0.id', '17890000000000001');
    }

    public function test_instagram_media_insights_reject_media_not_owned_by_workspace_account(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'graph.facebook.com/*/ig-private-account/media*' => \Illuminate\Support\Facades\Http::response(['data' => [
                ['id' => '17890000000000002'],
            ]], 200),
            'graph.facebook.com/*/17890000000000003*' => \Illuminate\Support\Facades\Http::response([
                'id' => '17890000000000003', 'media_type' => 'IMAGE', 'owner' => ['id' => 'another-account'],
            ], 200),
        ]);

        $user = User::create(['name' => 'Media Owner', 'email' => 'media-owner@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Private Media', 'slug' => 'private-media', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-private-account',
            'username' => 'private_media', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);

        $this->actingAs($user)->getJson('/api/v1/instagram/media/17890000000000003/insights?workspace_id='.$workspace->id)
            ->assertNotFound();
    }
    public function test_workspace_member_can_read_live_instagram_audience_demographics(): void
    {
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['total_value' => ['breakdowns' => [['results' => [['dimension_values' => ['this_month', '25-34'], 'value' => 45]]]]]],
        ]], 200)]);

        $user = User::create(['name' => 'Audience Admin', 'email' => 'audience@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Audience Workspace', 'slug' => 'audience-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-audience-account',
            'username' => 'audience_test', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);

        $this->actingAs($user)->getJson('/api/v1/instagram/audience?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.demographics.age.0.value', 45);
    }

    public function test_workspace_member_can_read_live_instagram_follower_growth(): void
    {
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*' => \Illuminate\Support\Facades\Http::response(['data' => [
            ['name' => 'follows_and_unfollows', 'period' => 'day', 'values' => [['value' => ['follows' => 12, 'unfollows' => 3], 'end_time' => '2026-11-28T00:00:00+0000']]],
        ]], 200)]);

        $user = User::create(['name' => 'Growth Admin', 'email' => 'growth@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Growth Workspace', 'slug' => 'growth-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-growth-account',
            'username' => 'growth_test', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);

        $this->actingAs($user)->getJson('/api/v1/instagram/growth?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.metrics.0.name', 'follows_and_unfollows');
    }


    public function test_duplicate_instagram_webhook_does_not_reset_read_state(): void
    {
        config(['services.meta.app_secret' => 'webhook-test-secret']);

        $user = User::create(['name' => 'Webhook Admin', 'email' => 'webhook@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Webhook Workspace', 'slug' => 'webhook-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id,
            'provider' => 'instagram',
            'external_account_id' => 'ig-webhook-account',
            'username' => 'webhook_test',
            'status' => 'connected',
            'token_ciphertext' => 'test-token',
        ]);

        $payload = [
            'object' => 'instagram',
            'entry' => [[
                'id' => 'ig-webhook-account',
                'time' => now()->timestamp,
                'changes' => [[
                    'field' => 'comments',
                    'value' => [
                        'id' => 'comment-webhook-1',
                        'from' => ['id' => 'sender-1', 'username' => 'masivers'],
                        'text' => 'Halo dari webhook',
                        'media' => ['id' => 'media-1'],
                    ],
                ]],
            ]],
        ];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = 'sha256='.hash_hmac('sha256', $body, 'webhook-test-secret');

        $this->call('POST', '/api/v1/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();

        $item = InboxItem::where('channel_account_id', $account->id)->where('provider_item_id', 'comment-webhook-1')->firstOrFail();
        $this->actingAs($user)->patchJson('/api/v1/inbox/'.$item->id.'/read')->assertOk();

        $this->call('POST', '/api/v1/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], $body)->assertOk();

        $this->assertDatabaseCount('inbox_items', 1);
        $this->assertDatabaseHas('inbox_items', [
            'id' => $item->id,
            'is_read' => true,
            'status' => 'unanswered',
        ]);
        $this->assertDatabaseHas('provider_webhook_events', [
            'provider' => 'instagram',
            'processing_status' => 'processed',
        ]);
    }

    public function test_workspace_member_can_list_instagram_dm_threads_and_history(): void
    {
        $user = User::create(['name' => 'Thread Admin', 'email' => 'thread@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Thread Workspace', 'slug' => 'thread-workspace', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id,
            'provider' => 'instagram',
            'external_account_id' => 'ig-thread-account',
            'username' => 'thread_test',
            'status' => 'connected',
            'token_ciphertext' => 'test-token',
        ]);
        InboxItem::create([
            'workspace_id' => $workspace->id, 'channel_account_id' => $account->id,
            'type' => 'dm', 'provider_item_id' => 'dm-in-1', 'sender_id' => 'contact-123',
            'sender_username' => 'masivers', 'body' => 'Halo admin', 'status' => 'unanswered',
            'is_read' => false, 'occurred_at' => now()->subMinute(),
        ]);
        InboxItem::create([
            'workspace_id' => $workspace->id, 'channel_account_id' => $account->id,
            'type' => 'dm', 'provider_item_id' => 'dm-out-1', 'sender_id' => 'ig-thread-account',
            'sender_username' => 'thread_test', 'body' => 'Halo juga', 'status' => 'answered',
            'is_read' => true, 'context' => ['direction' => 'outbound', 'recipient_id' => 'contact-123'],
            'occurred_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/v1/inbox/threads?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.0.sender_id', 'contact-123')
            ->assertJsonPath('data.0.message_count', 2);

        $this->getJson('/api/v1/inbox/threads/'.$account->id.'/contact-123?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }


    public function test_workspace_member_can_assign_prioritize_resolve_and_add_internal_notes(): void
    {
        $owner = User::create(['name' => 'Conversation Owner', 'email' => 'conversation-owner@example.test', 'password' => 'StrongPassword!2026']);
        $operator = User::create(['name' => 'Conversation Operator', 'email' => 'conversation-operator@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Conversation Workspace', 'slug' => 'conversation-workspace', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);
        $workspace->members()->attach($operator->id, ['role' => 'member']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id,
            'provider' => 'instagram',
            'external_account_id' => 'ig-conversation-test',
            'username' => 'conversation_test',
            'status' => 'connected',
            'token_ciphertext' => 'encrypted-test-token',
        ]);
        $item = InboxItem::create([
            'workspace_id' => $workspace->id,
            'channel_account_id' => $account->id,
            'type' => 'dm',
            'provider_item_id' => 'dm-conversation-test',
            'sender_id' => 'contact-123',
            'sender_username' => 'contact_test',
            'body' => 'Butuh bantuan',
            'status' => 'unanswered',
            'is_read' => false,
            'occurred_at' => now(),
        ]);

        $this->actingAs($owner)
            ->getJson('/api/v1/inbox/members?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $operator->id, 'name' => 'Conversation Operator']);

        $this->actingAs($owner)
            ->patchJson('/api/v1/inbox/'.$item->id.'/manage', [
                'workspace_id' => $workspace->id,
                'assigned_to' => $operator->id,
                'priority' => 'urgent',
                'workflow_status' => 'pending',
            ])
            ->assertOk()
            ->assertJsonPath('data.assigned_to', $operator->id)
            ->assertJsonPath('data.priority', 'urgent')
            ->assertJsonPath('data.workflow_status', 'pending');

        $this->postJson('/api/v1/inbox/'.$item->id.'/notes', [
            'workspace_id' => $workspace->id,
            'body' => 'Follow up besok pagi.',
        ])->assertCreated()->assertJsonPath('data.user_name', 'Conversation Owner');

        $this->getJson('/api/v1/inbox/'.$item->id.'/notes?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Follow up besok pagi.');

        $this->getJson('/api/v1/inbox/stats?workspace_id='.$workspace->id)
            ->assertOk()
            ->assertJsonPath('data.summary.total', 1)
            ->assertJsonPath('data.summary.pending', 1)
            ->assertJsonPath('data.summary.urgent', 1);
    }

    public function test_conversation_cannot_be_assigned_to_non_workspace_member(): void
    {
        $owner = User::create(['name' => 'Assign Owner', 'email' => 'assign-owner@example.test', 'password' => 'StrongPassword!2026']);
        $outsider = User::create(['name' => 'Assign Outsider', 'email' => 'assign-outsider@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Assign Workspace', 'slug' => 'assign-workspace', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);
        $account = ChannelAccount::create([
            'workspace_id' => $workspace->id,
            'provider' => 'instagram',
            'external_account_id' => 'ig-assign-test',
            'username' => 'assign_test',
            'status' => 'connected',
            'token_ciphertext' => 'encrypted-test-token',
        ]);
        $item = InboxItem::create([
            'workspace_id' => $workspace->id,
            'channel_account_id' => $account->id,
            'type' => 'comment',
            'provider_item_id' => 'comment-assign-test',
            'body' => 'Test assignment',
            'status' => 'unanswered',
            'is_read' => false,
            'occurred_at' => now(),
        ]);

        $this->actingAs($owner)
            ->patchJson('/api/v1/inbox/'.$item->id.'/manage', [
                'workspace_id' => $workspace->id,
                'assigned_to' => $outsider->id,
            ])
            ->assertUnprocessable();
    }

}

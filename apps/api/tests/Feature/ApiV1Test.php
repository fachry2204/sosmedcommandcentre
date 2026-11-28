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
        $this->postJson('/api/v1/auth/login', ['email' => 'unknown@example.test', 'password' => 'wrong-password'])
            ->assertUnprocessable();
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

}

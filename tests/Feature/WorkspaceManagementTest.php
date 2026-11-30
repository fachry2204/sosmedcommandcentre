<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkspaceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_rename_and_delete_workspace_with_all_its_data(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'o@example.test', 'password' => 'StrongPassword!2026']);
        $member = User::create(['name' => 'Member', 'email' => 'm@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'Brand Lama', 'slug' => 'brand-lama', 'owner_id' => $owner->id]);
        $workspace->members()->attach($owner->id, ['role' => 'owner']);
        $workspace->members()->attach($member->id, ['role' => 'member']);
        $keep = Workspace::create(['name' => 'Brand Utama', 'slug' => 'brand-utama', 'owner_id' => $owner->id]);
        $keep->members()->attach($owner->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig', 'username' => 'x', 'status' => 'connected', 'token_ciphertext' => 't']);
        InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => 'comment', 'provider_item_id' => 'c', 'status' => 'unanswered', 'occurred_at' => now()]);

        $list = collect($this->actingAs($owner)->getJson('/api/v1/workspaces')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame(2, $list['Brand Lama']['members_count']);
        $this->assertSame(1, $list['Brand Lama']['accounts_count']);

        $this->actingAs($member)->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'X'])->assertForbidden();
        $this->actingAs($owner)->patchJson("/api/v1/workspaces/{$workspace->id}", ['name' => 'Brand Arsip'])->assertOk()->assertJsonPath('data.name', 'Brand Arsip');

        $this->actingAs($member)->deleteJson("/api/v1/workspaces/{$workspace->id}", ['confirm_name' => 'Brand Arsip'])->assertForbidden();
        $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$workspace->id}", ['confirm_name' => 'brand arsip'])->assertUnprocessable();
        $this->actingAs($owner)->deleteJson("/api/v1/workspaces/{$workspace->id}", ['confirm_name' => 'Brand Arsip'])->assertOk();

        $this->assertDatabaseMissing('workspaces', ['id' => $workspace->id]);
        $this->assertDatabaseMissing('channel_accounts', ['id' => $account->id]);
        $this->assertDatabaseMissing('inbox_items', ['workspace_id' => $workspace->id]);
        $this->assertDatabaseHas('workspaces', ['id' => $keep->id]);

        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->deleteJson("/api/v1/workspaces/{$keep->id}", ['confirm_name' => 'Brand Utama'])->assertNotFound();
    }
}

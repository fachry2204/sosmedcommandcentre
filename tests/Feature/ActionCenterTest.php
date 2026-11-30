<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ActionCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_action_center_counts_urgent_dms_and_lists_longest_waiting(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig', 'username' => 'brand', 'status' => 'connected', 'token_ciphertext' => 't']);
        $make = fn (string $id, string $type, int $hours) => InboxItem::create(['workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => $type,
            'provider_item_id' => $id, 'sender_id' => 'fan', 'sender_username' => 'fan_'.$id, 'body' => 'Pesan '.$id, 'status' => 'unanswered', 'workflow_status' => 'open', 'occurred_at' => now()->subHours($hours)]);
        $make('dm-expired', 'dm', 30);
        $make('dm-closing', 'dm', 20);
        $make('dm-fresh', 'dm', 2);
        $make('comment-old', 'comment', 50);
        $make('comment-new', 'comment', 1);

        $data = $this->actingAs($user)->getJson('/api/v1/inbox/action-center?workspace_id='.$workspace->id)->assertOk()->json('data');

        $this->assertSame(3, $data['dms']);
        $this->assertSame(2, $data['comments']);
        $this->assertSame(1, $data['dm_expired']);
        $this->assertSame(1, $data['dm_closing']);
        $this->assertSame(2, $data['dm_urgent']);
        $this->assertSame(1, $data['comments_over_day']);
        // Longest waiting first, with the urgent DMs flagged.
        $this->assertSame(['Pesan comment-old', 'Pesan dm-expired', 'Pesan dm-closing'], array_slice(array_column($data['items'], 'body'), 0, 3));
        $this->assertTrue($data['items'][1]['dm_urgent']);
        $this->assertFalse($data['items'][0]['dm_urgent']);

        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->getJson('/api/v1/inbox/action-center?workspace_id='.$workspace->id)->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $slug): ChannelAccount
    {
        $user = User::create(['name' => $slug, 'email' => $slug.'@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => $slug, 'slug' => $slug, 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);

        return ChannelAccount::create([
            'workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-biz',
            'username' => 'biz', 'status' => 'connected', 'token_ciphertext' => 'test-token',
        ]);
    }

    private function send(array $entry)
    {
        config(['services.meta.app_secret' => 'webhook-test-secret']);
        $body = json_encode(['object' => 'instagram', 'entry' => [$entry + ['id' => 'ig-biz', 'time' => now()->timestamp]]]);

        return $this->call('POST', '/api/v1/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'webhook-test-secret'),
        ], $body);
    }

    public function test_echo_dm_from_business_marks_customer_dm_answered_instead_of_creating_item(): void
    {
        $account = $this->account('echo');
        $this->send(['messaging' => [[
            'sender' => ['id' => 'customer-1'], 'recipient' => ['id' => 'ig-biz'],
            'timestamp' => now()->subMinutes(10)->getTimestampMs(), 'message' => ['mid' => 'm-in', 'text' => 'Halo kak'],
        ]]])->assertOk();
        $this->send(['messaging' => [[
            'sender' => ['id' => 'ig-biz'], 'recipient' => ['id' => 'customer-1'],
            'timestamp' => now()->getTimestampMs(), 'message' => ['mid' => 'm-out', 'text' => 'Halo juga', 'is_echo' => true],
        ]]])->assertOk();

        $this->assertSame(1, InboxItem::where('channel_account_id', $account->id)->count());
        $item = InboxItem::where('provider_item_id', 'm-in')->first();
        $this->assertSame('answered', $item->status);
        $this->assertNotNull($item->replied_at);
    }

    public function test_own_comment_reply_marks_parent_answered(): void
    {
        $account = $this->account('own-comment');
        $this->send(['changes' => [['field' => 'comments', 'value' => [
            'id' => 'c-1', 'from' => ['id' => 'fan-1', 'username' => 'fan'], 'text' => 'Kapan konser?', 'media' => ['id' => 'media-1'],
        ]]]])->assertOk();
        $this->send(['changes' => [['field' => 'comments', 'value' => [
            'id' => 'c-2', 'parent_id' => 'c-1', 'from' => ['id' => 'ig-biz', 'username' => 'biz'], 'text' => 'Desember!', 'media' => ['id' => 'media-1'],
        ]]]])->assertOk();

        $this->assertSame(1, InboxItem::where('channel_account_id', $account->id)->count());
        $this->assertSame('answered', InboxItem::where('provider_item_id', 'c-1')->value('status'));
    }

    public function test_event_reaches_every_workspace_connected_to_the_same_account(): void
    {
        $first = $this->account('ws-one');
        $second = $this->account('ws-two');

        $this->send(['changes' => [['field' => 'comments', 'value' => [
            'id' => 'c-shared', 'from' => ['id' => 'fan-2', 'username' => 'fan2'], 'text' => 'Mantap', 'media' => ['id' => 'media-2'],
        ]]]])->assertOk();

        $this->assertDatabaseHas('inbox_items', ['channel_account_id' => $first->id, 'provider_item_id' => 'c-shared', 'workspace_id' => $first->workspace_id]);
        $this->assertDatabaseHas('inbox_items', ['channel_account_id' => $second->id, 'provider_item_id' => 'c-shared', 'workspace_id' => $second->workspace_id]);
    }
}

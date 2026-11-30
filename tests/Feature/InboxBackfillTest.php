<?php

namespace Tests\Feature;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class InboxBackfillTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Workspace,2:ChannelAccount} */
    private function setUpAccount(): array
    {
        $user = User::create(['name' => 'Admin', 'email' => 'inbox@example.test', 'password' => 'StrongPassword!2026']);
        $workspace = Workspace::create(['name' => 'W', 'slug' => 'w', 'owner_id' => $user->id]);
        $workspace->members()->attach($user->id, ['role' => 'owner']);
        $account = ChannelAccount::create(['workspace_id' => $workspace->id, 'provider' => 'instagram', 'external_account_id' => 'ig-biz',
            'username' => 'biz', 'status' => 'connected', 'token_ciphertext' => 'test-token',
            'metadata' => ['permissions' => ['instagram_basic', 'instagram_manage_comments']]]);

        return [$user, $workspace, $account];
    }

    private function fakeGraph(bool $conversationsOnIgEndpoint = true): void
    {
        Http::fake([
            'graph.facebook.com/*/ig-biz/media*' => Http::response(['data' => [['id' => 'media-1', 'caption' => 'Post']]]),
            'graph.facebook.com/*/media-1/comments*' => Http::response(['data' => [
                ['id' => 'c-answered', 'text' => 'Keren!', 'timestamp' => now()->subDays(5)->toIso8601String(), 'from' => ['id' => 'fan-1', 'username' => 'fan1'],
                    'replies' => ['data' => [['id' => 'r-own', 'text' => 'Makasih', 'timestamp' => now()->subDays(4)->toIso8601String(), 'from' => ['id' => 'ig-biz', 'username' => 'biz']]]]],
                ['id' => 'c-open', 'text' => 'Kapan konser?', 'timestamp' => now()->subHours(2)->toIso8601String(), 'from' => ['id' => 'fan-2', 'username' => 'fan2'],
                    'replies' => ['data' => [['id' => 'r-fan', 'text' => 'Aku juga mau tahu', 'timestamp' => now()->subHour()->toIso8601String(), 'from' => ['id' => 'fan-3', 'username' => 'fan3']]]]],
            ]]),
            'graph.facebook.com/*/ig-biz/conversations*' => $conversationsOnIgEndpoint
                ? Http::response(['data' => [$this->conversation()]])
                : Http::response(['error' => ['code' => 100, 'message' => 'Unsupported']], 400),
            'graph.facebook.com/*/me/accounts*' => Http::response(['data' => [['id' => 'page-9', 'access_token' => 'page-token', 'instagram_business_account' => ['id' => 'ig-biz']]]]),
            'graph.facebook.com/*/page-9/conversations*' => Http::response(['data' => [$this->conversation()]]),
        ]);
    }

    private function conversation(): array
    {
        return ['id' => 't1', 'messages' => ['data' => [
            ['id' => 'm3', 'message' => 'Siap kak', 'created_time' => now()->subHours(1)->toIso8601String(), 'from' => ['id' => 'ig-biz', 'username' => 'biz'], 'to' => ['data' => [['id' => 'cust-1']]]],
            ['id' => 'm2', 'message' => 'Halo min, info tiket?', 'created_time' => now()->subHours(3)->toIso8601String(), 'from' => ['id' => 'cust-1', 'username' => 'cust'], 'to' => ['data' => [['id' => 'ig-biz']]]],
            ['id' => 'm4', 'message' => 'Oke makasih', 'created_time' => now()->subMinutes(10)->toIso8601String(), 'from' => ['id' => 'cust-1', 'username' => 'cust'], 'to' => ['data' => [['id' => 'ig-biz']]]],
        ]]];
    }

    public function test_backfill_imports_existing_comments_and_dms_once(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $this->fakeGraph();

        $this->actingAs($user)->postJson('/api/v1/inbox/backfill', ['workspace_id' => $workspace->id])
            ->assertOk()->assertJsonPath('data.comments', 3)->assertJsonPath('data.messages', 2);

        // Replied from the Instagram app → answered; recent unanswered → unread.
        $this->assertSame('answered', InboxItem::where('provider_item_id', 'c-answered')->value('status'));
        $open = InboxItem::where('provider_item_id', 'c-open')->first();
        $this->assertSame('unanswered', $open->status);
        $this->assertFalse($open->is_read);
        $this->assertSame('c-open', InboxItem::where('provider_item_id', 'r-fan')->first()->context['parent_id']);
        $this->assertDatabaseMissing('inbox_items', ['provider_item_id' => 'r-own']);

        // DM before the business reply is answered, the later one is still open; business message stored as outbound.
        $this->assertSame('answered', InboxItem::where('provider_item_id', 'm2')->value('status'));
        $this->assertSame('unanswered', InboxItem::where('provider_item_id', 'm4')->value('status'));
        $this->assertSame('outbound', InboxItem::where('provider_item_id', 'm3')->first()->context['direction']);

        // Outbound items are not listed as separate inbox entries.
        $ids = collect($this->actingAs($user)->getJson('/api/v1/inbox?workspace_id='.$workspace->id)->json('data'))->pluck('provider_item_id');
        $this->assertFalse($ids->contains('m3'));
        $this->assertTrue($ids->contains('m4'));

        // Running again creates nothing and keeps existing state.
        $open->forceFill(['is_read' => true, 'workflow_status' => 'pending'])->save();
        $this->actingAs($user)->postJson('/api/v1/inbox/backfill', ['workspace_id' => $workspace->id])
            ->assertOk()->assertJsonPath('data.comments', 0)->assertJsonPath('data.messages', 0);
        $this->assertSame(6, InboxItem::where('channel_account_id', $account->id)->count());
        $this->assertTrue($open->fresh()->is_read);
        $this->assertSame('pending', $open->fresh()->workflow_status);
    }

    public function test_dms_fall_back_to_page_conversations(): void
    {
        [$user, $workspace] = $this->setUpAccount();
        $this->fakeGraph(conversationsOnIgEndpoint: false);

        $this->actingAs($user)->postJson('/api/v1/inbox/backfill', ['workspace_id' => $workspace->id])
            ->assertOk()->assertJsonPath('data.messages', 2);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'page-9/conversations') && $request->hasHeader('Authorization', 'Bearer page-token'));
    }

    public function test_diagnostics_reports_missing_permissions_and_webhook_activity(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        \Illuminate\Support\Facades\DB::table('provider_webhook_events')->insert(['channel_account_id' => $account->id, 'provider' => 'instagram', 'event_key' => 'k1',
            'payload' => '{}', 'received_at' => now()->subDay(), 'processing_status' => 'processed', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($user)->getJson('/api/v1/inbox/diagnostics?workspace_id='.$workspace->id)->assertOk()
            ->assertJsonPath('data.accounts.0.missing_permissions', ['instagram_manage_messages'])
            ->assertJsonPath('data.accounts.0.webhook_events_7d', 1);

        $outsider = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'StrongPassword!2026']);
        $this->actingAs($outsider)->getJson('/api/v1/inbox/diagnostics?workspace_id='.$workspace->id)->assertForbidden();
    }

    public function test_scheduled_command_imports_without_button(): void
    {
        [, , $account] = $this->setUpAccount();
        $this->fakeGraph();

        $this->artisan('instagram:sync-inbox')->assertSuccessful();

        $this->assertSame(6, InboxItem::where('channel_account_id', $account->id)->count());
        $this->assertNotNull($account->fresh()->metadata['inbox_backfill']['ran_at'] ?? null);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'ig-biz/media') && str_contains(urldecode($request->url()), 'limit=10'));
    }

    public function test_failed_import_is_recorded_instead_of_staying_unknown(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $fail = true;
        Http::fake(['graph.facebook.com/*' => function () use (&$fail) {
            if ($fail) throw new \Illuminate\Http\Client\ConnectionException('timeout');
            return Http::response(['data' => []]);
        }]);

        $this->actingAs($user)->postJson('/api/v1/inbox/backfill', ['workspace_id' => $workspace->id])->assertStatus(502);

        $state = $account->fresh()->metadata['inbox_backfill'];
        $this->assertTrue($state['finished']);
        $this->assertTrue($state['failed']);
        $this->assertNotNull($state['started_at']);

        // The lock is released, so the next attempt is not blocked as "in progress".
        $fail = false;
        $this->actingAs($user)->postJson('/api/v1/inbox/backfill', ['workspace_id' => $workspace->id])->assertOk();
        $this->assertFalse($account->fresh()->metadata['inbox_backfill']['failed']);
    }

    public function test_awaiting_reply_filter_and_counts(): void
    {
        [$user, $workspace, $account] = $this->setUpAccount();
        $make = fn (string $id, string $type, string $status, string $workflow, int $hoursAgo, array $context = []) => InboxItem::create([
            'workspace_id' => $workspace->id, 'channel_account_id' => $account->id, 'type' => $type, 'provider_item_id' => $id,
            'sender_id' => 'fan', 'body' => $id, 'status' => $status, 'workflow_status' => $workflow, 'context' => $context, 'occurred_at' => now()->subHours($hoursAgo)]);
        $make('old-comment', 'comment', 'unanswered', 'open', 40);
        $make('new-dm', 'dm', 'unanswered', 'open', 2);
        $make('closing-dm', 'dm', 'unanswered', 'open', 20);
        $make('replied', 'comment', 'answered', 'open', 5);
        $make('closed-spam', 'comment', 'unanswered', 'resolved', 3);
        $make('my-reply', 'dm', 'unanswered', 'open', 1, ['direction' => 'outbound']);

        $ids = collect($this->actingAs($user)->getJson('/api/v1/inbox?awaiting_reply=1&workspace_id='.$workspace->id)->assertOk()->json('data'))->pluck('provider_item_id')->all();
        $this->assertSame(['old-comment', 'closing-dm', 'new-dm'], $ids);

        $this->actingAs($user)->getJson('/api/v1/inbox/stats?workspace_id='.$workspace->id.'&type=dm')->assertOk()
            ->assertJsonPath('data.summary.awaiting_reply', 2)
            ->assertJsonPath('data.summary.awaiting_reply_dms', 2)
            ->assertJsonPath('data.summary.awaiting_reply_comments', 0);

        $this->actingAs($user)->getJson('/api/v1/inbox/stats?workspace_id='.$workspace->id)->assertOk()
            ->assertJsonPath('data.summary.awaiting_reply', 3)
            ->assertJsonPath('data.summary.awaiting_reply_comments', 1)
            ->assertJsonPath('data.summary.awaiting_reply_dms', 2)
            ->assertJsonPath('data.summary.dm_window_closing', 1);
    }
}

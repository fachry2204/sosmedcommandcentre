<?php

namespace App\Services\Instagram;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Imports comments and direct messages that already exist on Instagram, so
 * the Inbox is not limited to events received by webhook after connecting.
 * Idempotent: existing items are never reset (read state, workflow, notes).
 */
final class InboxBackfillService
{
    /** Items older than this are imported as read so the unread badge stays meaningful. */
    private const UNREAD_WINDOW_HOURS = 48;

    public function __construct(private readonly InstagramSyncService $graph) {}

    /** @return array{comments:int, messages:int, errors:array<string,string>} */
    public function run(ChannelAccount $account, int $mediaLimit = 25): array
    {
        // Shared hosts often stop PHP after 30-60s; give the import room to finish.
        if (function_exists('set_time_limit')) @set_time_limit(120);
        $this->record($account, ['started_at' => now()->toIso8601String(), 'finished' => false]);

        $errors = [];
        try {
            $comments = $this->comments($account, $mediaLimit, $errors);
            $messages = $this->messages($account, $errors);
        } catch (\Throwable $exception) {
            $this->record($account, ['finished' => true, 'failed' => true, 'ran_at' => now()->toIso8601String(),
                'comments' => 0, 'messages' => 0, 'errors' => ['import' => 'instagram_unavailable']]);
            throw $exception;
        }

        $this->record($account, [
            'ran_at' => now()->toIso8601String(),
            'finished' => true,
            'failed' => false,
            'comments' => $comments,
            'messages' => $messages,
            'errors' => $errors,
        ]);

        return ['comments' => $comments, 'messages' => $messages, 'errors' => $errors];
    }

    /** @param array<string,mixed> $values */
    private function record(ChannelAccount $account, array $values): void
    {
        $account->refresh();
        $metadata = $account->metadata ?? [];
        $metadata['inbox_backfill'] = array_merge((array) ($metadata['inbox_backfill'] ?? []), $values);
        $account->forceFill(['metadata' => $metadata])->save();
    }

    /** @param array<string,string> $errors */
    private function comments(ChannelAccount $account, int $mediaLimit, array &$errors): int
    {
        $media = $this->graph->get($account, '/'.$account->external_account_id.'/media', ['fields' => 'id,caption', 'limit' => max(1, min(50, $mediaLimit))]);
        if (!$media->successful()) {
            $errors['comments'] = $this->graph->reason($media);
            return 0;
        }

        $posts = collect((array) $media->json('data', []))->filter(fn ($p) => !empty($p['id']))->values();
        // Fetch the comments of all posts concurrently instead of one by one.
        $responses = Http::pool(fn (Pool $pool) => $posts->map(fn (array $post) =>
            $pool->as((string) $post['id'])->acceptJson()->withToken($account->token_ciphertext)->timeout(15)
                ->get($this->graph->base().'/'.$post['id'].'/comments', [
                    'fields' => 'id,text,timestamp,username,from{id,username},replies{id,text,timestamp,username,from{id,username}}',
                    'limit' => 50,
                ])
        )->all());

        $imported = 0;
        foreach ($posts as $post) {
            $response = $responses[(string) $post['id']] ?? null;
            if (!$response instanceof Response) {
                $errors['comments'] = 'instagram_unavailable';
                continue;
            }
            if (!$response->successful()) {
                $errors['comments'] = $this->graph->reason($response);
                continue;
            }

            foreach ((array) $response->json('data', []) as $comment) {
                $replies = (array) data_get($comment, 'replies.data', []);
                $ownReply = collect($replies)->filter(fn ($r) => $this->isOwn($account, $r))->sortBy('timestamp')->first();

                if (!$this->isOwn($account, $comment)) {
                    $imported += $this->store($account, 'comment', $comment, ['media_id' => $post['id'], 'parent_id' => null], $ownReply['timestamp'] ?? null);
                }
                foreach ($replies as $reply) {
                    if ($this->isOwn($account, $reply)) continue;
                    $imported += $this->store($account, 'comment', $reply, ['media_id' => $post['id'], 'parent_id' => $comment['id'] ?? null], null);
                }
            }
        }

        return $imported;
    }

    /** @param array<string,string> $errors */
    private function messages(ChannelAccount $account, array &$errors): int
    {
        $fields = 'id,updated_time,participants,messages.limit(25){id,message,created_time,from,to}';
        // Instagram-scoped endpoint first; Facebook Login tokens may need the Page endpoint instead.
        $response = $this->graph->get($account, '/'.$account->external_account_id.'/conversations', ['platform' => 'instagram', 'fields' => $fields, 'limit' => 25]);
        if (!$response->successful()) {
            $response = $this->viaPage($account, $fields) ?? $response;
        }
        if (!$response->successful()) {
            $reason = $this->graph->reason($response);
            // Permission errors on DMs usually mean "Allow access to messages" is off in the Instagram app.
            $errors['messages'] = $reason === 'instagram_insights_permission_missing' ? 'instagram_messages_access_disabled' : $reason;
            return 0;
        }

        $imported = 0;
        foreach ((array) $response->json('data', []) as $conversation) {
            $messages = collect((array) data_get($conversation, 'messages.data', []))
                ->filter(fn ($m) => !empty($m['id']) && !empty($m['created_time']))
                ->sortBy('created_time')->values();

            foreach ($messages as $index => $message) {
                $fromId = (string) data_get($message, 'from.id', '');
                if ($fromId === $account->external_account_id) {
                    $recipient = (string) data_get($message, 'to.data.0.id', '');
                    $this->storeOutbound($account, $message, $recipient);
                    continue;
                }
                if (blank($message['message'] ?? null)) continue;
                // Answered if the business sent any message after this one.
                $answeredAt = $messages->slice($index + 1)->first(fn ($m) => (string) data_get($m, 'from.id') === $account->external_account_id)['created_time'] ?? null;
                $imported += $this->store($account, 'dm', [
                    'id' => $message['id'],
                    'text' => $message['message'],
                    'timestamp' => $message['created_time'],
                    'from' => ['id' => $fromId, 'username' => data_get($message, 'from.username')],
                ], ['conversation_id' => $fromId], $answeredAt);
            }
        }

        return $imported;
    }

    private function viaPage(ChannelAccount $account, string $fields): ?Response
    {
        $pages = $this->graph->get($account, '/me/accounts', ['fields' => 'id,access_token,instagram_business_account{id}', 'limit' => 100]);
        if (!$pages->successful()) return null;
        $page = collect((array) $pages->json('data', []))->first(fn ($p) => (string) data_get($p, 'instagram_business_account.id') === $account->external_account_id);
        if (!$page || empty($page['access_token'])) return null;

        return Http::acceptJson()->withToken($page['access_token'])->timeout(20)
            ->get($this->graph->base().'/'.$page['id'].'/conversations', ['platform' => 'instagram', 'fields' => $fields, 'limit' => 25]);
    }

    /** @param array<string,mixed> $item @param array<string,mixed> $context */
    private function store(ChannelAccount $account, string $type, array $item, array $context, ?string $answeredAt): int
    {
        if (empty($item['id'])) return 0;
        $tz = config('app.timezone', 'UTC');
        $occurredAt = isset($item['timestamp']) ? CarbonImmutable::parse($item['timestamp'])->setTimezone($tz) : now();
        $repliedAt = $answeredAt ? CarbonImmutable::parse($answeredAt)->setTimezone($tz) : null;

        $existing = InboxItem::query()->where('channel_account_id', $account->id)->where('provider_item_id', (string) $item['id'])->first();
        if ($existing) {
            // Never reset existing state; only record a reply made directly on Instagram.
            if ($repliedAt && $existing->status === 'unanswered') {
                $existing->forceFill(['status' => 'answered', 'replied_at' => $repliedAt])->save();
            }
            return 0;
        }

        InboxItem::create([
            'workspace_id' => $account->workspace_id,
            'channel_account_id' => $account->id,
            'provider_item_id' => (string) $item['id'],
            'type' => $type,
            'conversation_id' => $context['conversation_id'] ?? null,
            'sender_id' => (string) data_get($item, 'from.id', ''),
            'sender_username' => data_get($item, 'from.username', $item['username'] ?? null),
            'body' => $item['text'] ?? null,
            'context' => array_filter($context + ['source' => 'backfill'], fn ($v) => $v !== null),
            'raw_payload' => $item,
            'status' => $repliedAt ? 'answered' : 'unanswered',
            'is_read' => $repliedAt !== null || $occurredAt->lt(now()->subHours(self::UNREAD_WINDOW_HOURS)),
            'occurred_at' => $occurredAt,
            'replied_at' => $repliedAt,
        ]);

        return 1;
    }

    /** Business messages are stored as outbound so DM threads show both sides. @param array<string,mixed> $message */
    private function storeOutbound(ChannelAccount $account, array $message, string $recipient): void
    {
        if ($recipient === '' || blank($message['message'] ?? null)) return;
        InboxItem::firstOrCreate(
            ['channel_account_id' => $account->id, 'provider_item_id' => (string) $message['id']],
            [
                'workspace_id' => $account->workspace_id,
                'type' => 'dm',
                'conversation_id' => $recipient,
                'sender_id' => $account->external_account_id,
                'sender_username' => $account->username,
                'body' => $message['message'],
                'context' => ['direction' => 'outbound', 'recipient_id' => $recipient, 'source' => 'backfill'],
                'raw_payload' => $message,
                'status' => 'answered',
                'is_read' => true,
                'occurred_at' => CarbonImmutable::parse($message['created_time'])->setTimezone(config('app.timezone', 'UTC')),
                'replied_at' => CarbonImmutable::parse($message['created_time'])->setTimezone(config('app.timezone', 'UTC')),
            ]
        );
    }

    /** @param array<string,mixed> $item */
    private function isOwn(ChannelAccount $account, array $item): bool
    {
        $fromId = (string) data_get($item, 'from.id', '');
        if ($fromId !== '') return $fromId === $account->external_account_id;

        return $account->username !== null && strcasecmp((string) ($item['username'] ?? ''), $account->username) === 0;
    }
}

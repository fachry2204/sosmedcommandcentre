<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class InstagramWebhookController
{
    public function verify(Request $request): mixed
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));

        $expectedToken = (string) config('services.meta.webhook_verify_token');
        abort_if($expectedToken === '', 503, 'Webhook verify token belum dikonfigurasi.');
        abort_unless($mode === 'subscribe' && is_string($token) && hash_equals($expectedToken, $token), 403);
        return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): JsonResponse
    {
        $secret = (string) config('services.meta.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256', '');
        abort_if($secret === '' || !str_starts_with($signature, 'sha256='), 403, 'Signature webhook tidak valid.');

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless(hash_equals($expected, $signature), 403, 'Signature webhook tidak valid.');

        $payload = $request->json()->all();
        foreach (($payload['entry'] ?? []) as $entry) {
            $accountId = (string) ($entry['id'] ?? '');
            // The same Instagram account may be connected in several workspaces.
            $accounts = ChannelAccount::where('provider', 'instagram')->where('external_account_id', $accountId)->get();
            $entryTime = isset($entry['time']) ? Carbon::createFromTimestamp((int) $entry['time'], config('app.timezone')) : now();

            $events = [];
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'comments') continue;
                $value = $change['value'] ?? [];
                $fromId = (string) ($value['from']['id'] ?? '');
                if ($fromId !== '' && $fromId === $accountId) {
                    // A reply written by the account itself (e.g. from the Instagram app):
                    // never an inbound item, but it answers the parent comment.
                    $this->markAnswered($accounts, 'comment', fn ($q) => $q->where('provider_item_id', (string) ($value['parent_id'] ?? '')), $entryTime);
                    continue;
                }
                $events[] = [
                    'type' => 'comment',
                    'id' => (string) ($value['id'] ?? ''),
                    'sender_id' => $fromId,
                    'sender_username' => $value['from']['username'] ?? null,
                    'body' => $value['text'] ?? null,
                    'context' => ['media_id' => $value['media']['id'] ?? null, 'parent_id' => $value['parent_id'] ?? null],
                    'occurred_at' => $entryTime,
                ];
            }
            foreach (($entry['messaging'] ?? []) as $messageEvent) {
                $message = $messageEvent['message'] ?? [];
                $sentAt = isset($messageEvent['timestamp']) ? Carbon::createFromTimestamp((int) floor($messageEvent['timestamp'] / 1000), config('app.timezone')) : now();
                if (!empty($message['is_echo'])) {
                    // Message sent by the business account: answers the recipient's open DMs.
                    $recipient = (string) ($messageEvent['recipient']['id'] ?? '');
                    if ($recipient !== '') {
                        $this->markAnswered($accounts, 'dm', fn ($q) => $q->where('sender_id', $recipient)->where('occurred_at', '<=', $sentAt), $sentAt);
                    }
                    continue;
                }
                if (empty($message['mid']) || empty($message['text'])) {
                    continue;
                }
                $events[] = [
                    'type' => 'dm',
                    'id' => (string) $message['mid'],
                    'sender_id' => (string) ($messageEvent['sender']['id'] ?? ''),
                    'sender_username' => null,
                    'body' => $message['text'],
                    'context' => ['conversation_id' => $messageEvent['sender']['id'] ?? null],
                    'occurred_at' => $sentAt,
                ];
            }

            foreach ($events as $event) {
                if ($event['id'] === '') {
                    continue;
                }
                $eventKey = hash('sha256', $accountId.'|'.$event['type'].'|'.$event['id']);

                $inserted = DB::table('provider_webhook_events')->insertOrIgnore([
                    'channel_account_id' => $accounts->first()?->id,
                    'provider' => 'instagram',
                    'event_key' => $eventKey,
                    'payload' => json_encode($event, JSON_THROW_ON_ERROR),
                    'received_at' => now(),
                    'processing_status' => $accounts->isNotEmpty() ? 'received' : 'unmatched_account',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Meta may retry webhook deliveries. Only the first delivery may create
                // inbox rows; retries must never reset read/replied state.
                if ($accounts->isEmpty() || $inserted !== 1) {
                    continue;
                }

                foreach ($accounts as $account) {
                    InboxItem::firstOrCreate(
                        ['channel_account_id' => $account->id, 'provider_item_id' => $event['id']],
                        [
                            'workspace_id' => $account->workspace_id,
                            'type' => $event['type'],
                            'conversation_id' => $event['context']['conversation_id'] ?? null,
                            'sender_id' => $event['sender_id'],
                            'sender_username' => $event['sender_username'],
                            'body' => $event['body'],
                            'context' => $event['context'],
                            'raw_payload' => $event,
                            'status' => 'unanswered',
                            'is_read' => false,
                            'occurred_at' => $event['occurred_at'],
                        ]
                    );
                }

                DB::table('provider_webhook_events')
                    ->where('event_key', $eventKey)
                    ->update(['processing_status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
            }
        }

        return response()->json(['received' => true]);
    }

    /** @param \Illuminate\Support\Collection<int,ChannelAccount> $accounts */
    private function markAnswered($accounts, string $type, \Closure $scope, Carbon $answeredAt): void
    {
        foreach ($accounts as $account) {
            $scope(InboxItem::query()->where('channel_account_id', $account->id)->where('type', $type)->where('status', 'unanswered'))
                ->update(['status' => 'answered', 'replied_at' => $answeredAt, 'updated_at' => now()]);
        }
    }
}

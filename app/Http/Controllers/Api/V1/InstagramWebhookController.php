<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChannelAccount;
use App\Models\InboxItem;
use Illuminate\Http\JsonResponse;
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
            $account = ChannelAccount::where('provider', 'instagram')->where('external_account_id', $accountId)->first();

            $events = [];
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') === 'comments') {
                    $value = $change['value'] ?? [];
                    $events[] = [
                        'type' => 'comment',
                        'id' => (string) ($value['id'] ?? ''),
                        'sender_id' => (string) ($value['from']['id'] ?? ''),
                        'sender_username' => $value['from']['username'] ?? null,
                        'body' => $value['text'] ?? null,
                        'context' => ['media_id' => $value['media']['id'] ?? null, 'parent_id' => $value['parent_id'] ?? null],
                        'occurred_at' => isset($entry['time']) ? date('Y-m-d H:i:s', (int) $entry['time']) : now(),
                    ];
                }
            }
            foreach (($entry['messaging'] ?? []) as $messageEvent) {
                $message = $messageEvent['message'] ?? [];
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
                    'occurred_at' => isset($messageEvent['timestamp']) ? date('Y-m-d H:i:s', (int) floor($messageEvent['timestamp'] / 1000)) : now(),
                ];
            }

            foreach ($events as $event) {
                $eventKey = hash('sha256', $accountId.'|'.$event['type'].'|'.$event['id']);
                if ($event['id'] === '') {
                    continue;
                }

                $inserted = DB::table('provider_webhook_events')->insertOrIgnore([
                    'channel_account_id' => $account?->id,
                    'provider' => 'instagram',
                    'event_key' => $eventKey,
                    'payload' => json_encode($event, JSON_THROW_ON_ERROR),
                    'received_at' => now(),
                    'processing_status' => $account ? 'received' : 'unmatched_account',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Meta may retry webhook deliveries. Only the first delivery may create
                // an inbox row; retries must never reset read/replied state.
                if (!$account || $inserted !== 1) {
                    continue;
                }

                InboxItem::create([
                    'workspace_id' => $account->workspace_id,
                    'channel_account_id' => $account->id,
                    'provider_item_id' => $event['id'],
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
                ]);

                DB::table('provider_webhook_events')
                    ->where('event_key', $eventKey)
                    ->update(['processing_status' => 'processed', 'processed_at' => now(), 'updated_at' => now()]);
            }
        }

        return response()->json(['received' => true]);
    }
}

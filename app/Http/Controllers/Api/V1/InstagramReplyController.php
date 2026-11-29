<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InboxItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class InstagramReplyController
{
    public function send(Request $request, InboxItem $item): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        abort_unless(DB::table('workspace_user')
            ->where('workspace_id', $item->workspace_id)
            ->where('user_id', $request->user()->id)
            ->exists(), 403);

        abort_unless(in_array($item->type, ['comment', 'dm'], true), 422, 'Jenis interaksi ini belum mendukung balasan.');
        abort_if(($item->context['direction'] ?? 'inbound') === 'outbound', 422, 'Balasan tidak dapat dikirim ke pesan keluar.');

        $account = $item->channelAccount;
        abort_unless($account && $account->provider === 'instagram' && $account->status === 'connected', 409, 'Akun Instagram belum terhubung.');
        abort_if(blank($account->token_ciphertext), 409, 'Token Instagram tidak tersedia.');

        $version = config('services.meta.graph_version', 'v27.0');
        $token = $account->token_ciphertext;

        if ($item->type === 'comment') {
            abort_if(!empty($item->context['parent_id']), 422, 'Balasan komentar bertingkat belum didukung; pilih komentar utama.');
            $response = Http::asForm()->post("https://graph.instagram.com/{$version}/{$item->provider_item_id}/replies", [
                'message' => $data['message'],
                'access_token' => $token,
            ]);
        } else {
            abort_if(blank($item->sender_id), 422, 'ID penerima pesan tidak tersedia.');
            abort_if(!$item->occurred_at || $item->occurred_at->lessThan(now()->subHours(24)), 422, 'Jendela balasan standar 24 jam telah berakhir.');

            $response = Http::withToken($token)->post("https://graph.instagram.com/{$version}/{$account->external_account_id}/messages", [
                'recipient' => ['id' => $item->sender_id],
                'message' => ['text' => $data['message']],
            ]);
        }

        if ($response->failed()) {
            $error = $response->json('error.message') ?? 'Meta menolak permintaan balasan.';
            return response()->json(['message' => $error, 'provider_status' => $response->status()], 502);
        }

        $providerMessageId = (string) ($response->json('id') ?? $response->json('message_id') ?? Str::uuid());
        $item->forceFill(['status' => 'answered', 'replied_at' => now()])->save();

        InboxItem::updateOrCreate(
            ['channel_account_id' => $account->id, 'provider_item_id' => $providerMessageId],
            [
                'workspace_id' => $account->workspace_id,
                'type' => $item->type,
                'conversation_id' => $item->conversation_id,
                'sender_id' => $account->external_account_id,
                'sender_username' => $account->username,
                'body' => $data['message'],
                'context' => ['direction' => 'outbound', 'reply_to' => $item->provider_item_id, 'recipient_id' => $item->sender_id],
                'raw_payload' => $response->json(),
                'status' => 'answered',
                'is_read' => true,
                'occurred_at' => now(),
                'replied_at' => now(),
            ]
        );

        return response()->json(['sent' => true, 'provider_message_id' => $providerMessageId]);
    }
}

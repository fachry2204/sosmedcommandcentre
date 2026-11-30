<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ResolvesInstagramAccount;
use App\Models\InboxItem;
use App\Models\InstagramMediaMetric;
use App\Models\ReplyTemplate;
use App\Services\Ai\AiNarrator;
use App\Services\Analytics\InstagramAnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Approval-based AI helpers: nothing here publishes or sends anything. */
final class AiAssistController
{
    use ResolvesInstagramAccount;

    public function __construct(
        private readonly AiNarrator $narrator,
        private readonly InstagramAnalyticsService $analytics,
    ) {}

    public function captions(Request $request): JsonResponse
    {
        $account = $this->instagramAccount($request);
        $data = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:500'],
            'format' => ['nullable', 'string', 'max:30'],
            'tone' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        if (!$this->narrator->forWorkspace((int) $request->input('workspace_id'))->configured()) return $this->unavailable('ai_not_configured', 503);

        $brief = ['topik' => $data['topic'], 'format' => $data['format'] ?? null, 'nada' => $data['tone'] ?? null, 'catatan' => $data['notes'] ?? null];
        if ($account) {
            $tz = config('app.timezone', 'UTC');
            $analytics = $this->analytics->build($account, CarbonImmutable::now($tz)->subDays(89), CarbonImmutable::now($tz));
            $brief['akun'] = '@'.$account->username;
            $brief['caption_terbaik'] = collect($analytics['top_posts'])->filter(fn ($p) => filled($p['caption']))
                ->map(fn ($p) => ['format' => $p['format_label'], 'engagement_rate' => $p['engagement_rate'], 'caption' => $p['caption']])->values()->all();
            $brief['hashtag_terbaik'] = collect($analytics['hashtags'])->take(10)->pluck('tag')->all();
            $brief['format_terbaik'] = collect($analytics['formats'])->take(2)->pluck('label')->all();
            $brief['pola_caption'] = $analytics['captions'];
        }

        try {
            $result = $this->narrator->generateCaptions($brief);
        } catch (\Throwable $exception) {
            return $this->failed($exception, 'caption');
        }

        return response()->json(['data' => ['available' => true, 'options' => array_slice($result['options'] ?? [], 0, 3)]]);
    }

    public function suggestReply(Request $request, InboxItem $item): JsonResponse
    {
        $this->authorizeWorkspace($request, (int) $item->workspace_id);
        abort_if(($item->context['direction'] ?? 'inbound') === 'outbound', 422, 'Saran balasan hanya untuk pesan masuk.');
        if (!$this->narrator->forWorkspace((int) $item->workspace_id)->configured()) return $this->unavailable('ai_not_configured', 503);

        $context = [
            'jenis' => $item->type === 'dm' ? 'pesan langsung (DM)' : 'komentar publik',
            'pesan' => mb_substr((string) $item->body, 0, 1500),
            'akun' => '@'.($item->channelAccount?->username ?? 'brand'),
            'template_balasan_tim' => ReplyTemplate::query()->where('workspace_id', $item->workspace_id)->limit(10)->get(['name', 'body'])->toArray(),
        ];
        if ($item->type === 'comment' && !empty($item->context['media_id'])) {
            $context['caption_postingan'] = InstagramMediaMetric::query()->where('channel_account_id', $item->channel_account_id)
                ->where('media_id', $item->context['media_id'])->value('caption');
        }
        if ($item->type === 'dm' && $item->sender_id) {
            // Recent conversation for context, oldest first, without names.
            $context['riwayat_percakapan'] = InboxItem::query()->where('channel_account_id', $item->channel_account_id)->where('type', 'dm')
                ->where(fn ($q) => $q->where('sender_id', $item->sender_id)->orWhere('context->recipient_id', $item->sender_id))
                ->where('occurred_at', '<=', $item->occurred_at ?? now())->latest('occurred_at')->limit(6)->get(['sender_id', 'body'])
                ->reverse()->map(fn ($m) => ['dari' => $m->sender_id === $item->sender_id ? 'pelanggan' : 'admin', 'teks' => mb_substr((string) $m->body, 0, 500)])->values()->all();
        }

        try {
            $result = $this->narrator->suggestReplies($context);
        } catch (\Throwable $exception) {
            return $this->failed($exception, 'reply');
        }

        return response()->json(['data' => [
            'available' => true,
            'suggestions' => array_slice($result['suggestions'] ?? [], 0, 3),
            'needs_human' => (bool) ($result['needs_human'] ?? false),
            'note' => $result['note'] ?? '',
        ]]);
    }

    private function unavailable(string $reason, int $status): JsonResponse
    {
        return response()->json(['data' => ['available' => false, 'reason' => $reason]], $status);
    }

    private function failed(\Throwable $exception, string $kind): JsonResponse
    {
        Log::warning('AI assist failed', ['kind' => $kind, 'exception' => get_class($exception), 'message' => $exception->getMessage()]);
        return $this->unavailable(str_starts_with($exception->getMessage(), 'ai_') ? $exception->getMessage() : 'ai_unavailable', 502);
    }
}

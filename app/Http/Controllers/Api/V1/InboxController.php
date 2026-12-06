<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\InboxItem;
use App\Models\InstagramMediaMetric;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InboxController
{
    private function ensureWorkspaceAccess(Request $request, int $workspaceId): void
    {
        abort_unless(DB::table('workspace_user')->where('workspace_id', $workspaceId)->where('user_id', $request->user()->id)->exists(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'type' => ['nullable', 'in:comment,dm,mention'],
            'status' => ['nullable', 'in:unanswered,answered,archived'],
            'unread' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'awaiting_reply' => ['nullable', 'boolean'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->ensureWorkspaceAccess($request, $workspaceId);
        $awaiting = $request->boolean('awaiting_reply');

        $items = InboxItem::query()->where('workspace_id', $workspaceId)
            // Not replied yet and not closed by the team; oldest waiting first.
            ->when($awaiting, fn ($query) => $query->awaitingReply())
            // Our own replies are shown inside threads, not as separate inbox items.
            ->where(fn ($query) => $query->whereNull('context->direction')->orWhere('context->direction', '!=', 'outbound'))
            ->when($data['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(array_key_exists('unread', $data), fn ($query) => $query->where('is_read', !$data['unread']))
            ->with('channelAccount:id,provider,username,display_name')
            ->when($awaiting, fn ($query) => $query->orderBy('occurred_at'), fn ($query) => $query->orderByDesc('occurred_at'))
            ->paginate($data['per_page'] ?? 30);
        $this->attachPosts($items->getCollection());

        return response()->json($items);
    }

    /**
     * What needs a reply right now: counts for the dashboard and sidebar badges,
     * plus the items waiting longest. DMs are "urgent" once they are older than
     * 18 hours (closing) or 24 hours (standard reply window passed).
     */
    public function actionCenter(Request $request): JsonResponse
    {
        $data = $request->validate(['workspace_id' => ['required', 'integer']]);
        $workspaceId = (int) $data['workspace_id'];
        $this->ensureWorkspaceAccess($request, $workspaceId);

        $now = now();
        $base = InboxItem::query()->where('workspace_id', $workspaceId)->awaitingReply();
        $dmExpired = (clone $base)->where('type', 'dm')->where('occurred_at', '<', $now->copy()->subHours(24))->count();
        $dmClosing = (clone $base)->where('type', 'dm')->whereBetween('occurred_at', [$now->copy()->subHours(24), $now->copy()->subHours(18)])->count();

        $items = (clone $base)->with('channelAccount:id,username')
            ->orderBy('occurred_at')->limit(6)
            ->get(['id', 'type', 'sender_username', 'body', 'occurred_at', 'channel_account_id'])
            ->map(fn (InboxItem $item) => [
                'id' => $item->id,
                'type' => $item->type,
                'sender' => $item->sender_username ?: 'Pengguna Instagram',
                'body' => mb_substr((string) $item->body, 0, 140),
                'occurred_at' => $item->occurred_at?->toIso8601String(),
                'hours_waiting' => $item->occurred_at ? round($item->occurred_at->diffInMinutes($now) / 60, 1) : null,
                'dm_urgent' => $item->type === 'dm' && $item->occurred_at && $item->occurred_at->lt($now->copy()->subHours(18)),
                'account' => $item->channelAccount?->username,
            ])->values();

        return response()->json(['data' => [
            'comments' => (clone $base)->where('type', 'comment')->count(),
            'dms' => (clone $base)->where('type', 'dm')->count(),
            'dm_closing' => $dmClosing,
            'dm_expired' => $dmExpired,
            'dm_urgent' => $dmClosing + $dmExpired,
            'comments_over_day' => (clone $base)->where('type', 'comment')->where('occurred_at', '<', $now->copy()->subDay())->count(),
            'items' => $items,
        ]]);
    }

    public function markRead(Request $request, InboxItem $item): JsonResponse
    {
        $this->ensureWorkspaceAccess($request, (int) $item->workspace_id);
        $item->forceFill(['is_read' => true])->save();
        return response()->json(['data' => $item->fresh()]);
    }

    public function threads(Request $request): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->ensureWorkspaceAccess($request, $workspaceId);

        $groups = InboxItem::query()
            ->where('workspace_id', $workspaceId)
            ->where('type', 'dm')
            ->whereNotNull('sender_id')
            ->whereNotIn('sender_id', DB::table('channel_accounts')->select('external_account_id')->whereColumn('channel_accounts.id', 'inbox_items.channel_account_id'))
            ->select('channel_account_id', 'sender_id')
            ->selectRaw('MAX(occurred_at) as last_message_at')
            ->selectRaw('COUNT(*) as message_count')
            ->selectRaw('SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END) as unread_count')
            ->groupBy('channel_account_id', 'sender_id')
            ->orderByDesc('last_message_at')
            ->paginate($data['per_page'] ?? 30);

        $threads = collect($groups->items())->map(function ($group): array {
            $accountExternalId = DB::table('channel_accounts')->where('id', $group->channel_account_id)->value('external_account_id');
            $conversationMessages = InboxItem::query()
                ->where('channel_account_id', $group->channel_account_id)
                ->where('type', 'dm')
                ->where(function ($query) use ($group, $accountExternalId) {
                    $query->where('sender_id', $group->sender_id)
                        ->orWhere(function ($outbound) use ($group, $accountExternalId) {
                            $outbound->where('sender_id', $accountExternalId)
                                ->where('context->recipient_id', $group->sender_id);
                        });
                });
            $latest = (clone $conversationMessages)
                ->with('channelAccount:id,provider,username,display_name')
                ->orderByDesc('occurred_at')
                ->first();

            return [
                'thread_id' => $group->channel_account_id.':'.$group->sender_id,
                'channel_account_id' => (int) $group->channel_account_id,
                'sender_id' => $group->sender_id,
                'sender_username' => InboxItem::where('channel_account_id', $group->channel_account_id)->where('type', 'dm')->where('sender_id', $group->sender_id)->value('sender_username'),
                'last_message_at' => $latest?->occurred_at ?? $group->last_message_at,
                'message_count' => (clone $conversationMessages)->count(),
                'unread_count' => (int) $group->unread_count,
                'latest_message' => $latest,
            ];
        });

        return response()->json([
            'data' => $threads,
            'current_page' => $groups->currentPage(),
            'last_page' => $groups->lastPage(),
            'total' => $groups->total(),
        ]);
    }

    public function threadMessages(Request $request, int $channelAccount, string $senderId): JsonResponse
    {
        $data = $request->validate([
            'workspace_id' => ['required', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $workspaceId = (int) $data['workspace_id'];
        $this->ensureWorkspaceAccess($request, $workspaceId);

        $account = DB::table('channel_accounts')
            ->where('id', $channelAccount)
            ->where('workspace_id', $workspaceId)
            ->where('provider', 'instagram')
            ->exists();
        abort_unless($account, 404);

        $messages = InboxItem::query()
            ->where('workspace_id', $workspaceId)
            ->where('channel_account_id', $channelAccount)
            ->where('type', 'dm')
            ->where(function ($query) use ($senderId, $channelAccount) {
                $query->where('sender_id', $senderId)
                    ->orWhere(function ($outbound) use ($senderId, $channelAccount) {
                        $outbound->where('sender_id', DB::table('channel_accounts')->where('id', $channelAccount)->value('external_account_id'))
                            ->where('context->direction', 'outbound')
                            ->where('context->recipient_id', $senderId);
                    });
            })
            ->orderByDesc('occurred_at')
            ->paginate($data['per_page'] ?? 50);

        return response()->json($messages);
    }


    /**
     * Comments carry the Instagram media id they were left on. Attach the synced post
     * (caption, permalink, thumbnail) so the team knows which content a comment belongs to.
     *
     * @param  \Illuminate\Support\Collection<int, InboxItem>  $items
     */
    private function attachPosts(\Illuminate\Support\Collection $items): void
    {
        $wanted = $items->filter(fn (InboxItem $item) => $item->type === 'comment' && !empty($item->context['media_id']));
        if ($wanted->isEmpty()) {
            return;
        }

        $posts = InstagramMediaMetric::query()
            ->whereIn('channel_account_id', $wanted->pluck('channel_account_id')->unique())
            ->whereIn('media_id', $wanted->map(fn (InboxItem $item) => (string) $item->context['media_id'])->unique()->values())
            ->get(['channel_account_id', 'media_id', 'caption', 'permalink', 'thumbnail_url', 'posted_at'])
            ->keyBy(fn (InstagramMediaMetric $post) => $post->channel_account_id.':'.$post->media_id);

        foreach ($wanted as $item) {
            $post = $posts->get($item->channel_account_id.':'.$item->context['media_id']);
            $item->setAttribute('post', $post ? [
                'media_id' => $post->media_id,
                'caption' => $post->caption,
                'permalink' => $post->permalink,
                'thumbnail_url' => $post->thumbnail_url,
                'posted_at' => $post->posted_at?->toIso8601String(),
            ] : null);
        }
    }
}

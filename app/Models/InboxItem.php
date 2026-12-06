<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InboxItem extends Model
{
    protected $fillable = ['workspace_id', 'channel_account_id', 'assigned_to', 'priority', 'workflow_status', 'type', 'provider_item_id', 'conversation_id', 'sender_id', 'sender_username', 'sender_name', 'body', 'context', 'raw_payload', 'status', 'is_read', 'occurred_at', 'replied_at'];

    protected function casts(): array
    {
        return ['context' => 'array', 'raw_payload' => 'array', 'is_read' => 'boolean', 'occurred_at' => 'immutable_datetime', 'replied_at' => 'immutable_datetime'];
    }

    /** Inbound comments/DMs that nobody has replied to and that still need a reply. */
    public function scopeAwaitingReply(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('status', 'unanswered')
            // "resolved" and "no_reply" (tidak perlu dibalas) both leave the backlog.
            ->where(fn ($q) => $q->whereNull('workflow_status')->orWhereNotIn('workflow_status', ['resolved', 'no_reply']))
            ->where(fn ($q) => $q->whereNull('context->direction')->orWhere('context->direction', '!=', 'outbound'));
    }

    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
    public function channelAccount(): BelongsTo { return $this->belongsTo(ChannelAccount::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
}

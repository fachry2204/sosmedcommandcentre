<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SharedReport extends Model
{
    protected $fillable = ['workspace_id', 'channel_account_id', 'created_by', 'label', 'token_hash', 'token_prefix', 'range_days', 'expires_at', 'revoked_at', 'last_viewed_at', 'view_count'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'last_viewed_at' => 'immutable_datetime'];
    }

    public function channelAccount(): BelongsTo { return $this->belongsTo(ChannelAccount::class); }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}

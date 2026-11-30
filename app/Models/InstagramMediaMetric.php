<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InstagramMediaMetric extends Model
{
    protected $fillable = [
        'workspace_id', 'channel_account_id', 'media_id', 'media_type', 'media_product_type', 'caption', 'permalink',
        'thumbnail_url', 'posted_at', 'like_count', 'comments_count', 'reach', 'views', 'saved', 'shares',
        'total_interactions', 'metrics_fetched_at',
    ];

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime', 'metrics_fetched_at' => 'immutable_datetime'];
    }

    public function channelAccount(): BelongsTo { return $this->belongsTo(ChannelAccount::class); }
}

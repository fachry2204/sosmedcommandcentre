<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class InstagramStoryMetric extends Model
{
    protected $fillable = [
        'workspace_id', 'channel_account_id', 'media_id', 'media_type', 'permalink', 'thumbnail_url', 'posted_at', 'reach', 'views',
        'replies', 'shares', 'total_interactions', 'taps_forward', 'taps_back', 'exits', 'swipe_forward', 'metrics_fetched_at',
    ];

    protected function casts(): array
    {
        return ['posted_at' => 'immutable_datetime', 'metrics_fetched_at' => 'immutable_datetime'];
    }
}

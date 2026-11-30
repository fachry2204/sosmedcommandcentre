<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InstagramAccountSnapshot extends Model
{
    protected $fillable = [
        'workspace_id', 'channel_account_id', 'snapshot_date', 'followers_count', 'follows_count', 'media_count',
        'new_followers', 'reach', 'views', 'profile_views', 'accounts_engaged', 'total_interactions', 'website_clicks', 'raw',
    ];

    protected function casts(): array
    {
        return ['snapshot_date' => 'date:Y-m-d', 'raw' => 'array'];
    }

    public function channelAccount(): BelongsTo { return $this->belongsTo(ChannelAccount::class); }
}

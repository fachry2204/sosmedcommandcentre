<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AnalyticsGoal extends Model
{
    public const METRICS = [
        'followers' => 'Total pengikut',
        'engagement_rate' => 'Engagement rate rata-rata (30 hari)',
        'posts_per_week' => 'Konten per minggu (28 hari)',
        'monthly_reach' => 'Jangkauan 30 hari',
    ];

    protected $fillable = ['workspace_id', 'channel_account_id', 'created_by', 'metric', 'target_value', 'start_value', 'start_date', 'deadline', 'note'];

    protected function casts(): array
    {
        return ['target_value' => 'float', 'start_value' => 'float', 'start_date' => 'date:Y-m-d', 'deadline' => 'date:Y-m-d'];
    }

    public function channelAccount(): BelongsTo { return $this->belongsTo(ChannelAccount::class); }
}

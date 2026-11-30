<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CompetitorSnapshot extends Model
{
    protected $fillable = [
        'competitor_id', 'snapshot_date', 'followers_count', 'follows_count', 'media_count', 'avg_likes', 'avg_comments',
        'engagement_rate', 'posts_per_week', 'recent_media',
    ];

    protected function casts(): array
    {
        return [
            'snapshot_date' => 'date:Y-m-d',
            'recent_media' => 'array',
            'avg_likes' => 'float',
            'avg_comments' => 'float',
            'engagement_rate' => 'float',
            'posts_per_week' => 'float',
        ];
    }

    public function competitor(): BelongsTo { return $this->belongsTo(Competitor::class); }
}

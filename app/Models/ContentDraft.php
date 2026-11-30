<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ContentDraft extends Model
{
    protected $fillable = ['workspace_id', 'channel_account_id', 'format', 'title', 'caption', 'media', 'status', 'scheduled_at'];
    protected function casts(): array { return ['media' => 'array', 'scheduled_at' => 'immutable_datetime']; }

    /** Store the instant in the app timezone; browsers send UTC ("...Z"). */
    public function setScheduledAtAttribute(mixed $value): void
    {
        $this->attributes['scheduled_at'] = $value === null || $value === ''
            ? null
            : \Carbon\CarbonImmutable::parse($value)->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');
    }
    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
}

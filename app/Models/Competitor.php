<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Competitor extends Model
{
    protected $fillable = ['workspace_id', 'provider', 'username', 'display_name', 'profile_picture_url', 'status', 'last_error', 'last_synced_at'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'immutable_datetime'];
    }

    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
    public function snapshots(): HasMany { return $this->hasMany(CompetitorSnapshot::class); }
    public function latestSnapshot(): HasOne { return $this->hasOne(CompetitorSnapshot::class)->latestOfMany('snapshot_date'); }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AnalyticsAlert extends Model
{
    protected $fillable = ['workspace_id', 'channel_account_id', 'type', 'severity', 'title', 'body', 'action_section', 'dedupe_key', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime'];
    }
}

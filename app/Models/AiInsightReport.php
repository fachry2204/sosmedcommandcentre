<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AiInsightReport extends Model
{
    protected $fillable = ['workspace_id', 'channel_account_id', 'user_id', 'kind', 'period_start', 'period_end', 'model', 'summary', 'usage'];

    protected function casts(): array
    {
        return ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'usage' => 'array'];
    }
}

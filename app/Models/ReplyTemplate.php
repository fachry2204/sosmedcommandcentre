<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ReplyTemplate extends Model
{
    protected $fillable = ['workspace_id', 'name', 'body'];
    public function workspace(): BelongsTo { return $this->belongsTo(Workspace::class); }
}

<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

final class ChannelAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'provider',
        'external_account_id',
        'display_name',
        'username',
        'status',
        'token_ciphertext',
        'token_expires_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'token_expires_at' => 'immutable_datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}

<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Factories\\HasFactory;
use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

final class Interaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'conversation_id',
        'provider_message_id',
        'type',
        'direction',
        'body',
        'occurred_at',
        'reply_to_external_id',
        'is_answered',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'is_answered' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}

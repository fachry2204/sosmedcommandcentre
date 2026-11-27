<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ChannelAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id', 'provider', 'external_account_id', 'display_name',
        'username', 'status', 'token_ciphertext', 'token_expires_at', 'metadata',
    ];

    protected $hidden = ['token_ciphertext'];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'token_expires_at' => 'immutable_datetime',
            'token_ciphertext' => 'encrypted',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function inboxItems(): HasMany
    {
        return $this->hasMany(InboxItem::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationMessage extends Model
{
    protected $fillable = [
        'user_id', 'fixture_id', 'kind', 'subject_id', 'line', 'dedupe_key', 'status', 'available_at',
    ];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'email_sent_at' => 'datetime',
            'push_sent_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}

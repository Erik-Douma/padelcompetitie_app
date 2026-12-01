<?php

namespace App\Models;

use App\Enums\TaskType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixtureTask extends Model
{
    protected $fillable = ['fixture_id', 'type', 'user_id', 'note', 'confirmed_version'];

    protected function casts(): array
    {
        return [
            'type' => TaskType::class,
            'confirmed_version' => 'integer',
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

    public function isStale(Fixture $fixture): bool
    {
        return $this->confirmed_version < $fixture->schedule_version;
    }
}

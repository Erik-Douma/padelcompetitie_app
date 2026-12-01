<?php

namespace App\Models;

use App\Enums\AvailabilityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Availability extends Model
{
    protected $fillable = ['fixture_id', 'user_id', 'status', 'confirmed_version'];

    protected function casts(): array
    {
        return [
            'status' => AvailabilityStatus::class,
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

    /** Antwoord gegeven vóór een datumwijziging; moet opnieuw bevestigd. */
    public function isStale(Fixture $fixture): bool
    {
        return $this->confirmed_version < $fixture->schedule_version;
    }
}

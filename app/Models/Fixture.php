<?php

namespace App\Models;

use App\Enums\TaskType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'opponent', 'starts_at', 'is_home', 'venue_club', 'venue_location', 'venue_address',
    'notes', 'gather_time', 'gather_place', 'knltb_url', 'external_id',
])]
class Fixture extends Model
{
    /** Hoe lang na aanvang een wedstrijd nog als 'vandaag bezig' geldt. */
    public const DURATION_HOURS = 3;

    /** Gelijk aan de databasedefaults, zodat een nieuw model ze direct kent. */
    protected $attributes = [
        'status' => 'scheduled',
        'schedule_version' => 1,
        'selection_confirmed_version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'is_home' => 'boolean',
            'schedule_version' => 'integer',
            'selection_confirmed_version' => 'integer',
        ];
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }

    public function selections(): HasMany
    {
        return $this->hasMany(Selection::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(FixtureTask::class);
    }

    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** Afgelopen zodra de wedstrijd waarschijnlijk is uitgespeeld. */
    public function isPast(?Carbon $now = null): bool
    {
        return $this->starts_at->copy()->addHours(self::DURATION_HOURS)->lte($now ?? now());
    }

    public function hasStarted(?Carbon $now = null): bool
    {
        return $this->starts_at->lte($now ?? now());
    }

    /** Wijzigingen door spelers zijn alleen zinvol vóór aanvang en zolang alles actief is. */
    public function isOpenForChanges(): bool
    {
        return ! $this->isCancelled() && ! $this->hasStarted() && $this->competition->isActive();
    }

    public function taskType(): TaskType
    {
        return TaskType::forHome($this->is_home);
    }

    public function homeAwayLabel(): string
    {
        return $this->is_home ? 'Thuis' : 'Uit';
    }

    public function dateLabel(): string
    {
        return $this->starts_at->translatedFormat('l j F Y');
    }

    public function shortDateLabel(): string
    {
        return $this->starts_at->translatedFormat('D j M');
    }

    public function timeLabel(): string
    {
        return $this->starts_at->format('H:i');
    }

    public function title(): string
    {
        return ($this->is_home ? 'Thuis tegen ' : 'Uit bij ').$this->opponent;
    }

    /** Vertrektijd, verzamelplek en adres; alleen bij uit verplicht. */
    public function missingPracticalInfo(): array
    {
        $missing = [];
        if (! $this->is_home) {
            if (! $this->gather_time) {
                $missing[] = 'Vertrektijd';
            }
            if (! $this->gather_place) {
                $missing[] = 'Verzamelplek';
            }
            if (! $this->venue_address) {
                $missing[] = 'Adres';
            }
        }

        return $missing;
    }

    public function mapsUrl(): ?string
    {
        $q = trim(implode(', ', array_filter([$this->venue_club, $this->venue_address])));

        return $q === '' ? null : 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($q);
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->where('starts_at', '>', now()->subHours(self::DURATION_HOURS))->orderBy('starts_at');
    }
}

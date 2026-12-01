<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'season', 'team_name', 'knltb_league_id', 'knltb_team_id', 'knltb_url'])]
class Competition extends Model
{
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public static function current(): ?self
    {
        return static::query()->where('status', 'active')->first();
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function fixtures(): HasMany
    {
        return $this->hasMany(Fixture::class)->orderBy('starts_at');
    }

    public function scopeArchived(Builder $query): void
    {
        $query->where('status', 'archived');
    }

    public function label(): string
    {
        return $this->name.' ('.$this->season.')';
    }
}

<?php

namespace App\Models;

use App\Enums\NotifyVia;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

#[Fillable(['name', 'email', 'phone', 'notify_via'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'notify_via' => NotifyVia::class,
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function isCaptain(): bool
    {
        return $this->role === Role::Captain && $this->is_active;
    }

    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '?', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    public function firstName(): string
    {
        return preg_split('/\s+/u', trim($this->name))[0] ?? $this->name;
    }

    /** Telefoonnummer geschikt voor een tel:-link. */
    public function phoneHref(): ?string
    {
        if (! $this->phone) {
            return null;
        }
        $digits = preg_replace('/[^\d+]/', '', $this->phone);

        return $digits !== '' ? 'tel:'.$digits : null;
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderByRaw("CASE WHEN role = 'captain' THEN 0 ELSE 1 END")->orderBy('name');
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(Availability::class);
    }
}

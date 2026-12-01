<?php

namespace App\Services;

use App\Models\Setting;

/** Door de aanvoerder instelbare waarden, met defaults uit config/padel.php. */
class Settings
{
    /** @return list<int> dagen vóór de wedstrijd, aflopend gesorteerd */
    public function reminderDays(): array
    {
        $raw = $this->get('reminder_days');
        $days = $raw === null ? config('padel.reminders.default_days_before') : json_decode($raw, true);
        $days = array_values(array_unique(array_map('intval', (array) $days)));
        rsort($days);

        return $days;
    }

    public function reminderTime(): string
    {
        return $this->get('reminder_time') ?? config('padel.reminders.default_send_time');
    }

    /** @param list<int> $days */
    public function setReminders(array $days, string $time): void
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        rsort($days);
        $this->put('reminder_days', json_encode($days));
        $this->put('reminder_time', $time);
    }

    private function get(string $key): ?string
    {
        return Setting::query()->find($key)?->value;
    }

    private function put(string $key, string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}

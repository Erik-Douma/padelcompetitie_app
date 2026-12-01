<?php

namespace Tests\Support;

use App\Services\Push\PushSender;

/** Vangt pushmeldingen op in plaats van ze te versturen. */
class FakePushSender implements PushSender
{
    /** @var list<array{user_id: int, payload: array}> */
    public array $sent = [];

    public bool $configured = true;

    public bool $fail = false;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function send(iterable $subscriptions, array $payload): int
    {
        if ($this->fail) {
            return 0;
        }
        $n = 0;
        foreach ($subscriptions as $sub) {
            $this->sent[] = ['user_id' => $sub->user_id, 'payload' => $payload];
            $n++;
        }

        return $n;
    }

    public function sentTo(int $userId): array
    {
        return array_values(array_filter($this->sent, fn ($s) => $s['user_id'] === $userId));
    }
}

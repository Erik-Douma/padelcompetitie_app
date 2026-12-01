<?php

namespace App\Services\Push;

use App\Models\PushSubscription;

interface PushSender
{
    /** VAPID-sleutels aanwezig? Zonder sleutels valt de verzender terug op e-mail. */
    public function isConfigured(): bool;

    /**
     * @param  iterable<PushSubscription>  $subscriptions
     * @param  array{title: string, body: string, url: string, tag?: string}  $payload
     * @return int aantal apparaten waarop de melding is afgeleverd
     */
    public function send(iterable $subscriptions, array $payload): int;
}

<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

class WebPushSender implements PushSender
{
    /** @param ClientInterface|null $client alleen voor tests; standaard Guzzle */
    public function __construct(private ?ClientInterface $client = null) {}

    public function isConfigured(): bool
    {
        return filled(config('padel.vapid.public_key')) && filled(config('padel.vapid.private_key'));
    }

    public function send(iterable $subscriptions, array $payload): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        $webPush = new WebPush(['VAPID' => [
            'subject' => config('padel.vapid.subject'),
            'publicKey' => config('padel.vapid.public_key'),
            'privateKey' => config('padel.vapid.private_key'),
        ]], [
            'TTL' => 12 * 3600,
            'urgency' => 'normal',
        ], $this->client);

        $byEndpoint = [];
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($subscriptions as $sub) {
            /** @var PushSubscription $sub */
            $byEndpoint[$sub->endpoint] = $sub;
            $webPush->queueNotification(new Subscription(
                $sub->endpoint, $sub->public_key, $sub->auth_token, $sub->content_encoding ?: 'aes128gcm',
            ), $json);
        }

        $delivered = 0;
        foreach ($webPush->flush() as $report) {
            $sub = $byEndpoint[$report->getEndpoint()] ?? null;
            if ($report->isSuccess()) {
                $delivered++;
                $sub?->forceFill(['last_success_at' => now()])->save();
            } elseif ($report->isSubscriptionExpired()) {
                // 404/410: apparaat heeft het abonnement opgezegd of het is verlopen.
                $sub?->delete();
            } else {
                Log::warning('Pushmelding mislukt', ['reason' => $report->getReason(), 'subscription' => $sub?->id]);
            }
        }

        return $delivered;
    }
}

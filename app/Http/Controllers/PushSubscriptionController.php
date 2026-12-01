<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\Push\PushSender;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PushSubscriptionController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'in:aes128gcm,aesgcm'],
        ]);

        // Hetzelfde apparaat kan eerder door een ander lid zijn gebruikt: dan verhuist het abonnement.
        PushSubscription::query()->updateOrCreate(
            ['endpoint' => $data['endpoint']],
            [
                'user_id' => $request->user()->id,
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['contentEncoding'] ?? 'aes128gcm',
                'device_label' => Str::limit($this->deviceLabel((string) $request->userAgent()), 120, ''),
            ],
        );

        return response()->json(['ok' => true, 'devices' => $request->user()->pushSubscriptions()->count()]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        $request->user()->pushSubscriptions()->where('endpoint', $data['endpoint'])->delete();

        return response()->json(['ok' => true]);
    }

    public function test(Request $request, PushSender $push)
    {
        $user = $request->user();
        $delivered = $push->send($user->pushSubscriptions()->get(), [
            'title' => config('padel.short_name').': testmelding',
            'body' => 'Pushmeldingen werken op dit apparaat.',
            'url' => route('profile.edit', absolute: false),
            'tag' => 'test',
        ]);

        return response()->json([
            'ok' => $delivered > 0,
            'message' => $delivered > 0
                ? "Testmelding verstuurd naar {$delivered} apparaat/apparaten."
                : 'Er kon geen testmelding worden afgeleverd. Schakel push opnieuw in.',
        ], $delivered > 0 ? 200 : 422);
    }

    private function deviceLabel(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Apparaat',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'browser',
        };

        return "{$os} – {$browser}";
    }
}

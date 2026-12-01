<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Services\Push\WebPushSender;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\VAPID;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/** Installeerbaarheid, mobiele weergave en pushinrichting. */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_has_fixed_identity_and_icons(): void
    {
        $json = $this->get('/manifest.webmanifest')
            ->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();

        $this->assertSame('/', $json['id']);
        $this->assertSame('Padelteam De Vliegende Bal', $json['name']);
        $this->assertSame('standalone', $json['display']);
        $this->assertSame('/', $json['scope']);
        $this->assertStringStartsWith('/', $json['start_url']);
        $this->assertSame('nl', $json['lang']);
        $this->assertNotEmpty($json['theme_color']);

        $sizes = collect($json['icons'])->map(fn ($i) => $i['sizes'].'|'.$i['purpose'])->all();
        $this->assertContains('192x192|any', $sizes);
        $this->assertContains('512x512|any', $sizes);
        $this->assertContains('512x512|maskable', $sizes);

        foreach ($json['icons'] as $icon) {
            $path = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($path);
            [$w, $h] = getimagesize($path);
            $this->assertSame($icon['sizes'], "{$w}x{$h}");
        }
        [$w, $h] = getimagesize(public_path('icons/apple-touch-icon.png'));
        $this->assertSame([180, 180], [$w, $h]);
    }

    public function test_pages_link_manifest_icons_and_mobile_meta(): void
    {
        $this->get('/inloggen')->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false)
            ->assertSee('name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"', false)
            ->assertSee('name="apple-mobile-web-app-capable" content="yes"', false)
            ->assertSee('<html lang="nl">', false);
    }

    public function test_service_worker_caches_only_static_files_and_handles_push(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('push'", $sw);
        $this->assertStringContainsString("addEventListener('notificationclick'", $sw);
        $this->assertStringContainsString("'/offline.html'", $sw);
        // Navigaties gaan via het netwerk; alleen bij geen verbinding de offlinepagina.
        $this->assertMatchesRegularExpression("/mode === 'navigate'.*fetch\\(req\\)\\.catch/s", $sw);
        preg_match('/const PRECACHE = \[(.*?)\];/s', $sw, $m);
        foreach (['/wedstrijden', '/team', '/profiel', '/beheer', '/archief'] as $private) {
            $this->assertStringNotContainsString("'{$private}", $m[1], "Privépagina {$private} mag niet in de cache.");
        }
        $offline = file_get_contents(public_path('offline.html'));
        $this->assertStringContainsString('pas worden opgeslagen', $offline);
    }

    public function test_push_permission_is_only_requested_after_tap(): void
    {
        $js = file_get_contents(public_path('js/app.js'));
        // requestPermission staat alleen in de klikhandler van de knop.
        $this->assertSame(1, substr_count($js, 'Notification.requestPermission('));
        $this->assertMatchesRegularExpression('/enableBtn\.onclick = function \(\) \{[^}]*Notification\.requestPermission\(/s', $js);
        $this->assertStringContainsString('iOS 16.4', $js);
    }

    public function test_logged_in_pages_are_not_cached(): void
    {
        $c = $this->competition();
        $this->actingAs($this->member())->get('/')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_subscriptions_support_multiple_devices_and_removal(): void
    {
        $u = $this->member();
        $this->actingAs($u);
        foreach (['a', 'b'] as $d) {
            $this->postJson('/push/abonnement', [
                'endpoint' => "https://push.example.org/{$d}", 'keys' => ['p256dh' => 'pk', 'auth' => 'at'], 'contentEncoding' => 'aes128gcm',
            ])->assertOk();
        }
        $this->assertSame(2, $u->pushSubscriptions()->count());

        // Hetzelfde apparaat opnieuw: geen dubbel abonnement.
        $this->postJson('/push/abonnement', ['endpoint' => 'https://push.example.org/a', 'keys' => ['p256dh' => 'pk2', 'auth' => 'at2']]);
        $this->assertSame(2, $u->pushSubscriptions()->count());

        $this->postJson('/push/abonnement', ['endpoint' => 'http://onveilig.example.org/x', 'keys' => ['p256dh' => 'pk', 'auth' => 'at']])
            ->assertStatus(422);

        $this->deleteJson('/push/abonnement', ['endpoint' => 'https://push.example.org/a'])->assertOk();
        $this->assertSame(1, $u->pushSubscriptions()->count());
    }

    /** Echte VAPID-ondertekening en payload-versleuteling, met een nagebootste pushdienst. */
    public function test_web_push_sender_encrypts_and_removes_expired_subscriptions(): void
    {
        $keys = VAPID::createVapidKeys();
        config(['padel.vapid.public_key' => $keys['publicKey'], 'padel.vapid.private_key' => $keys['privateKey']]);

        $u = $this->member();
        [$p256dh, $auth] = $this->browserKeys();
        $ok = PushSubscription::create(['user_id' => $u->id, 'endpoint' => 'https://push.example.org/ok', 'public_key' => $p256dh, 'auth_token' => $auth]);
        $gone = PushSubscription::create(['user_id' => $u->id, 'endpoint' => 'https://push.example.org/gone', 'public_key' => $p256dh, 'auth_token' => $auth]);

        $client = new class implements ClientInterface
        {
            public array $requests = [];

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                return new Response(str_ends_with((string) $request->getUri(), '/gone') ? 410 : 201);
            }
        };

        $delivered = (new WebPushSender($client))->send($u->pushSubscriptions()->get(), [
            'title' => 'Test', 'body' => 'Hallo', 'url' => '/wedstrijden/1', 'tag' => 'fixture-1',
        ]);

        $this->assertSame(1, $delivered);
        $this->assertCount(2, $client->requests);
        $req = $client->requests[0];
        $this->assertStringStartsWith('vapid t=', $req->getHeaderLine('Authorization'));
        $this->assertSame('aes128gcm', $req->getHeaderLine('Content-Encoding'));
        $this->assertStringNotContainsString('Hallo', (string) $req->getBody(), 'Payload moet versleuteld zijn.');

        $this->assertNotNull($ok->fresh()->last_success_at);
        $this->assertNull($gone->fresh(), 'Verlopen abonnement (410) moet zijn opgeruimd.');
    }

    public function test_push_unconfigured_explains_and_falls_back(): void
    {
        $this->push->configured = false;
        $this->actingAs($this->member())->get('/profiel')->assertOk()
            ->assertSee('data-push-configured="0"', false)
            ->assertSee('Pushmeldingen inschakelen');
    }

    /** @return array{0: string, 1: string} p256dh en auth zoals een browser ze levert */
    private function browserKeys(): array
    {
        $b64 = fn ($bin) => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($key)['ec'];
        $pad = fn ($v) => str_pad($v, 32, "\0", STR_PAD_LEFT);

        return [$b64("\x04".$pad($d['x']).$pad($d['y'])), $b64(random_bytes(16))];
    }
}

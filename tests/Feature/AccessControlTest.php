<?php

namespace Tests\Feature;

use App\Mail\AccountLinkMail;
use App\Models\User;
use App\Services\SelectionService;
use App\Support\RuleViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_see_no_team_data(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $m = $this->member(['photo_path' => 'avatars/x.jpg']);

        foreach (['/', '/wedstrijden', "/wedstrijden/{$f->id}", '/team', "/team/{$m->id}/foto", '/profiel', '/beheer', '/archief'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        // De app-schil is wel openbaar, zonder teamgegevens.
        $this->get('/manifest.webmanifest')->assertOk()->assertDontSee($m->name);
    }

    public function test_only_captain_can_open_and_use_admin(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $member = $this->member();
        $other = $this->member();
        $this->available($f, $other);

        $this->actingAs($member);
        $this->get('/beheer')->assertForbidden();
        $this->get('/beheer/leden')->assertForbidden();
        $this->post('/beheer/leden', ['name' => 'X', 'email' => 'x@example.org'])->assertForbidden();
        $this->put("/beheer/wedstrijden/{$f->id}/selectie", ['players' => [$other->id]])->assertForbidden();
        $this->post('/beheer/wedstrijden', [])->assertForbidden();
        $this->post("/beheer/competities/{$c->id}/archiveren")->assertForbidden();
        $this->put('/beheer/instellingen', ['days' => '1', 'time' => '10:00'])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.org']);
        $this->assertDatabaseCount('selections', 0);
        // Beheer staat niet in het menu van een teamlid.
        $this->get('/')->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_service_layer_also_refuses_non_captain(): void
    {
        $c = $this->competition();
        $f = $this->fixture($c);
        $member = $this->member();
        $this->available($f, $member);

        $this->expectException(RuleViolation::class);
        app(SelectionService::class)->setSelection($member, $f, [$member->id]);
    }

    public function test_captain_invites_member_who_gets_one_time_link(): void
    {
        Mail::fake();
        $captain = $this->captain();

        $this->actingAs($captain)->post('/beheer/leden', [
            'name' => 'Nieuw Lid', 'email' => 'Nieuw@Example.org', 'phone' => '06 12345678',
        ])->assertRedirect(route('admin.members.index'));

        $user = User::query()->where('email', 'nieuw@example.org')->firstOrFail();
        $this->assertNull($user->password, 'Een uitgenodigd lid heeft nog geen wachtwoord.');
        $this->assertSame('member', $user->role->value);

        Mail::assertSent(AccountLinkMail::class, fn ($mail) => $mail->hasTo('nieuw@example.org')
            && str_contains($mail->url, '/wachtwoord-instellen/'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.invited']);
    }

    public function test_deactivated_member_is_logged_out_and_cannot_login(): void
    {
        $m = $this->member();
        $m->forceFill(['is_active' => false])->save();

        $this->actingAs($m)->get('/')->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/inloggen', ['email' => $m->email, 'password' => 'wachtwoord-test'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_profile_photo_is_validated_reencoded_and_private(): void
    {
        $m = $this->member();
        $this->actingAs($m);

        $this->post('/profiel/foto', ['photo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php')])
            ->assertSessionHasErrors('photo');

        $png = UploadedFile::fake()->image('foto.png', 900, 600);
        $this->post('/profiel/foto', ['photo' => $png])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertNotNull($m->photo_path);
        $this->assertStringEndsWith('.jpg', $m->photo_path);
        $this->assertStringStartsNotWith(public_path(), storage_path('app/private/'.$m->photo_path));
        [$w, $h] = getimagesize(storage_path('app/private/'.$m->photo_path));
        $this->assertSame([400, 400], [$w, $h]);

        $this->get("/team/{$m->id}/foto")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        auth()->logout();
        $this->get("/team/{$m->id}/foto")->assertRedirect(route('login'));
        @unlink(storage_path('app/private/'.$m->photo_path));
    }

    public function test_security_headers_are_sent(): void
    {
        $this->get('/inloggen')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy');
    }
}

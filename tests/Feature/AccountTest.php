<?php

namespace Tests\Feature;

use App\Mail\AccountLinkMail;
use App\Models\User;
use App\Services\AccountTokens;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_invite_link_sets_password_once(): void
    {
        $user = User::factory()->invited()->create();
        $token = app(AccountTokens::class)->issue($user, AccountTokens::INVITE);

        $this->get("/wachtwoord-instellen/{$token}")->assertOk()->assertSee('Kies een wachtwoord');
        $this->post("/wachtwoord-instellen/{$token}", ['password' => 'kort', 'password_confirmation' => 'kort'])
            ->assertSessionHasErrors('password');

        $this->post("/wachtwoord-instellen/{$token}", ['password' => 'een-lang-wachtwoord', 'password_confirmation' => 'een-lang-wachtwoord'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('een-lang-wachtwoord', $user->fresh()->password));

        auth()->logout();
        // Eenmalig: tweede gebruik werkt niet meer.
        $this->get("/wachtwoord-instellen/{$token}")->assertSee('Deze link werkt niet meer');
        $this->post("/wachtwoord-instellen/{$token}", ['password' => 'ander-wachtwoord1', 'password_confirmation' => 'ander-wachtwoord1']);
        $this->assertTrue(Hash::check('een-lang-wachtwoord', $user->fresh()->password));
    }

    public function test_links_expire_and_only_hash_is_stored(): void
    {
        $user = User::factory()->invited()->create();
        $token = app(AccountTokens::class)->issue($user, AccountTokens::INVITE);
        $this->assertDatabaseMissing('account_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('account_tokens', ['token_hash' => hash('sha256', $token)]);

        $this->travel(config('padel.tokens.invite_hours') + 1)->hours();
        $this->get("/wachtwoord-instellen/{$token}")->assertSee('Deze link werkt niet meer');
    }

    public function test_new_invite_invalidates_older_link(): void
    {
        $user = User::factory()->invited()->create();
        $old = app(AccountTokens::class)->issue($user, AccountTokens::INVITE);
        $new = app(AccountTokens::class)->issue($user, AccountTokens::INVITE);

        $this->get("/wachtwoord-instellen/{$old}")->assertSee('Deze link werkt niet meer');
        $this->get("/wachtwoord-instellen/{$new}")->assertSee('Kies een wachtwoord');
    }

    public function test_forgot_password_does_not_reveal_accounts_and_sends_reset(): void
    {
        Mail::fake();
        $user = $this->member();

        $a = $this->post('/wachtwoord-vergeten', ['email' => 'onbekend@example.org']);
        $b = $this->post('/wachtwoord-vergeten', ['email' => $user->email]);
        $this->assertSame($a->getSession()->get('status'), $b->getSession()->get('status'));

        Mail::assertSent(AccountLinkMail::class, 1);
        Mail::assertSent(AccountLinkMail::class, fn ($m) => $m->hasTo($user->email) && $m->subjectLine === 'Nieuw wachtwoord instellen');
    }

    public function test_account_mails_ignore_notification_preference(): void
    {
        Mail::fake();
        $user = $this->member(['notify_via' => 'push']);
        $this->post('/wachtwoord-vergeten', ['email' => $user->email]);
        Mail::assertSent(AccountLinkMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_login_is_throttled(): void
    {
        $user = $this->member();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/inloggen', ['email' => $user->email, 'password' => 'fout-wachtwoord'])->assertSessionHasErrors('email');
        }
        $this->post('/inloggen', ['email' => $user->email, 'password' => 'wachtwoord-test'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_login_and_logout(): void
    {
        $user = $this->member();
        $this->post('/inloggen', ['email' => strtoupper($user->email), 'password' => 'wachtwoord-test'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->post('/uitloggen')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_create_captain_command_without_default_password(): void
    {
        Mail::fake();
        $this->artisan('padel:create-captain', ['--name' => 'Eerste Aanvoerder', '--email' => 'aanvoerder@example.org', '--phone' => '', '--link' => true])
            ->assertSuccessful();

        $captain = User::query()->where('email', 'aanvoerder@example.org')->firstOrFail();
        $this->assertTrue($captain->isCaptain());
        $this->assertNull($captain->password, 'Er mag geen standaardwachtwoord bestaan.');
        Mail::assertSent(AccountLinkMail::class);

        // Een tweede actieve aanvoerder wordt geweigerd.
        $this->artisan('padel:create-captain', ['--name' => 'Twee', '--email' => 'twee@example.org', '--phone' => '', '--link' => true])
            ->assertFailed();
    }

    public function test_database_allows_only_one_active_captain(): void
    {
        $this->captain();
        $this->expectException(QueryException::class);
        $this->captain();
    }

    public function test_captaincy_can_be_transferred(): void
    {
        $captain = $this->captain();
        $next = $this->member();
        $this->actingAs($captain)->post("/beheer/leden/{$next->id}/aanvoerder")->assertRedirect(route('home'));
        $this->assertTrue($next->fresh()->isCaptain());
        $this->assertFalse($captain->fresh()->isCaptain());
    }
}

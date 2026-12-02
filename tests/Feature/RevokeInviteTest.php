<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccountTokens;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RevokeInviteTest extends TestCase
{
    use RefreshDatabase;

    public function test_captain_can_revoke_open_invitation(): void
    {
        Mail::fake();
        $captain = $this->captain();
        $invited = User::factory()->invited()->create(['email' => 'nieuw@example.org']);
        $token = app(AccountTokens::class)->issue($invited, AccountTokens::INVITE);

        $this->actingAs($captain)->delete("/beheer/leden/{$invited->id}/uitnodiging")
            ->assertRedirect(route('admin.members.index'))
            ->assertSessionHas('status');

        $this->assertModelMissing($invited);
        $this->assertDatabaseCount('account_tokens', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.invite_revoked']);

        // De link uit de mail werkt niet meer.
        auth()->logout();
        $this->get("/wachtwoord-instellen/{$token}")->assertSee('Deze link werkt niet meer');

        // Hetzelfde adres kan later opnieuw worden uitgenodigd.
        $this->actingAs($captain)->post('/beheer/leden', ['name' => 'Nieuw', 'email' => 'nieuw@example.org'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'nieuw@example.org']);
    }

    public function test_member_cannot_revoke_invitations(): void
    {
        $this->captain();
        $member = $this->member();
        $invited = User::factory()->invited()->create();

        $this->actingAs($member)->delete("/beheer/leden/{$invited->id}/uitnodiging")->assertForbidden();
        $this->assertModelExists($invited);
    }

    public function test_activated_account_cannot_be_removed_this_way(): void
    {
        $captain = $this->captain();
        $member = $this->member();

        $this->actingAs($captain)->delete("/beheer/leden/{$member->id}/uitnodiging")->assertSessionHas('error');
        $this->assertModelExists($member);

        $this->delete("/beheer/leden/{$captain->id}/uitnodiging")->assertSessionHas('error');
        $this->assertModelExists($captain);
    }

    public function test_invited_member_with_match_history_is_kept(): void
    {
        $captain = $this->captain();
        $invited = User::factory()->invited()->create();
        $f = $this->fixture($this->competition());
        $this->available($f, $invited);

        $this->actingAs($captain)->delete("/beheer/leden/{$invited->id}/uitnodiging")->assertSessionHas('error');
        $this->assertModelExists($invited);
    }

    public function test_revoke_buttons_are_shown_only_for_open_invitations(): void
    {
        $captain = $this->captain();
        $member = $this->member();
        $invited = User::factory()->invited()->create();

        $this->actingAs($captain)->get('/beheer/leden')->assertOk()
            ->assertSee(route('admin.members.invite.revoke', $invited), false)
            ->assertDontSee(route('admin.members.invite.revoke', $member), false);

        $this->get("/beheer/leden/{$invited->id}")->assertSee('Uitnodiging intrekken')->assertDontSee('Lid deactiveren');
        $this->get("/beheer/leden/{$member->id}")->assertDontSee('Uitnodiging intrekken')->assertSee('Lid deactiveren');
    }
}

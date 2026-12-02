<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MemberController extends Controller
{
    public function __construct(private MemberService $members) {}

    public function index()
    {
        $all = User::query()->ordered()->get();

        return view('admin.members.index', [
            'active' => $all->where('is_active', true)->values(),
            'inactive' => $all->where('is_active', false)->values(),
        ]);
    }

    public function create()
    {
        return view('admin.members.form', ['member' => new User]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        try {
            $user = $this->members->invite($request->user(), $data);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return redirect()->route('admin.members.index')
                ->with('error', 'Lid toegevoegd, maar de uitnodigingsmail kon niet worden verstuurd. Controleer de SMTP-instellingen en probeer "Uitnodiging opnieuw sturen".');
        }

        return redirect()->route('admin.members.index')->with('status', "{$user->name} is uitgenodigd per e-mail.");
    }

    public function edit(User $user)
    {
        return view('admin.members.form', [
            'member' => $user,
            'candidates' => User::query()->active()->whereNotNull('password')->whereKeyNot($user->id)->get(),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $this->members->update($request->user(), $user, $this->validated($request, $user));

        return redirect()->route('admin.members.index')->with('status', 'Gegevens opgeslagen.');
    }

    public function resendInvite(Request $request, User $user)
    {
        try {
            $this->members->sendInvite($request->user(), $user);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->with('error', 'De mail kon niet worden verstuurd. Controleer de SMTP-instellingen.');
        }

        return back()->with('status', "Nieuwe uitnodiging verstuurd naar {$user->email}. Eerdere links werken niet meer.");
    }

    public function revokeInvite(Request $request, User $user)
    {
        $this->members->revokeInvite($request->user(), $user);

        return redirect()->route('admin.members.index')
            ->with('status', "De uitnodiging voor {$user->name} is ingetrokken. De link in de mail werkt niet meer.");
    }

    public function deactivate(Request $request, User $user)
    {
        $this->members->deactivate($request->user(), $user);

        return redirect()->route('admin.members.index')->with('status', "{$user->name} is gedeactiveerd. Eerdere wedstrijdgegevens blijven bewaard.");
    }

    public function reactivate(Request $request, User $user)
    {
        $this->members->reactivate($request->user(), $user);

        return back()->with('status', "{$user->name} is weer actief.");
    }

    public function transferCaptaincy(Request $request, User $user)
    {
        $this->members->transferCaptaincy($request->user(), $user);

        return redirect()->route('home')->with('status', "{$user->name} is nu aanvoerder.");
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
        ], [
            'email.unique' => 'Er bestaat al een lid met dit e-mailadres.',
            'phone.regex' => 'Vul een geldig telefoonnummer in.',
        ]);
    }
}

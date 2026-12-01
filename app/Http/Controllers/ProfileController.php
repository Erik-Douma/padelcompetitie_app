<?php

namespace App\Http\Controllers;

use App\Enums\NotifyVia;
use App\Services\Push\PushSender;
use App\Support\PhotoProcessor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit(Request $request, PushSender $push)
    {
        $user = $request->user();

        return view('profile.edit', [
            'user' => $user,
            'devices' => $user->pushSubscriptions()->latest()->get(),
            'pushConfigured' => $push->isConfigured(),
            'vapidPublicKey' => config('padel.vapid.public_key'),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
        ], ['phone.regex' => 'Vul een geldig telefoonnummer in.']);

        $request->user()->fill(['name' => trim($data['name']), 'phone' => $data['phone'] ? trim($data['phone']) : null])->save();

        return back()->with('status', 'Je profiel is bijgewerkt.');
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->password = $data['password'];
        $user->setRememberToken(Str::random(60));
        $user->save();
        $request->session()->regenerate();

        return back()->with('status', 'Je wachtwoord is gewijzigd.');
    }

    public function notifications(Request $request)
    {
        $data = $request->validate(['notify_via' => ['required', Rule::enum(NotifyVia::class)]]);
        $request->user()->forceFill(['notify_via' => $data['notify_via']])->save();

        $msg = 'Je meldingsvoorkeur is opgeslagen.';
        if (NotifyVia::from($data['notify_via'])->wantsPush() && $request->user()->pushSubscriptions()->doesntExist()) {
            $msg .= ' Schakel op je telefoon nog pushmeldingen in; tot die tijd sturen we e-mail.';
        }

        return back()->with('status', $msg);
    }

    public function photo(Request $request, PhotoProcessor $processor)
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144',
                'dimensions:min_width=64,min_height=64,max_width=4000,max_height=4000'],
        ], [
            'photo.max' => 'De foto mag maximaal 6 MB zijn.',
            'photo.dimensions' => 'De foto moet tussen 64 en 4000 pixels breed en hoog zijn.',
        ]);

        $user = $request->user();
        $path = $processor->storeAvatar($request->file('photo'));
        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $path])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('status', 'Je profielfoto is bijgewerkt.');
    }

    public function deletePhoto(Request $request)
    {
        $user = $request->user();
        if ($user->photo_path) {
            Storage::disk('local')->delete($user->photo_path);
            $user->forceFill(['photo_path' => null])->save();
        }

        return back()->with('status', 'Je profielfoto is verwijderd.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\NotificationMessage;
use App\Services\Audit;
use App\Services\Settings;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function edit(Settings $settings)
    {
        return view('admin.settings', [
            'days' => implode(', ', $settings->reminderDays()),
            'time' => $settings->reminderTime(),
        ]);
    }

    public function update(Request $request, Settings $settings, Audit $audit)
    {
        $data = $request->validate([
            'days' => ['required', 'string', 'max:40', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2}){0,4}\s*$/'],
            'time' => ['required', 'date_format:H:i'],
        ], [
            'days.regex' => 'Vul 1 tot 5 aantallen dagen in, gescheiden door komma\'s (bijv. 7, 2).',
        ]);

        $days = array_map('intval', preg_split('/\s*,\s*/', trim($data['days'])));
        if (max($days) > 30) {
            return back()->withErrors(['days' => 'Herinneringen kunnen maximaal 30 dagen vooraf.'])->withInput();
        }

        $settings->setReminders($days, $data['time']);
        $audit->log($request->user(), 'settings.reminders',
            'Herinneringen ingesteld op '.implode(', ', $settings->reminderDays()).' dagen vooraf om '.$data['time']);

        return back()->with('status', 'Herinneringsinstellingen opgeslagen.');
    }

    public function log()
    {
        return view('admin.log', ['entries' => AuditLog::query()->with('user')->latest('created_at')->paginate(50)]);
    }

    public function notifications()
    {
        return view('admin.notifications', [
            'messages' => NotificationMessage::query()->with(['user', 'fixture'])->latest('id')->paginate(50),
        ]);
    }
}

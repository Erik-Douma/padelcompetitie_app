<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\NotificationMessage;
use App\Models\User;
use App\Models\WithdrawalRequest;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('admin.dashboard', [
            'competition' => Competition::current(),
            'memberCount' => User::query()->active()->count(),
            'pendingInvites' => User::query()->active()->whereNull('password')->count(),
            'pendingWithdrawals' => WithdrawalRequest::query()->where('status', 'pending')->count(),
            'failedNotifications' => NotificationMessage::query()->where('status', 'failed')->where('updated_at', '>', now()->subDays(14))->count(),
        ]);
    }
}

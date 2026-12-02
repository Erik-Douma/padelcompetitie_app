<?php

use App\Http\Controllers\Admin\CompetitionController as AdminCompetitionController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FixtureController as AdminFixtureController;
use App\Http\Controllers\Admin\MemberController as AdminMemberController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\ArchiveController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\FixtureController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\TeamController;
use Illuminate\Support\Facades\Route;

// Openbaar: alleen app-schil, geen teamgegevens.
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/theme.css', [PwaController::class, 'theme'])->name('pwa.theme');

Route::middleware('guest')->group(function () {
    Route::get('/inloggen', [LoginController::class, 'show'])->name('login');
    Route::post('/inloggen', [LoginController::class, 'login'])->middleware('throttle:login');
    Route::get('/wachtwoord-vergeten', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('/wachtwoord-vergeten', [PasswordController::class, 'sendLink'])->middleware('throttle:password-mail')->name('password.email');
});

// Uitnodiging en herstel gebruiken dezelfde eenmalige link.
Route::get('/wachtwoord-instellen/{token}', [PasswordController::class, 'showSetup'])->name('password.setup');
Route::post('/wachtwoord-instellen/{token}', [PasswordController::class, 'setup'])->middleware('throttle:login');

Route::middleware('auth')->group(function () {
    Route::post('/uitloggen', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', HomeController::class)->name('home');
    Route::get('/installeren', [PwaController::class, 'install'])->name('pwa.install');

    Route::get('/wedstrijden', [FixtureController::class, 'index'])->name('fixtures.index');
    Route::get('/wedstrijden/{fixture}', [FixtureController::class, 'show'])->name('fixtures.show');
    Route::post('/wedstrijden/{fixture}/beschikbaarheid', [FixtureController::class, 'availability'])->name('fixtures.availability');
    Route::post('/wedstrijden/{fixture}/taak', [FixtureController::class, 'claimTask'])->name('fixtures.task.claim');
    Route::delete('/wedstrijden/{fixture}/taak', [FixtureController::class, 'releaseTask'])->name('fixtures.task.release');
    Route::post('/wedstrijden/{fixture}/afmelding', [FixtureController::class, 'requestWithdrawal'])->name('fixtures.withdrawal.request');
    Route::delete('/wedstrijden/{fixture}/afmelding', [FixtureController::class, 'cancelWithdrawal'])->name('fixtures.withdrawal.cancel');

    Route::get('/archief', [ArchiveController::class, 'index'])->name('archive.index');
    Route::get('/archief/{competition}', [ArchiveController::class, 'show'])->name('archive.show');

    Route::get('/team', [TeamController::class, 'index'])->name('team.index');
    Route::get('/team/{user}/foto', [TeamController::class, 'photo'])->name('team.photo');

    Route::get('/profiel', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profiel', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profiel/wachtwoord', [ProfileController::class, 'password'])->name('profile.password');
    Route::put('/profiel/meldingen', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::post('/profiel/foto', [ProfileController::class, 'photo'])->middleware('throttle:uploads')->name('profile.photo');
    Route::delete('/profiel/foto', [ProfileController::class, 'deletePhoto'])->name('profile.photo.delete');

    Route::post('/push/abonnement', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('/push/abonnement', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    Route::post('/push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:uploads')->name('push.test');

    Route::middleware('captain')->prefix('beheer')->name('admin.')->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::get('/leden', [AdminMemberController::class, 'index'])->name('members.index');
        Route::get('/leden/nieuw', [AdminMemberController::class, 'create'])->name('members.create');
        Route::post('/leden', [AdminMemberController::class, 'store'])->name('members.store');
        Route::get('/leden/{user}', [AdminMemberController::class, 'edit'])->name('members.edit');
        Route::put('/leden/{user}', [AdminMemberController::class, 'update'])->name('members.update');
        Route::post('/leden/{user}/uitnodiging', [AdminMemberController::class, 'resendInvite'])->name('members.invite');
        Route::delete('/leden/{user}/uitnodiging', [AdminMemberController::class, 'revokeInvite'])->name('members.invite.revoke');
        Route::post('/leden/{user}/deactiveren', [AdminMemberController::class, 'deactivate'])->name('members.deactivate');
        Route::post('/leden/{user}/activeren', [AdminMemberController::class, 'reactivate'])->name('members.reactivate');
        Route::post('/leden/{user}/aanvoerder', [AdminMemberController::class, 'transferCaptaincy'])->name('members.captain');

        Route::get('/competities', [AdminCompetitionController::class, 'index'])->name('competitions.index');
        Route::get('/competities/nieuw', [AdminCompetitionController::class, 'create'])->name('competitions.create');
        Route::post('/competities', [AdminCompetitionController::class, 'store'])->name('competitions.store');
        Route::get('/competities/{competition}', [AdminCompetitionController::class, 'edit'])->name('competitions.edit');
        Route::put('/competities/{competition}', [AdminCompetitionController::class, 'update'])->name('competitions.update');
        Route::post('/competities/{competition}/archiveren', [AdminCompetitionController::class, 'archive'])->name('competitions.archive');
        Route::post('/competities/{competition}/activeren', [AdminCompetitionController::class, 'activate'])->name('competitions.activate');

        Route::get('/wedstrijden/nieuw', [AdminFixtureController::class, 'create'])->name('fixtures.create');
        Route::post('/wedstrijden', [AdminFixtureController::class, 'store'])->name('fixtures.store');
        Route::get('/wedstrijden/{fixture}', [AdminFixtureController::class, 'edit'])->name('fixtures.edit');
        Route::put('/wedstrijden/{fixture}', [AdminFixtureController::class, 'update'])->name('fixtures.update');
        Route::post('/wedstrijden/{fixture}/afgelasten', [AdminFixtureController::class, 'cancel'])->name('fixtures.cancel');
        Route::post('/wedstrijden/{fixture}/herstellen', [AdminFixtureController::class, 'reinstate'])->name('fixtures.reinstate');
        Route::put('/wedstrijden/{fixture}/selectie', [AdminFixtureController::class, 'selection'])->name('fixtures.selection');
        Route::post('/wedstrijden/{fixture}/selectie/bevestigen', [AdminFixtureController::class, 'confirmSelection'])->name('fixtures.selection.confirm');
        Route::post('/wedstrijden/{fixture}/afmelden/{user}', [AdminFixtureController::class, 'withdrawDirect'])->name('fixtures.withdraw');
        Route::post('/afmeldingen/{withdrawal}/verwerken', [AdminFixtureController::class, 'processWithdrawal'])->name('withdrawals.process');
        Route::post('/afmeldingen/{withdrawal}/afwijzen', [AdminFixtureController::class, 'rejectWithdrawal'])->name('withdrawals.reject');

        Route::get('/instellingen', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/instellingen', [AdminSettingsController::class, 'update'])->name('settings.update');
        Route::get('/logboek', [AdminSettingsController::class, 'log'])->name('log');
        Route::get('/meldingen', [AdminSettingsController::class, 'notifications'])->name('notifications');
    });
});

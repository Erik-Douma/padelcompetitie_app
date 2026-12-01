<?php

namespace App\Providers;

use App\Models\Competition;
use App\Models\WithdrawalRequest;
use App\Services\Push\PushSender;
use App\Services\Push\WebPushSender;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Time-outs zodat een trage pushdienst de geplande taak niet ophoudt.
        $this->app->singleton(PushSender::class, fn () => new WebPushSender(
            new HttpClient(['timeout' => 10, 'connect_timeout' => 5]),
        ));
    }

    public function boot(): void
    {
        Carbon::setLocale('nl');
        Route::model('withdrawal', WithdrawalRequest::class);
        // Toewijzing aan een niet-fillable veld wordt buiten productie een fout i.p.v. stil genegeerd.
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        if (Str::startsWith(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(10));

        // Misbruik van inlog- en herstelformulieren beperken.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
        RateLimiter::for('password-mail', fn (Request $request) => [
            Limit::perHour(3)->by(Str::lower((string) $request->input('email'))),
            Limit::perHour(10)->by($request->ip()),
        ]);
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));

        View::composer('layouts.app', function ($view) {
            $view->with('activeCompetition', Competition::current());
        });
    }
}

<?php

namespace App\Providers;

use App\Domain\Finance\Services\SunatExchangeRateService;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            $hasRateAlert = false;
            $rateAlertSummary = null;

            /** @var User|null $user */
            $user = Auth::user();

            if ($user && $user->hasRole('admin')) {
                try {
                    $proposal = app(SunatExchangeRateService::class)->fetchLiveProposal(false);
                    $usdDiff = $proposal['USD']['has_diff'] ?? false;
                    $eurDiff = $proposal['EUR']['has_diff'] ?? false;

                    if ($usdDiff || $eurDiff) {
                        $hasRateAlert = true;
                        $rateAlertSummary = [
                            'usd_buy'  => $proposal['USD']['proposed_buy'],
                            'usd_sell' => $proposal['USD']['proposed_sell'],
                            'eur_buy'  => $proposal['EUR']['proposed_buy'],
                            'eur_sell' => $proposal['EUR']['proposed_sell'],
                            'provider' => $proposal['provider_name'],
                        ];
                    }
                } catch (\Throwable $e) {
                    // Silencioso si aún no existe tabla migrada
                }
            }

            $view->with([
                'hasRateAlert'     => $hasRateAlert,
                'rateAlertSummary' => $rateAlertSummary,
            ]);
        });
    }
}
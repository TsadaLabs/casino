<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Services\MailSenderSettingsService;
use App\Services\TermiiSmsSender;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, TermiiSmsSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        app(MailSenderSettingsService::class)->applyRuntimeMailFromConfig();
    }
}

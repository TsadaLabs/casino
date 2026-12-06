<?php

use App\Jobs\SyncGamingDbxCatalogJob;
use App\Models\CatalogSyncRun;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\User;
use App\Services\ExchangeRateService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;

Artisan::command('admin:create {email}', function () {
    $email = strtolower(trim($this->argument('email')));

    if (Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->fails()) {
        $this->error('Enter a valid email address.');

        return 1;
    }

    if (User::query()->where('email', $email)->exists()) {
        $this->error('An account already uses this email address.');

        return 1;
    }

    $password = $this->secret('Password', false);

    if (! is_string($password) || strlen($password) > 72 || str_contains($password, chr(0))
        || Validator::make(['password' => $password], ['password' => 'required|string|min:12'])->fails()) {
        $this->error('Use a password of at least 12 characters and at most 72 bytes.');

        return 1;
    }

    if ($password !== $this->secret('Confirm password', false)) {
        $this->error('The passwords do not match.');

        return 1;
    }

    $user = User::query()->createOrFirst(['email' => $email], [
        'password' => $password,
        'role' => 'admin',
        'email_verified_at' => now(),
    ]);

    if (! $user->wasRecentlyCreated) {
        $this->error('An account already uses this email address.');

        return 1;
    }

    $this->info('Administrator created.');

    return 0;
})->purpose('Create an administrator with a password entered interactively');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('exchange-rates:sync', function (ExchangeRateService $service) {
    $stats = $service->syncFromBinance();

    $this->info(sprintf(
        'Exchange rates synced. symbols_seen=%d, rows_inserted=%d, fetched_at=%s',
        $stats['symbols_seen'],
        $stats['rows_inserted'],
        $stats['fetched_at'],
    ));
})->purpose('Sync currency exchange rates from Binance')->hourly();

Artisan::command('gamingdbx:sync {--mode=incremental}', function () {
    $mode = (string) $this->option('mode');

    if (! in_array($mode, [CatalogSyncRun::MODE_FULL, CatalogSyncRun::MODE_INCREMENTAL], true)) {
        $this->error('Mode must be full or incremental.');

        return 1;
    }

    $provider = Provider::query()
        ->where('slug', 'gamingdbx')
        ->where('is_active', true)
        ->first();

    if (! $provider || ! ProviderCredential::query()->where('provider_id', $provider->id)->where('name', 'api_key')->exists()) {
        $this->warn('GamingDBX provider is disabled or its API key is not configured.');

        return 0;
    }

    if (CatalogSyncRun::query()->where('provider_id', $provider->id)->whereIn('status', CatalogSyncRun::activeStatuses())->exists()) {
        $this->info('A GamingDBX sync run is already active.');

        return 0;
    }

    if ($mode === CatalogSyncRun::MODE_INCREMENTAL) {
        $hasCursor = CatalogSyncRun::query()
            ->where('provider_id', $provider->id)
            ->where('status', CatalogSyncRun::STATUS_COMPLETED)
            ->whereNotNull('committed_cursor')
            ->exists();

        if (! $hasCursor) {
            $this->warn('Run a full GamingDBX sync before incremental synchronization.');

            return 0;
        }
    }

    $run = CatalogSyncRun::query()->create([
        'provider_id' => $provider->id,
        'status' => CatalogSyncRun::STATUS_QUEUED,
        'mode' => $mode,
        'per_page' => 250,
        'heartbeat_at' => now(),
    ]);

    SyncGamingDbxCatalogJob::dispatch($run->id);
    $this->info("GamingDBX sync run {$run->id} queued.");

    return 0;
})->purpose('Synchronize the GamingDBX catalog')->hourly()->withoutOverlapping();

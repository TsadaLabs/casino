<?php

namespace App\Console\Commands;

use App\Models\Bet;
use App\Models\DepositRequest;
use App\Models\Payment;
use App\Models\Provider;
use App\Models\SlotegratorTransaction;
use App\Models\User;
use App\Models\WalletAddress;
use App\Models\WebhookInboxEvent;
use App\Models\WithdrawalRequest;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;

class ProbeUpdate extends Command
{
    protected $signature = 'updates:probe {--schema : Only inspect migration files}';

    protected $description = 'Report deployment readiness to the local updater without printing customer data';

    public function handle(Migrator $migrator): int
    {
        $files = $migrator->getMigrationFiles([...$migrator->paths(), database_path('migrations'), database_path('settings')]);
        $pending = array_diff(array_keys($files), $migrator->getRepository()->getRan());
        $report = [
            'version' => config('updates.version'),
            'pending' => count($pending),
            'demo' => (bool) config('app.demo_mode_enabled'),
        ];

        if (! $this->option('schema')) {
            $id = @file_get_contents(config('updates.directory').'/owner');
            $report['owner'] = $id !== false && ctype_digit(trim($id))
                ? User::whereKey((int) $id)->where('role', 'admin')->whereNotNull('email_verified_at')->value('id')
                : null;
            DB::connection('slotegrator')->select('select 1');
            $report['providers'] = Provider::whereIn('type', [Provider::TYPE_GAME, Provider::TYPE_PAYMENT])
                ->where('is_active', true)->exists() || WalletAddress::query()->exists();
            $report['bytes'] = collect(['pgsql', 'slotegrator'])->sum(
                fn ($name) => (int) DB::connection($name)->selectOne('select pg_database_size(current_database()) as bytes')->bytes
            );
            $report['busy'] = DB::table('jobs')->exists()
                || Bet::where('is_closed', false)->exists()
                || Payment::whereIn('status', [Payment::STATUS_PENDING, Payment::STATUS_PROCESSING])->exists()
                || DepositRequest::where('status', DepositRequest::STATUS_PROCESSING)->exists()
                || WithdrawalRequest::whereIn('status', [
                    WithdrawalRequest::STATUS_APPROVED_AUTO,
                    WithdrawalRequest::STATUS_APPROVED_MANUAL,
                    WithdrawalRequest::STATUS_PROCESSING,
                ])->exists()
                || WebhookInboxEvent::whereIn('status', [
                    WebhookInboxEvent::STATUS_PENDING, WebhookInboxEvent::STATUS_PROCESSING,
                ])->exists()
                || SlotegratorTransaction::whereIn('status', [
                    SlotegratorTransaction::STATUS_RECEIVED,
                    SlotegratorTransaction::STATUS_PROCESSING,
                    SlotegratorTransaction::STATUS_PENDING_RESOLUTION,
                ])->exists();
        }

        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}

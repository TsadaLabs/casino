<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bets', function (Blueprint $table): void {
            $table->foreignId('provider_id')->nullable()->after('provider')->constrained('providers')->nullOnDelete();
            $table->foreignId('currency_id')->nullable()->after('currency_code')->constrained('currencies')->nullOnDelete();
            $table->foreignId('game_id')->nullable()->after('game_uuid')->constrained('games')->nullOnDelete();
        });

        $providerIdBySlug = DB::table('providers')
            ->pluck('id', 'slug')
            ->mapWithKeys(static fn ($id, $slug): array => [(string) $slug => (int) $id])
            ->all();

        $currencyIdByCode = DB::table('currencies')
            ->pluck('id', 'code')
            ->mapWithKeys(static fn ($id, $code): array => [strtoupper((string) $code) => (int) $id])
            ->all();

        $gameIdByUuid = [];
        if (Schema::connection('slotegrator')->hasTable('slotegrator_games')) {
            $gameIdByUuid = DB::connection('slotegrator')
                ->table('slotegrator_games')
                ->whereNotNull('game_id')
                ->pluck('game_id', 'uuid')
                ->mapWithKeys(static fn ($gameId, $uuid): array => [(string) $uuid => (int) $gameId])
                ->all();
        }

        DB::table('bets')
            ->select(['id', 'provider', 'currency_code', 'game_uuid'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($providerIdBySlug, $currencyIdByCode, $gameIdByUuid): void {
                foreach ($rows as $row) {
                    $provider = (string) ($row->provider ?? '');
                    $currencyCode = strtoupper((string) ($row->currency_code ?? ''));
                    $gameUuid = isset($row->game_uuid) ? (string) $row->game_uuid : '';

                    DB::table('bets')
                        ->where('id', (int) $row->id)
                        ->update([
                            'provider_id' => $providerIdBySlug[$provider] ?? null,
                            'currency_id' => $currencyIdByCode[$currencyCode] ?? null,
                            'game_id' => $gameUuid !== '' ? ($gameIdByUuid[$gameUuid] ?? null) : null,
                        ]);
                }
            });

        $missingProviderIds = (int) DB::table('bets')->whereNull('provider_id')->count();
        if ($missingProviderIds > 0) {
            throw new RuntimeException('Cannot complete bets refactor: unresolved provider_id values found.');
        }

        $missingCurrencyIds = (int) DB::table('bets')->whereNull('currency_id')->count();
        if ($missingCurrencyIds > 0) {
            throw new RuntimeException('Cannot complete bets refactor: unresolved currency_id values found.');
        }

        DB::statement('ALTER TABLE bets ALTER COLUMN provider_id SET NOT NULL');
        DB::statement('ALTER TABLE bets ALTER COLUMN currency_id SET NOT NULL');

        DB::statement('ALTER TABLE bets DROP CONSTRAINT IF EXISTS bets_provider_aggregation_key_unique');
        DB::statement('DROP INDEX IF EXISTS bets_provider_aggregation_key_unique');
        DB::statement('DROP INDEX IF EXISTS bets_provider_status_last_tx_idx');
        DB::statement('DROP INDEX IF EXISTS bets_provider_closed_last_tx_idx');
        DB::statement('DROP INDEX IF EXISTS bets_provider_index');
        DB::statement('DROP INDEX IF EXISTS bets_currency_code_index');
        DB::statement('DROP INDEX IF EXISTS bets_game_uuid_index');

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn(['provider', 'currency_code', 'game_uuid']);
        });

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropColumn([
                'has_unknown_transaction_types',
                'first_slotegrator_transaction_id',
                'last_slotegrator_transaction_id',
                'first_provider_transaction_ref',
                'last_provider_transaction_ref',
            ]);
        });

        DB::statement('ALTER TABLE bets ADD CONSTRAINT bets_provider_id_aggregation_key_unique UNIQUE (provider_id, aggregation_key)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_id_status_last_tx_idx ON bets (provider_id, status, last_transaction_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_id_closed_last_tx_idx ON bets (provider_id, is_closed, last_transaction_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_id_index ON bets (provider_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_currency_id_index ON bets (currency_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_game_id_index ON bets (game_id)');
    }

    public function down(): void
    {
        Schema::table('bets', function (Blueprint $table): void {
            $table->string('provider', 64)->nullable()->after('id');
            $table->string('currency_code', 16)->nullable()->after('player_id');
            $table->string('game_uuid', 191)->nullable()->after('currency_code');
            $table->boolean('has_unknown_transaction_types')->default(false)->after('has_final_flag');
            $table->unsignedBigInteger('first_slotegrator_transaction_id')->nullable()->after('closed_at');
            $table->unsignedBigInteger('last_slotegrator_transaction_id')->nullable()->after('first_slotegrator_transaction_id');
            $table->string('first_provider_transaction_ref', 191)->nullable()->after('last_slotegrator_transaction_id');
            $table->string('last_provider_transaction_ref', 191)->nullable()->after('first_provider_transaction_ref');
        });

        $providerSlugById = DB::table('providers')
            ->pluck('slug', 'id')
            ->mapWithKeys(static fn ($slug, $id): array => [(int) $id => (string) $slug])
            ->all();

        $currencyCodeById = DB::table('currencies')
            ->pluck('code', 'id')
            ->mapWithKeys(static fn ($code, $id): array => [(int) $id => strtoupper((string) $code)])
            ->all();

        $gameUuidById = [];
        if (Schema::connection('slotegrator')->hasTable('slotegrator_games')) {
            $gameUuidById = DB::connection('slotegrator')
                ->table('slotegrator_games')
                ->whereNotNull('game_id')
                ->whereNotNull('uuid')
                ->orderBy('id')
                ->pluck('uuid', 'game_id')
                ->mapWithKeys(static fn ($uuid, $gameId): array => [(int) $gameId => (string) $uuid])
                ->all();
        }

        DB::table('bets')
            ->select(['id', 'provider_id', 'currency_id', 'game_id'])
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($providerSlugById, $currencyCodeById, $gameUuidById): void {
                foreach ($rows as $row) {
                    $providerId = isset($row->provider_id) ? (int) $row->provider_id : 0;
                    $currencyId = isset($row->currency_id) ? (int) $row->currency_id : 0;
                    $gameId = isset($row->game_id) ? (int) $row->game_id : 0;

                    DB::table('bets')
                        ->where('id', (int) $row->id)
                        ->update([
                            'provider' => $providerSlugById[$providerId] ?? null,
                            'currency_code' => $currencyCodeById[$currencyId] ?? null,
                            'game_uuid' => $gameId > 0 ? ($gameUuidById[$gameId] ?? null) : null,
                        ]);
                }
            });

        $missingProviders = (int) DB::table('bets')->whereNull('provider')->count();
        if ($missingProviders > 0) {
            throw new RuntimeException('Cannot rollback bets refactor: unresolved provider values found.');
        }

        $missingCurrencies = (int) DB::table('bets')->whereNull('currency_code')->count();
        if ($missingCurrencies > 0) {
            throw new RuntimeException('Cannot rollback bets refactor: unresolved currency_code values found.');
        }

        DB::statement('ALTER TABLE bets ALTER COLUMN provider SET NOT NULL');
        DB::statement('ALTER TABLE bets ALTER COLUMN currency_code SET NOT NULL');

        DB::statement('ALTER TABLE bets DROP CONSTRAINT IF EXISTS bets_provider_id_aggregation_key_unique');
        DB::statement('DROP INDEX IF EXISTS bets_provider_id_aggregation_key_unique');
        DB::statement('DROP INDEX IF EXISTS bets_provider_id_status_last_tx_idx');
        DB::statement('DROP INDEX IF EXISTS bets_provider_id_closed_last_tx_idx');
        DB::statement('DROP INDEX IF EXISTS bets_provider_id_index');
        DB::statement('DROP INDEX IF EXISTS bets_currency_id_index');
        DB::statement('DROP INDEX IF EXISTS bets_game_id_index');

        Schema::table('bets', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('provider_id');
            $table->dropConstrainedForeignId('currency_id');
            $table->dropConstrainedForeignId('game_id');
        });

        DB::statement('ALTER TABLE bets ADD CONSTRAINT bets_provider_aggregation_key_unique UNIQUE (provider, aggregation_key)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_status_last_tx_idx ON bets (provider, status, last_transaction_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_closed_last_tx_idx ON bets (provider, is_closed, last_transaction_at)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_provider_index ON bets (provider)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_currency_code_index ON bets (currency_code)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_game_uuid_index ON bets (game_uuid)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_first_slotegrator_transaction_id_index ON bets (first_slotegrator_transaction_id)');
        DB::statement('CREATE INDEX IF NOT EXISTS bets_last_slotegrator_transaction_id_index ON bets (last_slotegrator_transaction_id)');
    }
};

<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use App\Models\Base\Tenant;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\DatabaseMigrationRepository;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Class MigrateAllTenants
 *
 * This command runs migrations for both the common base schema and all tenant-specific schemas.
 * Supports options for force-running in production, fresh wiping of schema tables, and optional seeding.
 *
 * Usage:
 * - php artisan tenants:migrate
 * - php artisan tenants:migrate --fresh
 * - php artisan tenants:migrate --seed
 * - php artisan tenants:migrate --force
 */
class MigrateAllTenants extends Command
{
    use DBTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:migrate 
                        {--fresh : Drop and re-run all tables} 
                        {--seed : Seed after migration} 
                        {--force : Force run in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run migrations for common and all tenant schemas';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->warn("You're in production. Use --force to continue.");

            return;
        }

        // Migrate common first
        // $this->migrateSchema('common', 'database/migrations/common', 'BaseTenantsSeeder');

        // Then migrate all tenant schemas
        $this->migrateTenantSchemas();

        $this->info('Migration completed for common and all tenant schemas.');
    }

    /**
     * Migrate a specific schema with optional seeding and "fresh" reset.
     *
     * @param  string  $schema  The schema/database name (e.g., "base_client", "tenant_x")
     * @param  string  $migrationPath  The path to the migration files
     * @param  string|null  $seederClass  Optional seeder class name
     * @return void
     */
    /**
     * Migrate a specific schema with optional seeding and "fresh" reset.
     *
     * @param  string  $schema  The schema/database name (e.g., "base_client", "tenant_x")
     * @param  string  $migrationPath  The path to the migration files
     * @param  string|null  $seederClass  Optional seeder class name
     * @return void
     */
    private function migrateSchema($schema, $migrationPath, $seederClass = null)
    {
        $this->info("Migrating {$schema} schema");
        if (! preg_match('/^[a-zA-Z0-9_]+$/', $schema)) {
            throw new InvalidArgumentException('Invalid schema name format');
        }
        // Switch to the schema
        $this->changeDB($schema);

        // Display tables in the schema
        $tables = DB::select('SELECT table_name FROM information_schema.tables WHERE table_schema = ?', [$schema]);
        $tableData = collect($tables)
            ->map(function ($table) {
                return [$table->table_name];
            })
            ->toArray();

        $this->info("Tables in {$schema} schema:");
        $this->table(['Table Name'], $tableData);

        // Check if the migrations table exists in the schema
        $migrationsTableExists = DB::select(
            "
        SELECT EXISTS (
            SELECT FROM information_schema.tables 
            WHERE table_schema = ?
            AND table_name = 'migrations'
        )
    ",
            [$schema],
        )[0]->exists;

        if (! $migrationsTableExists) {
            $this->info("Creating migrations table in {$schema} schema");
            DB::statement("
            CREATE TABLE \"{$schema}\".migrations (
                id SERIAL PRIMARY KEY,
                migration VARCHAR(255) NOT NULL,
                batch INTEGER NOT NULL
            )
        ");
        } else {
            $this->info("Migrations table already exists in {$schema} schema");
        }

        if ($this->option('fresh')) {
            $this->info("Dropping all tables in {$schema} schema");
            $tables = DB::select('SELECT tablename FROM pg_tables WHERE schemaname = ?', [$schema]);
            foreach ($tables as $table) {
                if ($table->tablename !== 'migrations') {
                    DB::statement("DROP TABLE IF EXISTS \"{$schema}\".\"{$table->tablename}\" CASCADE");
                }
            }
            DB::table('migrations')->truncate();
        }

        // Create a custom migrator
        $repository = new DatabaseMigrationRepository(app('db'), 'migrations');
        // Explicitly set the connection source to ensure it checks the correct migrations table
        $repository->setSource('tenant_'.$schema);

        $migrator = new Migrator($repository, app('db'), app('files'));

        // Run the migrations
        $this->info("Running migrations for {$schema} schema");
        try {
            $migrator->run([$migrationPath]);
        } catch (Exception $e) {
            $this->error("Migration failed for {$schema}: ".$e->getMessage());
            throw $e;
        }

        if ($this->option('seed') && $seederClass) {
            $this->info("Seeding {$schema} schema");
            Artisan::call('db:seed', [
                '--class' => $seederClass,
                '--force' => $this->option('force'),
            ]);
            $this->info(Artisan::output());
        }

        $this->info("Migration completed for {$schema} schema");

        // Display final table list
        $tables = DB::select('SELECT table_name FROM information_schema.tables WHERE table_schema = ?', [$schema]);
        $tableData = collect($tables)
            ->map(function ($table) {
                return [$table->table_name];
            })
            ->toArray();

        $this->info("Final tables in {$schema} schema:");
        $this->table(['Table Name'], $tableData);
    }

    /**
     * Migrate all tenant schemas including base client schema.
     *
     * @return void
     */
    private function migrateTenantSchemas()
    {
        $this->migrateSchema('base_client', database_path('migrations/tenant'), 'BaseTenantDatabaseSeeder');
        $tenants = Tenant::all();

        foreach ($tenants as $tenant) {
            $this->migrateSchema($tenant->database, database_path('migrations/tenant'), 'BaseTenantDatabaseSeeder');
        }
        $this->changeDB('common');
    }
}

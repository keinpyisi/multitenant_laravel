<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Class one_CreateBaseTenantSchema
 *
 * This command creates the "common" schema (used as a base for tenants),
 * runs the corresponding base migrations, and optionally seeds the database.
 *
 * Usage:
 * - php artisan tenant:create-base-schema
 * - php artisan tenant:create-base-schema --fresh
 * - php artisan tenant:create-base-schema --seed
 * - php artisan tenant:create-base-schema --force
 */
class one_CreateBaseTenantSchema extends Command
{
    use DBTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:create-base-schema 
                          {--fresh : Drop and re-run all migrations} 
                          {--seed : Seed the database after migration} 
                          {--force : Force the operation in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create base tenant schema and run migrations';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        if (App::isProduction() && ! $this->option('force')) {
            $this->warn('You are in a production environment.');
            $this->warn('Use --force to run this command.');

            return;
        }
        $this->info('Setting up base tenant schema...');

        try {
            // Create the common schema if it doesn't exist
            $this->createSchema('common');

            // Set the search path to use the common schema
            $this->setSearchPath('common');

            // Run migrations
            $this->runMigrations();

            // Optionally seed the database
            if ($this->option('seed')) {
                $this->runSeeder();
            }

            $this->info('Base tenant schema setup completed successfully.');
        } catch (\Exception $e) {
            $this->error('Error during setup: '.$e->getMessage());
        }
    }

    /**
     * Create the specified schema if it does not exist.
     *
     * @param  string  $name  The name of the schema to create.
     */
    private function createSchema(string $name, string $connection = 'tenant_common'): void
    {
        $this->info("Checking if schema '$name' exists...");

        // Use the right connection explicitly (optional but safer in multi-tenant setups)
        $conn = DB::connection($connection);

        // Existence check: values can be bound (OK)
        $exists = $conn->select('SELECT 1 FROM information_schema.schemata WHERE schema_name = ?', [$name]);

        if (empty($exists)) {
            $this->info("Schema '$name' does not exist. Creating...");

            // Validate identifier to prevent injection via object names
            if (! preg_match('/^[a-z_][a-z0-9_]*$/i', $name)) {
                throw new InvalidArgumentException("Invalid schema name: {$name}");
            }

            // Quote as an identifier: double quotes, with internal " escaped
            $quoted = '"'.str_replace('"', '""', $name).'"';

            // DDL must be inline (identifiers cannot be bound)
            $conn->statement("CREATE SCHEMA IF NOT EXISTS {$quoted}");

            $this->info("Schema '$name' created successfully.");
        } else {
            $this->info("Schema '$name' already exists.");
        }
    }

    /**
     * Set the PostgreSQL search path to the given schema.
     *
     * @param  string  $schema  The schema to set as the current search path.
     * @return void
     */
    private function setSearchPath($schema)
    {
        $this->info("Setting search path to schema '$schema'...");
        $this->changeDB($schema);
        $this->info("Search path set to schema '$schema'.");
    }

    /**
     * Run base migrations for the schema.
     *
     * @return void
     */
    private function runMigrations()
    {
        $this->info('Running migrations...');

        $params = [
            '--path' => 'database/migrations/base',
            '--force' => $this->option('force'),
        ];

        if ($this->option('fresh')) {
            $this->info("Running 'migrate:fresh'...");
            Artisan::call('migrate:fresh', $params);
        } else {
            $this->info("Running 'migrate'...");
            Artisan::call('migrate', $params);
        }

        $this->info(Artisan::output());
    }

    /**
     * Run the base tenant database seeder.
     *
     * @return void
     */
    private function runSeeder()
    {
        $this->info('Running database seeder...');
        Artisan::call('db:seed', [
            '--class' => 'BaseTenantDatabaseSeeder',
            '--force' => $this->option('force'),
        ]);
        $this->info(Artisan::output());
    }
}

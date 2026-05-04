<?php

namespace App\Console\Commands\System;

use App\Http\Traits\DBTraits;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Class two_SetupBaseClient
 *
 * This command creates the `base_client` schema, runs migrations, and optionally seeds the database.
 * It is intended to initialize the shared schema used for base client-level operations.
 *
 * Usage:
 * - php artisan setup:base-client
 * - php artisan setup:base-client --fresh
 * - php artisan setup:base-client --seed
 * - php artisan setup:base-client --force
 */
class two_SetupBaseClient extends Command
{
    use DBTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'setup:base-client 
                          {--fresh : Drop and re-run all tables} 
                          {--seed : Seed after migration} 
                          {--force : Force operation in production}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Set up the base_client schema';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        if (App::isProduction() && ! $this->option('force')) {
            $this->warn('You are in a production environment.');
            $this->warn('Use --force to execute this command.');

            return;
        }
        $this->info('Setting up base_client schema...');

        try {
            // Create the base_client schema if it doesn't exist
            $this->createSchema('base_client');

            // Set the search path to use the base_client schema
            $this->setSearchPath('base_client');

            // Run migrations
            $this->runMigrations();

            // Optionally seed the database
            if ($this->option('seed')) {
                $this->runSeeder();
            }

            $this->info('base_client schema setup completed successfully.');
        } catch (\Exception $e) {
            $this->error('Error during setup: '.$e->getMessage());
        }
    }

    /**
     * Create the schema if it does not already exist.
     *
     * @param  string  $name  Schema name (e.g., "base_client")
     */
    private function createSchema(string $name, string $connection = 'tenant_common'): void
    {
        $this->info("Checking if schema '$name' exists...");

        $conn = DB::connection($connection);

        // Existence check: values can be bound (this is OK)
        $exists = $conn->select('SELECT 1 FROM information_schema.schemata WHERE schema_name = ? LIMIT 1', [$name]);

        if (! empty($exists)) {
            $this->info("Schema '$name' already exists.");

            return;
        }

        $this->info("Schema '$name' does not exist. Creating...");

        // Validate identifier (letters, digits, underscore; cannot start with a digit)
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new \InvalidArgumentException("Invalid schema name: {$name}");
        }

        // Quote as PostgreSQL identifier: "name" with internal quotes escaped
        $quoted = '"'.str_replace('"', '""', $name).'"';

        try {
            // DDL must inline the identifier (no bindings)
            $conn->statement("CREATE SCHEMA IF NOT EXISTS {$quoted}");
            $this->info("Schema '$name' created successfully.");
        } catch (QueryException $e) {
            // If another process created it in the meantime, ignore duplicate_schema (42P06)
            if ($e->getCode() === '42P06') {
                $this->info("Schema '$name' already exists (detected during creation).");

                return;
            }
            throw $e;
        }
    }

    /**
     * Set the PostgreSQL search_path to the given schema.
     *
     * @param  string  $schema  Schema name to set as active
     * @return void
     */
    private function setSearchPath($schema)
    {
        $this->info("Setting search path to schema '$schema'...");
        $this->changeDB($schema);
        $this->info("Search path set to schema '$schema'.");
    }

    /**
     * Run Laravel migrations on the schema.
     *
     * @return void
     */
    private function runMigrations()
    {
        $this->info('Running migrations...');

        $params = [
            '--path' => 'database/migrations/tenant',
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
     * Run the seed class for the base_client schema.
     *
     * @return void
     */
    private function runSeeder()
    {
        $this->info('Running database seeder...');
        Artisan::call('db:seed', [
            '--class' => 'BaseClientDatabaseSeeder',
            '--force' => $this->option('force'),
        ]);
        $this->info(Artisan::output());
    }
}

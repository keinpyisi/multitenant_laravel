<?php

namespace App\Console\Commands\System;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\MigrationCreator;
use Illuminate\Support\Composer;
use Illuminate\Support\Facades\File;

/**
 * Class CreateTenantMigration
 *
 * Custom Artisan command to generate migration files specifically for tenant schemas.
 *
 * Usage examples:
 * - php artisan make:tenant-migration create_posts_table
 * - php artisan make:tenant-migration create_posts_table --create=posts
 * - php artisan make:tenant-migration add_status_to_posts_table --table=posts
 *
 * For base admin tables:
 * - php artisan make:migration create_example_table --path=database/migrations/base
 */
class CreateTenantMigration extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:tenant-migration {name : The name of the migration}
                            {--create= : The table to be created}
                            {--table= : The table to be updated}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new migration file for tenants';

    /**
     * The MigrationCreator instance.
     *
     * @var MigrationCreator
     */
    protected $creator;

    /**
     * The Composer instance for dumping autoloads.
     *
     * @var Composer
     */
    protected $composer;

    /**
     * CreateTenantMigration constructor.
     */
    public function __construct(Composer $composer)
    {
        parent::__construct();

        $this->composer = $composer;
    }

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $name = $this->argument('name');
        $table = $this->option('table');
        $create = $this->option('create');

        $path = database_path('migrations/tenant');

        if (! File::isDirectory($path)) {
            File::makeDirectory($path, 0755, true);
        }

        $this->creator = new MigrationCreator(File::getFacadeRoot(), __DIR__.'/stubs');

        try {
            $file = $this->creator->create($name, $path, $table, $create);
            $this->info("Created Migration: {$file}");

            $this->composer->dumpAutoloads();
        } catch (Exception $e) {
            $this->error('Failed to create migration: '.$e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}

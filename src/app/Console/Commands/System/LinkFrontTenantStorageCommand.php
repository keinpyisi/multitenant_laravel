<?php

namespace App\Console\Commands\System;

use App\Enums\DISK;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Class LinkFrontTenantStorageCommand
 *
 * This Artisan command creates a symbolic link from the `public/tenants` directory
 * to `storage/app/public/tenants`. It is useful for serving tenant-specific assets.
 */
class LinkFrontTenantStorageCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:front_link';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a symbolic link from public/tenants to storage/app/public/tenants';

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $publicTenantsPath = public_path('tenants');
        $storageTenantsPath = Storage::disk(DISK::FRONTEND->value)->path('tenants');

        $filesystem = app(Filesystem::class);

        if ($filesystem->exists($publicTenantsPath)) {
            $this->warn('The "public/tenants" directory already exists.');

            return Command::FAILURE;
        }

        if (! $filesystem->exists($storageTenantsPath)) {
            $filesystem->makeDirectory($storageTenantsPath, 0755, true);
            $this->line("Created directory: $storageTenantsPath");
        }

        $filesystem->link($storageTenantsPath, $publicTenantsPath);
        $this->info('Symlink created: [public/tenants] → [storage/app/public/tenants]');

        return Command::SUCCESS;
    }
}

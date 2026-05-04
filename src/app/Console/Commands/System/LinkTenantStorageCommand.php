<?php

namespace App\Console\Commands\System;

use App\Enums\DISK;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Class LinkTenantStorageCommand
 *
 * This Artisan command creates symbolic links between tenant-specific folders
 * in `storage/tenants/{tenant}` and `public/{tenant}` directories.
 * It also supports linking specific tenants and subfolder exclusions,
 * and ensures `.gitignore` ignores symlinked directories.
 *
 * Usage:
 * - php artisan tenants:link                 # Link all tenants
 * - php artisan tenants:link tenant1         # Link specific tenant only
 */
class LinkTenantStorageCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenants:link {tenant? : The specific tenant to link}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create symbolic links for tenant storage directories';

    /**
     * List of subfolders to exclude when linking inside "files" folder.
     *
     * @var array
     */
    protected $excludedFolders = [
        'temp',
        // Add more folders to exclude here
    ];

    /**
     * List of folders to be symlinked under each tenant.
     *
     * @var array
     */
    protected $foldersToLink = ['logo', 'files'];

    /**
     * {@inheritdoc}
     */
    public function handle()
    {
        $disk = Storage::disk(DISK::BACKEND->value);
        $storageBasePath = $disk->path('');

        // If a specific tenant is specified
        if ($tenantName = $this->argument('tenant')) {
            $this->createTenantSymlinks($tenantName, $storageBasePath);
        } else {
            // Get all tenant directories from storage
            $tenantDirectories = File::directories($storageBasePath);

            foreach ($tenantDirectories as $tenantPath) {
                $tenantName = basename($tenantPath);
                $this->createTenantSymlinks($tenantName, $storageBasePath);
            }
        }

        // Create or update .gitignore file to ignore tenant symlinks
        $this->createGitignore();

        $this->info('Tenant storage links have been created successfully.');
    }

    /**
     * Create symbolic links for folders of a specific tenant.
     *
     * @param  string  $tenantName
     * @param  string  $storageBasePath
     * @return void
     */
    protected function createTenantSymlinks($tenantName, $storageBasePath)
    {
        $publicPath = public_path($tenantName);
        $storageTenantPath = $storageBasePath.'/'.$tenantName;

        // Create tenant directory if it doesn't exist in storage
        if (! File::exists($storageTenantPath)) {
            File::makeDirectory($storageTenantPath, 0755, true);
        }

        // Create tenant directory in public if it doesn't exist
        if (! File::exists($publicPath)) {
            File::makeDirectory($publicPath, 0755, true);
        }

        // Create and link each folder
        foreach ($this->foldersToLink as $folder) {
            $this->createAndLinkFolder($tenantName, $folder, $storageTenantPath);
        }
    }

    /**
     * Create storage folder and link it to the public directory.
     *
     * @param  string  $tenantName
     * @param  string  $folderName
     * @param  string  $storageTenantPath
     * @return void
     */
    protected function createAndLinkFolder($tenantName, $folderName, $storageTenantPath)
    {
        // Create folder in storage if it doesn't exist
        $storageFolderPath = $storageTenantPath.'/'.$folderName;
        if (! File::exists($storageFolderPath)) {
            File::makeDirectory($storageFolderPath, 0755, true);
        }

        // Create symlink for the folder
        $publicFolderPath = public_path($tenantName.'/'.$folderName);
        // Check if symlink already exists
        if (File::exists($publicFolderPath)) {
            if (is_link($publicFolderPath)) {
                $this->info("Symlink already exists for tenant [$tenantName] $folderName directory.");
                // Process subfolders for 'files' directory
                if ($folderName === 'files') {
                    $this->processFilesSubfolders($storageFolderPath, $publicFolderPath);
                }

                return;
            }
        }

        // Create the symlink
        try {
            symlink($storageFolderPath, $publicFolderPath);
            $this->info("Created symlink for tenant [$tenantName] $folderName directory.");
        } catch (Exception $ex) {
            $this->error("Failed to create symlink for tenant [$tenantName] $folderName directory: ".$ex->getMessage());

            return;
        }

        // Process subfolders for 'files' directory
        if ($folderName === 'files') {
            $this->processFilesSubfolders($storageFolderPath, $publicFolderPath);
        }
    }

    /**
     * Process subfolders inside the "files" directory,
     * and create symlinks for each non-excluded subfolder.
     *
     * @param  string  $storagePath
     * @param  string  $publicPath
     * @return void
     */
    protected function processFilesSubfolders($storagePath, $publicPath)
    {
        // Get all subfolders in the files directory
        $subfolders = File::directories($storagePath);

        foreach ($subfolders as $subfolder) {
            $folderName = basename($subfolder);

            // Skip excluded folders
            if (in_array($folderName, $this->excludedFolders)) {
                $this->info("Skipping excluded folder: $folderName");

                continue;
            }

            // Create symlink for each non-excluded subfolder
            $publicSubfolderPath = $publicPath.'/'.$folderName;

            if (File::exists($publicSubfolderPath)) {
                if (is_link($publicSubfolderPath)) {
                    unlink($publicSubfolderPath);
                } else {
                    $this->error("The directory [$publicSubfolderPath] exists but is not a symlink.");

                    continue;
                }
            }

            try {
                symlink($subfolder, $publicSubfolderPath);
                $this->info("Created symlink for subfolder: $folderName");
            } catch (Exception $ex) {
                $this->error("Failed to create symlink for subfolder $folderName: ".$ex->getMessage());

                continue;
            }
        }
    }

    /**
     * Create or update a .gitignore file in the public folder
     * to ignore tenant folders while preserving necessary public files.
     *
     * @return void
     */
    protected function createGitignore()
    {
        $publicPath = public_path();
        $gitignorePath = $publicPath.'/.gitignore';

        // Define content for .gitignore file
        $gitignoreContent = <<<'EOT'
    # Ignore tenant symlink folders
    */
    # Keep standard public assets
    !css/
    !js/
    !images/
    !fonts/
    !favicon.ico
    !index.php
    !robots.txt
    !.htaccess

    EOT;

        // Create or update the .gitignore file
        if (File::exists($gitignorePath)) {
            // Check if tenant ignore rules already exist
            $currentContent = File::get($gitignorePath);
            if (! str_contains($currentContent, 'Ignore tenant symlink folders')) {
                // Append to existing file
                File::append($gitignorePath, "\n".$gitignoreContent);
                $this->info('Updated .gitignore file in public directory to ignore tenant symlinks.');
            } else {
                $this->info('Tenant symlink ignore rules already exist in .gitignore.');
            }
        } else {
            // Create new file
            File::put($gitignorePath, $gitignoreContent);
            $this->info('Created .gitignore file in public directory to ignore tenant symlinks.');
        }
    }
}

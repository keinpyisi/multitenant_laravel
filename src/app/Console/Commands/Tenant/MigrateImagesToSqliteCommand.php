<?php

namespace App\Console\Commands\Tenant;

use App\Enums\DISK;
use App\Http\Traits\UtalityTraits;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\Image;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;

class MigrateImagesToSqliteCommand extends Command
{
    use UtalityTraits;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:migrate-images-to-sqlite {--revert : Revert images back to file storage}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Copy existing images from disk to SQLite storage, or revert back.';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if ($this->option('revert')) {
            $this->revert();

            return;
        }

        $this->migrate();
    }

    protected function migrate()
    {
        $this->info('Starting image migration to SQLite...');

        // Ensure DB exists logic from UtalityTrait
        $dbPath = config('database.connections.tenant_images.database');
        if (! file_exists($dbPath)) {
            $this->info("Initializing SQLite database at: $dbPath");
            touch($dbPath);
            $pdo = new \PDO("sqlite:{$dbPath}");
            $pdo->exec('
                CREATE TABLE IF NOT EXISTS tenant_files (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    tenant_name TEXT,
                    filename TEXT,
                    original_path TEXT,
                    mime_type TEXT,
                    data BLOB,
                    size INTEGER,
                    width INTEGER,
                    height INTEGER,
                    created_at DATETIME
                )
            ');
        } else {
            // Auto-migrate column if missing
            $pdo = new \PDO("sqlite:{$dbPath}");
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN original_path TEXT');
            } catch (\Throwable $e) {
            }
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN tenant_name TEXT');
            } catch (\Throwable $e) {
            }
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN width INTEGER');
            } catch (\Throwable $e) {
            }
            try {
                $pdo->exec('ALTER TABLE tenant_files ADD COLUMN height INTEGER');
            } catch (\Throwable $e) {
            }
        }

        // Iterate over all tenants
        $tenants = Tenant::where('del_flag', Tenant::STATUS_ACTIVE)->get();

        foreach ($tenants as $tenant) {
            $this->info("Processing Tenant: {$tenant->domain}");

            try {
                // Configure tenant context
                $this->configureTenant($tenant->domain);

                // Get all images that have any field NOT already migrated (path doesn't start with db:)
                $images = Image::where('del_flag', Image::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->where(function ($q2) {
                            $q2->where('main_img', 'NOT LIKE', 'db:%')
                                ->whereNotNull('main_img')
                                ->where('main_img', '!=', '');
                        })->orWhere(function ($q2) {
                            $q2->where('thumbnail_path', 'NOT LIKE', 'db:%')
                                ->whereNotNull('thumbnail_path')
                                ->where('thumbnail_path', '!=', '');
                        })->orWhere(function ($q2) {
                            $q2->where('dl_file', 'NOT LIKE', 'db:%')
                                ->whereNotNull('dl_file')
                                ->where('dl_file', '!=', '');
                        });
                    })
                    ->get();

                if ($images->isEmpty()) {
                    $this->info('  No images to migrate.');

                    continue;
                }

                $bar = $this->output->createProgressBar($images->count());
                $bar->start();

                $fieldsToMigrate = ['main_img', 'thumbnail_path', 'dl_file'];

                foreach ($images as $image) {
                    try {
                        foreach ($fieldsToMigrate as $field) {
                            $originalPath = $image->{$field};

                            // Skip if already migrated or empty
                            if (empty($originalPath) || str_starts_with($originalPath, 'db:')) {
                                continue;
                            }

                            // Check if file exists on BACKEND disk
                            if (! Storage::disk(DISK::BACKEND->value)->exists($originalPath)) {
                                continue;
                            }

                            $fullPath = Storage::disk(DISK::BACKEND->value)->path($originalPath);
                            $fileContent = file_get_contents($fullPath);
                            $filename = basename($originalPath);
                            $mimeType = mime_content_type($fullPath);

                            // Skip non-image/non-pdf if strict
                            $isImage = str_starts_with($mimeType, 'image/');
                            $isPdf = $mimeType === 'application/pdf';

                            if (! $isImage && ! $isPdf) {
                                continue;
                            }

                            // Compress logic (Similar to UtalityTraits but using raw content)
                            $contentToSave = $fileContent;
                            $size = strlen($fileContent);

                            if ($isImage) {
                                // Max dimensions & Quality
                                $maxWidth = 1920;
                                $quality = 80;

                                $manager = $this->getImageManager();
                                $img = $manager->read($fullPath);

                                if ($img->width() > $maxWidth) {
                                    $img->scale(width: $maxWidth);
                                }

                                $encoded = $img->toJpeg($quality);
                                $contentToSave = (string) $encoded;
                                $size = strlen($contentToSave);
                                $mimeType = 'image/jpeg';
                            }

                            // Insert into SQLite with retry logic
                            $newId = $this->sqliteInsert('tenant_files', [
                                'tenant_name' => $tenant->domain,
                                'filename' => $filename,
                                'original_path' => $originalPath,
                                'mime_type' => $mimeType,
                                'data' => $contentToSave,
                                'size' => $size,
                                'created_at' => now(),
                            ]);

                            // Update Image Record
                            $image->{$field} = "db:{$newId}/{$filename}";

                            // Delete original file from disk after successful migration
                            if (Storage::disk(DISK::BACKEND->value)->exists($originalPath)) {
                                Storage::disk(DISK::BACKEND->value)->delete($originalPath);
                            }
                        }

                        $image->save();

                    } catch (Exception $e) {
                        $this->error("Failed to migrate image {$image->image_id}: ".$e->getMessage());
                    }

                    $bar->advance();
                }

                $bar->finish();
                $this->newLine();
            } catch (\Throwable $e) {
                // Catch tenant-level errors (e.g. table not found, DB connection failed)
                $this->error("  Skipping Tenant {$tenant->domain}: ".$e->getMessage());
            }
        }

        $this->info('Migration completed successfully.');
    }

    protected function revert()
    {
        $this->info('Reverting images from SQLite to Disk...');

        $tenants = Tenant::where('del_flag', Tenant::STATUS_ACTIVE)->get();

        foreach ($tenants as $tenant) {
            $this->info("Reverting for Tenant: {$tenant->domain}");

            try {
                $this->configureTenant($tenant->domain);

                // Find migrated images
                $images = Image::where('del_flag', Image::STATUS_ACTIVE)
                    ->where(function ($q) {
                        $q->where('main_img', 'LIKE', 'db:%')
                            ->orWhere('thumbnail_path', 'LIKE', 'db:%')
                            ->orWhere('dl_file', 'LIKE', 'db:%');
                    })
                    ->get();

                if ($images->isEmpty()) {
                    $this->info('  No images to revert.');

                    continue;
                }

                $bar = $this->output->createProgressBar($images->count());
                $bar->start();

                $fieldsToRevert = ['main_img', 'thumbnail_path', 'dl_file'];

                foreach ($images as $image) {
                    try {
                        foreach ($fieldsToRevert as $field) {
                            $dbString = $image->{$field};

                            if (empty($dbString) || ! str_starts_with($dbString, 'db:')) {
                                continue;
                            }

                            // Extract filename from db:123/filename.jpg
                            $parts = explode('/', $dbString);
                            $filename = end($parts); // Always get the last part

                            // Construct potential paths
                            $tenantSlug = $tenant->domain;

                            // Path candidates relative to Backend Disk Root
                            $candidates = [
                                "{$tenantSlug}/uploads/{$filename}",
                                "{$tenantSlug}/{$filename}",
                                "{$tenantSlug}/files/products/imgs/{$filename}",
                                "{$tenantSlug}/files/products/dl_files/{$filename}",
                                "{$tenantSlug}/thumbs/{$filename}",
                                "{$tenantSlug}/uploads/thumbs/{$filename}",
                            ];

                            $foundPath = null;
                            foreach ($candidates as $path) {
                                if (Storage::disk(DISK::BACKEND->value)->exists($path)) {
                                    $foundPath = $path;
                                    break;
                                }
                            }

                            // Recursive Search as fallback
                            if (! $foundPath) {
                                try {
                                    $rootPath = Storage::disk(DISK::BACKEND->value)->path($tenantSlug);
                                    if (is_dir($rootPath)) {
                                        $finder = new Finder;
                                        $finder->files()->in($rootPath)->name($filename)->depth('< 10');

                                        foreach ($finder as $file) {
                                            $diskRoot = Storage::disk(DISK::BACKEND->value)->path('');
                                            $relativePath = str_replace($diskRoot, '', $file->getRealPath());
                                            $relativePath = ltrim($relativePath, '/\\');
                                            $foundPath = $relativePath;
                                            break;
                                        }
                                    }
                                } catch (\Throwable $e) {
                                }
                            }

                            // [NEW] If still not found, restore from SQLite BLOB
                            if (! $foundPath) {
                                $dbId = explode('/', str_replace('db:', '', $dbString))[0];
                                $fileRow = $this->sqliteSelect('tenant_files', 'id', $dbId);

                                if ($fileRow && $fileRow->data && $fileRow->original_path) {
                                    $restorePath = $fileRow->original_path;
                                    Storage::disk(DISK::BACKEND->value)->put($restorePath, $fileRow->data);
                                    $foundPath = $restorePath;
                                    $this->info("    Restored missing file: {$restorePath}");
                                }
                            }

                            if ($foundPath) {
                                $foundPath = str_replace('\\', '/', $foundPath);
                                $image->{$field} = $foundPath;
                            } else {
                                $this->error("  File not found on disk for field {$field} of image {$image->image_id} ({$filename}).");
                            }
                        }

                        $image->save();

                    } catch (Exception $e) {
                        $this->error("Failed to revert image {$image->image_id}: ".$e->getMessage());
                    }
                    $bar->advance();
                }
                $bar->finish();
                $this->newLine();
            } catch (\Throwable $e) {
                // Catch tenant-level errors
                $this->error("  Skipping Tenant {$tenant->domain}: ".$e->getMessage());
            }
        }
        $this->info('Revert completed.');
    }
}

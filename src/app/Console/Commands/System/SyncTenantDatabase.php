<?php

namespace App\Console\Commands\System;

use App\Models\Base\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncTenantDatabase extends AllTenant
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'system:sync-tenant-database {--source= : Source Database Name} '.self::TENANT_OPTIONS;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Tenant Database from a Source Database. WARNING: Destructive operation.';

    /**
     * Execute the console command.
     */
    protected function handleTenant(Tenant $tenant): void
    {
        $sourceSchema = $this->option('source');

        if (! $sourceSchema) {
            $this->error('Source schema must be specified via --source');

            return;
        }

        $targetSchema = $tenant->database; // In this system, database column = schema name

        if ($sourceSchema === $targetSchema) {
            $this->warn("Skipping: Source and Target are the same ({$targetSchema})");

            return;
        }

        // The 'tenant' connection is already configured for the target schema by AllTenant::configureTenant
        $targetConnectionName = 'tenant';

        // Create a separate connection for the SOURCE schema
        // We clone the 'tenant' connection config but change the search_path
        $sourceConnectionName = 'source_schema_'.$sourceSchema;
        $config = Config::get("database.connections.{$targetConnectionName}");

        if (! $config) {
            // Fallback if 'tenant' isn't explicitly defined yet (though it should be)
            $config = Config::get('database.connections.'.Config::get('database.default'));
        }

        // FORCE the search_path to the source schema
        $config['search_path'] = $sourceSchema;
        // Ensure we are using the same actual database
        // $config['database'] remains whatever it was (e.g. 'f_order')

        Config::set("database.connections.{$sourceConnectionName}", $config);
        DB::purge($sourceConnectionName);

        // Test source connection
        try {
            DB::connection($sourceConnectionName)->getPdo();
        } catch (Throwable $e) {
            $this->error("Could not connect to source schema '{$sourceSchema}': ".$e->getMessage());

            return;
        }

        $this->info("Syncing [{$targetSchema}] from [{$sourceSchema}]...");

        try {
            // Disable Foreign Key Constraints & Triggers on Target for the duration of the sync
            // 'replica' role disables triggers and foreign key checks
            DB::connection($targetConnectionName)->statement("SET session_replication_role = 'replica';");

            // Get all tables from the SOURCE SCHEMA
            // We need to query pg_tables with the specific schemaname
            $tablesResult = DB::connection($sourceConnectionName)->select('
                SELECT tablename 
                FROM pg_catalog.pg_tables 
                WHERE schemaname = ?
            ', [$sourceSchema]);

            $tables = array_map(fn ($t) => $t->tablename, $tablesResult);

            if (empty($tables)) {
                $this->warn("No tables found in source schema '{$sourceSchema}'. Check if the schema exists and has tables.");
                DB::connection($targetConnectionName)->statement("SET session_replication_role = 'origin';");

                return;
            }

            // Define exclusion list
            $excludedTables = [
                'migrations',
                'tenants',
                'telescope_entries',
                'telescope_entries_tags',
                'telescope_monitoring',
            ];

            foreach ($tables as $table) {
                if (in_array($table, $excludedTables)) {
                    continue;
                }

                $this->syncTable($targetConnectionName, $sourceConnectionName, $table);
            }

            // Sync sequences for all tables with an 'id' column from Source
            $this->syncSequences($targetConnectionName, $targetSchema, $sourceConnectionName, $sourceSchema, $tables);

            // Sync Tenant Files
            $this->syncFiles($sourceSchema, $targetSchema);

            // Clear Target Tenant Cache
            $this->info("Clearing cache for tenant: {$targetSchema}...");
            Artisan::call('tenants:clear-cache', [
                '--tenant' => $targetSchema,
            ]);
            $this->info('  -> Cache cleared.');

        } catch (Throwable $e) {
            $this->error("Failed to sync tenant {$targetSchema}: ".$e->getMessage());
            log_message("Sync failed for {$targetSchema}", ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
        } finally {
            // Re-enable Foreign Key Constraints & Triggers on Target
            try {
                DB::connection($targetConnectionName)->statement("SET session_replication_role = 'origin';");
            } catch (Throwable $e) {
                $this->error("Could not reset session_replication_role for {$targetSchema}: ".$e->getMessage());
            }
        }
    }

    private function syncTable(string $targetConn, string $sourceConn, string $table)
    {
        $this->line("Processing table: {$table}");

        // Special handling for 'users' table
        if ($table === 'users') {
            $this->syncUsersTable($targetConn, $sourceConn, $table);

            return;
        }

        // Generic handling for other tables
        try {
            // 1. Truncate Target
            DB::connection($targetConn)->table($table)->truncate();

            // Calculate safe chunk size based on column count
            // PostgreSQL limit is 65535 parameters.
            // Safety margin: 60000.
            $columns = Schema::connection($sourceConn)->getColumnListing($table);
            $colCount = count($columns);
            $chunkSize = ($colCount > 0) ? (int) floor(60000 / $colCount) : 1000;
            // Ensure at least 1, and cap at 1000 for reasonable memory usage
            $chunkSize = max(1, min($chunkSize, 1000));

            // $this->info("   - Column count: {$colCount}, Chunk size: {$chunkSize}");

            // 2. Stream Copy from Source to Target
            // Use chunking to avoid memory exhaustion
            DB::connection($sourceConn)->table($table)->orderBy('id')->chunk($chunkSize, function ($rows) use ($targetConn, $table) {
                $data = $rows->map(fn ($item) => (array) $item)->toArray();
                if (! empty($data)) {
                    DB::connection($targetConn)->table($table)->insert($data);
                }
            });

            $count = DB::connection($targetConn)->table($table)->count();
            $this->info("  -> Synced {$count} rows.");

        } catch (QueryException $e) {
            // Sometimes tables might not have 'id' column for orderBy, try without orderBy if it fails, or just catch generic error
            if (str_contains($e->getMessage(), 'column "id" does not exist')) {
                // Fallback for tables without ID
                $this->warn("  -> Table {$table} has no ID column. Attempting sync without chunking logic (using get -> chunk).");

                // Recalculate chunk size in case we fell through here
                $columns = Schema::connection($sourceConn)->getColumnListing($table);
                $colCount = count($columns);
                $chunkSize = ($colCount > 0) ? (int) floor(60000 / $colCount) : 1000;
                $chunkSize = max(1, min($chunkSize, 1000));

                $data = DB::connection($sourceConn)->table($table)->get()->map(fn ($item) => (array) $item)->toArray();
                if (! empty($data)) {
                    foreach (array_chunk($data, $chunkSize) as $chunk) {
                        DB::connection($targetConn)->table($table)->insert($chunk);
                    }
                }
                $this->info('  -> Synced '.count($data).' rows.');
            } else {
                $this->error("  -> Error syncing table {$table}: ".$e->getMessage());
                throw $e;
            }
        }
    }

    private function syncUsersTable(string $targetConn, string $sourceConn, string $table)
    {
        // 1. Identify preserved users to avoid unique constraint violations
        $preservedUsers = DB::connection($targetConn)->table($table)
            ->where('id', '<=', 2)
            ->get(['login_id', 'email']);

        $preservedLoginIds = $preservedUsers->pluck('login_id')->filter()->toArray();
        $preservedEmails = $preservedUsers->pluck('email')->filter()->toArray();

        // 2. Delete Target > 2
        // We preserve ID 1 and 2
        DB::connection($targetConn)->table($table)->where('id', '>', 2)->delete();

        // Calculate safe chunk size
        $columns = Schema::connection($sourceConn)->getColumnListing($table);
        $colCount = count($columns);
        $chunkSize = ($colCount > 0) ? (int) floor(60000 / $colCount) : 500;
        $chunkSize = max(1, min($chunkSize, 1000));

        // 3. Fetch Source > 2 AND exclude conflicting login_ids/emails
        $query = DB::connection($sourceConn)->table($table)->where('id', '>', 2);

        if (! empty($preservedLoginIds)) {
            $query->whereNotIn('login_id', $preservedLoginIds);
        }
        if (! empty($preservedEmails)) {
            $query->whereNotIn('email', $preservedEmails);
        }

        $query->orderBy('id')->chunk($chunkSize, function ($rows) use ($targetConn, $table) {
            $data = $rows->map(fn ($item) => (array) $item)->toArray();
            if (! empty($data)) {
                DB::connection($targetConn)->table($table)->insert($data);
            }
        });

        $count = DB::connection($targetConn)->table($table)->count();
        $this->info("  -> Users synced (IDs 1-2 preserved). Total count: {$count}");
        if (! empty($preservedLoginIds)) {
            $this->comment('     (Excluded '.count($preservedLoginIds).' login_ids from source to prevent conflicts)');
        }
    }

    private function syncSequences(string $targetConn, string $targetSchema, string $sourceConn, string $sourceSchema, array $tables)
    {
        $this->info('Syncing sequences from source...');

        // 1. Auto-detect Primary Keys for all tables in the Source Schema
        // We need to know which column is the PK to ask for its sequence.
        $pkMap = DB::connection($sourceConn)->table('information_schema.table_constraints as tc')
            ->join('information_schema.key_column_usage as kcu', function ($join) {
                $join->on('tc.constraint_name', '=', 'kcu.constraint_name')
                    ->on('tc.table_schema', '=', 'kcu.table_schema');
            })
            ->where('tc.constraint_type', 'PRIMARY KEY')
            ->where('tc.table_schema', $sourceSchema)
            ->whereIn('tc.table_name', $tables)
            ->pluck('kcu.column_name', 'tc.table_name')
            ->toArray();

        // $this->info("Found Primary Keys: " . print_r($pkMap, true));

        foreach ($tables as $table) {
            try {
                // Check if we found a PK for this table
                $pkColumn = $pkMap[$table] ?? null;

                // If no PK, or PK is composite (info_schema might return multiple rows, pluck takes the last one? logic simplified here), skip.
                // For simple auto-inc sequences, usually single column PK.
                if (! $pkColumn) {
                    // $this->warn("  - No PK found for {$table}, skipping sequence sync.");
                    continue;
                }

                // 2. Get Source Sequence Name
                // pg_get_serial_sequence('schema.table', 'column')
                $sourceSeqName = DB::connection($sourceConn)->scalar("
                    SELECT pg_get_serial_sequence('{$sourceSchema}.{$table}', '{$pkColumn}')
                 ");

                // Fallback: Try guessing standard sequence name if explicit link not found
                // Postgres default: table_column_seq
                if (! $sourceSeqName) {
                    $candidate = "{$sourceSchema}.{$table}_{$pkColumn}_seq";
                    $exists = DB::connection($sourceConn)->scalar('SELECT to_regclass(?)', [$candidate]);
                    if ($exists) {
                        $sourceSeqName = $candidate;
                    }
                }

                if (! $sourceSeqName) {
                    continue;
                }

                // 3. Get Source Sequence Last Value
                $sourceLastValue = DB::connection($sourceConn)->scalar("SELECT last_value FROM {$sourceSeqName}");

                if ($sourceLastValue === null) {
                    continue;
                }

                // 4. Get Target Sequence Name
                $targetSeqName = DB::connection($targetConn)->scalar("
                    SELECT pg_get_serial_sequence('{$targetSchema}.{$table}', '{$pkColumn}')
                 ");

                // Fallback 1: Try guessing standard sequence name
                if (! $targetSeqName) {
                    $candidate = "{$targetSchema}.{$table}_{$pkColumn}_seq";
                    $exists = DB::connection($targetConn)->scalar('SELECT to_regclass(?)', [$candidate]);
                    if ($exists) {
                        $targetSeqName = $candidate;
                    }
                }

                // Fallback 2: Try using the source sequence base name (handles long/custom names)
                if (! $targetSeqName && $sourceSeqName) {
                    $parts = explode('.', $sourceSeqName);
                    $baseName = end($parts);
                    // If source name was quoted, keep quotes? usually pg_get_serial_sequence returns text.
                    // But might need to handle quotes if complex. For now assume simple.

                    $candidate = "{$targetSchema}.{$baseName}";
                    $exists = DB::connection($targetConn)->scalar('SELECT to_regclass(?)', [$candidate]);
                    if ($exists) {
                        $targetSeqName = $candidate;
                    }
                }

                if ($targetSeqName) {
                    // 5. Set Target to Source Value
                    DB::connection($targetConn)->statement("SELECT setval('{$targetSeqName}', {$sourceLastValue}, true)");
                    $this->line("  -> Synced sequence for {$table} (PK: {$pkColumn}): {$sourceLastValue}");
                } else {
                    $this->warn("  - Target sequence missing for {$table} (Source: {$sourceSeqName})");
                }

            } catch (Throwable $e) {
                $this->error("Failed to sync sequence for {$table}: ".$e->getMessage());
            }
        }
    }

    private function syncFiles(string $sourceTenant, string $targetTenant)
    {
        $this->info('Syncing files from source tenant...');

        $sourcePath = base_path("tenant/{$sourceTenant}");
        $targetPath = base_path("tenant/{$targetTenant}");

        if (! is_dir($sourcePath)) {
            $this->warn("Source tenant directory not found: {$sourcePath}");

            return;
        }

        // Create target directory if not exists
        if (! is_dir($targetPath)) {
            mkdir($targetPath, 0755, true);
        }

        $directoriesToSync = ['langs', 'layouts', 'settings', 'docs'];
        $excludedFiles = [
            'settings/settings.json',
            'settings/gtm.json',
            'settings/firebase.json',
        ];

        foreach ($directoriesToSync as $dir) {
            $sourceDir = "{$sourcePath}/{$dir}";
            $targetDir = "{$targetPath}/{$dir}";

            if (! is_dir($sourceDir)) {
                continue;
            }

            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            // Iterate over files in source directory
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                $relativePath = $iterator->getSubPathName();
                $fullSourcePath = $item->getRealPath();
                $fullTargetPath = "{$targetDir}/{$relativePath}";

                // Get relative path from tenant root for exclusion check
                // e.g., 'settings/settings.json'
                // relativePath inside 'settings' dir is just 'settings.json'
                // so we need to construct the check path.
                $relativeFromRoot = "{$dir}/".str_replace('\\', '/', $relativePath);

                if (in_array($relativeFromRoot, $excludedFiles)) {
                    // $this->line("Skipping excluded file: {$relativeFromRoot}");
                    continue;
                }

                if ($item->isDir()) {
                    if (! is_dir($fullTargetPath)) {
                        mkdir($fullTargetPath, 0755);
                    }
                } else {
                    copy($fullSourcePath, $fullTargetPath);
                }
            }
            $this->line("  -> Synced directory: {$dir}");
        }
    }
}

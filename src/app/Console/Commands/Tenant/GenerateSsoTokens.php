<?php

namespace App\Console\Commands\Tenant;

use App\Console\Commands\System\AllTenant;
use App\Models\Base\Tenant;
use App\Models\Tenant\Back\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateSsoTokens extends AllTenant
{
    /**
     * Build full signature at definition time.
     *
     * Options:
     *  --dry       : Do not update; just show what would change
     *  --preview   : Print BEFORE/AFTER tables to console (may be large)
     */
    protected $signature =
        'tenants:sso:generate-tokens '.self::TENANT_OPTIONS.' {--preview : Show BEFORE/AFTER tables}';

    protected $description = '全テナントのユーザーにSSOトークンをなければ作成';

    protected function handleTenant(Tenant $tenant): void
    {
        $conn = DB::getDefaultConnection(); // AllTenant already configured default

        // Per-tenant contextual logging
        log_message([
            'tenant' => $tenant->database,
            'cmd' => 'tenants:sso:generate-tokens',
        ]);
        $def = $this->getDefinition();
        $isDry = $def->hasOption('dry') ? (bool) $this->option('dry') : false;
        $preview = $def->hasOption('preview') ? (bool) $this->option('preview') : false;
        try {
            // BEFORE snapshot: users lacking sso_token_hash
            $baseQuery = User::on($conn)
                ->select(['id', 'email', 'login_id', 'sso_token_hash'])
                ->whereNull('sso_token_hash');

            $beforeCount = (clone $baseQuery)->count();

            if ($beforeCount === 0) {
                $this->line("{$tenant->database}: No users need tokens.");

                return;
            }

            $this->info("{$tenant->database}: Users needing tokens = {$beforeCount}");

            if ($preview) {
                $rows = (clone $baseQuery)
                    ->limit(50)
                    ->get()
                    ->map(
                        fn ($u) => [
                            $u->id,
                            $u->email,
                            $u->login_id,
                            $u->sso_token_hash ? 'YES' : 'NO',
                            optional($u->sso_token_expires_at)?->toDateTimeString(),
                        ],
                    )
                    ->toArray();

                $this->table(['User ID', 'Email', 'login_id', 'Has Hash?', 'Expires At'], $rows);
            }

            if ($isDry) {
                $this->comment("[DRY RUN] Skipping token issuance for {$tenant->database}.");

                return;
            }

            $issuedCount = 0;
            $printed = 0;

            // Process in chunks to avoid memory spikes
            (clone $baseQuery)->orderBy('id')->chunkById(100, function ($users) use ($conn, &$issuedCount, &$printed) {
                // Do updates within a transaction per chunk
                DB::connection($conn)->transaction(function () use ($users, &$issuedCount, &$printed) {
                    foreach ($users as $user) {
                        // Generate token + hash
                        $token = bin2hex(random_bytes(32)); // 64 hex chars
                        $hash = hash('sha256', $token);

                        $user
                            ->forceFill([
                                'sso_token_hash' => $hash,
                                'sso_token_used_at' => null,
                                'updated_at' => now(),
                            ])
                            ->save();

                        $issuedCount++;
                    }
                });
            });

            $this->info("{$tenant->database}: Issued tokens = {$issuedCount}");

            if ($preview) {
                // AFTER snapshot (sample)
                $after = User::on($conn)
                    ->select(['id', 'email', 'sso_token_hash'])
                    ->orderByDesc('sso_token_hash')
                    ->limit(20)
                    ->get()
                    ->map(fn ($u) => [$u->id, $u->email, $u->sso_token_hash ? 'YES' : 'NO'])
                    ->toArray();

                $this->table(['User ID', 'Email', 'Has Hash?', 'Expires At'], $after);
            }
        } catch (Throwable $e) {
            // Explicitly log and keep going to next tenant
            log_message('SSO token generation failed.', [
                'tenant' => $tenant->database,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->error("Failed for tenant {$tenant->database}: {$e->getMessage()}");
        }
    }
}

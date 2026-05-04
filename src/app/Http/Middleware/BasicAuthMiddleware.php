<?php

namespace App\Http\Middleware;

use App\Enums\DISK;
use App\Enums\TenantContextKey;
use App\Http\Facades\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to enforce HTTP Basic Authentication using a dynamic .htpasswd file.
 *
 * This middleware:
 * - Automatically creates `.htpasswd` if not found
 * - Appends a default 'admin' user if missing
 * - Validates incoming Authorization headers
 */
class BasicAuthMiddleware
{
    /**
     * @var string Disk to store .htpasswd (typically backend disk)
     */
    protected string $disk = DISK::BACKEND->value;

    /**
     * @var string Filename for the .htpasswd credentials
     */
    protected string $htpasswdFile = '.htpasswd';

    /**
     * Handle an incoming request and apply Basic Auth if enabled.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $enabled =
          (bool) ((bool) env('BASIC_AUTH') || (bool) TenantContext::get(TenantContextKey::BASIC_AUTH_TOGGLE->value));
        if ($enabled) {
            // Automatically create .htpasswd with default 'admin' user if not exists
            $defaultUsername = env('BASIC_ADMIN_USERNAME');
            $defaultPassword = env('BASIC_ADMIN_PASSWORD'); // You can change this or randomize if needed
            $htpasswdExists = Storage::disk($this->disk)->exists($this->htpasswdFile);

            if (! $htpasswdExists) {
                // Create file with default admin user
                $hashedPassword = Hash::make($defaultPassword);
                $entry = "{$defaultUsername}:{$hashedPassword}".PHP_EOL;
                Storage::disk($this->disk)->put($this->htpasswdFile, $entry);
                log_message('htpasswd file created', [
                    'message' => 'htpasswd file created',
                    'file' => $this->htpasswdFile,
                    'disk' => $this->disk,
                ]);

                Log::info('htpasswd file created', [
                    'message' => 'htpasswd file created',
                    'file' => $this->htpasswdFile,
                    'disk' => $this->disk,
                ]);
            } else {
                // Check if "admin" already exists
                $lines = explode(PHP_EOL, Storage::disk($this->disk)->get($this->htpasswdFile));
                $adminExists = false;

                foreach ($lines as $line) {
                    if (str_starts_with(trim($line), "{$defaultUsername}:")) {
                        $adminExists = true;
                        break;
                    }
                }

                if (! $adminExists) {
                    // Append admin if not present
                    $hashedPassword = Hash::make($defaultPassword);
                    $newEntry = "{$defaultUsername}:{$hashedPassword}".PHP_EOL;
                    Storage::disk($this->disk)->append($this->htpasswdFile, trim($newEntry));

                    log_message('htpasswd file created', [
                        'message' => 'htpasswd file created',
                        'file' => $this->htpasswdFile,
                        'disk' => $this->disk,
                    ]);

                    Log::info('htpasswd file created', [
                        'message' => 'htpasswd file created',
                        'file' => $this->htpasswdFile,
                        'disk' => $this->disk,
                    ]);
                }
            }
            if (! $this->checkBasicAuth($request)) {
                return response('認証されていません', 401)->header('WWW-Authenticate', 'Basic realm="Restricted Area"');
            }
        }

        return $next($request);
    }

    /**
     * Validate Basic Auth credentials from the request against the .htpasswd file.
     */
    protected function checkBasicAuth(Request $request): bool
    {
        if (! Storage::disk($this->disk)->exists($this->htpasswdFile)) {
            return true; // No auth file = no auth required
        }

        $authHeader = $request->header('Authorization');

        if (empty($authHeader) || ! str_starts_with(strtolower($authHeader), 'basic ')) {
            return false;
        }

        // Decode the base64 credentials
        $encoded = substr($authHeader, 6);
        $decoded = base64_decode($encoded);

        if (! $decoded || ! str_contains($decoded, ':')) {
            return false;
        }

        [$username, $password] = explode(':', $decoded, 2);

        // Read the htpasswd content
        $lines = explode(PHP_EOL, trim(Storage::disk($this->disk)->get($this->htpasswdFile)));

        foreach ($lines as $line) {
            if (empty(trim($line)) || ! str_contains($line, ':')) {
                continue;
            }

            [$storedUsername, $storedPassword] = explode(':', trim($line), 2);

            if ($username === $storedUsername && $this->verifyPassword($password, $storedPassword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verify a plaintext password against a stored hash.
     */
    protected function verifyPassword(string $password, string $storedPassword): bool
    {
        if (strpos($storedPassword, '$2y$') === 0) {
            return Hash::check($password, $storedPassword);
        }

        if (strpos($storedPassword, '$1$') === 0) {
            return crypt($password, $storedPassword) === $storedPassword;
        }

        return $password === $storedPassword;
    }

    /**
     * Check if a user exists in the .htpasswd file.
     */
    public function exists(string $username): bool
    {
        if (! Storage::disk($this->disk)->exists($this->htpasswdFile)) {
            return false;
        }

        $lines = explode(PHP_EOL, trim(Storage::disk($this->disk)->get($this->htpasswdFile)));

        foreach ($lines as $line) {
            if (str_starts_with($line, "{$username}:")) {
                return true;
            }
        }

        return false;
    }
}

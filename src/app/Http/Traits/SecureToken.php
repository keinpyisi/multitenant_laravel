<?php

namespace App\Http\Traits;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Crypt;

trait SecureToken
{
    /**
     * Encrypt any array/string payload and return a URL-safe token.
     * - Arrays are JSON-encoded with UTF-8 preserved.
     */
    public function encryptPayload(array|string $payload): string
    {
        $plain = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_UNICODE);

        // Laravel returns a base64 string; make it URL/scan safe.
        $cipherB64 = Crypt::encryptString($plain);

        return $this->toBase64Url($cipherB64);
    }

    /**
     * Decrypt a URL-safe token back to PHP (array|string).
     * - Returns array if JSON, otherwise string.
     * - Returns null on failure (optionally throw if you prefer).
     */
    public function decryptPayload(string $token): array|string|null
    {
        if (is_null($token) || $token === '') {
            return null;
        }
        try {
            $cipherB64 = $this->fromBase64Url($token);
            $plain = Crypt::decryptString($cipherB64);

            $decoded = json_decode($plain, true);

            return json_last_error() === JSON_ERROR_NONE ? $decoded : $plain;
        } catch (DecryptException $e) {
            if (! App::isProduction()) {
                return $token;
            }

            return null; // or: throw $e;
        }
    }

    /**
     * Create a compact HMAC signature of the token (URL-safe, base64url).
     * Useful as your printable/scannable barcode value.
     */
    public function signToken(string $token): string
    {
        $key = config('app.key');
        if (strpos($key, 'base64:') === 0) {
            $key = base64_decode(substr($key, 7), true);
        }

        $macRaw = hash_hmac('sha256', $token, $key, true);

        return $this->base64urlEncode($macRaw); // ~43 chars
    }

    /**
     * Constant-time check of a provided signature against the token.
     * Allows truncated signatures (e.g., your 22-char barcode).
     */
    public function verifySignature(string $token, string $provided): bool
    {
        $full = $this->signToken($token);
        // accept truncated provided (prefix) if you want
        $expected = substr($full, 0, strlen($provided));

        return hash_equals($expected, $provided);
    }

    /**
     * Produce a short barcode value from a token (default 22 chars).
     */
    public function barcodeFromToken(string $token, int $length = 22): string
    {
        return substr($this->signToken($token), 0, $length);
    }

    /* -------------------- helpers -------------------- */

    protected function toBase64Url(string $base64): string
    {
        // Standard → URL-safe (keep '.' for '=' so scanners stay simple)
        return strtr($base64, '+/=', '-_.');
    }

    protected function fromBase64Url(string $base64url): string
    {
        // URL-safe → standard
        return strtr($base64url, '-_.', '+/=');
    }

    protected function base64urlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}

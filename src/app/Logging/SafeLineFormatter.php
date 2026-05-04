<?php

namespace App\Logging;

use Monolog\Formatter\LineFormatter;

/**
 * Enhanced LineFormatter that truncates long strings during normalization.
 *
 * This prevents OOM errors when logging objects that contain massive strings
 * (e.g., base64 data, large HTML blobs, or serialized session data) which
 * would otherwise cause preg_replace() to fail in replaceNewlines().
 */
class SafeLineFormatter extends LineFormatter
{
    /**
     * Maximum length of any single string in the log context/record.
     */
    private const MAX_STRING_LENGTH = 10000;

    /**
     * {@inheritDoc}
     */
    protected function normalize(mixed $data, int $depth = 0): mixed
    {
        // Truncate long strings before they reach the JSON encoder or preg_replace
        if (is_string($data) && strlen($data) > self::MAX_STRING_LENGTH) {
            return substr($data, 0, self::MAX_STRING_LENGTH).'... [Truncated large string]';
        }

        return parent::normalize($data, $depth);
    }
}

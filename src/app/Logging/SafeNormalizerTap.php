<?php

namespace App\Logging;

use Monolog\Formatter\LineFormatter;
use Monolog\Formatter\NormalizerFormatter;

/**
 * Monolog tap that caps the NormalizerFormatter's recursion depth and item count.
 *
 * Without this, logging an exception that carries references to large arrays
 * (e.g. $translations with thousands of locale keys) causes LineFormatter::toJson()
 * to produce a 900+ MB string, which then OOMs PHP when preg_replace() tries to
 * process it in replaceNewlines().
 *
 * Applied via logging.php `tap` on every channel that uses NormalizerFormatter
 * (single, daily, stack).
 */
class SafeNormalizerTap
{
    /**
     * Maximum recursion depth for Monolog's object/array normalizer.
     * Default in Monolog is 9 — way too deep for objects with huge nested data.
     */
    private const MAX_DEPTH = 3;

    /**
     * Maximum number of items serialized per array/object.
     * Default in Monolog is 1000 — too many for translation tables.
     */
    private const MAX_ITEMS = 50;

    public function __invoke($logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            $currentFormatter = $handler->getFormatter();

            // Create the safer formatter, inheriting format from existing if possible
            $format = null;
            if ($currentFormatter instanceof LineFormatter) {
                // Accessing protected property since LineFormatter has no getter for it
                $format = (fn () => $this->format)->call($currentFormatter);
            }

            $formatter = new SafeLineFormatter($format);

            $formatter->setMaxNormalizeDepth(self::MAX_DEPTH);
            $formatter->setMaxNormalizeItemCount(self::MAX_ITEMS);

            $handler->setFormatter($formatter);
        }
    }
}

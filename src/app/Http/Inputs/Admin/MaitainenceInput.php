<?php

namespace App\Http\Inputs\Admin;

use App\Http\Inputs\System\BaseInput;
use Carbon\Carbon;
use Exception;

class MaitainenceInput extends BaseInput
{
    // Core term and IP data
    public mixed $maintenance_term = null;

    public ?string $maintanance_term_start = null;

    public ?string $maintanance_term_end = null;

    public mixed $allow_ip = null;

    public mixed $allow_ip_array = null;

    // From middleware config
    public ?string $maintenance_0 = null;

    public ?string $front_site = null;

    public ?string $back_site = null;

    public ?string $front_main_message = null;

    public ?string $back_main_message = null;

    public ?string $text = null;

    public mixed $data = null;

    public ?bool $is_backend = null;

    public static function fromArray(array $data): static
    {
        /** @var static $input */
        $input = parent::fromArray($data);

        // Assign simple values
        $input->maintenance_0 = $data['maintenance_0'] ?? $data['maintenance'] ?? 'off';
        $input->front_site = $data['front_site'] ?? null;
        $input->back_site = $data['back_site'] ?? null;
        $input->front_main_message = $data['front_main_message'] ?? null;
        $input->back_main_message = $data['back_main_message'] ?? null;
        $input->text = $data['text'] ?? null;
        $input->is_backend = $data['is_backend'] ?? null;
        $input->data = $data['data'] ?? null;

        // Handle maintenance_term
        $input->maintenance_term = $data['maintenance_term'] ?? null;

        // Parse maintenance_term if it's in "start to end" string format
        if (
            ! empty($input->maintenance_term) &&
            is_string($input->maintenance_term) &&
            str_contains($input->maintenance_term, ' to ')
        ) {
            [$start, $end] = explode(' to ', $input->maintenance_term);

            try {
                $input->maintanance_term_start = Carbon::parse(trim($start))->format('Y-m-d H:i:s');
                $input->maintanance_term_end = Carbon::parse(trim($end))->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                log_message($e);
                // Set to null on error, don't throw
                $input->maintanance_term_start = null;
                $input->maintanance_term_end = null;
            }
        }

        // Parse structured format if given as array - support both legacy and new keys
        if (is_array($input->maintenance_term)) {
            $term = $input->maintenance_term;

            // Try correct spelling first, then legacy typo
            $startStr = $term['maintenance_term_start']
                ?? $term['maintanance_term_start']
                ?? $term['start']
                ?? null;

            $endStr = $term['maintenance_term_end']
                ?? $term['maintanance_term_end']
                ?? $term['end']
                ?? null;

            if ($startStr && $endStr) {
                try {
                    // Handle various formats: Y-m-d H:i:s, Y年m月d日 H:i, etc.
                    $startDate = self::parseAnyDateFormat($startStr);
                    $endDate = self::parseAnyDateFormat($endStr);

                    $input->maintanance_term_start = $startDate ? $startDate->format('Y-m-d H:i:s') : null;
                    $input->maintanance_term_end = $endDate ? $endDate->format('Y-m-d H:i:s') : null;

                    if ($input->maintanance_term_start && $input->maintanance_term_end) {
                        $input->maintenance_term = $input->maintanance_term_start.' to '.$input->maintanance_term_end;
                    }
                } catch (Exception $e) {
                    log_message('Error parsing maintenance term dates: '.$e->getMessage());
                    $input->maintanance_term_start = null;
                    $input->maintanance_term_end = null;
                }
            }
        }

        // IP allow list parsing
        $input->allow_ip = $data['allow_ip'] ?? null;

        if (is_string($input->allow_ip) && ! empty($input->allow_ip)) {
            // Split string by newlines into array
            $input->allow_ip_array = array_filter(preg_split('/\r\n|\r|\n/', $input->allow_ip));
        } elseif (is_array($input->allow_ip)) {
            // Already array, just assign it
            $input->allow_ip_array = $input->allow_ip;
        } else {
            // Default empty array
            $input->allow_ip_array = [];
        }

        return $input;
    }

    /**
     * Parse date from multiple formats (Japanese, ISO, etc.)
     */
    private static function parseAnyDateFormat(?string $dateStr): ?Carbon
    {
        if (empty($dateStr)) {
            return null;
        }

        // Try Japanese format first: 2024年11月01日 16:00
        if (preg_match('/(\d{4})年(\d{1,2})月(\d{1,2})日\s+(\d{1,2}):(\d{2})/', $dateStr, $matches)) {
            try {
                return Carbon::create(
                    (int) $matches[1], // year
                    (int) $matches[2], // month
                    (int) $matches[3], // day
                    (int) $matches[4], // hour
                    (int) $matches[5], // minute
                    0 // second
                );
            } catch (Exception $e) {
                // Fall through to standard parsing
            }
        }

        // Try standard Carbon parsing for ISO and other formats
        try {
            return Carbon::parse($dateStr);
        } catch (Exception $e) {
            log_message("Failed to parse date: {$dateStr}");

            return null;
        }
    }

    public static function convertJapaneseDateToStandard(string $jpDate): string
    {
        // Example input: "2024年11月01日 16:00"
        // Replace Japanese characters with standard separators
        $date = preg_replace('/年|月/', '-', $jpDate);
        $date = preg_replace('/日/', '', $date);
        // Add seconds if missing
        if (strlen($date) === 16) {
            // "YYYY-MM-DD HH:MM"
            $date .= ':00';
        }

        return $date; // e.g. "2024-11-01 16:00:00"
    }

    public function toArray(): array
    {
        return array_merge(parent::toArray(), [
            'maintenance_term' => [
                'maintanance_term_start' => $this->maintanance_term_start,
                'maintanance_term_end' => $this->maintanance_term_end,
            ],
            'allow_ip' => $this->allow_ip_array,
        ]);
    }

    public static function fromMiddlewareConfig(array $config): static
    {
        $input = new static;

        $input->maintenance_term = null;
        $input->tenant_name = $config['tenant_name'] ?? null;

        if (
            ! empty($config['maintenance_term']['maintanance_term_start']) &&
            ! empty($config['maintenance_term']['maintanance_term_end'])
        ) {
            $input->maintanance_term_start = Carbon::createFromFormat(
                'Y年m月d日 H:i',
                $config['maintenance_term']['maintanance_term_start'],
            )->format('Y年m月d日 H:i');

            $input->maintanance_term_end = Carbon::createFromFormat(
                'Y年m月d日 H:i',
                $config['maintenance_term']['maintanance_term_end'],
            )->format('Y年m月d日 H:i');
        }

        $input->allow_ip_array = $config['allow_ip'] ?? [];
        $input->allow_ip = implode("\n", $input->allow_ip_array); // Optional string representation

        return $input;
    }
}

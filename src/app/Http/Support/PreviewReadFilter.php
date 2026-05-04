<?php

namespace App\Http\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Lightweight read filter for spreadsheet previews.
 *
 * - Caps rows/cols (inclusive)
 * - Optional start offsets (firstRow/firstCol)
 * - Optional "always include" rows (e.g., header rows)
 * - Optional sheet-name restriction
 */
class PreviewReadFilter implements IReadFilter
{
    /** @var int 1-based inclusive start row */
    private int $firstRow;

    /** @var int 1-based inclusive start column (A=1) */
    private int $firstCol;

    /** @var int 1-based inclusive max row */
    private int $maxRows;

    /** @var int 1-based inclusive max column */
    private int $maxCols;

    /** @var array<int, true> rows that must always be read (header rows, etc.) */
    private array $alwaysIncludeRows = [];

    /** @var string|null limit to this worksheet name (exact match); null = any */
    private ?string $onlyWorksheet;

    /**
     * @param  int  $maxRows  Maximum rows to read (inclusive).
     * @param  int  $maxCols  Maximum columns to read (inclusive).
     * @param  int  $firstRow  First row (inclusive). Default 1.
     * @param  int  $firstCol  First column (inclusive). Default 1 (A).
     * @param  int[]  $alwaysRows  Rows to always include (e.g., [1] for header).
     * @param  string|null  $onlyWorksheet  Restrict to this sheet name (exact).
     */
    public function __construct(
        int $maxRows = 100,
        int $maxCols = 50,
        int $firstRow = 1,
        int $firstCol = 1,
        array $alwaysRows = [],
        ?string $onlyWorksheet = null,
    ) {
        // guard & normalize
        $this->firstRow = max(1, $firstRow);
        $this->firstCol = max(1, $firstCol);
        $this->maxRows = max($this->firstRow, $maxRows);
        $this->maxCols = max($this->firstCol, $maxCols);

        // normalize always include set
        foreach ($alwaysRows as $r) {
            $r = (int) $r;
            if ($r > 0) {
                $this->alwaysIncludeRows[$r] = true;
            }
        }

        $this->onlyWorksheet = $onlyWorksheet !== null ? (string) $onlyWorksheet : null;
    }

    /**
     * PhpSpreadsheet calls this for each cell. Return true to load it.
     *
     * @param  string|int  $column  Column (usually letters like "A", "BC"; sometimes int).
     * @param  int  $row  1-based row
     * @param  string  $worksheetName  Worksheet name
     */
    public function readCell($column, $row, $worksheetName = ''): bool
    {
        // Sheet restriction (if set)
        if ($this->onlyWorksheet !== null && $worksheetName !== $this->onlyWorksheet) {
            // still allow header rows to be read across sheets if you prefer; current behavior = strict
            return false;
        }

        // Normalize column to 1-based index
        $colIndex = is_int($column) ? $column : Coordinate::columnIndexFromString((string) $column);

        // Always-include rows (e.g., header row 1)
        if (isset($this->alwaysIncludeRows[$row])) {
            return $colIndex >= 1 && $colIndex <= $this->maxCols;
        }

        // Window check
        if ($row < $this->firstRow || $row > $this->maxRows) {
            return false;
        }
        if ($colIndex < $this->firstCol || $colIndex > $this->maxCols) {
            return false;
        }

        return true;
    }

    // --- Optional helpers (fluent) ---

    /** Force only a specific sheet (exact name). */
    public function onlySheet(string $name): self
    {
        $this->onlyWorksheet = $name;

        return $this;
    }

    /** Ensure these rows are always included (e.g., [1] for header). */
    public function includeRows(array $rows): self
    {
        foreach ($rows as $r) {
            $r = (int) $r;
            if ($r > 0) {
                $this->alwaysIncludeRows[$r] = true;
            }
        }

        return $this;
    }
}

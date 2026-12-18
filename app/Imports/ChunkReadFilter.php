<?php

namespace App\Imports;

use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

class ChunkReadFilter implements IReadFilter
{
    private int $start = 1;
    private int $size = 500;

    public function setRows(int $start, int $size): void
    {
        $this->start = $start;
        $this->size = $size;
    }

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row >= $this->start
            && $row < $this->start + $this->size
            && in_array($columnAddress, ['A', 'B', 'C', 'D', 'E', 'F', 'G'], true);
    }
}

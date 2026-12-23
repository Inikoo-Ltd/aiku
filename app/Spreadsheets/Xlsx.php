<?php

namespace App\Spreadsheets;

use Closure;
use PhpOffice\PhpSpreadsheet\Cell\AddressRange;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as BaseXlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\ColumnDimension;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class Xlsx extends BaseXlsx
{
    protected function loadSpreadsheetFromFile(string $filename): Spreadsheet
    {
        $spreadsheet = parent::loadSpreadsheetFromFile($filename);

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet->getHighestColumn() === AddressRange::MAX_COLUMN) {
                $this->dropRepeatedColumnsUpToTheLast($sheet);
            }
        }

        return $spreadsheet;
    }

    private function dropRepeatedColumnsUpToTheLast(Worksheet $sheet): void
    {
        $format = fn (?ColumnDimension $column): ?array => $column === null ? null : [
            $column->getWidth(),
            $column->getVisible(),
            $column->getCollapsed(),
            $column->getOutlineLevel(),
            $column->getXfIndex(),
        ];

        $columns = $sheet->getColumnDimensions();
        $last = $format($columns[AddressRange::MAX_COLUMN] ?? null);

        for ($index = AddressRange::MAX_COLUMN_INT; $last !== null && $index > 1; $index--) {
            if ($format($columns[Coordinate::stringFromColumnIndex($index - 1)] ?? null) !== $last) {
                break;
            }

            unset($columns[Coordinate::stringFromColumnIndex($index)]);
        }

        Closure::bind(function () use ($columns): void {
            $this->columnDimensions = $columns;
        }, $sheet, Worksheet::class)();

        $sheet->garbageCollect();
    }
}

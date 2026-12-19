<?php

namespace App\Abstracts;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

abstract class AbstractExporter
{
    public string $contentType;

    /**
     * @param string $fname
     * @param array<int, array<int|string, mixed>> $source
     */
    public function writeToFile(string $fname, array $source): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $rowNumber = 1;

        foreach ($source as $rowData) {
            if (!is_array($rowData)) {
                continue;
            }
            foreach (array_values($rowData) as $column => $value) {
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($column + 1).$rowNumber);
                if (is_string($value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_STRING);
                } else {
                    $cell->setValue($value);
                }
            }
            ++$rowNumber;
        }

        try {
            (new Xlsx($spreadsheet))->save($fname);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }
}

<?php

namespace Tests\Abstracts;

use App\Abstracts\AbstractExporter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\TestCase;

class WriteToFileTest extends TestCase
{
    public function testWritesRowsToXlsx(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');

        try {
            $exporter = new class extends AbstractExporter {};
            $exporter->writeToFile($file, [['Name', 'Count'], ['Example', 3], ['001', '=1+1']]);

            $spreadsheet = IOFactory::load($file);
            self::assertSame([['Name', 'Count'], ['Example', 3], ['001', '=1+1']], $spreadsheet->getActiveSheet()->toArray(null, false, false));
            $spreadsheet->disconnectWorksheets();
        } finally {
            unlink($file);
        }
    }
}
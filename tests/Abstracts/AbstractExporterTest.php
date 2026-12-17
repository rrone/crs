<?php

namespace Tests\Abstracts;

use App\Abstracts\AbstractExporter;
use PHPUnit\Framework\TestCase;

class DummyExporter extends AbstractExporter
{
}

class AbstractExporterTest extends TestCase
{
    private DummyExporter $exporter;

    protected function setUp(): void
    {
        $this->exporter = new DummyExporter('xls');
    }

    public function testGetFileExtension(): void
    {
        $this->assertEquals('xlsx', $this->exporter->fileExtension);
    }

    public function testExportReturnsNullForUnknownFormat(): void
    {
        $unknownExporter = new DummyExporter('unknown');
        $this->assertNull($unknownExporter->export([]));
    }

    public function testExportXLSXWithEmptyData(): void
    {
        $content = [
            'EmptySheet' => [
                'data' => [],
            ],
        ];

        $output = $this->exporter->export($content);
        $this->assertIsString($output);
        $this->assertNotEmpty($output);
    }

    public function testExportXLSXWithDataAndOptions(): void
    {
        $content = [
            'TestSheet' => [
                'data' => [
                    ['Header1', 'Header2', 'Header3'],
                    ['Value 1', 'Value 2', 'Value 3'],
                    ['Longer Value A', 'B', 'C'],
                ],
                'options' => [
                    'freezePane' => 'A2',
                    'horizontalAlignment' => ['A1:C' => 'left'],
                    'selectRange' => 'A2',
                ],
            ],
        ];

        $output = $this->exporter->export($content);
        $this->assertIsString($output);
        $this->assertNotEmpty($output);
    }

    public function testExportXLSXWithLargeDatasetPerformance(): void
    {
        $rows = [];
        $rows[] = ['Col1', 'Col2', 'Col3', 'Col4', 'Col5'];
        for ($i = 0; $i < 2000; ++$i) {
            $rows[] = ["Val A-$i", "Val B-$i", "Val C-$i", "Val D-$i", "Val E-$i"];
        }

        $content = [
            'LargeSheet' => [
                'data' => $rows,
                'options' => [
                    'freezePane' => 'A2',
                    'horizontalAlignment' => ['A1:E' => 'left'],
                    'selectRange' => 'A2',
                ],
            ],
        ];

        $start = microtime(true);
        $output = $this->exporter->export($content);
        $elapsed = microtime(true) - $start;

        $this->assertIsString($output);
        $this->assertNotEmpty($output);
        $this->assertLessThan(5.0, $elapsed, 'Export should complete in under 5 seconds');
    }
}

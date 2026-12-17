<?php

namespace App\Abstracts;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\IOException;
use OpenSpout\Writer\Exception\WriterNotOpenedException;
use OpenSpout\Writer\XLSX\Writer;

abstract class AbstractExporter2
{
    public string $contentType;

    /**
     * @param string $fname
     * @param array<int, array<int|string, mixed>> $source
     * @throws IOException
     * @throws WriterNotOpenedException
     */
    public function writeToFile(string $fname, array $source): void
    {
        $writer = new Writer();

        $writer->openToFile($fname);

        foreach ($source as $rowData) {
            if (!is_array($rowData)) {
                continue;
            }
            $row = Row::fromValues(array_values($rowData));
            $writer->addRow($row);
        }

        $writer->close();
    }
}

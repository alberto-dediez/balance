<?php

declare(strict_types=1);

namespace App\Tests\Unit\DataExchange\Infrastructure\Persistence\Writer;

use App\DataExchange\Domain\Model\Exportation\ExportationFormat;
use App\DataExchange\Infrastructure\Persistence\Writer\SpreadsheetWriter;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\TestCase;

class SpreadsheetWriterTest extends TestCase
{
    private const array ROW = ['=HYPERLINK("x")', '+1', '-2', '@SUM(A1)', 'normal', 42];

    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'spreadsheet_writer_');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testXlsxWritesFormulaLikeValuesAsText(): void
    {
        $this->write(ExportationFormat::Xlsx);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($this->path));
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('=HYPERLINK(&quot;x&quot;)', $sheet);

        $reader = new Reader();
        $reader->open($this->path);

        $cells = [];

        foreach ($reader->getSheetIterator() as $sheetIterator) {
            foreach ($sheetIterator->getRowIterator() as $row) {
                $cells = $row->getCells();
            }
        }

        $reader->close();

        $this->assertCount(6, $cells);
        $this->assertInstanceOf(NumericCell::class, $cells[5]);
        $this->assertSame(42, $cells[5]->getValue());
    }

    public function testCsvPrefixesFormulaLikeValuesWithAnApostrophe(): void
    {
        $this->write(ExportationFormat::Csv);

        $contents = (string) file_get_contents($this->path);
        $contents = str_starts_with($contents, "\xEF\xBB\xBF") ? substr($contents, 3) : $contents;

        $values = str_getcsv(trim($contents), escape: '\\');

        $this->assertSame("'=HYPERLINK(\"x\")", $values[0]);
        $this->assertSame("'+1", $values[1]);
        $this->assertSame("'-2", $values[2]);
        $this->assertSame("'@SUM(A1)", $values[3]);
        $this->assertSame('normal', $values[4]);
        $this->assertSame('42', $values[5]);
    }

    private function write(ExportationFormat $format): void
    {
        $sut = new SpreadsheetWriter();
        $sut->open($this->path, $format);
        $sut->writeRow(self::ROW);
        $sut->close();
    }
}

<?php

namespace Tests\Fixtures;

use Illuminate\Http\UploadedFile;
use ZipArchive;

class MonthlyBidWorkbook
{
    public static function upload(string $month = 'November 2026', ?string $otherMonth = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bid-workbook-');
        try {
            $archive = new ZipArchive;
            $archive->open($path, ZipArchive::OVERWRITE);
            $archive->addFromString('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="747" r:id="rId1"/><sheet name="777" r:id="rId2"/></sheets></workbook>');
            $archive->addFromString('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="worksheets/sheet2.xml"/></Relationships>');
            foreach ([1 => ['747', $month], 2 => ['777', $otherMonth ?? $month]] as $index => [$fleet, $headingMonth]) {
                $archive->addFromString("xl/worksheets/sheet$index.xml", "<worksheet><sheetData>
                    <row><c r='A1'><v>$fleet Bidding Seniority - $headingMonth</v></c></row>
                    <row><c r='A2'><v>1</v></c><c r='B2'><v>Captain Example</v></c><c r='C2'><v>1</v></c><c r='D2'><v>Officer Example</v></c></row>
                    </sheetData></worksheet>");
            }
            $archive->close();

            return UploadedFile::fake()->createWithContent('Monthly Bid List.xlsx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}

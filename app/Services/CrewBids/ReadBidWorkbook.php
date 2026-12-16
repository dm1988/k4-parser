<?php

namespace App\Services\CrewBids;

use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

class ReadBidWorkbook
{
    /** @return array{string, list<array<string, string>>} */
    public function read(string $path, ?string $fleet = null): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            $this->invalid('The workbook must be a readable .xlsx workbook.');
        }
        try {
            $workbook = $this->xml($zip, 'xl/workbook.xml');
            if ((string) ($workbook->xpath('//*[local-name()="workbookPr"]')[0]['date1904'] ?? '') === '1') {
                $this->invalid('The workbook uses an unsupported date system.');
            }
            $sheets = $workbook->xpath('//*[local-name()="sheet"]') ?: [];
            if ($fleet === null) {
                $sheet = $sheets[0] ?? null;
                if ($sheet === null || ! preg_match('/\b(747|777)\s+(?:[a-z]+\s+\d{4}\s+)?Overview\b/i', (string) $sheet['name'], $fleetMatch)) {
                    $this->invalid('Select a 747 or 777 Overview workbook.');
                }
                $fleet = $fleetMatch[1];
            } else {
                $matches = array_filter($sheets, static fn (SimpleXMLElement $tab): bool => (string) $tab['name'] === $fleet);
                if (count($matches) !== 1) {
                    $this->invalid('The monthly bid list needs a unique fleet worksheet.');
                }
                $sheet = reset($matches);
            }
            $strings = [];
            if ($zip->locateName('xl/sharedStrings.xml') !== false) {
                foreach ($this->xml($zip, 'xl/sharedStrings.xml')->xpath('//*[local-name()="si"]') ?: [] as $item) {
                    $strings[] = implode('', array_map(strval(...), $item->xpath('.//*[local-name()="t"]') ?: []));
                }
            }
            $relationships = $this->xml($zip, 'xl/_rels/workbook.xml.rels');
            $relationshipId = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $target = null;
            foreach ($relationships->children() as $relationship) {
                if ((string) $relationship['Id'] === $relationshipId && (string) $relationship['TargetMode'] !== 'External') {
                    $target = (string) $relationship['Target'];
                }
            }
            if ($target === null || str_contains($target, '..')) {
                $this->invalid('The workbook worksheet relationship is invalid.');
            }
            $sheetPath = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/'.$target;
            $rows = [];
            foreach ($this->xml($zip, $sheetPath)->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
                $cells = [];
                foreach ($row->children() as $cell) {
                    $column = preg_replace('/\d/', '', (string) $cell['r']);
                    $value = (string) $cell->v;
                    $cells[$column] = trim(match ((string) $cell['t']) {
                        's' => $strings[(int) $value] ?? '',
                        'inlineStr' => implode('', array_map(strval(...), $cell->xpath('.//*[local-name()="t"]') ?: [])),
                        default => $value,
                    });
                }
                $rows[] = $cells;
            }

            return [$fleet, $rows];
        } finally {
            $zip->close();
        }
    }

    private function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $stat = $zip->statName($name);
        if ($stat === false || $stat['size'] > 8_000_000) {
            $this->invalid('The workbook has missing or oversized worksheet data.');
        }
        $data = $zip->getFromName($name);
        if ($data === false || stripos($data, '<!DOCTYPE') !== false || stripos($data, '<!ENTITY') !== false) {
            $this->invalid('The workbook XML is invalid.');
        }
        $xml = @simplexml_load_string($data, SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            $this->invalid('The workbook XML could not be read.');
        }

        return $xml;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['files' => $message]);
    }
}

<?php
#XlsxReader.php
namespace App\Services\Spreadsheet;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class XlsxReader
{
    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * List all worksheets declared in an OOXML .xlsx workbook in tab order.
     *
     * @return list<array{index: int, name: string, target: string}>
     */
    public function listSheets(string $filePath): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Unable to read the uploaded .xlsx file. Please verify it is a valid Excel workbook.');
        }

        try {
            return $this->extractSheetsMetadata($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * Read a worksheet from an .xlsx file into a 2D array of string cell values.
     *
     * @return array{sheet_name: string, available_sheets: list<string>, rows: array<int, array<int, string|null>>}
     */
    public function readSheet(string $filePath, ?string $preferredSheetName = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to read .xlsx files.');
        }

        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new RuntimeException('Unable to read the uploaded .xlsx file. Please verify it is a valid Excel workbook.');
        }

        try {
            $sheets = $this->extractSheetsMetadata($zip);
            $availableSheets = array_values(array_map(
                static fn (array $s): string => $s['name'],
                $sheets
            ));

            $selectedSheet = $this->resolveTargetSheet($sheets, $preferredSheetName);
            $sheetXml = $zip->getFromName($selectedSheet['target']);
            if ($sheetXml === false) {
                throw new RuntimeException("Worksheet \"{$selectedSheet['name']}\" could not be read from the uploaded .xlsx workbook.");
            }

            $sharedStrings = $this->readSharedStrings($zip);
            $rows = $this->parseWorksheetXml($sheetXml, $sharedStrings);

            return [
                'sheet_name' => $selectedSheet['name'],
                'available_sheets' => $availableSheets,
                'rows' => $rows,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<array{index: int, name: string, target: string}>
     */
    private function extractSheetsMetadata(ZipArchive $zip): array
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        if ($workbookXml === false) {
            throw new RuntimeException('Invalid .xlsx file: xl/workbook.xml was not found.');
        }

        $workbook = $this->loadXml($workbookXml, 'xl/workbook.xml');
        $relsMap = $this->readWorkbookRelationships($zip);

        $sheetNodes = $workbook->sheets->sheet ?? [];
        $sheets = [];
        $idx = 0;

        foreach ($sheetNodes as $sheetEl) {
            $name = trim((string) ($sheetEl['name'] ?? ''));
            if ($name === '') {
                $name = 'Sheet'.($idx + 1);
            }

            $rAttrs = $sheetEl->attributes(self::REL_NS);
            $rId = trim((string) ($rAttrs['id'] ?? ''));
            $target = $rId !== '' && isset($relsMap[$rId])
                ? $relsMap[$rId]
                : 'xl/worksheets/sheet'.($idx + 1).'.xml';

            $sheets[] = [
                'index' => $idx,
                'name' => $name,
                'target' => $target,
            ];
            $idx++;
        }

        if (empty($sheets)) {
            throw new RuntimeException('No worksheets were found inside the uploaded .xlsx workbook.');
        }

        return $sheets;
    }

    /**
     * @param  list<array{index: int, name: string, target: string}>  $sheets
     * @return array{index: int, name: string, target: string}
     */
    private function resolveTargetSheet(array $sheets, ?string $preferredSheetName): array
    {
        $requested = trim((string) ($preferredSheetName ?? ''));
        if ($requested !== '') {
            foreach ($sheets as $sheet) {
                if (mb_strtolower($sheet['name']) === mb_strtolower($requested)) {
                    return $sheet;
                }
            }

            $names = implode(', ', array_map(static fn (array $s): string => $s['name'], $sheets));
            throw new RuntimeException("Worksheet \"{$requested}\" was not found in the workbook. Available sheets: {$names}.");
        }

        // Prefer tabs clearly named for BED-2 first
        foreach ($sheets as $sheet) {
            if (preg_match('/bed\s*[-_]?\s*2/i', $sheet['name']) === 1) {
                return $sheet;
            }
        }

        // Next prefer tabs named for physical plan / targets
        foreach ($sheets as $sheet) {
            if (preg_match('/physical\s*plan|targets?/i', $sheet['name']) === 1) {
                return $sheet;
            }
        }

        return $sheets[0];
    }

    /**
     * @return array<string, string>
     */
    private function readWorkbookRelationships(ZipArchive $zip): array
    {
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relsXml === false) {
            return [];
        }

        $rels = $this->loadXml($relsXml, 'xl/_rels/workbook.xml.rels');
        $map = [];

        foreach ($rels->Relationship ?? [] as $rel) {
            $id = trim((string) ($rel['Id'] ?? ''));
            $target = trim((string) ($rel['Target'] ?? ''));
            if ($id === '' || $target === '') {
                continue;
            }

            $normalized = ltrim(str_replace('\\', '/', $target), '/');
            if (! str_starts_with($normalized, 'xl/')) {
                $normalized = 'xl/'.$normalized;
            }

            $map[$id] = $normalized;
        }

        return $map;
    }

    /**
     * @return array<int, string>
     */
    private function readSharedStrings(ZipArchive $zip): array
    {
        $xmlContent = $zip->getFromName('xl/sharedStrings.xml');
        if ($xmlContent === false) {
            return [];
        }

        $sst = $this->loadXml($xmlContent, 'xl/sharedStrings.xml');
        $strings = [];

        foreach ($sst->si ?? [] as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;

                continue;
            }

            $text = '';
            foreach ($si->r ?? [] as $run) {
                $text .= (string) ($run->t ?? '');
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     * @return array<int, array<int, string|null>>
     */
    private function parseWorksheetXml(string $xmlContent, array $sharedStrings): array
    {
        $worksheet = $this->loadXml($xmlContent, 'worksheet XML');
        $rows = [];

        foreach ($worksheet->sheetData->row ?? [] as $rowEl) {
            $rowCells = [];
            $colCursor = 0;
            $lastNonEmptyCol = -1;

            foreach ($rowEl->c ?? [] as $cellEl) {
                $ref = trim((string) ($cellEl['r'] ?? ''));
                if ($ref !== '' && preg_match('/^([A-Z]+)/i', $ref, $matches) === 1) {
                    $colIdx = $this->columnLettersToIndex($matches[1]);
                } else {
                    $colIdx = $colCursor;
                }
                $colCursor = $colIdx + 1;

                $value = $this->extractCellValue($cellEl, $sharedStrings);
                $rowCells[$colIdx] = $value;
                if (trim($value) !== '') {
                    $lastNonEmptyCol = max($lastNonEmptyCol, $colIdx);
                }
            }

            if ($lastNonEmptyCol < 0) {
                continue;
            }

            $denseRow = [];
            for ($c = 0; $c <= $lastNonEmptyCol; $c++) {
                $denseRow[] = $rowCells[$c] ?? '';
            }
            $rows[] = $denseRow;
        }

        return $rows;
    }

    /**
     * @param  array<int, string>  $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cellEl, array $sharedStrings): string
    {
        $type = (string) ($cellEl['t'] ?? '');

        if ($type === 's') {
            $idx = (int) (string) ($cellEl->v ?? -1);

            return $sharedStrings[$idx] ?? '';
        }

        if ($type === 'inlineStr') {
            if (isset($cellEl->is->t)) {
                return (string) $cellEl->is->t;
            }

            $text = '';
            foreach ($cellEl->is->r ?? [] as $run) {
                $text .= (string) ($run->t ?? '');
            }

            return $text;
        }

        if ($type === 'str') {
            return (string) ($cellEl->v ?? '');
        }

        if ($type === 'b') {
            return ((string) ($cellEl->v ?? '') === '1') ? 'TRUE' : 'FALSE';
        }

        if ($type === 'e') {
            return '';
        }

        return isset($cellEl->v) ? (string) $cellEl->v : '';
    }

    private function columnLettersToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $length = strlen($letters);

        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    private function loadXml(string $xmlContent, string $context): SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlContent, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($xml === false) {
                libxml_clear_errors();
                throw new RuntimeException("Malformed XML encountered while reading {$context} in the .xlsx file.");
            }

            return $xml;
        } finally {
            libxml_use_internal_errors($previous);
        }
    }
}

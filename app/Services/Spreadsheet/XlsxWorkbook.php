<?php
#XlsxWorkbook.php
namespace App\Services\Spreadsheet;

use RuntimeException;
use ZipArchive;

class XlsxWorkbook
{
    public const STYLE_DEFAULT = 0;

    public const STYLE_TITLE = 1;

    public const STYLE_SUBTITLE = 2;

    public const STYLE_META_LABEL = 3;

    public const STYLE_META_VALUE = 4;

    public const STYLE_HEADER_DARK = 5;

    public const STYLE_HEADER_EMERALD = 6;

    public const STYLE_HEADER_INDIGO = 7;

    public const STYLE_HEADER_BLUE = 8;

    public const STYLE_HEADER_AMBER = 9;

    public const STYLE_SECTION_FUNDSOURCE = 10;

    public const STYLE_SECTION_OU = 11;

    public const STYLE_SECTION_PAP = 12;

    public const STYLE_SECTION_SUBHEADER = 13;

    public const STYLE_DATA_TEXT = 14;

    public const STYLE_DATA_TEXT_BOLD = 15;

    public const STYLE_DATA_CENTER = 16;

    public const STYLE_DATA_NUM = 17;

    public const STYLE_DATA_NUM_BOLD = 18;

    public const STYLE_DATA_INT = 19;

    public const STYLE_DATA_PCT = 20;

    public const STYLE_DATA_PCT_GOOD = 21;

    public const STYLE_DATA_PCT_BAD = 22;

    public const STYLE_DATA_VAR_POS = 23;

    public const STYLE_DATA_VAR_NEG = 24;

    public const STYLE_RCA_GOOD = 25;

    public const STYLE_RCA_ALERT = 26;

    public const STYLE_TOTAL_LABEL = 27;

    public const STYLE_TOTAL_NUM = 28;

    /**
     * @var list<XlsxSheet>
     */
    private array $sheets = [];

    /**
     * @var list<string>
     */
    private array $sheetNames = [];

    public function addSheet(string $title): XlsxSheet
    {
        $sanitized = $this->sanitizeSheetName($title);
        $sheet = new XlsxSheet($sanitized);
        $this->sheets[] = $sheet;
        $this->sheetNames[] = $sanitized;

        return $sheet;
    }

    /**
     * Package all worksheets and OOXML metadata into an in-memory .xlsx binary payload.
     */
    public function toBinary(): string
    {
        if (empty($this->sheets)) {
            $this->addSheet('Sheet1');
        }

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required for .xlsx exports.');
        }

        $tempDir = storage_path('framework/cache');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $tempPath = $tempDir.DIRECTORY_SEPARATOR.'bpi_xlsx_'.uniqid('', true).'.xlsx';
        $zip = new ZipArchive;

        try {
            if ($zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to initialize temporary .xlsx archive.');
            }

            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

            foreach ($this->sheets as $index => $sheet) {
                $sheetNumber = $index + 1;
                $zip->addFromString("xl/worksheets/sheet{$sheetNumber}.xml", $sheet->toXml());
            }

            $zip->close();

            $binary = file_get_contents($tempPath);
            if ($binary === false) {
                throw new RuntimeException('Unable to read generated .xlsx archive.');
            }

            return $binary;
        } finally {
            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    /**
     * Convert a 1-based column index into an Excel column letter (e.g. 1 => A, 27 => AA).
     */
    public static function columnLetter(int $colIndex): string
    {
        $colIndex = max(1, $colIndex);
        $letter = '';

        while ($colIndex > 0) {
            $modulo = ($colIndex - 1) % 26;
            $letter = chr(65 + $modulo).$letter;
            $colIndex = intdiv($colIndex - $modulo - 1, 26);
        }

        return $letter;
    }

    public static function cellRef(int $colIndex, int $rowIndex): string
    {
        return self::columnLetter($colIndex).$rowIndex;
    }

    public static function escapeXml(string $value): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function sanitizeSheetName(string $title): string
    {
        $cleaned = preg_replace('/[\[\]\:\*\?\/\\\\]/', ' ', $title) ?? 'Sheet';
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? 'Sheet');
        if ($cleaned === '') {
            $cleaned = 'Sheet';
        }

        $base = mb_substr($cleaned, 0, 31);
        $candidate = $base;
        $counter = 2;

        while (in_array($candidate, $this->sheetNames, true)) {
            $suffix = " ({$counter})";
            $candidate = mb_substr($base, 0, 31 - strlen($suffix)).$suffix;
            $counter++;
        }

        return $candidate;
    }

    private function buildContentTypesXml(): string
    {
        $sheetOverrides = '';
        foreach ($this->sheets as $index => $sheet) {
            $n = $index + 1;
            $sheetOverrides .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$sheetOverrides
            .'</Types>';
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function buildWorkbookXml(): string
    {
        $sheetNodes = '';
        foreach ($this->sheets as $index => $sheet) {
            $n = $index + 1;
            $name = self::escapeXml($sheet->getName());
            $sheetNodes .= "<sheet name=\"{$name}\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheetNodes.'</sheets>'
            .'</workbook>';
    }

    private function buildWorkbookRelsXml(): string
    {
        $rels = '';
        foreach ($this->sheets as $index => $sheet) {
            $n = $index + 1;
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }
        $stylesId = count($this->sheets) + 1;
        $rels .= "<Relationship Id=\"rId{$stylesId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$rels
            .'</Relationships>';
    }

    private function buildStylesXml(): string
    {
        // Custom number formats (>= 164 per OOXML spec)
        $numFmts = [
            164 => '#,##0.00',
            165 => '0.0%',
            166 => '+#,##0.00;-#,##0.00;0.00',
            167 => '#,##0',
        ];
        $numFmtsXml = '<numFmts count="'.count($numFmts).'">';
        foreach ($numFmts as $id => $code) {
            $numFmtsXml .= '<numFmt numFmtId="'.$id.'" formatCode="'.self::escapeXml($code).'"/>';
        }
        $numFmtsXml .= '</numFmts>';

        // Fonts: index 0..10
        $fonts = [
            ['size' => 10, 'bold' => false, 'color' => 'FF0F172A'], // 0: Default 10pt
            ['size' => 13, 'bold' => true,  'color' => 'FFFFFFFF'], // 1: Title white 13pt
            ['size' => 10, 'bold' => true,  'color' => 'FF065F46'], // 2: Subtitle emerald 10pt
            ['size' => 9,  'bold' => true,  'color' => 'FF334155'], // 3: Meta/sub bold slate 9pt
            ['size' => 9,  'bold' => false, 'color' => 'FF0F172A'], // 4: Data 9pt
            ['size' => 9,  'bold' => true,  'color' => 'FFFFFFFF'], // 5: Header/banner white 9pt
            ['size' => 9,  'bold' => true,  'color' => 'FF78350F'], // 6: Amber bold 9pt
            ['size' => 10, 'bold' => true,  'color' => 'FFFFFFFF'], // 7: Fund source banner white 10pt
            ['size' => 10, 'bold' => true,  'color' => 'FF064E3B'], // 8: Emerald bold 10pt
            ['size' => 9,  'bold' => true,  'color' => 'FF0F172A'], // 9: Data/total bold dark 9pt
            ['size' => 9,  'bold' => true,  'color' => 'FF065F46'], // 10: Good/emerald bold 9pt
            ['size' => 9,  'bold' => true,  'color' => 'FF9F1239'], // 11: Bad/rose bold 9pt
            ['size' => 8.5, 'bold' => false, 'color' => 'FF9F1239'], // 12: RCA alert 8.5pt
        ];
        $fontsXml = '<fonts count="'.count($fonts).'">';
        foreach ($fonts as $font) {
            $boldXml = $font['bold'] ? '<b/>' : '';
            $fontsXml .= '<font>'
                .$boldXml
                .'<sz val="'.$font['size'].'"/>'
                .'<color rgb="'.$font['color'].'"/>'
                .'<name val="Calibri"/>'
                .'</font>';
        }
        $fontsXml .= '</fonts>';

        // Fills: 0 = none, 1 = gray125 (reserved by Excel), 2+ custom solid fills
        $fills = [
            ['type' => 'none'],
            ['type' => 'gray125'],
            ['type' => 'solid', 'color' => 'FF064E3B'], // 2: Dark botanic green (Title)
            ['type' => 'solid', 'color' => 'FFECFDF5'], // 3: Mint light (Subtitle / Bold numeric / RCA Good)
            ['type' => 'solid', 'color' => 'FFF1F5F9'], // 4: Slate-100 (Meta label / Subheader)
            ['type' => 'solid', 'color' => 'FFFFFFFF'], // 5: White
            ['type' => 'solid', 'color' => 'FF0F172A'], // 6: Slate-900 (Dark header)
            ['type' => 'solid', 'color' => 'FF065F46'], // 7: Emerald-800 (Emerald header)
            ['type' => 'solid', 'color' => 'FF3730A3'], // 8: Indigo-800 (Indigo header)
            ['type' => 'solid', 'color' => 'FF1E3A8A'], // 9: Blue-900 (Blue header)
            ['type' => 'solid', 'color' => 'FFFDE68A'], // 10: Amber-200 (Amber header)
            ['type' => 'solid', 'color' => 'FF4338CA'], // 11: Indigo-700 (Fund Source section)
            ['type' => 'solid', 'color' => 'FFD1FAE5'], // 12: Emerald-100 (OU section / PCT good)
            ['type' => 'solid', 'color' => 'FFFEF3C7'], // 13: Amber-100 (PAP section)
            ['type' => 'solid', 'color' => 'FFFFE4E6'], // 14: Rose-100 (PCT bad)
            ['type' => 'solid', 'color' => 'FFF0FDF4'], // 15: Green-50 (Var pos)
            ['type' => 'solid', 'color' => 'FFFFF1F2'], // 16: Rose-50 (Var neg / RCA alert)
            ['type' => 'solid', 'color' => 'FFE2E8F0'], // 17: Slate-200 (Grand totals)
        ];
        $fillsXml = '<fills count="'.count($fills).'">';
        foreach ($fills as $fill) {
            if ($fill['type'] === 'solid') {
                $fillsXml .= '<fill><patternFill patternType="solid"><fgColor rgb="'.$fill['color'].'"/></patternFill></fill>';
            } else {
                $fillsXml .= '<fill><patternFill patternType="'.$fill['type'].'"/></fill>';
            }
        }
        $fillsXml .= '</fills>';

        // Borders: 0 = none, 1 = thin slate-300, 2 = thin dark header border
        $bordersXml = '<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'<border>'
            .'<left style="thin"><color rgb="FF475569"/></left>'
            .'<right style="thin"><color rgb="FF475569"/></right>'
            .'<top style="thin"><color rgb="FF475569"/></top>'
            .'<bottom style="thin"><color rgb="FF475569"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>';

        // cellXfs matching STYLE_* constants 0..28 in exact order
        $xfs = [
            self::STYLE_DEFAULT => [0, 0, 0, 0, 'left', 'center', false],
            self::STYLE_TITLE => [0, 1, 2, 0, 'left', 'center', true],
            self::STYLE_SUBTITLE => [0, 2, 3, 1, 'left', 'center', true],
            self::STYLE_META_LABEL => [0, 3, 4, 1, 'left', 'center', true],
            self::STYLE_META_VALUE => [0, 4, 5, 1, 'left', 'center', true],
            self::STYLE_HEADER_DARK => [0, 5, 6, 2, 'center', 'center', true],
            self::STYLE_HEADER_EMERALD => [0, 5, 7, 2, 'center', 'center', true],
            self::STYLE_HEADER_INDIGO => [0, 5, 8, 2, 'center', 'center', true],
            self::STYLE_HEADER_BLUE => [0, 5, 9, 2, 'center', 'center', true],
            self::STYLE_HEADER_AMBER => [0, 6, 10, 2, 'center', 'center', true],
            self::STYLE_SECTION_FUNDSOURCE => [0, 7, 11, 2, 'left', 'center', true],
            self::STYLE_SECTION_OU => [0, 8, 12, 1, 'left', 'center', true],
            self::STYLE_SECTION_PAP => [0, 6, 13, 1, 'left', 'center', true],
            self::STYLE_SECTION_SUBHEADER => [0, 3, 4, 1, 'left', 'center', true],
            self::STYLE_DATA_TEXT => [0, 4, 5, 1, 'left', 'top', true],
            self::STYLE_DATA_TEXT_BOLD => [0, 9, 5, 1, 'left', 'top', true],
            self::STYLE_DATA_CENTER => [0, 3, 5, 1, 'center', 'center', true],
            self::STYLE_DATA_NUM => [164, 4, 5, 1, 'right', 'center', false],
            self::STYLE_DATA_NUM_BOLD => [164, 10, 3, 1, 'right', 'center', false],
            self::STYLE_DATA_INT => [167, 4, 5, 1, 'center', 'center', false],
            self::STYLE_DATA_PCT => [165, 3, 5, 1, 'center', 'center', false],
            self::STYLE_DATA_PCT_GOOD => [165, 10, 12, 1, 'center', 'center', false],
            self::STYLE_DATA_PCT_BAD => [165, 11, 14, 1, 'center', 'center', false],
            self::STYLE_DATA_VAR_POS => [166, 10, 15, 1, 'right', 'center', false],
            self::STYLE_DATA_VAR_NEG => [166, 11, 16, 1, 'right', 'center', false],
            self::STYLE_RCA_GOOD => [0, 10, 3, 1, 'center', 'center', true],
            self::STYLE_RCA_ALERT => [0, 12, 16, 1, 'left', 'top', true],
            self::STYLE_TOTAL_LABEL => [0, 9, 17, 2, 'left', 'center', true],
            self::STYLE_TOTAL_NUM => [164, 9, 17, 2, 'right', 'center', false],
        ];
        ksort($xfs);

        $cellXfsXml = '<cellXfs count="'.count($xfs).'">';
        foreach ($xfs as [$numFmtId, $fontId, $fillId, $borderId, $hAlign, $vAlign, $wrapText]) {
            $applyNumFmt = $numFmtId > 0 ? ' applyNumberFormat="1"' : '';
            $wrapAttr = $wrapText ? ' wrapText="1"' : '';
            $cellXfsXml .= '<xf numFmtId="'.$numFmtId.'" fontId="'.$fontId.'" fillId="'.$fillId.'" borderId="'.$borderId.'" xfId="0"'
                .$applyNumFmt.' applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
                .'<alignment horizontal="'.$hAlign.'" vertical="'.$vAlign.'"'.$wrapAttr.'/>'
                .'</xf>';
        }
        $cellXfsXml .= '</cellXfs>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$numFmtsXml
            .$fontsXml
            .$fillsXml
            .$bordersXml
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .$cellXfsXml
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}

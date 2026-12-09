<?php
#XlsxSheet.php
namespace App\Services\Spreadsheet;

class XlsxSheet
{
    /**
     * @var array<int, array<int, array{type: string, value: mixed, formula: ?string, style: int}>>
     */
    private array $rows = [];

    /**
     * @var array<int, float>
     */
    private array $rowHeights = [];

    /**
     * @var array<int, float>
     */
    private array $columnWidths = [];

    /**
     * @var list<string>
     */
    private array $merges = [];

    private int $freezeRows = 0;

    private int $freezeCols = 0;

    private string $orientation = 'landscape';

    public function __construct(private readonly string $name) {}

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @param  array<int, float>  $widths  Map of 1-based column index => character width
     */
    public function setColumnWidths(array $widths): void
    {
        foreach ($widths as $col => $width) {
            $this->columnWidths[(int) $col] = (float) $width;
        }
    }

    public function freezeRows(int $rows, int $cols = 0): void
    {
        $this->freezeRows = max(0, $rows);
        $this->freezeCols = max(0, $cols);
    }

    public function setOrientation(string $orientation): void
    {
        $this->orientation = $orientation === 'portrait' ? 'portrait' : 'landscape';
    }

    public function setRowHeight(int $row, float $height): void
    {
        $this->rowHeights[$row] = $height;
    }

    public function mergeCells(int $startCol, int $startRow, int $endCol, int $endRow): void
    {
        if ($startCol === $endCol && $startRow === $endRow) {
            return;
        }

        $range = XlsxWorkbook::cellRef($startCol, $startRow).':'.XlsxWorkbook::cellRef($endCol, $endRow);
        if (! in_array($range, $this->merges, true)) {
            $this->merges[] = $range;
        }
    }

    public function setText(int $col, int $row, ?string $value, int $style = XlsxWorkbook::STYLE_DATA_TEXT): void
    {
        $this->rows[$row][$col] = [
            'type' => 's',
            'value' => (string) ($value ?? ''),
            'formula' => null,
            'style' => $style,
        ];
    }

    public function setNumber(int $col, int $row, float|int $value, int $style = XlsxWorkbook::STYLE_DATA_NUM): void
    {
        $this->rows[$row][$col] = [
            'type' => 'n',
            'value' => $value,
            'formula' => null,
            'style' => $style,
        ];
    }

    public function setFormula(
        int $col,
        int $row,
        string $formula,
        float|int|null $cachedValue = null,
        int $style = XlsxWorkbook::STYLE_DATA_NUM,
    ): void {
        $normalized = ltrim(trim($formula), '=');

        $this->rows[$row][$col] = [
            'type' => 'f',
            'value' => $cachedValue,
            'formula' => $normalized,
            'style' => $style,
        ];
    }

    /**
     * Populate a full-width merged banner row while applying border/fill styles across every spanned cell.
     */
    public function fillBannerRow(int $row, int $totalCols, string $text, int $style, float $height = 22.0): void
    {
        $this->setText(1, $row, $text, $style);
        for ($col = 2; $col <= $totalCols; $col++) {
            $this->setText($col, $row, '', $style);
        }
        $this->mergeCells(1, $row, $totalCols, $row);
        $this->setRowHeight($row, $height);
    }

    /**
     * Apply a style uniformly to an empty rectangular cell range (useful before merging header cells).
     */
    public function styleRange(int $startCol, int $startRow, int $endCol, int $endRow, int $style): void
    {
        for ($r = $startRow; $r <= $endRow; $r++) {
            for ($c = $startCol; $c <= $endCol; $c++) {
                if (! isset($this->rows[$r][$c])) {
                    $this->setText($c, $r, '', $style);
                } else {
                    $this->rows[$r][$c]['style'] = $style;
                }
            }
        }
    }

    public function toXml(): string
    {
        $paneXml = '';
        if ($this->freezeRows > 0 || $this->freezeCols > 0) {
            $ySplitAttr = $this->freezeRows > 0 ? ' ySplit="'.$this->freezeRows.'"' : '';
            $xSplitAttr = $this->freezeCols > 0 ? ' xSplit="'.$this->freezeCols.'"' : '';
            $topLeft = XlsxWorkbook::cellRef($this->freezeCols + 1, $this->freezeRows + 1);
            $activePane = $this->freezeRows > 0 && $this->freezeCols > 0
                ? 'bottomRight'
                : ($this->freezeCols > 0 ? 'topRight' : 'bottomLeft');
            $paneXml = '<pane'.$xSplitAttr.$ySplitAttr.' topLeftCell="'.$topLeft.'" activePane="'.$activePane.'" state="frozen"/>';
        }

        $colsXml = '';
        if (! empty($this->columnWidths)) {
            ksort($this->columnWidths);
            $colsXml = '<cols>';
            foreach ($this->columnWidths as $col => $width) {
                $colsXml .= '<col min="'.$col.'" max="'.$col.'" width="'.$width.'" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        ksort($this->rows);
        $rowsXml = '';
        foreach ($this->rows as $rowIndex => $cols) {
            ksort($cols);
            $heightAttr = isset($this->rowHeights[$rowIndex])
                ? ' ht="'.$this->rowHeights[$rowIndex].'" customHeight="1"'
                : '';
            $rowsXml .= '<row r="'.$rowIndex.'"'.$heightAttr.'>';

            foreach ($cols as $colIndex => $cell) {
                $ref = XlsxWorkbook::cellRef($colIndex, $rowIndex);
                $styleAttr = ' s="'.$cell['style'].'"';

                if ($cell['type'] === 'f') {
                    $formulaEscaped = XlsxWorkbook::escapeXml((string) $cell['formula']);
                    $cachedXml = $cell['value'] !== null ? '<v>'.$this->formatNumeric($cell['value']).'</v>' : '';
                    $rowsXml .= '<c r="'.$ref.'"'.$styleAttr.'><f>'.$formulaEscaped.'</f>'.$cachedXml.'</c>';
                } elseif ($cell['type'] === 'n') {
                    $rowsXml .= '<c r="'.$ref.'"'.$styleAttr.'><v>'.$this->formatNumeric($cell['value']).'</v></c>';
                } else {
                    $escaped = XlsxWorkbook::escapeXml((string) $cell['value']);
                    $rowsXml .= '<c r="'.$ref.'"'.$styleAttr.' t="inlineStr"><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
                }
            }

            $rowsXml .= '</row>';
        }

        $mergesXml = '';
        if (! empty($this->merges)) {
            $mergesXml = '<mergeCells count="'.count($this->merges).'">';
            foreach ($this->merges as $range) {
                $mergesXml .= '<mergeCell ref="'.$range.'"/>';
            }
            $mergesXml .= '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView tabSelected="1" workbookViewId="0">'.$paneXml.'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .$colsXml
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .$mergesXml
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="'.$this->orientation.'" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';
    }

    private function formatNumeric(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        $floatVal = (float) $value;
        if (abs($floatVal - round($floatVal)) < 0.0000001) {
            return (string) (int) round($floatVal);
        }

        return rtrim(rtrim(sprintf('%.6F', $floatVal), '0'), '.');
    }
}

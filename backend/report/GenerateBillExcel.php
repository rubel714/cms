<?php

// CORS for your frontend origin
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Expose-Headers: Content-Disposition');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

//===========================================================================================================
//===============================Bill Summary (Excel)========================================================
//===========================================================================================================
// Data, columns, totals and fixed wording are shared with GenerateBill.php
require_once(dirname(__FILE__) . '/bill_summary_common.php');
require(dirname(__FILE__) . "/PhpSpreadsheet/vendor/autoload.php");

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

$fontName = 'Arial';
$fontSize = 10;
$lineHeight = 13.5; // row height in points for one line of 10pt text

$spreadsheet = new Spreadsheet();
$spreadsheet->getDefaultStyle()->getFont()->setName($fontName)->setSize($fontSize);
$spreadsheet->getDefaultStyle()->getFont()->getColor()->setRGB($billColor['dark']);
$spreadsheet->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle($billTitle);
$sheet->setShowGridlines(false);

//===========================================================================================================
// Columns
//===========================================================================================================
$colCount = count($columns);
$colLetter = [];
$colWidths = [];
foreach ($columns as $i => $col) {
    $letter = Coordinate::stringFromColumnIndex($i + 1);
    $columns[$i]['letter'] = $letter;
    $colLetter[$col['key']] = $letter;
    $colWidths[$i + 1] = $col['xlsWidth'];
    $sheet->getColumnDimension($letter)->setWidth($col['xlsWidth']);
}
$lastCol = $columns[$colCount - 1]['letter'];
$totalWidth = array_sum($colWidths);

/** Width, in Excel column-width units, of the columns $from..$to (1-based). */
$spanWidth = function ($from, $to) use ($colWidths) {
    $width = 0;
    for ($i = $from; $i <= $to; $i++) {
        $width += $colWidths[$i];
    }
    return $width;
};

/** The column (between $min and $max) whose right edge is closest to $fraction of the table width. */
$columnNear = function ($fraction, $min, $max) use ($spanWidth, $totalWidth) {
    $best = $min;
    $bestDistance = null;
    for ($i = $min; $i <= $max; $i++) {
        $distance = abs($spanWidth(1, $i) / $totalWidth - $fraction);
        if ($bestDistance === null || $distance < $bestDistance) {
            $best = $i;
            $bestDistance = $distance;
        }
    }
    return $best;
};

/** Rough number of lines a text needs when wrapped in $width column-width units ($charScale: wider for bold or larger text). */
$lineCount = function ($text, $width, $charScale = 0.95) {
    $lines = 0;
    foreach (explode("\n", (string) $text) as $part) {
        $lines += max(1, (int) ceil(mb_strlen($part) * $charScale / max(1, $width - 1)));
    }
    return $lines;
};

/** Rich text from [text, bold] parts; runs do not inherit the cell font, so it is set on each one. */
$richText = function ($parts, $size) use ($fontName, $billColor) {
    $rich = new RichText();
    foreach ($parts as $part) {
        $run = $rich->createTextRun($part[0]);
        $run->getFont()->setName($fontName)->setSize(isset($part[2]) ? $part[2] : $size)->setBold(!empty($part[1]));
        $run->getFont()->getColor()->setRGB($billColor['dark']);
    }
    return $rich;
};

/** Writes a text (or rich text) into the columns $from..$to of the rows $row..$rowTo, merged and wrapped. */
$putText = function ($from, $to, $row, $value, $bold = false, $size = null, $rowTo = null) use ($sheet) {
    $cell = Coordinate::stringFromColumnIndex($from) . $row;
    $rowTo = $rowTo === null ? $row : $rowTo;
    if ($value instanceof RichText) {
        $sheet->setCellValue($cell, $value);
    } else {
        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }
    if ($to > $from || $rowTo > $row) {
        $sheet->mergeCells($cell . ':' . Coordinate::stringFromColumnIndex($to) . $rowTo);
    }
    $style = $sheet->getStyle($cell);
    $style->getAlignment()->setWrapText(true);
    if ($bold) {
        $style->getFont()->setBold(true);
    }
    if ($size !== null) {
        $style->getFont()->setSize($size);
    }
    return $cell;
};

//===========================================================================================================
// Title and logo
//===========================================================================================================
$row = 1;
$sheet->getRowDimension($row)->setRowHeight(42);

// The logo is right-aligned with the last column: it is anchored in the column where it has to start
$logoAnchor = $colCount + 1;
if (is_file($billLogoFile)) {
    $logoHeight = 48;
    $logoSize = getimagesize($billLogoFile);
    $logoWidth = $logoSize ? $logoHeight * $logoSize[0] / $logoSize[1] : $logoHeight * 3;
    $logoAnchor = $colCount;
    $pixels = 0;
    while (true) {
        $pixels += $colWidths[$logoAnchor] * 7 + 5; // column width in pixels
        if ($pixels >= $logoWidth || $logoAnchor == 1) {
            break;
        }
        $logoAnchor--;
    }
    $logo = new Drawing();
    $logo->setName('Logo');
    $logo->setPath($billLogoFile);
    $logo->setHeight($logoHeight);
    $logo->setCoordinates(Coordinate::stringFromColumnIndex($logoAnchor) . $row);
    $logo->setOffsetX((int) max(0, $pixels - $logoWidth));
    $logo->setOffsetY(4);
    $logo->setWorksheet($sheet);
}

// The title stops before the logo and shrinks when long remarks would not fit
$titleParts = [[$billTitle, false, 26]];
if ($Remarks !== '') {
    $titleParts[] = ['  (' . $Remarks . ')', false, 14];
}
$titleCell = $putText(1, max(1, $logoAnchor - 1), $row, $richText($titleParts, 26), false, 26);
$sheet->getStyle($titleCell)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(false)->setShrinkToFit(true);

$row++;
$sheet->getRowDimension($row)->setRowHeight(6);

//===========================================================================================================
// To / From
//===========================================================================================================
$toEnd = $columnNear(0.606, 2, $colCount - 2);
$fromStart = $toEnd + 1;
$toWidth = $spanWidth(1, $toEnd);
$fromWidth = $spanWidth($fromStart, $colCount);

$row++;
$putText(1, $toEnd, $row, 'To:');
$putText($fromStart, $colCount, $row, 'From:');

$row++;
$putText(1, $toEnd, $row, $CustomerName, true, 12);
$putText($fromStart, $colCount, $row, $billText['companyName'], true, 12);
$sheet->getRowDimension($row)->setRowHeight(16 * max($lineCount($CustomerName, $toWidth, 1.3), $lineCount($billText['companyName'], $fromWidth, 1.3)));

$row++;
$companyAddress = implode("\n", $billText['companyAddress']);
$putText(1, $toEnd, $row, $CustomerAddress);
$putText($fromStart, $colCount, $row, $companyAddress);
$sheet->getRowDimension($row)->setRowHeight($lineHeight * max($lineCount($CustomerAddress, $toWidth), $lineCount($companyAddress, $fromWidth)));

$row++;
$sheet->getRowDimension($row)->setRowHeight(8);

$detailRows = [
    ['Attention:  ' . $AttentionName, 'Bill Reference:  ' . $BillNumber],
    ['Designation:  ' . $AttentionDesignation, 'Client Code:  ' . $CustomerCode],
    ['Email:  ' . $AttentionEmail, 'Bill Date:  ' . $BillDate],
];
foreach ($detailRows as $detail) {
    $row++;
    $putText(1, $toEnd, $row, $detail[0]);
    $putText($fromStart, $colCount, $row, $detail[1]);
    $sheet->getRowDimension($row)->setRowHeight($lineHeight * max($lineCount($detail[0], $toWidth), $lineCount($detail[1], $fromWidth)));
}

$row++;
$sheet->getRowDimension($row)->setRowHeight(8);

$row++;
$putText(1, $colCount, $row, $billText['intro']);
$sheet->getRowDimension($row)->setRowHeight($lineHeight * $lineCount($billText['intro'], $totalWidth));

$row++;
$sheet->getRowDimension($row)->setRowHeight(6);

//===========================================================================================================
// Invoice table
//===========================================================================================================
$row++;
$headerRow = $row;
foreach ($columns as $col) {
    $sheet->setCellValue($col['letter'] . $headerRow, $col['label']);
    $sheet->getStyle($col['letter'] . $headerRow)->getAlignment()
        ->setHorizontal($col['align'] == 'right' ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT);
}
$sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow)->applyFromArray([
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $billColor['dark']]],
    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
]);
$sheet->getRowDimension($headerRow)->setRowHeight(20);

$firstDataRow = $headerRow + 1;
$dataRow = $firstDataRow;
foreach ($billItems as $item) {
    foreach ($columns as $col) {
        $raw = isset($item[$col['key']]) ? $item[$col['key']] : '';
        $cell = $col['letter'] . $dataRow;
        if (!empty($col['number']) && is_numeric($raw)) {
            $sheet->setCellValueExplicit($cell, (float) $raw, DataType::TYPE_NUMERIC);
        } else {
            // Kept as text so that style and order numbers do not lose leading zeros
            $sheet->setCellValueExplicit($cell, trim((string) $raw), DataType::TYPE_STRING);
        }
    }
    $dataRow++;
}
$lastItemRow = $dataRow - 1;

if ($lastItemRow >= $firstDataRow) {
    $itemRange = 'A' . $firstDataRow . ':' . $lastCol . $lastItemRow;
    $rowLine = ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $billColor['rowLine']]];
    $sheet->getStyle($itemRange)->applyFromArray(['borders' => ['bottom' => $rowLine, 'horizontal' => $rowLine]]);
    $sheet->getStyle($itemRange)->getAlignment()->setWrapText(true);
}

// Totals: label in the Buyer Name column, Net total highlighted from the label to the last amount column.
// As in the template, a grey line runs above every totals row (so also above Net total) from the label to
// the last amount column, with upright lines after the label and after Amount in FC on the rows above Net total.
$totalLine = ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $billColor['totalLine']]];
$totalsFirstLetter = $colLetter[$totalsLabelKey];
$totalsLastLetter = $colLetter[$totalsLastKey];
if (count($totalRows) > 0 && $lastItemRow >= $firstDataRow) {
    // The line above the first totals row shares its edge with the last invoice row
    $sheet->getStyle($totalsFirstLetter . $lastItemRow . ':' . $totalsLastLetter . $lastItemRow)->applyFromArray(['borders' => ['bottom' => $totalLine]]);
}
foreach ($totalRows as $totalRow) {
    $labelCell = $colLetter[$totalsLabelKey] . $dataRow;
    $sheet->setCellValueExplicit($labelCell, $totalRow['label'], DataType::TYPE_STRING);
    $sheet->getStyle($labelCell)->getFont()->setBold(true);
    $sheet->getStyle($labelCell)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

    foreach ($totalRow['values'] as $key => $amount) {
        $sheet->setCellValueExplicit($colLetter[$key] . $dataRow, round((float) $amount, 2), DataType::TYPE_NUMERIC);
        $sheet->getStyle($colLetter[$key] . $dataRow)->getFont()->setBold($totalRow['boldValues']);
    }

    $sheet->getStyle($labelCell . ':' . $totalsLastLetter . $dataRow)->applyFromArray(['borders' => ['top' => $totalLine]]);
    if ($totalRow['highlight']) {
        $sheet->getStyle($labelCell . ':' . $totalsLastLetter . $dataRow)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $billColor['highlight']]],
        ]);
    } else {
        foreach ([$totalsLabelKey, 'TransactionAmount'] as $key) {
            if ($colLetter[$key] !== $totalsLastLetter) {
                $sheet->getStyle($colLetter[$key] . $dataRow)->applyFromArray(['borders' => ['right' => $totalLine]]);
            }
        }
    }
    $sheet->getRowDimension($dataRow)->setRowHeight(16);
    $dataRow++;
}
$lastTableRow = $dataRow - 1;

// Format and right align the numeric columns
if ($lastTableRow >= $firstDataRow) {
    foreach ($columns as $col) {
        if (empty($col['number'])) {
            continue;
        }
        $range = $col['letter'] . $firstDataRow . ':' . $col['letter'] . $lastTableRow;
        $sheet->getStyle($range)->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle($range)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
    }
}

//===========================================================================================================
// Payment information: bank | bank | terms and contact, with the gateway line under the two banks
//===========================================================================================================
$bank1End = $columnNear(0.317, 1, $colCount - 2);
$bank2End = $columnNear(0.622, $bank1End + 1, $colCount - 1);
$bank1Width = $spanWidth(1, $bank1End);
$bank2Width = $spanWidth($bank1End + 1, $bank2End);
$termsStart = $bank2End + 1;
$termsWidth = $spanWidth($termsStart, $colCount);

$row = $lastTableRow + 2;
$putText(1, $colCount, $row, $billText['paymentHeading'], true, 11);
$sheet->getRowDimension($row)->setRowHeight(18);

// Bank names, with the payment terms beside them over two rows
$row++;
$bankFirstRow = $row;
$termsPlain = $billText['termsBefore'] . $billText['termsBold'] . $billText['termsAfter'];
$putText(1, $bank1End, $row, $billText['banks'][0]['name'], true);
$putText($bank1End + 1, $bank2End, $row, $billText['banks'][1]['name'], true);
$putText($termsStart, $colCount, $row, $richText([
    [$billText['termsBefore'], false],
    [$billText['termsBold'], true],
    [$billText['termsAfter'], false],
], $fontSize), false, null, $row + 1);
$nameLines = max(
    $lineCount($billText['banks'][0]['name'], $bank1Width, 1.05),
    $lineCount($billText['banks'][1]['name'], $bank2Width, 1.05),
    $lineCount($termsPlain, $termsWidth) - 1
);
$sheet->getRowDimension($row)->setRowHeight($lineHeight * $nameLines);

// Account lines, with the contact beside the last two
$sideText = [
    1 => [$billText['contactIntro'], false],
    2 => [$billText['contactName'], true],
];
foreach ($billText['banks'][0]['lines'] as $n => $line) {
    $row++;
    $otherLine = $billText['banks'][1]['lines'][$n];
    $putText(1, $bank1End, $row, $line);
    $putText($bank1End + 1, $bank2End, $row, $otherLine);
    $lines = max($lineCount($line, $bank1Width), $lineCount($otherLine, $bank2Width));
    if (isset($sideText[$n])) {
        $putText($termsStart, $colCount, $row, $sideText[$n][0], $sideText[$n][1]);
        $lines = max($lines, $lineCount($sideText[$n][0], $termsWidth));
    }
    $sheet->getRowDimension($row)->setRowHeight($lineHeight * $lines);
}

// Lines as in the template: above and below the bank details and between the two banks
$paymentLine = ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $billColor['paymentLine']]];
$bank1EndLetter = Coordinate::stringFromColumnIndex($bank1End);
$bank2EndLetter = Coordinate::stringFromColumnIndex($bank2End);
$sheet->getStyle('A' . $bankFirstRow . ':' . $bank2EndLetter . $row)->applyFromArray(['borders' => ['top' => $paymentLine, 'bottom' => $paymentLine]]);
$sheet->getStyle($bank1EndLetter . $bankFirstRow . ':' . $bank1EndLetter . $row)->applyFromArray(['borders' => ['right' => $paymentLine]]);

$row++;
$gatewayCell = $putText(1, $bank2End, $row, $billText['gateway'], true, 8);
$sheet->getStyle('A' . $row . ':' . $bank2EndLetter . $row)->applyFromArray(['borders' => ['top' => $paymentLine, 'bottom' => $paymentLine]]);
$sheet->getStyle($gatewayCell . ':' . Coordinate::stringFromColumnIndex($bank2End) . $row)
    ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($billColor['gateway']);
$sheet->getStyle($gatewayCell)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
$putText($termsStart, $colCount, $row, $billText['contactRole']);
$sheet->getRowDimension($row)->setRowHeight(max($lineHeight, 11.5 * $lineCount($billText['gateway'], $bank1Width + $bank2Width, 0.85)) + 2);

$row++;
$putText($termsStart, $colCount, $row, $billText['contactPhone']);
$sheet->getRowDimension($row)->setRowHeight($lineHeight);

//===========================================================================================================
// Note
//===========================================================================================================
$row += 2;
$noteRow = $row;
$putText(1, $colCount, $noteRow, $richText([[$billText['noteLabel'], true], [$billText['note'], false]], 8), false, 8);
$sheet->getRowDimension($noteRow)->setRowHeight(11.5 * $lineCount($billText['noteLabel'] . $billText['note'], $totalWidth, 0.8));

//===========================================================================================================
// Print setup: A4 landscape, one page wide, table header repeated, "Page X of Y | Confidential" footer
//===========================================================================================================
$pageSetup = $sheet->getPageSetup();
$pageSetup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
$pageSetup->setPaperSize(PageSetup::PAPERSIZE_A4);
$pageSetup->setFitToWidth(1);
$pageSetup->setFitToHeight(0);
$pageSetup->setRowsToRepeatAtTopByStartAndEnd($headerRow, $headerRow);
$pageSetup->setPrintArea('A1:' . $lastCol . $noteRow);
$sheet->getPageMargins()->setTop(0.4)->setBottom(0.55)->setLeft(0.3)->setRight(0.3)->setHeader(0.2)->setFooter(0.25);
$sheet->getHeaderFooter()->setOddFooter('&L&"' . $fontName . ',Regular"&7Page &P of &N   |   ' . $billText['confidential']);
$sheet->setSelectedCell('A1');

//===========================================================================================================
// Save and download
//===========================================================================================================
$ExcelFileName = $billFileBase . '.xlsx';
$FilePath = $OutputFileDirectory . $ExcelFileName;

$writer = new Xlsx($spreadsheet);
$writer->save($FilePath);

// Build a web-accessible URL and redirect to download the Excel file
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'], 3), '/');
$fileUrl = $basePath . '/media/files/' . $ExcelFileName;
header('Location: ' . $fileUrl);
exit;

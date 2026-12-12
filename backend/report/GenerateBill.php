<?php

// CORS for your frontend origin
header('Access-Control-Allow-Origin: *'); // or * if acceptable
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Expose-Headers: Content-Disposition');
// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

//===========================================================================================================
//===============================Bill Summary (PDF)==========================================================
//===========================================================================================================
// Data, columns, totals and fixed wording are shared with GenerateBillExcel.php
require_once(dirname(__FILE__) . '/bill_summary_common.php');
require_once(dirname(__FILE__) . '/TCPDF-master/examples/tcpdf_include.php');

class MYPDF extends TCPDF
{
    public $billTitle = '';
    public $billRemarks = '';
    public $billLogoFile = '';
    public $billCompanyLine = '';
    public $billFooterText = '';
    public $billHeaderLineColor = [255, 199, 0];

    // First page: large title with the logo on the right.
    // Following pages: small logo, "BILL SUMMARY" on the right and the company line.
    public function Header()
    {
        $margins = $this->getMargins();
        $pageWidth = $this->getPageWidth();
        $contentWidth = $pageWidth - $margins['left'] - $margins['right'];

        if ($this->getPage() == 1) {
            $logoWidth = 39.4;
            $logoHeight = 13.4;
            $this->Image($this->billLogoFile, $pageWidth - $margins['right'] - $logoWidth, 5, $logoWidth, $logoHeight, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);

            $this->SetTextColor(0, 0, 0);
            $this->SetFont('helvetica', '', 28);
            $titleWidth = $this->GetStringWidth($this->billTitle) + 3;
            $this->SetXY($margins['left'], 5.5);
            $this->Cell($titleWidth, 13, $this->billTitle, 0, 0, 'L', false, '', 0, false, 'T', 'M');

            if ($this->billRemarks !== '') {
                // Smaller text, dropped slightly so it sits on the title's baseline
                $this->SetFont('helvetica', '', 14);
                $this->SetXY($margins['left'] + $titleWidth, 7.2);
                $this->Cell($contentWidth - $titleWidth - $logoWidth - 6, 13, '(' . $this->billRemarks . ')', 0, 0, 'L', false, '', 1, false, 'T', 'M');
            }
        } else {
            $logoWidth = 31.75;
            $logoHeight = 10.8;
            $this->Image($this->billLogoFile, $margins['left'], 4, $logoWidth, $logoHeight, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);

            $this->SetTextColor(19, 12, 14);
            $this->SetFont('helvetica', 'B', 12);
            $this->SetXY($margins['left'], 4);
            $this->Cell($contentWidth, $logoHeight, strtoupper($this->billTitle), 0, 0, 'R', false, '', 0, false, 'T', 'M');

            $this->SetFont('helvetica', '', 6.5);
            $this->SetXY($margins['left'], 15.6);
            $this->Cell($contentWidth, 3, $this->billCompanyLine, 0, 0, 'L');

            // Yellow rule under the header
            $this->Line($margins['left'], 19.6, $margins['left'] + $contentWidth, 19.6, ['width' => 0.8, 'color' => $this->billHeaderLineColor]);
        }
    }

    // "Page X of Y   |   Confidential"
    public function Footer()
    {
        $this->SetY(-7.5);
        $this->SetTextColor(19, 12, 14);
        $this->SetFont('helvetica', '', 7);
        $text = 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages() . '   |   ' . $this->billFooterText;
        $this->Cell(0, 4, $text, 0, 0, 'L');
    }
}

$pdf = new MYPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->billTitle = $billTitle;
$pdf->billRemarks = $Remarks;
$pdf->billLogoFile = $billLogoFile;
$pdf->billCompanyLine = $billText['companyName'] . '   |   ' . implode(' ', $billText['companyAddress']);
$pdf->billFooterText = $billText['confidential'];

$pdf->SetCreator($billText['companyName']);
$pdf->SetAuthor($billText['companyName']);
$pdf->SetTitle($billTitle . ' ' . $BillNumber);

$pdf->SetMargins(7.6, 24, 7.6);
$pdf->SetAutoPageBreak(true, 12);
$pdf->setCellPaddings(0, 0, 0, 0);
$pdf->SetTextColor(19, 12, 14);
$pdf->SetFont('helvetica', '', 10);
$pdf->AddPage('L');
// The header on the following pages is shorter than the first one
$pdf->SetTopMargin(22.5);

$margins = $pdf->getMargins();
$leftX = $margins['left'];
$contentWidth = $pdf->getPageWidth() - $margins['left'] - $margins['right'];

function billHtml($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

//===========================================================================================================
// To / From
//===========================================================================================================
$textLine = function ($x, $w, $text, $style, $size) use ($pdf) {
    $pdf->SetFont('helvetica', $style, $size);
    $pdf->MultiCell($w, 0, $text, 0, 'L', false, 1, $x, '', true, 0, false, true, 0, 'T', false);
};

$labelLine = function ($x, $w, $labelWidth, $label, $value) use ($pdf) {
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetX($x);
    $pdf->Cell($labelWidth, 0, $label, 0, 0, 'L');
    if ($value === '') {
        $pdf->Ln();
        return;
    }
    $pdf->MultiCell($w - $labelWidth, 0, $value, 0, 'L', false, 1, $x + $labelWidth, '', true, 0, false, true, 0, 'T', false);
};

$toWidth = round($contentWidth * 0.606, 1);
$fromX = $leftX + $toWidth;
$fromWidth = $contentWidth - $toWidth;
$blockTop = $pdf->GetY();

$textLine($leftX, $toWidth - 6, 'To:', '', 10);
$textLine($leftX, $toWidth - 6, $CustomerName, 'B', 12);
if ($CustomerAddress !== '') {
    $textLine($leftX, $toWidth - 6, $CustomerAddress, '', 10);
}
$pdf->Ln(4.4);
$labelLine($leftX, $toWidth - 6, 25, 'Attention:', $AttentionName);
$labelLine($leftX, $toWidth - 6, 25, 'Designation:', $AttentionDesignation);
$labelLine($leftX, $toWidth - 6, 25, 'Email:', $AttentionEmail);
$toBottom = $pdf->GetY();

$pdf->SetY($blockTop);
$textLine($fromX, $fromWidth, 'From:', '', 10);
$textLine($fromX, $fromWidth, $billText['companyName'], 'B', 12);
foreach ($billText['companyAddress'] as $addressLine) {
    $textLine($fromX, $fromWidth, $addressLine, '', 10);
}
$pdf->Ln(4.4);
$labelLine($fromX, $fromWidth, 29, 'Bill Reference:', $BillNumber);
$labelLine($fromX, $fromWidth, 29, 'Client Code:', $CustomerCode);
$labelLine($fromX, $fromWidth, 29, 'Bill Date:', $BillDate);
$fromBottom = $pdf->GetY();

$pdf->SetY(max($toBottom, $fromBottom) + 5);
$textLine($leftX, $contentWidth, $billText['intro'], '', 10);
$pdf->Ln(3);

//===========================================================================================================
// Invoice table. Drawn cell by cell so that a row is never split across pages, the header is repeated on
// every page and each row carries only the light line under it.
//===========================================================================================================
$tableFontSize = 8;
$x = $leftX;
foreach ($columns as $i => $col) {
    $columns[$i]['x'] = $x;
    $columns[$i]['mm'] = $contentWidth * $col['share'];
    $x += $columns[$i]['mm'];
}
$columnIndex = array_flip(array_column($columns, 'key'));

$billRgb = function ($hex) {
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
};

$pageBottom = $pdf->getPageHeight() - $pdf->getBreakMargin();
$pdf->SetAutoPageBreak(false, $pdf->getBreakMargin()); // page breaks are decided row by row below
$pdf->setCellPaddings(1.2, 1, 1.2, 1);
$pdf->SetFont('helvetica', '', $tableFontSize);
$minRowHeight = $pdf->getStringHeight(50, 'X');

$drawTableHeader = function () use ($pdf, $columns, $billColor, $billRgb, $tableFontSize) {
    $height = 6.4;
    $y = $pdf->GetY();
    list($r, $g, $b) = $billRgb($billColor['dark']);
    $pdf->SetFillColor($r, $g, $b);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 9);
    foreach ($columns as $col) {
        $pdf->MultiCell($col['mm'], $height, $col['label'], 0, $col['align'] == 'right' ? 'R' : 'L', true, 0, $col['x'], $y, true, 0, false, true, $height, 'M', true);
    }
    $pdf->SetTextColor($r, $g, $b);
    $pdf->SetFont('helvetica', '', $tableFontSize);
    $pdf->SetY($y + $height);
};

/** Height of a row. $cells maps a column key to ['text' => string, 'bold' => bool, 'align' => 'L'|'R']. */
$rowHeight = function ($cells) use ($pdf, $columns, $minRowHeight, $tableFontSize) {
    $height = $minRowHeight;
    foreach ($columns as $col) {
        if (!isset($cells[$col['key']]) || $cells[$col['key']]['text'] === '') {
            continue;
        }
        $pdf->SetFont('helvetica', empty($cells[$col['key']]['bold']) ? '' : 'B', $tableFontSize);
        $height = max($height, $pdf->getStringHeight($col['mm'], $cells[$col['key']]['text']));
    }
    return $height;
};

$newTablePage = function () use ($pdf, $drawTableHeader) {
    $pdf->AddPage('L');
    $drawTableHeader();
};

/** Draws a row at the current position; $fill = [fromIndex, toIndex, hex] shades part of the row. */
$drawRow = function ($cells, $height, $fill = null) use ($pdf, $columns, $billRgb, $tableFontSize) {
    $y = $pdf->GetY();
    if ($fill !== null) {
        $from = $columns[$fill[0]];
        $to = $columns[$fill[1]];
        $pdf->Rect($from['x'], $y, $to['x'] + $to['mm'] - $from['x'], $height, 'F', [], $billRgb($fill[2]));
    }
    foreach ($columns as $col) {
        if (!isset($cells[$col['key']]) || $cells[$col['key']]['text'] === '') {
            continue;
        }
        $cell = $cells[$col['key']];
        $align = isset($cell['align']) ? $cell['align'] : ($col['align'] == 'right' ? 'R' : 'L');
        $pdf->SetFont('helvetica', empty($cell['bold']) ? '' : 'B', $tableFontSize);
        $pdf->MultiCell($col['mm'], $height, $cell['text'], 0, $align, false, 0, $col['x'], $y, true, 0, false, true, $height, 'T', false);
    }
    $pdf->SetY($y + $height);
};

$drawLine = function ($x1, $x2, $hex) use ($pdf, $billRgb) {
    $y = $pdf->GetY();
    $pdf->Line($x1, $y, $x2, $y, ['width' => 0.15, 'color' => $billRgb($hex)]);
};

$drawTableHeader();

foreach ($billItems as $item) {
    $cells = [];
    foreach ($columns as $col) {
        $raw = isset($item[$col['key']]) ? $item[$col['key']] : '';
        $cells[$col['key']] = ['text' => !empty($col['number']) ? number_format((float) $raw, 2) : trim(str_replace("\r", '', (string) $raw))];
    }
    $height = $rowHeight($cells);
    if ($pdf->GetY() + $height > $pageBottom) {
        $newTablePage();
    }
    $drawRow($cells, $height);
    $drawLine($leftX, $leftX + $contentWidth, $billColor['rowLine']);
}

// Totals: label in the Buyer Name column, Net total highlighted from the label to the last amount column.
// As in the template, a grey line runs above every totals row (so also above Net total) from the label to
// the last amount column, with upright lines after the label and after Amount in FC on the rows above
// Net total. The totals rows stay together on one page.
$highlightFrom = $columnIndex[$totalsLabelKey];
$highlightTo = $columnIndex[$totalsLastKey];

$totalCells = [];
$totalsHeight = 0;
foreach ($totalRows as $n => $totalRow) {
    $cells = [$totalsLabelKey => ['text' => $totalRow['label'], 'bold' => true, 'align' => 'R']];
    foreach ($totalRow['values'] as $key => $amount) {
        $cells[$key] = ['text' => number_format((float) $amount, 2), 'bold' => $totalRow['boldValues']];
    }
    $totalCells[$n] = ['cells' => $cells, 'height' => $rowHeight($cells) + 0.6];
    $totalsHeight += $totalCells[$n]['height'];
}
if (count($totalRows) > 0 && $pdf->GetY() + $totalsHeight > $pageBottom) {
    $newTablePage();
}
$totalLine = ['width' => 0.18, 'color' => $billRgb($billColor['totalLine'])];
$totalsLeft = $columns[$highlightFrom]['x'];
$totalsRight = $columns[$highlightTo]['x'] + $columns[$highlightTo]['mm'];
$totalSeparators = [];
foreach ([$totalsLabelKey, 'TransactionAmount'] as $key) {
    $i = $columnIndex[$key];
    if ($i < $highlightTo) {
        $totalSeparators[] = $columns[$i]['x'] + $columns[$i]['mm'];
    }
}
foreach ($totalRows as $n => $totalRow) {
    $top = $pdf->GetY();
    $height = $totalCells[$n]['height'];
    $drawRow($totalCells[$n]['cells'], $height, $totalRow['highlight'] ? [$highlightFrom, $highlightTo, $billColor['highlight']] : null);
    $pdf->Line($totalsLeft, $top, $totalsRight, $top, $totalLine);
    if (!$totalRow['highlight']) {
        foreach ($totalSeparators as $x) {
            $pdf->Line($x, $top, $x, $top + $height, $totalLine);
        }
    }
}

$pdf->setCellPaddings(0, 0, 0, 0);
$pdf->SetAutoPageBreak(true, $pdf->getBreakMargin());
$pdf->SetX($leftX);
$pdf->Ln(4);

//===========================================================================================================
// Payment information and note. Kept together: when they do not fit on the page they start a new one.
//===========================================================================================================
$bankHtml = [];
foreach ($billText['banks'] as $bank) {
    $bankHtml[] = '<b>' . billHtml($bank['name']) . '</b><br/>' . implode('<br/>', array_map('billHtml', $bank['lines']));
}

$termsHtml = billHtml($billText['termsBefore']) . '<b>' . billHtml($billText['termsBold']) . '</b>' . billHtml($billText['termsAfter'])
    . '<br/><br/>' . billHtml($billText['contactIntro'])
    . '<br/><b>' . billHtml($billText['contactName']) . '</b>'
    . '<br/>' . billHtml($billText['contactRole'])
    . '<br/>' . billHtml($billText['contactPhone']);

// Lines as in the template: above and below the bank details, between the two banks, and under the gateway row
$paymentLine = '0.5px solid #' . $billColor['paymentLine'] . ';';
$bankLines = 'border-top:' . $paymentLine . 'border-bottom:' . $paymentLine;

$paymentHtml = '<table border="0" cellpadding="3" cellspacing="0" width="100%">';
$paymentHtml .= '<tr>';
$paymentHtml .= '<td width="31.7%" style="' . $bankLines . 'border-right:' . $paymentLine . '">' . $bankHtml[0] . '</td>';
$paymentHtml .= '<td width="30.5%" style="' . $bankLines . '">' . $bankHtml[1] . '</td>';
$paymentHtml .= '<td width="37.8%" rowspan="2">' . $termsHtml . '</td>';
$paymentHtml .= '</tr>';
$paymentHtml .= '<tr>';
$paymentHtml .= '<td width="62.2%" colspan="2" style="font-size:7pt;font-weight:bold;background-color:#' . $billColor['gateway'] . ';' . $bankLines . '">' . billHtml($billText['gateway']) . '</td>';
$paymentHtml .= '</tr>';
$paymentHtml .= '</table>';

$noteHtml = '<span style="font-size:7pt;"><b>' . billHtml($billText['noteLabel']) . '</b>' . billHtml($billText['note']) . '</span>';

$renderPayment = function () use ($pdf, $billText, $paymentHtml, $noteHtml) {
    $pdf->Ln(2);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 0, $billText['paymentHeading'], 0, 1, 'L');
    $pdf->Ln(1);
    $pdf->SetFont('helvetica', '', 9);
    $pdf->writeHTML($paymentHtml, true, false, true, false, '');
    $pdf->Ln(1);
    $pdf->writeHTML($noteHtml, true, false, true, false, '');
};

$pdf->startTransaction();
$paymentStartPage = $pdf->getPage();
$renderPayment();
if ($pdf->getPage() != $paymentStartPage) {
    $pdf->rollbackTransaction(true);
    $pdf->AddPage('L');
    $renderPayment();
} else {
    $pdf->commitTransaction();
}

//===========================================================================================================
// Save and show
//===========================================================================================================
$CheckListFileName = $billFileBase . '.pdf';
$SecondFilePath = $OutputFileDirectory . $CheckListFileName;
$pdf->Output($SecondFilePath, 'F'); // save file to disk

// Build a web-accessible URL and redirect to show the PDF
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'], 3), '/'); // go up from /backend/report to site root (/cms)
$fileUrl = $basePath . '/media/files/' . $CheckListFileName;
header('Location: ' . $fileUrl);
exit;

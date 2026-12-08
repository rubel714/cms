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


$PaymentId = isset($_REQUEST['PaymentId']) ? (int) $_REQUEST['PaymentId'] : -1;
if ($PaymentId <= 0) {
    echo "Parameter is invalid";
    exit;
}
include_once('../env.php');
require_once("../source/api/pdolibs/Db.class.php");
$db = new Db();
$siteTitle = reportsitetitleeng;

//===========================================================================================================
//=============================== Money Receipt (template "Money Receipt - Intertek BGD 2026 V1") ===========
//===========================================================================================================
require_once('TCPDF-master/examples/tcpdf_include.php');

define('MR_TEMPLATE_VERSION', '2026 V1');

// Helper function to convert integer to words
function intToWords($number) {
    $ones = array(
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
        6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
        11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
        16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen'
    );

    $tens = array(
        0 => '', 2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'
    );

    if ($number == 0) return 'Zero';

    $number = intval($number);
    $words = '';

    if ($number >= 10000000) { // Crore
        $crore = intval($number / 10000000);
        $words .= intToWords($crore) . ' Crore ';
        $number %= 10000000;
    }

    if ($number >= 100000) { // Lakh
        $lakh = intval($number / 100000);
        $words .= intToWords($lakh) . ' Lakh ';
        $number %= 100000;
    }

    if ($number >= 1000) { // Thousand
        $thousand = intval($number / 1000);
        $words .= intToWords($thousand) . ' Thousand ';
        $number %= 1000;
    }

    if ($number >= 100) { // Hundred
        $hundred = intval($number / 100);
        $words .= $ones[$hundred] . ' Hundred ';
        $number %= 100;
    }

    if ($number >= 20) {
        $words .= $tens[intval($number / 10)] . ' ';
        $number %= 10;
    }

    if ($number > 0) {
        $words .= $ones[$number] . ' ';
    }

    return trim($words);
}

// International numbering (Thousand / Million / Billion) for foreign-currency amounts.
function intToWordsIntl($number) {
    $number = intval($number);
    if ($number == 0) return 'Zero';
    $scales = array(1000000000 => 'Billion', 1000000 => 'Million', 1000 => 'Thousand');
    $words = '';
    foreach ($scales as $size => $name) {
        if ($number >= $size) {
            $words .= intToWords(intval($number / $size)) . ' ' . $name . ' ';
            $number %= $size;
        }
    }
    if ($number > 0) {
        $words .= intToWords($number); // below 1000: same as the Taka words
    }
    return trim($words);
}

// Amount in words in the given currency, e.g. "Five Hundred US Dollars and Fifty Cents Only".
// Taka uses Lakh/Crore; other currencies use Thousand/Million.
function amountToWords($number, $currency) {
    $units = array(
        'BDT'  => array('Taka', 'Paisa'),
        'USD'  => array('US Dollars', 'Cents'),
        'EURO' => array('Euros', 'Cents'),
        'EUR'  => array('Euros', 'Cents'),
        'GBP'  => array('Pounds Sterling', 'Pence'),
    );
    $unit = isset($units[$currency]) ? $units[$currency] : array($currency, 'Cents');

    $totalMinor = (int) round(floatval($number) * 100);
    $major = intdiv($totalMinor, 100);
    $minor = $totalMinor % 100;

    $toWords = ($currency === 'BDT') ? 'intToWords' : 'intToWordsIntl';
    $words = $toWords($major) . ' ' . $unit[0];
    if ($minor > 0) {
        $words .= ' and ' . intToWords($minor) . ' ' . $unit[1];
    }
    return $words . ' Only';
}


$sqlf = "SELECT a.PaymentId, DATE_FORMAT(a.PaymentDate, '%d-%b-%Y') AS PaymentDate
			,a.MRNo,a.RefNo,b.CustomerCode,b.CustomerName, a.PaymentReceiveAmount,
			a.PaymentReceiveCurrencyAmount, cur.CurrencyName, pm.PaymentModeName, a.ChequeNumber,
            case when a.ChequeDate IS NULL then '' else DATE_FORMAT(a.ChequeDate, '%d-%b-%Y') end as ChequeDate,
             c.BankName, a.BankBranchName
			FROM t_payment a
			left join t_customer b on a.CustomerId=b.CustomerId
			left join t_bank c on a.BankId=c.BankId
			left join t_currency cur on a.CurrencyId=cur.CurrencyId
			left join t_paymentmode pm on a.PaymentModeId=pm.PaymentModeId
			where a.PaymentId = $PaymentId;";

$rows = $db->query($sqlf);
if (empty($rows)) {
    echo "Money receipt not found";
    exit;
}
$r = $rows[0];

$MRNo = (string) $r['MRNo'];
$RefNo = (string) $r['RefNo'];
$PaymentDate = (string) $r['PaymentDate'];
$CustomerCode = (string) $r['CustomerCode'];
$CustomerName = (string) $r['CustomerName'];
$PaymentModeName = (string) $r['PaymentModeName'];

// Amount: received currency, plus the BDT equivalent when the currency is not BDT.
$Currency = strtoupper(trim((string) $r['CurrencyName']));
if ($Currency === '') {
    $Currency = 'BDT';
}
$AmountBDT = floatval($r['PaymentReceiveAmount']);
if ($Currency === 'BDT') {
    $AmountText = 'BDT ' . number_format($AmountBDT, 2);
    $AmountInWords = amountToWords($AmountBDT, 'BDT');
} else {
    $AmountCurrency = floatval($r['PaymentReceiveCurrencyAmount']);
    $AmountText = $Currency . ' ' . number_format($AmountCurrency, 2) . '  (BDT ' . number_format($AmountBDT, 2) . ')';
    $AmountInWords = amountToWords($AmountCurrency, $Currency);
}

$BankAndBranch = implode(', ', array_filter(array(trim((string) $r['BankName']), trim((string) $r['BankBranchName']))));
$ChequeRef = trim((string) $r['ChequeNumber']);
if ($r['ChequeDate'] !== '') {
    $ChequeRef .= ($ChequeRef !== '' ? ' ' : '') . 'dated ' . $r['ChequeDate'];
}

$PrintDateTime = date('d-M-Y h:i A');
$PrintBatch = $MRNo . '-' . date('YmdHis');

// Plain-text QR payload so a scan can be matched against the printed receipt.
$QrText = "ITS Labtest Bangladesh Ltd. - Money Receipt\n"
    . "MR No: " . $MRNo . "\n"
    . "Date: " . $PaymentDate . "\n"
    . "Reference: " . $RefNo . "\n"
    . "Customer: " . $CustomerCode . "\n"
    . "Amount: " . $AmountText . "\n"
    . "Mode: " . $PaymentModeName;

$OutputFileDirectory = dirname(__FILE__) . '/../../media/files/';
if (!is_dir($OutputFileDirectory)) {
    mkdir($OutputFileDirectory, 0777, true);
}

$logoFile = dirname(__FILE__) . '/../../image/appmenu/Intertek_Logo.png';

//----------------------------------------------------------------------------------------------------------
// Drawing helpers. Colours and widths follow the Word template.
//----------------------------------------------------------------------------------------------------------
$C_TEXT   = array(19, 12, 14);    // 130C0E
$C_MUTED  = array(102, 102, 102); // 666666
$C_YELLOW = array(255, 199, 0);   // FFC700
$C_LABEL  = array(231, 230, 230); // E7E6E6
$C_STRIP  = array(245, 245, 245); // F5F5F5
$C_RULE   = array(207, 207, 207); // CFCFCF
$C_SIGN   = array(119, 119, 119); // 777777

function mr_cell($pdf, $x, $y, $w, $h, $txt, $size, $style = '', $align = 'L', $color = null, $fill = null, $stretch = 1)
{
    $pdf->SetXY($x, $y);
    $pdf->SetFont('helvetica', $style, $size);
    if ($color) {
        $pdf->SetTextColor($color[0], $color[1], $color[2]);
    }
    if ($fill) {
        $pdf->SetFillColor($fill[0], $fill[1], $fill[2]);
    }
    $pdf->Cell($w, $h, $txt, 0, 0, $align, $fill ? true : false, '', $stretch, false, 'T', 'M');
}

function mr_hline($pdf, $x1, $x2, $y, $width, $color)
{
    $pdf->SetLineStyle(array('width' => $width, 'color' => $color, 'dash' => 0));
    $pdf->Line($x1, $y, $x2, $y);
}

// One copy of the receipt inside a bordered box at ($bx, $by).
function mr_draw_copy($pdf, $bx, $by, $bw, $bh, $copyName, $showQr)
{
    global $C_TEXT, $C_MUTED, $C_YELLOW, $C_LABEL, $C_STRIP, $C_RULE, $C_SIGN, $logoFile;
    global $MRNo, $RefNo, $PaymentDate, $PrintDateTime, $CustomerName, $CustomerCode, $AmountText,
        $PaymentModeName, $AmountInWords, $BankAndBranch, $ChequeRef, $QrText;

    // Outer frame
    $pdf->SetLineStyle(array('width' => 0.35, 'color' => $C_TEXT, 'dash' => 0));
    $pdf->Rect($bx, $by, $bw, $bh, 'D');

    $ix = $bx + 4;
    $iw = $bw - 8;
    $y = $by + 3;

    // Header: logo | MONEY RECEIPT | <COPY> (yellow)
    if (is_file($logoFile)) {
        $pdf->Image($logoFile, $ix, $y + 0.3, 29, 0, 'PNG', '', '', false, 300, '', false, false, 0, false, false, false);
    }
    mr_cell($pdf, $ix, $y, $iw, 10.5, 'MONEY RECEIPT', 13, 'B', 'C', $C_TEXT); // centred on the copy
    mr_cell($pdf, $ix + 143, $y, $iw - 143, 10.5, $copyName, 13, '', 'C', $C_TEXT, $C_YELLOW);

    // Company and address, underlined in yellow
    $y += 11.5;
    mr_cell($pdf, $ix, $y, $iw, 4, 'ITS Labtest Bangladesh Ltd.  |  Phoenix Tower (2nd & 3rd Floors), 407, Tejgaon Industrial Area, Dhaka - 1208', 6, '', 'L', $C_TEXT);
    mr_hline($pdf, $ix, $ix + $iw, $y + 4.4, 0.6, $C_YELLOW);

    // Receipt info strip
    $y += 6.5;
    $strip = array(
        array(48.6, 'Receipt No.', $MRNo),
        array(53.7, 'Reference', $RefNo),
        array(40.9, 'Date', $PaymentDate),
        array($iw - 143.2, 'Printed', $PrintDateTime),
    );
    $sx = $ix;
    foreach ($strip as $s) {
        $pdf->SetFillColor($C_STRIP[0], $C_STRIP[1], $C_STRIP[2]);
        $pdf->Rect($sx, $y, $s[0], 7.5, 'F');
        mr_cell($pdf, $sx + 1, $y + 0.4, $s[0] - 2, 3.2, $s[1], 5.5, '', 'L', $C_MUTED);
        mr_cell($pdf, $sx + 1, $y + 3.6, $s[0] - 2, 3.5, $s[2], 7, 'B', 'L', $C_TEXT);
        $sx += $s[0];
    }

    // Details table: label | value | label | value
    $y += 9.5;
    $lw1 = 30.7;
    $vw1 = 76.7;
    $lw2 = 28.1;
    $vw2 = $iw - $lw1 - $vw1 - $lw2;
    $rh = 5.5;
    $pad = 1;

    $twoPairRow = function ($y, $l1, $v1, $l2, $v2) use ($pdf, $ix, $iw, $lw1, $vw1, $lw2, $vw2, $rh, $pad, $C_LABEL, $C_TEXT, $C_RULE) {
        $pdf->SetFillColor($C_LABEL[0], $C_LABEL[1], $C_LABEL[2]);
        $pdf->Rect($ix, $y, $lw1, $rh, 'F');
        $pdf->Rect($ix + $lw1 + $vw1, $y, $lw2, $rh, 'F');
        mr_cell($pdf, $ix + $pad, $y, $lw1 - 2 * $pad, $rh, $l1, 6.5, 'B', 'L', $C_TEXT);
        mr_cell($pdf, $ix + $lw1 + $pad, $y, $vw1 - 2 * $pad, $rh, $v1, 7, '', 'L', $C_TEXT);
        mr_cell($pdf, $ix + $lw1 + $vw1 + $pad, $y, $lw2 - 2 * $pad, $rh, $l2, 6.5, 'B', 'L', $C_TEXT);
        mr_cell($pdf, $ix + $lw1 + $vw1 + $lw2 + $pad, $y, $vw2 - 2 * $pad, $rh, $v2, 7, '', 'L', $C_TEXT);
        mr_hline($pdf, $ix, $ix + $iw, $y + $rh, 0.1, $C_RULE);
    };

    $twoPairRow($y, 'Received from', $CustomerName, 'Customer code', $CustomerCode);
    $y += $rh;
    $twoPairRow($y, 'Amount', $AmountText, 'Payment mode', $PaymentModeName);
    $y += $rh;

    // Amount in words spans the three value columns
    $wordsH = 8;
    $pdf->SetFillColor($C_LABEL[0], $C_LABEL[1], $C_LABEL[2]);
    $pdf->Rect($ix, $y, $lw1, $wordsH, 'F');
    mr_cell($pdf, $ix + $pad, $y, $lw1 - 2 * $pad, $wordsH, 'Amount in words', 6.5, 'B', 'L', $C_TEXT);
    $pdf->SetFont('helvetica', 'B', 7);
    $pdf->SetTextColor($C_TEXT[0], $C_TEXT[1], $C_TEXT[2]);
    $pdf->MultiCell($iw - $lw1 - 2 * $pad, $wordsH, strtoupper($AmountInWords), 0, 'L', false, 0,
        $ix + $lw1 + $pad, $y, true, 0, false, true, $wordsH, 'M', true);
    mr_hline($pdf, $ix, $ix + $iw, $y + $wordsH, 0.1, $C_RULE);
    $y += $wordsH + 1.5;

    $twoPairRow($y, 'Bank / branch', $BankAndBranch, 'Cheque / txn ref.', $ChequeRef);
    $y += $rh;

    // Validation (QR) and status
    $y += 2;
    $vh = 14;
    $cw = 52.4;
    $statusX = $ix + $iw - $cw; // status box sits at the right edge
    mr_hline($pdf, $ix, $ix + $iw, $y, 0.15, $C_TEXT);
    mr_hline($pdf, $ix, $ix + $iw, $y + $vh, 0.15, $C_TEXT);
    if ($showQr) {
        mr_cell($pdf, $ix + 1, $y + 0.5, 20, 3, 'Validation', 5.5, '', 'L', $C_MUTED);
        $pdf->write2DBarcode($QrText, 'QRCODE,M', $ix + 22, $y + 1, 12, 12,
            array('border' => false, 'padding' => 0, 'fgcolor' => $C_TEXT, 'bgcolor' => false), 'N');
    }
    $pdf->SetFillColor($C_YELLOW[0], $C_YELLOW[1], $C_YELLOW[2]);
    $pdf->Rect($statusX, $y, $cw, $vh, 'F');
    mr_cell($pdf, $statusX, $y + 3, $cw, 3.5, 'Status', 5.5, '', 'C', $C_TEXT);
    mr_cell($pdf, $statusX, $y + 6.5, $cw, 4, 'SUBJECT TO REALISATION', 7, 'B', 'C', $C_TEXT);
    $y += $vh;

    // Signature lines (signed by hand above the line)
    $lineY = $y + 9;
    mr_hline($pdf, $ix, $ix + 56, $lineY, 0.15, $C_SIGN);
    $authX = $ix + $iw - 56; // "Authorised by" sits at the right edge
    mr_hline($pdf, $authX, $authX + 56, $lineY, 0.15, $C_SIGN);
    mr_cell($pdf, $ix, $lineY + 0.5, 56, 3.5, 'Received by', 6.5, '', 'C', $C_TEXT);
    mr_cell($pdf, $authX, $lineY + 0.5, 56, 3.5, 'Authorised by', 6.5, '', 'C', $C_TEXT);

    // Micro-print security line along the bottom of the box
    $pdf->SetFont('dejavusans', '', 3);
    $pdf->SetTextColor($C_MUTED[0], $C_MUTED[1], $C_MUTED[2]);
    $unit = 'Intertek • Bangladesh • Money Receipt • ';
    $micro = '';
    while ($pdf->GetStringWidth($micro . $unit) < $bw - 2) {
        $micro .= $unit;
    }
    $pdf->SetXY($bx + 1, $by + $bh - 2.6);
    $pdf->Cell($bw - 2, 2, rtrim($micro, ' •'), 0, 0, 'C', false, '', 0, false, 'T', 'M');
}

// Dotted "cut here" guide between two copies
function mr_draw_cut($pdf, $x, $w, $y)
{
    global $C_MUTED;
    $pdf->SetLineStyle(array('width' => 0.2, 'color' => $C_MUTED, 'dash' => '0.4,1.2'));
    $pdf->Line($x + 6, $y, $x + $w - 18, $y);
    $pdf->SetLineStyle(array('dash' => 0));
    $pdf->SetTextColor($C_MUTED[0], $C_MUTED[1], $C_MUTED[2]);
    $pdf->SetFont('dejavusans', '', 8);
    $pdf->SetXY($x, $y - 2);
    $pdf->Cell(6, 4, '✂', 0, 0, 'L', false, '', 0, false, 'T', 'M');
    $pdf->SetFont('helvetica', '', 6);
    $pdf->SetXY($x + $w - 17, $y - 2);
    $pdf->Cell(17, 4, 'CUT HERE', 0, 0, 'R', false, '', 0, false, 'T', 'M');
}

//----------------------------------------------------------------------------------------------------------
// Page: three copies on one A4 sheet
//----------------------------------------------------------------------------------------------------------
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(7, 5, 7);
$pdf->SetAutoPageBreak(false, 0);
$pdf->setCellPaddings(0, 0, 0, 0);
$pdf->SetTitle('Money Receipt ' . $MRNo);
$pdf->SetCreator($siteTitle);
$pdf->AddPage();

$left = 7;
$width = 196;
$blockH = 88;
$cutGap = 6;
$y = 5;

$copies = array(
    array('CUSTOMER COPY', true),
    array('OFFICE COPY', true),
    array('VOUCHER COPY', true),
);
foreach ($copies as $i => $copy) {
    mr_draw_copy($pdf, $left, $y, $width, $blockH, $copy[0], $copy[1]);
    $y += $blockH;
    if ($i < count($copies) - 1) {
        mr_draw_cut($pdf, $left, $width, $y + $cutGap / 2);
        $y += $cutGap;
    }
}

// Footer
mr_cell($pdf, $left, $y + 2, $width, 3, 'System-generated controlled form  |  Template version ' . MR_TEMPLATE_VERSION . '  |  Print batch ' . $PrintBatch, 6, '', 'C', $C_MUTED);


$FileName = $MRNo . '_' . date("Y_m_d_H_i_s") . '_money_receipt.pdf';
$pdf->Output($OutputFileDirectory . $FileName, 'F'); // save file to disk

// Build a web-accessible URL and redirect to show the PDF
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'], 3), '/'); // go up from /backend/report to site root (/cms)
$fileUrl = $basePath . '/media/files/' . $FileName;
header('Location: ' . $fileUrl);
exit;

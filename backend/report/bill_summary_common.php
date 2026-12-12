<?php

/**
 * Data, columns, totals and fixed wording shared by the two Bill Summary exports:
 * GenerateBill.php (PDF) and GenerateBillExcel.php (Excel).
 * Layout follows the "Bill Summary - Bangladesh" template.
 */

$BillId = isset($_REQUEST['BillId']) ? (int) $_REQUEST['BillId'] : 0;
if ($BillId <= 0) {
    echo "Parameter is invalid";
    exit;
}

// Print options default to on so existing links keep the full layout
$IsPrintAmountBDT = isset($_REQUEST['IsPrintAmountBDT']) ? (int) $_REQUEST['IsPrintAmountBDT'] : 1;
$IsPrintStyle = isset($_REQUEST['IsPrintStyle']) ? (int) $_REQUEST['IsPrintStyle'] : 1;
$IsPrintMerchandiser = isset($_REQUEST['IsPrintMerchandiser']) ? (int) $_REQUEST['IsPrintMerchandiser'] : 1;
$IsPrintOrderNo = isset($_REQUEST['IsPrintOrderNo']) ? (int) $_REQUEST['IsPrintOrderNo'] : 1;
$IsPrintServiceType = isset($_REQUEST['IsPrintServiceType']) ? (int) $_REQUEST['IsPrintServiceType'] : 1;
$showBDT = ($IsPrintAmountBDT == 1);

include_once(dirname(__FILE__) . '/../env.php');
require_once(dirname(__FILE__) . '/../source/api/pdolibs/Db.class.php');
$db = new Db();

$billLogoFile = dirname(__FILE__) . '/../../image/appmenu/Intertek_Logo.png';

$OutputFileDirectory = dirname(__FILE__) . '/../../media/files/';
if (!is_dir($OutputFileDirectory)) {
    mkdir($OutputFileDirectory, 0777, true);
}

//===========================================================================================================
// Bill header
//===========================================================================================================
$CustomerCode = "";
$CustomerName = "";
$CustomerAddress = "";
$AttentionName = "";
$AttentionDesignation = "";
$AttentionEmail = "";
$BillNumber = "";
$Remarks = "";
$BillDate = "";

$TotalBaseAmount = 0;
$TotalTransactionAmount = 0;
$RebatePercentage = 0;
$RebateAmount = 0;
$RebateAmountUSD = 0;
$VATPercentage = 0;
$VATAmount = 0;
$VATAmountUSD = 0;
$TaxPercentage = 0;
$TaxAmount = 0;
$TaxAmountUSD = 0;
$Total = 0;
$TotalUSD = 0;

$sqlm = "SELECT b.CustomerCode, b.CustomerName, b.CompanyAddress, b.CompanyName, b.Designation, b.CompanyEmail,
a.Remarks, a.BillNumber, a.BillDate,
ifnull(a.TotalBaseAmount,0) as TotalBaseAmount,ifnull(a.TotalTransactionAmount,0) as TotalTransactionAmount, ifnull(a.RebatePercentage,0) as RebatePercentage,
ifnull(a.RebateAmount,0) as RebateAmount, ifnull(a.RebateAmountUSD,0) as RebateAmountUSD,
ifnull(a.VATPercentage,0) as VATPercentage, ifnull(a.VATAmount,0) as VATAmount, ifnull(a.VATAmountUSD,0) as VATAmountUSD,
ifnull(a.TaxPercentage,0) as TaxPercentage, ifnull(a.TaxAmount,0) as TaxAmount, ifnull(a.TaxAmountUSD,0) as TaxAmountUSD
FROM t_bill a
inner join t_customer b on a.CustomerId=b.CustomerId
where a.BillId=$BillId;";

$sqlmresult = $db->query($sqlm);

foreach ($sqlmresult as $result) {
    $CustomerCode = (string) $result['CustomerCode'];
    $CustomerName = (string) $result['CustomerName'];
    $CustomerAddress = trim((string) $result['CompanyAddress']);
    // "Contact Person" on the Client form is stored in CompanyName
    $AttentionName = trim((string) $result['CompanyName']);
    $AttentionDesignation = trim((string) $result['Designation']);
    $AttentionEmail = trim((string) $result['CompanyEmail']);
    $BillNumber = (string) $result['BillNumber'];
    $Remarks = trim((string) $result['Remarks']);
    $BillDate = date('d/m/Y', strtotime($result['BillDate']));

    $TotalBaseAmount = $result['TotalBaseAmount'];
    $TotalTransactionAmount = $result['TotalTransactionAmount'];
    $RebatePercentage = $result['RebatePercentage'];
    $RebateAmount = $result['RebateAmount'];
    $RebateAmountUSD = $result['RebateAmountUSD'];
    $VATPercentage = $result['VATPercentage'];
    $VATAmount = $result['VATAmount'];
    $VATAmountUSD = $result['VATAmountUSD'];
    $TaxPercentage = $result['TaxPercentage'];
    $TaxAmount = $result['TaxAmount'];
    $TaxAmountUSD = $result['TaxAmountUSD'];
    $Total = $TotalBaseAmount - $RebateAmount - $VATAmount - $TaxAmount;
    $TotalUSD = $TotalTransactionAmount - $RebateAmountUSD - $VATAmountUSD - $TaxAmountUSD;
}

//===========================================================================================================
// Bill items
//===========================================================================================================
$sqlf = "SELECT DATE_FORMAT(STR_TO_DATE(b.TransactionDate, '%d%m%Y'), '%d/%m/%Y') as TransactionDate,
		b.GeneralDescription9,b.TransactionReference,b.GeneralDescription11,b.GeneralDescription17,
		b.OrderNumber,b.TransactionAmount, b.ExchangeRate, b.BaseAmount,b.GeneralDescription14,b.GeneralDescription20
		FROM t_billitems a
		inner join t_invoiceitems b on a.InvoiceItemId=b.InvoiceItemId
		where a.BillId=$BillId
		order by a.BillItemId ASC;";

$billItems = $db->query($sqlf);

//===========================================================================================================
// Columns. 'width' is the relative width in the PDF (the template grid, adjusted so that invoice numbers
// fit on one line) and 'xlsWidth' the Excel column width. Hidden columns are dropped and the PDF widths
// are rescaled over what is left.
//===========================================================================================================
$columns = [
    ['key' => 'TransactionDate', 'label' => 'Invoice Date', 'width' => 1300, 'xlsWidth' => 13, 'align' => 'left', 'visible' => true],
    ['key' => 'TransactionReference', 'label' => 'Invoice Number', 'width' => 1950, 'xlsWidth' => 22, 'align' => 'left', 'visible' => true],
    ['key' => 'GeneralDescription9', 'label' => 'Report Number', 'width' => 1750, 'xlsWidth' => 17, 'align' => 'left', 'visible' => true],
    ['key' => 'GeneralDescription11', 'label' => 'Buyer Name', 'width' => 1540, 'xlsWidth' => 22, 'align' => 'left', 'visible' => true],
    ['key' => 'TransactionAmount', 'label' => 'Amount in FC', 'width' => 1350, 'xlsWidth' => 15, 'align' => 'right', 'visible' => true, 'number' => true],
    ['key' => 'ExchangeRate', 'label' => 'Ex. Rate', 'width' => 900, 'xlsWidth' => 10, 'align' => 'right', 'visible' => $showBDT, 'number' => true],
    ['key' => 'BaseAmount', 'label' => 'Amount in BDT', 'width' => 1500, 'xlsWidth' => 16, 'align' => 'right', 'visible' => $showBDT, 'number' => true],
    ['key' => 'GeneralDescription17', 'label' => 'Style No.', 'width' => 1350, 'xlsWidth' => 16, 'align' => 'left', 'visible' => ($IsPrintStyle == 1)],
    ['key' => 'OrderNumber', 'label' => 'Order No.', 'width' => 1300, 'xlsWidth' => 14, 'align' => 'left', 'visible' => ($IsPrintOrderNo == 1)],
    ['key' => 'GeneralDescription14', 'label' => 'Merchandiser', 'width' => 1550, 'xlsWidth' => 18, 'align' => 'left', 'visible' => ($IsPrintMerchandiser == 1)],
    ['key' => 'GeneralDescription20', 'label' => 'Service', 'width' => 1168, 'xlsWidth' => 12, 'align' => 'left', 'visible' => ($IsPrintServiceType == 1)],
];

$columns = array_values(array_filter($columns, function ($col) {
    return $col['visible'];
}));

// Share of the table width each visible column takes in the PDF
$declaredWidth = array_sum(array_column($columns, 'width'));
foreach ($columns as $i => $col) {
    $columns[$i]['share'] = $col['width'] / $declaredWidth;
}

// The totals label sits in the Buyer Name column; the figures end in this column
$totalsLabelKey = 'GeneralDescription11';
$totalsLastKey = $showBDT ? 'BaseAmount' : 'TransactionAmount';

//===========================================================================================================
// Totals rows. Each row: label, values keyed by column, whether the figures are bold, and whether the row
// carries the Net total highlight. Calculation is unchanged from the previous export.
//===========================================================================================================
function billPercentLabel($percentage)
{
    return rtrim(rtrim(number_format((float) $percentage, 2, '.', ''), '0'), '.');
}

$totalRows = [];
if (count($billItems) > 0) {
    // Without the BDT column the charge figures have nowhere to go, so they move to the FC column
    $chargeRow = function ($label, $bdtValue, $fcValue, $boldValues = false, $highlight = false) use ($showBDT) {
        return [
            'label' => $label,
            'values' => $showBDT ? ['BaseAmount' => $bdtValue] : ['TransactionAmount' => $fcValue],
            'boldValues' => $boldValues,
            'highlight' => $highlight,
        ];
    };

    $subtotalValues = ['TransactionAmount' => $TotalTransactionAmount];
    if ($showBDT) {
        $subtotalValues['BaseAmount'] = $TotalBaseAmount;
    }
    $totalRows[] = ['label' => 'Subtotal =', 'values' => $subtotalValues, 'boldValues' => true, 'highlight' => false];

    if ($RebatePercentage > 0) {
        $totalRows[] = $chargeRow('Rebate @ ' . billPercentLabel($RebatePercentage) . '% =', $RebateAmount, $RebateAmountUSD);
    }
    if ($VATPercentage > 0) {
        $totalRows[] = $chargeRow('VAT @ ' . billPercentLabel($VATPercentage) . '% =', $VATAmount, $VATAmountUSD);
    }
    if ($TaxPercentage > 0) {
        $totalRows[] = $chargeRow('Tax @ ' . billPercentLabel($TaxPercentage) . '% =', $TaxAmount, $TaxAmountUSD);
    }

    $totalRows[] = $chargeRow('Net total =', $Total, $TotalUSD, true, true);
}

//===========================================================================================================
// Fixed wording from the template
//===========================================================================================================
$billTitle = 'Bill Summary';

$billText = [
    'companyName' => 'ITS Labtest Bangladesh Ltd.',
    'companyAddress' => ['Phoenix Tower (2nd & 3rd Floors),', '407, Tejgaon Industrial Area, Dhaka - 1208'],
    'intro' => 'Please find below a summary of invoices raised for services provided.',
    'paymentHeading' => 'Payment Information',
    'banks' => [
        [
            'name' => 'Standard Chartered Bank (SCB)',
            'lines' => ['A/C Name: ITS LABTEST BANGLADESH LTD', 'A/C Number: 01-2334178-01', 'Branch: Gulshan'],
        ],
        [
            'name' => 'The Hongkong and Shanghai Banking Corporation (HSBC)',
            'lines' => ['A/C Name: ITS LABTEST BANGLADESH LTD', 'A/C Number: 001-289438-011', 'Branch: Gulshan'],
        ],
    ],
    'termsBefore' => 'Please arrange payment within 15 days of the invoice date, quoting the ',
    'termsBold' => 'Bill Reference No. and relevant Invoice Number(s)',
    'termsAfter' => '.',
    'contactIntro' => 'For payment-related queries, please contact:',
    'contactName' => 'Sheikh Zahid Hussain',
    'contactRole' => 'Credit Management',
    'contactPhone' => '+880 1709-659195',
    'gateway' => 'Online payment gateway: https://invoice.sslcommerz.com/invoice-form?&refer=5F868A8E0553C',
    'noteLabel' => 'Note:',
    'note' => ' This VAT exemption is applicable only to eligible 100% export-oriented industries under SRO No. 188-Ain/2019/45-Mushok dated 13 June 2019, pursuant to section 126(1) of the VAT Act, 2012. If you are not eligible for VAT exemption under the above SRO, please inform us so that the invoice can be revised to include the applicable VAT. The service receiver will be responsible for any claim or penalty arising from ineligibility for the VAT exemption.',
    'confidential' => 'Confidential',
];

// Colours from the template
$billColor = [
    'dark' => '130C0E',      // table header fill and body text
    'rowLine' => 'D9D9D9',   // line under each invoice row
    'totalLine' => 'A6A6A6', // line above the Net total row
    'highlight' => 'FFC000', // Net total fill
    'gateway' => 'F2F2F2',   // online payment gateway fill
    'paymentLine' => 'BFBFBF', // lines around the bank details and the gateway row
    'headerLine' => 'FFC700',  // rule under the header of the following pages
];

$billFileBase = 'bill_' . str_replace('/', '_', $BillNumber) . '_date_' . date("Y_m_d_H_i_s");

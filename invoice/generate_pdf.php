<?php
ob_start();

/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
   exit;
}

/* ===============================
   DB + AUTH + AUTOLOAD
================================ */
require_once("../config/database.php");
require_once("../helpers/auth.php");
require_once("../vendor/autoload.php");

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===============================
   RESPONSE FUNCTION
================================ */
function response($success, $message, $data = null, $code = 200)
{
    http_response_code($code);

    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* ===============================
   METHOD CHECK
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* ===============================
   ROLE CHECK
================================ */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ===============================
   INPUT
================================ */
$invoice_id = (int)($_GET['invoice_id'] ?? 0);
$download   = (int)($_GET['download'] ?? 0);

if ($invoice_id <= 0) {
    response(false, "Valid invoice_id required", null, 422);
}

try {

    /* ===============================
       COMPANY DETAILS
    ================================= */
    $stmt = $pdo->prepare("
        SELECT
            company_name,
            address,
            phone,
            email,
            gstin,
            logo_path
        FROM company_settings
        LIMIT 1
    ");
    $stmt->execute();

    $company = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$company) {
        throw new Exception("Company settings not found");
    }

    /* ===============================
       COMPANY LOGO
    ================================= */
    $logoHtml = "";

    if (!empty($company['logo_path'])) {

        $logoPath = realpath(__DIR__ . "/../" . $company['logo_path']);

        if ($logoPath && file_exists($logoPath)) {

            $imageType = pathinfo($logoPath, PATHINFO_EXTENSION);
            $imageData = base64_encode(file_get_contents($logoPath));

            $logoHtml = "
                <img 
                    src='data:image/{$imageType};base64,{$imageData}'
                    style='width:120px;'
                >
            ";
        }
    }

    /* ===============================
       FETCH INVOICE
    ================================= */
    $stmt = $pdo->prepare("
        SELECT
            i.*,
            q.quotation_no,
            q.from_date,
            q.to_date,

            c.name    AS customer_name,
            c.phone   AS customer_phone,
            c.email   AS customer_email,
            c.address AS customer_address

        FROM invoices i

        JOIN quotations q
            ON q.id = i.quotation_id

        JOIN customers c
            ON c.id = i.customer_id

        WHERE i.id = ?
        LIMIT 1
    ");

    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found");
    }

    /* ===============================
       INVOICE ITEMS
    ================================= */
    $stmt = $pdo->prepare("
        SELECT
            ii.id,
            ii.product_id,
            ii.price_per_day,
            ii.gst_percentage,
            ii.total_days,
            ii.amount,
            ii.gst_amount,

            p.product_name

        FROM invoice_items ii

        JOIN products p
            ON p.id = ii.product_id

        WHERE ii.invoice_id = ?

        ORDER BY ii.id ASC
    ");

    $stmt->execute([$invoice_id]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$items) {
        throw new Exception("Invoice items not found");
    }

    /* ===============================
       PAYMENTS
    ================================= */
    $stmt = $pdo->prepare("
        SELECT
            payment_date,
            payment_mode,
            amount
        FROM payments
        WHERE invoice_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([$invoice_id]);

    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ===============================
       TOTALS
    ================================= */
    $subTotal   = 0;
    $gstTotal   = 0;
    $grandTotal = 0;

    foreach ($items as $item) {

        $subTotal += (float)$item['amount'];
        $gstTotal += (float)$item['gst_amount'];
    }

    $grandTotal = $subTotal + $gstTotal;

    $paidAmount = 0;

    foreach ($payments as $pay) {
        $paidAmount += (float)$pay['amount'];
    }

    $balanceAmount = $grandTotal - $paidAmount;

    /* ===============================
       DOMPDF OPTIONS
    ================================= */
    $options = new Options();

    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isRemoteEnabled', true);

    $dompdf = new Dompdf($options);

    /* ===============================
       HTML START
    ================================= */
    $html = "
    <style>

        body{
            font-family: DejaVu Sans;
            font-size:12px;
            color:#222;
        }

        table{
            width:100%;
            border-collapse:collapse;
        }

        th, td{
            padding:8px;
        }

        .border th,
        .border td{
            border:1px solid #000;
        }

        .center{
            text-align:center;
        }

        .right{
            text-align:right;
        }

        .small{
            font-size:11px;
            color:#666;
        }

        .header{
            width:100%;
            margin-bottom:15px;
        }

        .company{
            width:70%;
            float:left;
        }

        .logo{
            width:30%;
            float:right;
            text-align:right;
        }

        .clear{
            clear:both;
        }

    </style>

    <div class='header'>

        <div class='company'>

            <h2>{$company['company_name']}</h2>

            <div class='small'>
                {$company['address']}<br>
                Phone : {$company['phone']}<br>
                Email : {$company['email']}<br>
                GSTIN : {$company['gstin']}
            </div>

        </div>

        <div class='logo'>
            {$logoHtml}
        </div>

        <div class='clear'></div>

    </div>

    <hr>

    <h2 style='text-align:center;'>TAX INVOICE</h2>

    <table>
        <tr>

            <td width='50%'>

                <b>Invoice No :</b>
                {$invoice['invoice_no']}<br>

                <b>Invoice Date :</b>
                ".date('d-m-Y', strtotime($invoice['invoice_date']))."<br>

                <b>Status :</b>
                {$invoice['status']}<br>

                <b>Quotation No :</b>
                {$invoice['quotation_no']}<br>

                <b>Rental Period :</b>
                ".date('d-m-Y', strtotime($invoice['from_date']))."
                To
                ".date('d-m-Y', strtotime($invoice['to_date']))."

            </td>

            <td width='50%'>

                <b>Customer Details</b><br><br>

                {$invoice['customer_name']}<br>
                {$invoice['customer_phone']}<br>
                {$invoice['customer_email']}<br>
                {$invoice['customer_address']}

            </td>

        </tr>
    </table>

    <br>

    <table class='border'>

        <thead>

            <tr>

                <th width='5%'>#</th>
                <th width='30%'>Product</th>
                <th width='15%'>Price / Day</th>
                <th width='10%'>Days</th>
                <th width='10%'>GST %</th>
                <th width='15%'>GST Amount</th>
                <th width='15%'>Total</th>

            </tr>

        </thead>

        <tbody>
    ";

    $sn = 1;

    foreach ($items as $item) {

        $lineTotal = $item['amount'] + $item['gst_amount'];

        $html .= "
        <tr>

            <td class='center'>{$sn}</td>

            <td>
                {$item['product_name']}
            </td>

            <td class='right'>
                ".number_format($item['price_per_day'], 2)."
            </td>

            <td class='center'>
                {$item['total_days']}
            </td>

            <td class='center'>
                {$item['gst_percentage']}%
            </td>

            <td class='right'>
                ".number_format($item['gst_amount'], 2)."
            </td>

            <td class='right'>
                ".number_format($lineTotal, 2)."
            </td>

        </tr>
        ";

        $sn++;
    }

    $html .= "
        </tbody>

    </table>

    <br><br>

    <table width='100%'>

        <tr>

            <td width='60%'></td>

            <td width='40%'>

                <table class='border'>

                    <tr>
                        <td>Sub Total</td>
                        <td class='right'>
                            ".number_format($subTotal, 2)."
                        </td>
                    </tr>

                    <tr>
                        <td>GST Total</td>
                        <td class='right'>
                            ".number_format($gstTotal, 2)."
                        </td>
                    </tr>

                    <tr>
                        <td>
                            <b>Grand Total</b>
                        </td>
                        <td class='right'>
                            <b>".number_format($grandTotal, 2)."</b>
                        </td>
                    </tr>

                    <tr>
                        <td>Paid Amount</td>
                        <td class='right'>
                            ".number_format($paidAmount, 2)."
                        </td>
                    </tr>

                    <tr>
                        <td>
                            <b>Balance Amount</b>
                        </td>
                        <td class='right'>
                            <b>".number_format($balanceAmount, 2)."</b>
                        </td>
                    </tr>

                </table>

            </td>

        </tr>

    </table>

    <br>

    <h3>Payment History</h3>

    <table class='border'>

        <thead>

            <tr>

                <th>Date</th>
                <th>Mode</th>
                <th>Amount</th>

            </tr>

        </thead>

        <tbody>
    ";

    if (!empty($payments)) {

        foreach ($payments as $pay) {

            $html .= "
            <tr>

                <td>
                    ".date('d-m-Y', strtotime($pay['payment_date']))."
                </td>

                <td>
                    {$pay['payment_mode']}
                </td>

                <td class='right'>
                    ".number_format($pay['amount'], 2)."
                </td>

            </tr>
            ";
        }

    } else {

        $html .= "
        <tr>

            <td colspan='3' class='center'>
                No payments found
            </td>

        </tr>
        ";
    }

    $html .= "
        </tbody>

    </table>

    <br><br>

    <p class='small'>
        This is a system generated invoice.
    </p>
    ";

    /* ===============================
       GENERATE PDF
    ================================= */
    $dompdf->loadHtml($html);

    $dompdf->setPaper('A4', 'portrait');

    $dompdf->render();

    $pdf = $dompdf->output();

    /* ===============================
       SAVE PDF
    ================================= */
    $directory = "../uploads/invoice_pdf/";

    if (!is_dir($directory)) {
        mkdir($directory, 0777, true);
    }

    $safeInvoiceNo = preg_replace('/[^A-Za-z0-9\-]/', '_', $invoice['invoice_no']);

    $fileName = "invoice_{$safeInvoiceNo}.pdf";

    $filePath = $directory . $fileName;

    file_put_contents($filePath, $pdf);

    /* ===============================
       PDF OUTPUT
    ================================= */
    header("Content-Type: application/pdf");

    header(
        "Content-Disposition: " .
        ($download ? "attachment" : "inline") .
        "; filename=\"{$fileName}\""
    );

    header("Content-Length: " . strlen($pdf));

    echo $pdf;
    exit;

} catch (Exception $e) {

    response(false, "Invoice PDF generation failed", [
        "error" => $e->getMessage()
    ], 500);
}
<?php
ob_start();

/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DB + AUTH
================================ */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");
require_once("../../vendor/autoload.php");

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===============================
   RESPONSE
================================ */
function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* ===============================
   METHOD
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* ===============================
   ROLE
================================ */
if (!in_array($current_user_role,['OWNER','PRINTER'])) {
    response(false,"Access denied. OWNER / PRINTER only",null,403);
}

/* ===============================
   INPUT
================================ */
$invoice_id = (int)($_GET['invoice_id'] ?? $_GET['id'] ?? 0);
$download   = isset($_GET['download']) ? (int)$_GET['download'] : 1;

if ($invoice_id <= 0) {
    response(false,"Valid invoice_id required",null,422);
}

/* ===============================
   COMPANY
================================ */
$company = $pdo->query("
    SELECT company_name,address,phone,email,gstin,logo_path
    FROM company_settings
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$company) {
    response(false,"Company settings not found",null,404);
}

/* ===============================
   LOGO BASE64
================================ */
$logoHtml = "";

if (!empty($company['logo_path'])) {

    $logoFile = realpath(__DIR__."/../../".$company['logo_path']);

    if ($logoFile && file_exists($logoFile)) {
        $type = pathinfo($logoFile, PATHINFO_EXTENSION);
        $data = file_get_contents($logoFile);
        $base64 = base64_encode($data);

        $logoHtml = "<img src='data:image/$type;base64,$base64' style='width:100px'>";
    }
}

/* ===============================
   FETCH INVOICE
================================ */
$sql = "
    SELECT
        pi.*,
        c.name AS customer_name,
        c.phone AS customer_phone,
        c.email AS customer_email,
        c.address AS customer_address,
        u.name AS printer_name

    FROM print_invoices pi

    JOIN customers c
        ON c.id = pi.customer_id

    LEFT JOIN users u
        ON u.id = pi.printer_id

    WHERE pi.id = ?
";

$params = [$invoice_id];

if ($current_user_role === 'PRINTER') {
    $sql .= " AND pi.printer_id = ?";
    $params[] = $current_user_id;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    response(false,"Invoice not found",null,404);
}

/* ===============================
   FETCH ITEMS
================================ */
$stmt = $pdo->prepare("
    SELECT
        pii.*,
        pp.name AS product_name,
        pv.variant_name

    FROM print_invoice_items pii

    JOIN print_products pp
        ON pp.id = pii.product_id

    LEFT JOIN print_product_variants pv
        ON pv.id = pii.variant_id

    WHERE pii.invoice_id = ?

    ORDER BY pii.id ASC
");
$stmt->execute([$invoice_id]);

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   FETCH PAYMENTS
================================ */
$stmt = $pdo->prepare("
    SELECT
        payment_date,
        amount,
        payment_method,
        reference_no
    FROM print_invoice_payments
    WHERE invoice_id = ?
    ORDER BY id ASC
");
$stmt->execute([$invoice_id]);

$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   DOMPDF
================================ */
$options = new Options();
$options->set('defaultFont','DejaVu Sans');
$options->set('isRemoteEnabled', true);

$dompdf = new Dompdf($options);

/* ===============================
   HTML BUILD
================================ */
$html = "
<style>
body { font-family: DejaVu Sans; font-size: 12px; }
table { width:100%; border-collapse:collapse; }
th,td { padding:8px; }
.border th,.border td { border:1px solid #000; }
.center { text-align:center; }
.right { text-align:right; }
.small { font-size:11px; }
</style>

<table width='100%'>
<tr>
<td width='70%'>
<h2>{$company['company_name']}</h2>
<div class='small'>
{$company['address']}<br>
Phone: {$company['phone']}<br>
Email: {$company['email']}<br>
GSTIN: {$company['gstin']}
</div>
</td>
<td width='30%' align='right'>
$logoHtml
</td>
</tr>
</table>

<hr>

<h3 style='text-align:center'>PRINT INVOICE</h3>

<table>
<tr>
<td>
<b>Invoice No:</b> {$invoice['invoice_no']}<br>
<b>Date:</b> ".date('d-m-Y', strtotime($invoice['created_at']))."<br>
<b>Status:</b> {$invoice['status']}<br>
<b>Print Status:</b> {$invoice['print_status']}
</td>
<td>
<b>Customer:</b> {$invoice['customer_name']}<br>
<b>Phone:</b> {$invoice['customer_phone']}<br>
<b>Email:</b> {$invoice['customer_email']}
</td>
</tr>
</table>

<br>

<table class='border'>
<thead>
<tr>
<th>#</th>
<th>Product</th>
<th>Variant</th>
<th>Description</th>
<th>Qty</th>
<th>Unit Price</th>
<th>Total</th>
</tr>
</thead>
<tbody>
";

$sn = 1;

foreach ($items as $row) {

    $desc = $row['description'];

    if (!empty($row['width']) || !empty($row['height']) || !empty($row['sqft'])) {
        $desc .= "<br><small>";
        $desc .= "W: {$row['width']} | H: {$row['height']} | SQFT: {$row['sqft']}";
        $desc .= "</small>";
    }

    if (!empty($row['custom_specs'])) {
        $desc .= "<br><small>Specs: {$row['custom_specs']}</small>";
    }

    $html .= "
    <tr>
        <td class='center'>{$sn}</td>
        <td>{$row['product_name']}</td>
        <td>".($row['variant_name'] ?: '-')."</td>
        <td>{$desc}</td>
        <td class='center'>{$row['qty']}</td>
        <td class='right'>".number_format($row['unit_price'],2)."</td>
        <td class='right'>".number_format($row['line_total'],2)."</td>
    </tr>
    ";

    $sn++;
}

$html .= "
</tbody>
</table>

<br>

<table width='100%'>
<tr>
<td width='55%'>
<b>Notes:</b><br>
".nl2br($invoice['notes'] ?: '-')."
</td>

<td width='45%'>
<table class='border'>
<tr>
<td>Subtotal</td>
<td class='right'>".number_format($invoice['subtotal'],2)."</td>
</tr>
<tr>
<td>Tax</td>
<td class='right'>".number_format($invoice['tax_amount'],2)."</td>
</tr>
<tr>
<td>Discount</td>
<td class='right'>".number_format($invoice['discount_amount'],2)."</td>
</tr>
<tr>
<td><b>Grand Total</b></td>
<td class='right'><b>".number_format($invoice['final_total'],2)."</b></td>
</tr>
<tr>
<td>Paid Amount</td>
<td class='right'>".number_format($invoice['paid_amount'],2)."</td>
</tr>
<tr>
<td><b>Balance</b></td>
<td class='right'><b>".number_format($invoice['balance_amount'],2)."</b></td>
</tr>
</table>
</td>
</tr>
</table>
";

/* PAYMENT HISTORY */
if (!empty($payments)) {

    $html .= "
    <br><br>
    <h4>Payment History</h4>
    <table class='border'>
    <thead>
    <tr>
        <th>Date</th>
        <th>Method</th>
        <th>Reference</th>
        <th>Amount</th>
    </tr>
    </thead>
    <tbody>
    ";

    foreach ($payments as $payment) {
        $html .= "
        <tr>
            <td>".date('d-m-Y', strtotime($payment['payment_date']))."</td>
            <td>{$payment['payment_method']}</td>
            <td>".($payment['reference_no'] ?: '-')."</td>
            <td class='right'>".number_format($payment['amount'],2)."</td>
        </tr>
        ";
    }

    $html .= "</tbody></table>";
}

$html .= "
<br><br>

<p>Due Date: ".($invoice['due_date'] ? date('d-m-Y', strtotime($invoice['due_date'])) : '-')."</p>

<p style='text-align:right;margin-top:40px;'>Authorized Signature</p>
";

/* ===============================
   RENDER PDF
================================ */
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','portrait');
$dompdf->render();

$pdf = $dompdf->output();

/* ===============================
   SAVE PDF
================================ */
$dir = "../../uploads_print/invoice_pdf/";

if (!is_dir($dir)) {
    mkdir($dir,0777,true);
}

$file = "print_invoice_{$invoice['invoice_no']}.pdf";

file_put_contents($dir.$file,$pdf);

/* ===============================
   OUTPUT PDF
================================ */
header("Content-Type: application/pdf");
header("Content-Disposition: ".($download ? "attachment" : "inline")."; filename=\"$file\"");

echo $pdf;
exit;
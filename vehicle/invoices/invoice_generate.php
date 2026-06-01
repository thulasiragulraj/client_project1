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
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* ===============================
   INPUT
================================ */
$invoice_id = (int)($_GET['invoice_id'] ?? 0);
$download   = isset($_GET['download']) ? (int)$_GET['download'] : 1;

if ($invoice_id <= 0) {
    response(false,"Valid invoice_id required",null,422);
}

/* ===============================
   COMPANY
================================ */
$company = $pdo->query("
    SELECT company_name, address, phone, email, gstin, logo_path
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
$stmt = $pdo->prepare("
    SELECT 
        vi.*,
        c.name customer_name,
        c.phone,
        c.email,
        c.address
    FROM vehicle_invoices vi
    JOIN customers c ON c.id = vi.customer_id
    WHERE vi.id = ?
");
$stmt->execute([$invoice_id]);

$invoice = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    response(false,"Invoice not found",null,404);
}

/* ===============================
   FETCH ITEMS
================================ */
$stmt = $pdo->prepare("
    SELECT 
        vii.*,
        v.vehicle_name,
        v.vehicle_number,
        vp.name AS product_name
    FROM vehicle_invoice_items vii
    LEFT JOIN vehicles v ON v.id = vii.vehicle_id
    LEFT JOIN vehicle_products vp ON vp.id = vii.product_id
    WHERE vii.invoice_id = ?
    ORDER BY vii.sort_order ASC, vii.id ASC
");
$stmt->execute([$invoice_id]);

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   DOMPDF INIT
================================ */
$options = new Options();
$options->set('defaultFont','DejaVu Sans');
$options->set('isRemoteEnabled', true);

$dompdf = new Dompdf($options);

/* ===============================
   BUILD HTML
================================ */
$html = "
<style>
body { font-family: DejaVu Sans; font-size: 12px; }
table { width:100%; border-collapse:collapse; }
th,td { padding:8px; }
.border th, .border td { border:1px solid #000; }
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

<h3 style='text-align:center'>VEHICLE INVOICE</h3>

<table>
<tr>
<td>
<b>Invoice ID:</b> {$invoice['id']}<br>
<b>Date:</b> ".date('d-m-Y', strtotime($invoice['created_at']))."<br>
<b>Status:</b> {$invoice['status']}
</td>
<td>
<b>Customer:</b> {$invoice['customer_name']}<br>
<b>Phone:</b> {$invoice['phone']}<br>
<b>Email:</b> {$invoice['email']}
</td>
</tr>
<tr>
<td>
<b>From Date:</b> ".date('d-m-Y', strtotime($invoice['from_date']))."<br>
<b>To Date:</b> ".date('d-m-Y', strtotime($invoice['to_date']))."
</td>
<td>
<b>Total Days:</b> {$invoice['total_days']}<br>
<b>Work ID:</b> {$invoice['work_id']}
</td>
</tr>
</table>

<br>

<table class='border'>
<thead>
<tr>
<th>#</th>
<th>Type</th>
<th>Description</th>
<th>Rent/Day</th>
<th>KM Limit</th>
<th>Actual KM</th>
<th>Extra KM</th>
<th>Extra Amount</th>
<th>Total</th>
</tr>
</thead>
<tbody>
";

$sn = 1;

foreach ($items as $row) {

    $desc = '';

    if ($row['item_type'] === 'VEHICLE') {
        $desc = $row['vehicle_name'] . " (" . $row['vehicle_number'] . ")";
    } elseif ($row['item_type'] === 'PRODUCT') {
        $desc = $row['product_name'];
    } else {
        $desc = $row['description'];
    }

    $html .= "
    <tr>
        <td class='center'>{$sn}</td>
        <td>{$row['item_type']}</td>
        <td>{$desc}</td>
        <td class='right'>".number_format($row['rent_per_day'],2)."</td>
        <td class='center'>{$row['km_limit']}</td>
        <td class='center'>{$row['actual_km']}</td>
        <td class='center'>{$row['extra_km']}</td>
        <td class='right'>".number_format($row['extra_km_amount'],2)."</td>
        <td class='right'>".number_format($row['total'],2)."</td>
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
<td width='55%'></td>
<td width='45%'>

<table class='border'>
<tr>
<td>Subtotal</td>
<td class='right'>".number_format($invoice['subtotal'],2)."</td>
</tr>

<tr>
<td>Fabrication Amount</td>
<td class='right'>".number_format($invoice['fabrication_amount'],2)."</td>
</tr>

<tr>
<td>Tax Amount</td>
<td class='right'>".number_format($invoice['tax_amount'],2)."</td>
</tr>

<tr>
<td>Discount Amount</td>
<td class='right'>".number_format($invoice['discount_amount'],2)."</td>
</tr>

<tr>
<td><b>Final Total</b></td>
<td class='right'><b>".number_format($invoice['final_total'],2)."</b></td>
</tr>

<tr>
<td>Paid Amount</td>
<td class='right'>".number_format($invoice['paid_amount'],2)."</td>
</tr>

<tr>
<td>Balance Amount</td>
<td class='right'>".number_format($invoice['balance_amount'],2)."</td>
</tr>
</table>

</td>
</tr>
</table>

<br>

<p><b>Remarks:</b> ".($invoice['notes'] ?: '-')."</p>

<p style='text-align:right;margin-top:50px;'>
Authorized Signature
</p>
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
$dir = "../../uploads_vehicle/invoice_pdf/";

if (!is_dir($dir)) {
    mkdir($dir,0777,true);
}

$file = "vehicle_invoice_{$invoice['id']}.pdf";

file_put_contents($dir.$file,$pdf);

/* ===============================
   OUTPUT PDF
================================ */
header("Content-Type: application/pdf");
header("Content-Disposition: ".($download ? "attachment" : "inline")."; filename=\"$file\"");

echo $pdf;
exit;
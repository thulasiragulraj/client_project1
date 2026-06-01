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
$quotation_id = (int)($_GET['quotation_id'] ?? 0);
$download = isset($_GET['download']) ? (int)$_GET['download'] : 1;

if ($quotation_id <= 0) {
    response(false,"Valid quotation_id required",null,422);
}

/* ===============================
   COMPANY
================================ */
$company = $pdo->query("
    SELECT company_name, address, phone, email, gstin, logo_path
    FROM company_settings LIMIT 1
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
   FETCH QUOTATION
================================ */
$stmt = $pdo->prepare("
    SELECT q.*, c.name customer_name, c.phone, c.email, c.address
    FROM vehicle_quotations q
    JOIN customers c ON c.id = q.customer_id
    WHERE q.id = ?
");
$stmt->execute([$quotation_id]);
$q = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$q) {
    response(false,"Quotation not found",null,404);
}

/* ===============================
   FETCH ITEMS
================================ */
$stmt = $pdo->prepare("
    SELECT qi.*, 
           vp.name AS product_name,
           v.vehicle_name, v.vehicle_number
    FROM vehicle_quotation_items qi
    LEFT JOIN vehicle_products vp ON vp.id = qi.product_id
    LEFT JOIN vehicles v ON v.id = qi.vehicle_id
    WHERE qi.quotation_id = ?
");
$stmt->execute([$quotation_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   DOMPDF
================================ */
$options = new Options();
$options->set('defaultFont','DejaVu Sans');
$options->set('isRemoteEnabled', true);

$dompdf = new Dompdf($options);

/* ===============================
   HTML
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

<h3 style='text-align:center'>VEHICLE QUOTATION</h3>

<table>
<tr>
<td>
<b>Quotation ID:</b> {$q['id']}<br>
<b>Date:</b> ".date('d-m-Y', strtotime($q['created_at']))."<br>
<b>Status:</b> {$q['status']}
</td>
<td>
<b>Customer:</b> {$q['customer_name']}<br>
<b>Phone:</b> {$q['phone']}<br>
<b>Email:</b> {$q['email']}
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
<th>Price/Day</th>
<th>Days</th>
<th>Extra KM</th>
<th>Extra Charge</th>
<th>Total</th>
</tr>
</thead>
<tbody>
";

$sn=1;

foreach($items as $row){

    $desc = $row['type']=='VEHICLE'
        ? ($row['vehicle_name']." (".$row['vehicle_number'].")")
        : $row['product_name'];

    $html .= "
    <tr>
    <td class='center'>{$sn}</td>
    <td>{$row['type']}</td>
    <td>{$desc}</td>
    <td class='right'>".number_format($row['price_per_day'],2)."</td>
    <td class='center'>{$row['no_of_days']}</td>
    <td class='center'>{$row['extra_km']}</td>
    <td class='right'>".number_format($row['extra_km_charge'],2)."</td>
    <td class='right'>".number_format($row['total'],2)."</td>
    </tr>";
    $sn++;
}

$html .= "
</tbody>
</table>

<br>

<table width='100%'>
<tr>
<td width='60%'></td>
<td width='40%'>
<table class='border'>
<tr><td>Total Days</td><td class='right'>{$q['total_days']}</td></tr>
<tr><td><b>Grand Total</b></td><td class='right'><b>".number_format($q['total_amount'],2)."</b></td></tr>
</table>
</td>
</tr>
</table>

<br>

<b>Terms</b>
<ul>
<li>Valid for 7 days</li>
<li>Advance required</li>
</ul>

<p style='text-align:right;margin-top:40px;'>Authorized Signature</p>
";

/* ===============================
   RENDER
================================ */
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','portrait');
$dompdf->render();

$pdf = $dompdf->output();

/* ===============================
   SAVE
================================ */
$dir = "../../uploads_vehicle/quotation_pdf/";
if (!is_dir($dir)) mkdir($dir,0777,true);

$file = "vehicle_quotation_{$q['id']}.pdf";
file_put_contents($dir.$file,$pdf);

/* ===============================
   OUTPUT
================================ */
header("Content-Type: application/pdf");
header("Content-Disposition: ".($download ? "attachment" : "inline")."; filename=\"$file\"");
echo $pdf;
exit;
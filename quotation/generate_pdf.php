<?php

/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";
require_once "../vendor/autoload.php";

use Dompdf\Dompdf;
use Dompdf\Options;

/* ===============================
   METHOD CHECK
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(["success"=>false,"message"=>"Invalid request method"]));
}

/* ✅ ADD HERE */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER only"
    ]);
    exit;
}
/* ===============================
   INPUT
=============================== */
$quotation_id = $_GET['quotation_id'] ?? null;
$download     = isset($_GET['download']) ? (int)$_GET['download'] : 1;

if (!$quotation_id || !is_numeric($quotation_id)) {
    http_response_code(400);
    exit("Valid quotation_id required");
}

/* ===============================
   COMPANY SETTINGS
=============================== */
$company = $pdo->query("
    SELECT company_name, address, phone, email, gstin, logo_path
    FROM company_settings
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$company) {
    exit("Company settings not found");
}

/* ===============================
   LOGO → BASE64
=============================== */
$logoHtml = "";

if (!empty($company['logo_path'])) {
    $logoFile = realpath(__DIR__ . "/../" . $company['logo_path']);

    if ($logoFile && file_exists($logoFile)) {
        $type = pathinfo($logoFile, PATHINFO_EXTENSION);
        $data = file_get_contents($logoFile);
        $base64 = base64_encode($data);

        $logoHtml = "<img src='data:image/$type;base64,$base64' style='width:120px'>";
    }
}

/* ===============================
   FETCH QUOTATION
=============================== */
$q = $pdo->prepare("
    SELECT q.*, c.name customer_name, c.phone, c.email, c.address
    FROM quotations q
    JOIN customers c ON c.id = q.customer_id
    WHERE q.id = ?
");
$q->execute([$quotation_id]);
$quotation = $q->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    exit("Quotation not found");
}

/* ===============================
   FETCH ITEMS
=============================== */
$i = $pdo->prepare("
    SELECT qi.*, p.product_name
    FROM quotation_items qi
    JOIN products p ON p.id = qi.product_id
    WHERE qi.quotation_id = ?
");
$i->execute([$quotation_id]);
$items = $i->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   DOMPDF CONFIG
=============================== */
$options = new Options();
$options->set('defaultFont', 'DejaVu Sans');
$options->set('isRemoteEnabled', true);

$dompdf = new Dompdf($options);

/* ===============================
   HTML
=============================== */
$html = "
<style>
body { font-family: DejaVu Sans; font-size: 12px; }
.header { width:100%; display:table; }
.left { display:table-cell; width:70%; }
.right { display:table-cell; width:30%; text-align:right; }
table { width:100%; border-collapse:collapse; }
th,td { padding:8px; }
.border th, .border td { border:1px solid #000; }
.center { text-align:center; }
.right-align { text-align:right; }
.small { font-size:11px; }
</style>

<div class='header'>
  <div class='left'>
    <h2>{$company['company_name']}</h2>
    <div class='small'>
      {$company['address']}<br>
      Phone: {$company['phone']}<br>
      Email: {$company['email']}<br>
      GSTIN: {$company['gstin']}
    </div>
  </div>
  <div class='right'>
    $logoHtml
  </div>
</div>

<hr>

<h3 style='text-align:center'>QUOTATION</h3>

<table>
<tr>
<td>
<b>Quotation No:</b> {$quotation['quotation_no']}<br>
<b>Date:</b> ".date('d-m-Y', strtotime($quotation['created_at']))."<br>
<b>Status:</b> {$quotation['status']}
</td>
<td>
<b>Customer:</b> {$quotation['customer_name']}<br>
<b>Phone:</b> {$quotation['phone']}<br>
<b>Email:</b> {$quotation['email']}<br>
<b>Address:</b> {$quotation['address']}
</td>
</tr>
</table>

<br>

<table class='border'>
<thead>
<tr>
<th>#</th>
<th>Product</th>
<th>Price / Day</th>
<th>Days</th>
<th>GST %</th>
<th>Amount</th>
</tr>
</thead>
<tbody>";

$sn = 1;
foreach ($items as $row) {

    $lineTotal = $row['amount'] + $row['gst_amount'];

    $html .= "
    <tr>
        <td class='center'>{$sn}</td>
        <td>{$row['product_name']}</td>
        <td class='right-align'>".number_format($row['price_per_day'],2)."</td>
        <td class='center'>{$row['total_days']}</td>
        <td class='center'>{$row['gst_percentage']}%</td>
        <td class='right-align'>".number_format($lineTotal,2)."</td>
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
<tr><td>Sub Total</td><td class='right-align'>".number_format($quotation['sub_total'],2)."</td></tr>
<tr><td>GST</td><td class='right-align'>".number_format($quotation['gst_amount'],2)."</td></tr>
<tr><td><b>Grand Total</b></td><td class='right-align'><b>".number_format($quotation['grand_total'],2)."</b></td></tr>
</table>
</td>
</tr>
</table>

<br>
<b>Terms & Conditions</b>
<ul>
<li>Quotation valid for 7 days</li>
<li>Advance payment required</li>
<li>Taxes as applicable</li>
</ul>

<p style='text-align:right;margin-top:40px;'>Authorized Signature</p>
";

/* ===============================
   RENDER
=============================== */
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','portrait');
$dompdf->render();

$pdf = $dompdf->output();

/* ===============================
   SAVE PDF (ALWAYS OVERWRITE)
=============================== */
$dir = "../uploads/quotation_pdf/";
if (!is_dir($dir)) mkdir($dir, 0777, true);

$fileName = "quotation_{$quotation['quotation_no']}.pdf";
$filePath = $dir.$fileName;

/* 🔥 FIX: overwrite always */
file_put_contents($filePath, $pdf);

/* ===============================
   OUTPUT
=============================== */
header("Content-Type: application/pdf");
header("Content-Disposition: ".($download ? "attachment" : "inline")."; filename=\"$fileName\"");
header("Content-Length: ".strlen($pdf));

echo $pdf;
exit;
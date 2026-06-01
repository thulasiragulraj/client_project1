<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";
require_once "../vendor/autoload.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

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
================================ */
$data = json_decode(file_get_contents("php://input"), true);

$invoice_id  = $data['invoice_id']  ?? null;
$customer_id = $data['customer_id'] ?? null;

if (!$invoice_id || !is_numeric($invoice_id)) {
    exit(json_encode(["success"=>false,"message"=>"Valid invoice_id required"]));
}

if (!$customer_id || !is_numeric($customer_id)) {
    exit(json_encode(["success"=>false,"message"=>"Valid customer_id required"]));
}

/* ===============================
   COMPANY
================================ */
$company = $pdo->query("
    SELECT company_name, email
    FROM company_settings
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

/* ===============================
   CUSTOMER
================================ */
$cust = $pdo->prepare("SELECT id, name, email FROM customers WHERE id=?");
$cust->execute([$customer_id]);
$customer = $cust->fetch(PDO::FETCH_ASSOC);

if (!$customer || empty($customer['email'])) {
    exit(json_encode(["success"=>false,"message"=>"Customer email not found"]));
}

/* ===============================
   INVOICE
================================ */
$inv = $pdo->prepare("
    SELECT i.*, q.customer_id
    FROM invoices i
    JOIN quotations q ON q.id = i.quotation_id
    WHERE i.id=? AND q.customer_id=?
");
$inv->execute([$invoice_id, $customer_id]);
$invoice = $inv->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    exit(json_encode(["success"=>false,"message"=>"Invoice not valid"]));
}

/* ===============================
   FORCE RE-GENERATE PDF ✅
================================ */
ob_start();
$_GET['invoice_id'] = $invoice_id;
$_GET['download'] = 0;
include "../invoice/generate.php"; // path adjust panniko
ob_end_clean();

/* ===============================
   PDF PATH
================================ */
if (empty($invoice['invoice_no'])) {
    $invoice['invoice_no'] = 'INV-' . $invoice['id'];
}

$pdfPath = "../uploads/invoice_pdf/invoice_{$invoice['invoice_no']}.pdf";

if (!file_exists($pdfPath)) {
    exit(json_encode(["success"=>false,"message"=>"PDF generation failed"]));
}

/* ===============================
   FETCH LATEST VALUES (IMPORTANT)
================================ */
$latest = $pdo->prepare("
    SELECT invoice_no, total_amount, paid_amount, balance_amount, status
    FROM invoices
    WHERE id=?
");
$latest->execute([$invoice_id]);
$invData = $latest->fetch(PDO::FETCH_ASSOC);

/* ===============================
   EMAIL
================================ */
try {

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = 'smtp.hostinger.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'contact@nirubanguna.com';
    $mail->Password   = 'Niruban1712@@';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = 465;

    $mail->setFrom($company['email'], $company['company_name']);
    $mail->addAddress($customer['email'], $customer['name']);

    $mail->addAttachment($pdfPath);

    $mail->isHTML(true);
    $mail->Subject = "Invoice {$invData['invoice_no']} - {$company['company_name']}";

    /* ===============================
       UPDATED EMAIL BODY
    =============================== */
   $mail->Body = "
<!DOCTYPE html>
<html>
<body style='margin:0;background:#f4f6f8;font-family:Arial'>
<table width='100%' cellpadding='0' cellspacing='0'>
<tr><td align='center'>
<table width='600' style='background:#ffffff;border-radius:10px;overflow:hidden'>

<tr>
<td style='background:#111827;color:#fff;padding:20px;text-align:center'>
<h2 style='margin:0'>{$company['company_name']}</h2>
<p style='margin:5px 0'>Invoice Notification</p>
</td>
</tr>

<tr>
<td style='padding:30px;color:#333'>

<p>Dear <b>{$customer['name']}</b>,</p>

<p>Please find your invoice attached.</p>

<table width='100%' style='margin:20px 0;border-collapse:collapse'>

<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Invoice No</td>
<td style='padding:10px;border:1px solid #ddd'>{$invData['invoice_no']}</td>
</tr>

<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Total Amount</td>
<td style='padding:10px;border:1px solid #ddd;color:#16a34a;font-weight:bold'>
₹ ".number_format($invData['total_amount'],2)."
</td>
</tr>

<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Paid Amount</td>
<td style='padding:10px;border:1px solid #ddd;color:#2563eb;font-weight:bold'>
₹ ".number_format($invData['paid_amount'],2)."
</td>
</tr>

<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Balance Amount</td>
<td style='padding:10px;border:1px solid #ddd;color:#dc2626;font-weight:bold'>
₹ ".number_format($invData['balance_amount'],2)."
</td>
</tr>

<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Status</td>
<td style='padding:10px;border:1px solid #ddd'>
<b>{$invData['status']}</b>
</td>
</tr>

</table>

<p>📎 Invoice PDF attached</p>

<p>Regards,<br><b>{$company['company_name']}</b></p>

</td>
</tr>

<tr>
<td style='background:#111827;color:#fff;padding:15px;text-align:center;font-size:12px'>
System generated email
</td>
</tr>

</table>
</td></tr>
</table>
</body>
</html>
";

    $mail->send();

    echo json_encode([
        "success" => true,
        "message" => "Invoice sent with latest data"
    ]);

} catch (Exception $e) {

    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => $mail->ErrorInfo
    ]);
}
<?php
/* ===============================
   HEADERS + CORS
================================ */
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
================================ */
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
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"Invalid request method"]);
    exit;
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
   READ RAW JSON
=============================== */
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(["success"=>false,"message"=>"Invalid JSON body"]);
    exit;
}

/* ===============================
   INPUT
=============================== */
$quotation_id = $data['quotation_id'] ?? null;
$customer_id  = $data['customer_id'] ?? null;

if (!$quotation_id || !is_numeric($quotation_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid quotation_id required"]);
    exit;
}

if (!$customer_id || !is_numeric($customer_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid customer_id required"]);
    exit;
}

/* ===============================
   COMPANY SETTINGS
=============================== */
$company = $pdo->query("
    SELECT company_name, email
    FROM company_settings
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

if (!$company) {
    echo json_encode(["success"=>false,"message"=>"Company settings not found"]);
    exit;
}

/* ===============================
   FETCH CUSTOMER
=============================== */
$cust = $pdo->prepare("
    SELECT id, name, email
    FROM customers
    WHERE id = ?
");
$cust->execute([$customer_id]);
$customer = $cust->fetch(PDO::FETCH_ASSOC);

if (!$customer || empty($customer['email'])) {
    echo json_encode(["success"=>false,"message"=>"Customer email not found"]);
    exit;
}

/* ===============================
   FETCH QUOTATION (STRICT CHECK)
=============================== */
$q = $pdo->prepare("
    SELECT *
    FROM quotations
    WHERE id = ?
      AND customer_id = ?
");
$q->execute([$quotation_id, $customer_id]);
$quotation = $q->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    echo json_encode([
        "success"=>false,
        "message"=>"Quotation does not belong to this customer"
    ]);
    exit;
}

/* ===============================
   PDF CHECK
=============================== */
$pdfPath = "../uploads/quotation_pdf/quotation_{$quotation['quotation_no']}.pdf";

if (!file_exists($pdfPath)) {
    echo json_encode([
        "success"=>false,
        "message"=>"Quotation PDF not found. Generate PDF first."
    ]);
    exit;
}

/* ===============================
   EMAIL CONTENT (STANDARD)
=============================== */
$subject = "Quotation from {$company['company_name']}";

/* ===============================
   SEND EMAIL
=============================== */
try {

    $mail = new PHPMailer(true);

    /* SMTP CONFIG (FIXED) */
   $mail->isSMTP();
$mail->Host       = 'smtp.hostinger.com';
$mail->SMTPAuth   = true;
$mail->Username   = 'contact@nirubanguna.com';
$mail->Password   = 'Niruban1712@@';
$mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
$mail->Port       = 465;
$mail->Timeout    = 10;

    $mail->setFrom($company['email'], $company['company_name']);
    $mail->addAddress($customer['email'], $customer['name']);

    $mail->addAttachment($pdfPath);

    $mail->isHTML(true);
    $mail->Subject = $subject;

    /* ===============================
       BEAUTIFUL STANDARD TEMPLATE
    =============================== */
    $mail->Body = "
<!DOCTYPE html>
<html>
<body style='margin:0;background:#f4f6f8;font-family:Arial'>
<table width='100%' cellpadding='0' cellspacing='0'>
<tr><td align='center'>
<table width='600' style='background:#fff;border-radius:10px;overflow:hidden'>
<tr>
<td style='background:#f59e0b;color:#fff;padding:20px;text-align:center'>
<h2 style='margin:0'>{$company['company_name']}</h2>
<p>Official Quotation</p>
</td>
</tr>
<tr>
<td style='padding:30px;color:#333'>
<p>Dear <b>{$customer['name']}</b>,</p>

<p>Please find your quotation attached.</p>

<table width='100%' style='margin:20px 0;border-collapse:collapse'>
<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Quotation No</td>
<td style='padding:10px;border:1px solid #ddd'>{$quotation['quotation_no']}</td>
</tr>
<tr>
<td style='padding:10px;background:#f9fafb;border:1px solid #ddd'>Total Amount</td>
<td style='padding:10px;border:1px solid #ddd;color:#16a34a;font-weight:bold'>
₹ ".number_format($quotation['grand_total'],2)."
</td>
</tr>
</table>

<p>📎 Quotation PDF attached</p>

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

    $mail->AltBody = "Quotation {$quotation['quotation_no']} from {$company['company_name']}";

    $mail->send();

    /* ===============================
   UPDATE STATUS AFTER EMAIL SENT
=============================== */
$updateStmt = $pdo->prepare("
    UPDATE quotations
    SET status = 'SENT',
        sent_at = NOW()
    WHERE id = ?
      AND status = 'DRAFT'
");
$updateStmt->execute([$quotation_id]);

    echo json_encode([
        "success" => true,
        "message" => "Quotation email sent successfully"
    ]);


    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Email sending failed",
        "error"   => $mail->ErrorInfo
    ]);
}

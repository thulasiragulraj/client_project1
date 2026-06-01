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

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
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
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON body"
    ]);
    exit;
}

/* ===============================
   INPUT
=============================== */
$quotation_id = $data['quotation_id'] ?? null;
$customer_id  = $data['customer_id'] ?? null;

if (!$quotation_id || !is_numeric($quotation_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid quotation_id required"
    ]);
    exit;
}

if (!$customer_id || !is_numeric($customer_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid customer_id required"
    ]);
    exit;
}

/* ===============================
   FETCH CUSTOMER
=============================== */
$custStmt = $pdo->prepare("
    SELECT id, name, phone
    FROM customers
    WHERE id = ? AND status = 'ACTIVE'
    LIMIT 1
");
$custStmt->execute([$customer_id]);
$customer = $custStmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    echo json_encode([
        "success" => false,
        "message" => "Customer not found or inactive"
    ]);
    exit;
}

/* ===============================
   FETCH QUOTATION (BELONGS CHECK)
=============================== */
$qStmt = $pdo->prepare("
    SELECT *
    FROM quotations
    WHERE id = ? AND customer_id = ?
    LIMIT 1
");
$qStmt->execute([$quotation_id, $customer_id]);
$quotation = $qStmt->fetch(PDO::FETCH_ASSOC);

if (!$quotation) {
    echo json_encode([
        "success" => false,
        "message" => "Quotation not found for this customer"
    ]);
    exit;
}

/* ===============================
   SAFE PDF PATH (even if quotation_no is NULL)
=============================== */
$quotationNoSafe = $quotation['quotation_no'] ?? 'quotation_default';
$pdfRelativePath = "/uploads/quotation_pdf/quotation_{$quotationNoSafe}.pdf";
$pdfServerPath   = __DIR__ . "/.." . $pdfRelativePath;

// Optional: Check if file exists. Can ignore or generate default PDF
if (!file_exists($pdfServerPath)) {
    // still send the link, even if file missing
}

/* ===============================
   FETCH COMPANY NAME
=============================== */
$company = $pdo->query("
    SELECT company_name
    FROM company_settings
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$companyName = $company['company_name'] ?? "Our Company";

/* ===============================
   PREPARE WHATSAPP MESSAGE
=============================== */
$phone = preg_replace('/[^0-9]/', '', $customer['phone']); // digits only

if (strlen($phone) < 10) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid customer phone number"
    ]);
    exit;
}

/* Use your **public domain** here */
$baseUrl = "https://yourdomain.com"; // CHANGE to your live/public domain
$pdfLink = "{$baseUrl}{$pdfRelativePath}";

/* Message */
$message = "
Hello {$customer['name']} 👋

Your quotation from {$companyName} is ready.

Quotation No: {$quotationNoSafe}
Amount: ₹" . number_format($quotation['grand_total'], 2) . "

📄 Download/View Quotation: {$pdfLink}

Thank you,
{$companyName}
";

/* Encode message */
$encodedMessage = urlencode(trim($message));

/* WhatsApp Click-to-Chat URL */
$waUrl = "https://wa.me/91{$phone}?text={$encodedMessage}";

/* ===============================
   UPDATE STATUS AFTER LINK CREATE
=============================== */
$updateStmt = $pdo->prepare("
    UPDATE quotations
    SET status = 'SENT',
        sent_at = NOW()
    WHERE id = ?
      AND status = 'DRAFT'
");
$updateStmt->execute([$quotation_id]);

/* ===============================
   RESPONSE
=============================== */
echo json_encode([
    "success" => true,
    "message" => "WhatsApp link generated successfully",
    "whatsapp_url" => $waUrl
]);
?>
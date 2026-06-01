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
   READ JSON BODY
=============================== */
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    echo json_encode(["success"=>false,"message"=>"Invalid JSON body"]);
    exit;
}

$invoice_id  = $data['invoice_id']  ?? null;
$customer_id = $data['customer_id'] ?? null;

if (!$invoice_id || !is_numeric($invoice_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid invoice_id required"]);
    exit;
}

if (!$customer_id || !is_numeric($customer_id)) {
    echo json_encode(["success"=>false,"message"=>"Valid customer_id required"]);
    exit;
}

/* ===============================
   FETCH CUSTOMER (STRICT)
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
    echo json_encode(["success"=>false,"message"=>"Customer not found"]);
    exit;
}

/* ===============================
   FETCH INVOICE (OWNERSHIP CHECK)
=============================== */
$invStmt = $pdo->prepare("
    SELECT 
        i.id,
        i.invoice_no,
        i.total_amount,
        i.balance_amount,
        i.status,
        q.customer_id
    FROM invoices i
    JOIN quotations q ON q.id = i.quotation_id
    WHERE i.id = ? AND q.customer_id = ?
    LIMIT 1
");
$invStmt->execute([$invoice_id, $customer_id]);
$invoice = $invStmt->fetch(PDO::FETCH_ASSOC);

if (!$invoice) {
    echo json_encode([
        "success"=>false,
        "message"=>"Invoice does not belong to this customer"
    ]);
    exit;
}

/* ===============================
   SAFE PDF PATH (even if invoice_no is NULL)
=============================== */
$invoiceNoSafe = $invoice['invoice_no'] ?? 'invoice_default';
$pdfRelativePath = "/uploads/invoice_pdf/invoice_{$invoiceNoSafe}.pdf";
$pdfServerPath   = __DIR__ . "/.." . $pdfRelativePath;

// Optional: if PDF does not exist, still send the link
if (!file_exists($pdfServerPath)) {
    // optional: generate or handle default PDF
}

/* ===============================
   FETCH COMPANY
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
$phone = preg_replace('/[^0-9]/', '', $customer['phone']);
if (strlen($phone) < 10) {
    echo json_encode(["success"=>false,"message"=>"Invalid phone number"]);
    exit;
}

/* Use your **public server URL** here, not localhost */
$baseUrl  = "https://yourdomain.com"; // CHANGE this to your live/public domain

$pdfLink = "{$baseUrl}{$pdfRelativePath}";

/* WhatsApp message with clickable link */
$message = "
Hello {$customer['name']} 👋

Your invoice from {$companyName} is ready.

Invoice No: {$invoiceNoSafe}
Total: ₹" . number_format($invoice['total_amount'],2) . "
Balance: ₹" . number_format($invoice['balance_amount'],2) . "
Status: {$invoice['status']}

📄 Download/View Invoice: {$pdfLink}

Thank you,
{$companyName}
";

$waUrl = "https://wa.me/91{$phone}?text=" . urlencode(trim($message));

echo json_encode([
    "success" => true,
    "message" => "WhatsApp link generated successfully",
    "whatsapp_url" => $waUrl
]);
?>
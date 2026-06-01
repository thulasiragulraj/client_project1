<?php
ob_start();

/* ===============================
   HEADERS + CORS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ===============================
   PREFLIGHT
=============================== */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DEPENDENCIES
=============================== */
require_once "../config/database.php";
require_once "../helpers/auth.php";

/* ===============================
   RESPONSE
=============================== */
function response($success, $message, $data = null, $code = 200){
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ===============================
   ROLE VALIDATION
=============================== */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* ===============================
   INPUT COLLECTION
=============================== */
$name    = trim($_POST['name'] ?? '');
$phone   = trim($_POST['phone'] ?? '');
$email   = strtolower(trim($_POST['email'] ?? ''));
$address = trim($_POST['address'] ?? '');
$gstin   = strtoupper(trim($_POST['gstin'] ?? ''));

/* ===============================
   REQUIRED FIELD VALIDATION
=============================== */
if ($name === '') {
    response(false, "Name is required", null, 422);
}

if ($phone === '') {
    response(false, "Phone is required", null, 422);
}

/* ===============================
   NAME VALIDATION
=============================== */
if (preg_match('/\s{2,}/', $name)) {
    response(false, "Name cannot contain multiple consecutive spaces", null, 422);
}

if (strlen($name) < 3 || strlen($name) > 100) {
    response(false, "Name must be 3-100 characters", null, 422);
}

if (!preg_match("/^[a-zA-Z\s\.\'\-&]+$/", $name)) {
    response(false, "Name contains invalid characters", null, 422);
}

/* ===============================
   PHONE VALIDATION
=============================== */
if (!preg_match('/^[6-9][0-9]{9}$/', $phone)) {
    response(false, "Phone must be valid 10-digit Indian mobile number", null, 422);
}

if (preg_match('/^(\d)\1{9}$/', $phone)) {
    response(false, "Phone cannot contain same digit repeated 10 times", null, 422);
}

$blockedPhones = [
    '1234567890',
    '9876543210',
    '0123456789'
];

if (in_array($phone, $blockedPhones, true)) {
    response(false, "Invalid/fake phone number", null, 422);
}

/* ===============================
   EMAIL VALIDATION (OPTIONAL)
=============================== */
if ($email !== '') {

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        response(false, "Invalid email format", null, 422);
    }

    if (strlen($email) > 150) {
        response(false, "Email too long", null, 422);
    }

} else {
    $email = null;
}

/* ===============================
   ADDRESS VALIDATION (OPTIONAL)
=============================== */
if ($address !== '') {

    if (strlen($address) > 500) {
        response(false, "Address too long", null, 422);
    }

} else {
    $address = null;
}

/* ===============================
   GSTIN VALIDATION (OPTIONAL)
=============================== */
if ($gstin !== '') {

    if (!preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
        response(false, "Invalid GSTIN format", null, 422);
    }

} else {
    $gstin = null;
}

/* ===============================
   DUPLICATE CHECK
=============================== */
$dupSql = "
    SELECT id
    FROM customers
    WHERE status = 'ACTIVE'
      AND phone = ?
";

$params = [$phone];

if ($email !== null) {
    $dupSql .= " OR LOWER(email) = ?";
    $params[] = $email;
}

$dupSql .= " LIMIT 1";

$stmt = $pdo->prepare($dupSql);
$stmt->execute($params);

if ($stmt->fetch()) {
    response(false, "Customer already exists with same phone/email", null, 409);
}

/* ===============================
   INSERT CUSTOMER
=============================== */
try {

    $stmt = $pdo->prepare("
        INSERT INTO customers
        (
            name,
            phone,
            email,
            address,
            gstin,
            status
        )
        VALUES
        (?, ?, ?, ?, ?, 'ACTIVE')
    ");

    $stmt->execute([
        $name,
        $phone,
        $email,
        $address,
        $gstin
    ]);

    $customer_id = (int)$pdo->lastInsertId();

    /* ===============================
       FETCH INSERTED CUSTOMER
    =============================== */
    $stmt = $pdo->prepare("
        SELECT
            id,
            name,
            phone,
            email,
            address,
            gstin,
            status,
            created_at
        FROM customers
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$customer_id]);

    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    response(true, "Customer added successfully", $customer, 201);

} catch (Exception $e) {

    response(false, "Customer add failed", [
        "error" => $e->getMessage()
    ], 500);
}
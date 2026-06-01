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
   READ RAW JSON INPUT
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
   CUSTOMER ID (MANDATORY)
=============================== */
$customer_id = $data['customer_id'] ?? null;

if (!$customer_id || !is_numeric($customer_id)) {
    echo json_encode([
        "success" => false,
        "message" => "customer_id is required"
    ]);
    exit;
}

/* ===============================
   CHECK CUSTOMER EXISTS
=============================== */
$check = $pdo->prepare("SELECT id FROM customers WHERE id = ? LIMIT 1");
$check->execute([$customer_id]);

if (!$check->fetch()) {
    http_response_code(404);
    echo json_encode([
        "success" => false,
        "message" => "Customer not found"
    ]);
    exit;
}

/* ===============================
   OPTIONAL INPUTS
=============================== */
$fields = [];
$params = [];

/* ---------- NAME ---------- */
if (isset($data['name'])) {
    $name = strtolower(trim($data['name']));
    if (strlen($name) < 2) {
        echo json_encode([
            "success" => false,
            "message" => "name must be at least 2 characters"
        ]);
        exit;
    }
    $fields[] = "name = ?";
    $params[] = $name;
}

/* ---------- PHONE ---------- */
if (isset($data['phone'])) {
    $phone = trim($data['phone']);
    if (!preg_match('/^[0-9]{10,15}$/', $phone)) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid phone number"
        ]);
        exit;
    }

    // duplicate check
    $dup = $pdo->prepare("
        SELECT id FROM customers
        WHERE phone = ? AND id != ? AND status = 'ACTIVE'
        LIMIT 1
    ");
    $dup->execute([$phone, $customer_id]);

    if ($dup->fetch()) {
        echo json_encode([
            "success" => false,
            "message" => "Phone number already exists"
        ]);
        exit;
    }

    $fields[] = "phone = ?";
    $params[] = $phone;
}

/* ---------- EMAIL ---------- */
if (isset($data['email'])) {
    $email = strtolower(trim($data['email']));
    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid email format"
        ]);
        exit;
    }

    $dup = $pdo->prepare("
        SELECT id FROM customers
        WHERE email = ? AND id != ? AND status = 'ACTIVE'
        LIMIT 1
    ");
    $dup->execute([$email, $customer_id]);

    if ($dup->fetch()) {
        echo json_encode([
            "success" => false,
            "message" => "Email already exists"
        ]);
        exit;
    }

    $fields[] = "email = ?";
    $params[] = $email;
}

/* ---------- ADDRESS ---------- */
if (isset($data['address'])) {
    $fields[] = "address = ?";
    $params[] = strtolower(trim($data['address']));
}

/* ---------- GSTIN ---------- */
if (isset($data['gstin'])) {
    $gstin = strtoupper(trim($data['gstin']));
    if ($gstin && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin)) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid GSTIN format"
        ]);
        exit;
    }
    $fields[] = "gstin = ?";
    $params[] = $gstin;
}

/* ---------- STATUS ---------- */
if (isset($data['status'])) {
    $status = strtoupper(trim($data['status']));
    if (!in_array($status, ['ACTIVE', 'INACTIVE'])) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid status"
        ]);
        exit;
    }
    $fields[] = "status = ?";
    $params[] = $status;
}

/* ===============================
   AT LEAST ONE FIELD CHECK
=============================== */
if (empty($fields)) {
    echo json_encode([
        "success" => false,
        "message" => "No fields provided to update"
    ]);
    exit;
}

/* ===============================
   UPDATE QUERY (DYNAMIC)
=============================== */
$params[] = $customer_id;

$sql = "
    UPDATE customers SET
    " . implode(', ', $fields) . "
    WHERE id = ?
";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $fetch = $pdo->prepare("
        SELECT id, name, phone, email, address, gstin, status, created_at
        FROM customers
        WHERE id = ?
    ");
    $fetch->execute([$customer_id]);

    echo json_encode([
        "success" => true,
        "message" => "Customer updated successfully",
        "data" => $fetch->fetch(PDO::FETCH_ASSOC)
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Customer update failed"
    ]);
}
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

/* ===============================
   ROLE VALIDATION (OWNER ONLY)
=============================== */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Only admin can update company details"
    ]);
    exit;
}

/* ===============================
   INPUT COLLECTION (FORM DATA)
=============================== */
$company_name = isset($_POST['company_name']) ? strtolower(trim($_POST['company_name'])) : '';
$address      = isset($_POST['address']) ? strtolower(trim($_POST['address'])) : '';
$gstin        = isset($_POST['gstin']) ? strtolower(trim($_POST['gstin'])) : '';
$phone        = isset($_POST['phone']) ? trim($_POST['phone']) : '';
$email        = isset($_POST['email']) ? strtolower(trim($_POST['email'])) : '';

/* ===============================
   REQUIRED FIELD VALIDATION
=============================== */
if ($company_name === '') {
    echo json_encode(["success"=>false,"message"=>"company_name field missing"]);
    exit;
}

if ($address === '') {
    echo json_encode(["success"=>false,"message"=>"address field missing"]);
    exit;
}

if ($phone === '') {
    echo json_encode(["success"=>false,"message"=>"phone field missing"]);
    exit;
}

if ($email === '') {
    echo json_encode(["success"=>false,"message"=>"email field missing"]);
    exit;
}

/* ===============================
   NEW VALIDATIONS ADDED
=============================== */

/* ---- Phone Validation (10 digits only) ---- */
if (!preg_match('/^[0-9]{10}$/', $phone)) {
    echo json_encode([
        "success" => false,
        "message" => "Phone number must be exactly 10 digits"
    ]);
    exit;
}

/* ---- Email Validation (Standard Email Format) ---- */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid email format"
    ]);
    exit;
}

/* ===============================
   LOGO UPLOAD (OPTIONAL)
=============================== */
$logo_path = null;

if (!empty($_FILES['logo']['name'])) {

    $allowed = ['jpg','jpeg','png','webp'];
    $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed)) {
        echo json_encode([
            "success" => false,
            "message" => "Invalid logo format"
        ]);
        exit;
    }

    /* ---- File Size Validation (Max 5MB) ---- */
    if ($_FILES['logo']['size'] > (5 * 1024 * 1024)) {
        echo json_encode([
            "success" => false,
            "message" => "Logo size must not exceed 5MB"
        ]);
        exit;
    }

    $uploadDir = "../uploads/logo/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $fileName = time() . "_" . uniqid() . "." . $ext;
    $logo_path = "uploads/logo/" . $fileName;

    move_uploaded_file(
        $_FILES['logo']['tmp_name'],
        $uploadDir . $fileName
    );
}

/* ===============================
   UPSERT COMPANY DETAILS
=============================== */
try {

    $stmt = $pdo->query("SELECT id, logo_path FROM company_settings LIMIT 1");
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {

        if (!$logo_path) {
            $logo_path = $existing['logo_path'];
        }

        $update = $pdo->prepare("
            UPDATE company_settings SET
                company_name = ?,
                logo_path   = ?,
                address     = ?,
                gstin       = ?,
                phone       = ?,
                email       = ?
            WHERE id = ?
        ");

        $update->execute([
            $company_name,
            $logo_path,
            $address,
            $gstin,
            $phone,
            $email,
            $existing['id']
        ]);

    } else {

        $insert = $pdo->prepare("
            INSERT INTO company_settings
            (company_name, logo_path, address, gstin, phone, email)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $insert->execute([
            $company_name,
            $logo_path,
            $address,
            $gstin,
            $phone,
            $email
        ]);
    }

    echo json_encode([
        "success" => true,
        "message" => "Company details saved successfully"
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to save company details"
    ]);
}
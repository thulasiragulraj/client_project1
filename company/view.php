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
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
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
        "message" => "Access denied"
    ]);
    exit;
}

/* ===============================
   FETCH COMPANY DETAILS
=============================== */
try {
    $stmt = $pdo->prepare("
        SELECT
            company_name,
            logo_path,
            address,
            gstin,
            phone,
            email,
            updated_at
        FROM company_settings
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute();

    $company = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$company) {
        echo json_encode([
            "success" => true,
            "data" => null,
            "message" => "Company details not set yet"
        ]);
        exit;
    }

    echo json_encode([
        "success" => true,
        "data" => $company
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch company details"
    ]);
}

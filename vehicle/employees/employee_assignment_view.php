<?php
ob_start();

/* ========================= HEADERS ========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* ========================= PREFLIGHT ========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ========================= DB + AUTH ========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* ========================= RESPONSE ========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* ========================= METHOD CHECK ========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method. Only GET allowed", null, 405);
}

/* ========================= INPUT VALIDATION ========================= */
$id = $_GET['id'] ?? null;

if ($id === null) {
    response(false, "Assignment id is required", null, 422);
}

if (!ctype_digit($id)) {
    response(false, "Assignment id must be a valid integer", null, 422);
}

$id = (int)$id;

if ($id <= 0) {
    response(false, "Assignment id must be greater than 0", null, 422);
}

/* ========================= FETCH DATA ========================= */
try {

    $stmt = $pdo->prepare("
        SELECT
            wea.id,
            wea.work_id,
            wea.employee_id,
            wea.role,
            wea.status,
            wea.created_at,

            u.name   AS employee_name,
            u.mobile AS employee_mobile,
            u.role   AS employee_role,
            u.status AS employee_status

        FROM work_employee_assignments wea
        LEFT JOIN users u ON u.id = wea.employee_id
        WHERE wea.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$data) {
        response(false, "Assignment not found", null, 404);
    }

    /* ========================= ROLE-BASED ACCESS ========================= */
    if ($current_user_role === 'EMPLOYEE') {
        if ((int)$data['employee_id'] !== (int)$current_user_id) {
            response(false, "Access denied. You can view only your assignment", null, 403);
        }
    }

    /* ========================= EXTRA VALIDATION ========================= */
    if ($data['employee_status'] === 'INACTIVE') {
        $data['warning'] = "This employee is currently inactive";
    }

    /* ========================= STRUCTURED RESPONSE ========================= */
    $responseData = [
        "assignment_details" => [
            "id"         => (int)$data['id'],
            "work_id"    => (int)$data['work_id'],
            "role"       => $data['role'],
            "status"     => $data['status'],
            "created_at" => $data['created_at']
        ],
        "employee_details" => [
            "id"     => (int)$data['employee_id'],
            "name"   => $data['employee_name'],
            "mobile" => $data['employee_mobile'],
            "role"   => $data['employee_role'],
            "status" => $data['employee_status']
        ]
    ];

    /* optional warning */
    if (isset($data['warning'])) {
        $responseData["meta"]["warning"] = $data['warning'];
    }

    response(true, "Assignment details fetched successfully", $responseData);

} catch (Exception $e) {
    response(false, "Failed to fetch assignment", [
        "error" => $e->getMessage()
    ], 500);
}
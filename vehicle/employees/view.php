

<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* =========================
   PREFLIGHT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   DB + AUTH
========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   INPUT
========================= */
$assignment_id = (int)($_GET['id'] ?? 0);

if ($assignment_id <= 0) {
    response(false, "Valid assignment id required", null, 422);
}

/* =========================
   FETCH ASSIGNMENT
========================= */
$stmt = $pdo->prepare("
    SELECT 
        wea.*,

        u.name AS employee_name,
        u.mobile AS employee_mobile,

        vw.status AS work_status,
        vw.start_date,
        vw.end_date,
        vw.actual_km,
        wes.id AS salary_id,
        wes.salary_amount,
        wes.payment_status

    FROM work_employee_assignments wea

    JOIN users u 
        ON wea.employee_id = u.id

    JOIN vehicle_works vw 
        ON wea.work_id = vw.id

    LEFT JOIN work_employee_salaries wes
        ON wea.work_id = wes.work_id 
        AND wea.employee_id = wes.employee_id

    WHERE wea.id = ?
");

$stmt->execute([$assignment_id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    response(false, "Assignment not found", null, 404);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role === 'EMPLOYEE' && $data['employee_id'] != $current_user_id) {
    response(false, "Access denied. Not your assignment", null, 403);
}

/* =========================
   STRUCTURE RESPONSE
========================= */
$response_data = [
    "assignment" => [
        "id" => (int)$data['id'],
        "work_id" => (int)$data['work_id'],
        "employee_id" => (int)$data['employee_id'],
        "employee_name" => $data['employee_name'],
        "employee_mobile" => $data['employee_mobile'],
        "role" => $data['role'],
        "created_at" => $data['created_at']
    ],
    "work" => [
        "status" => $data['work_status'],
        "start_date" => $data['start_date'],
        "end_date" => $data['end_date'],
        "actual_km" => (int)$data['actual_km']
    ],
    "salary" => [
        "salary_id"      => (int)$data['salary_id'],
        "salary_amount" => (float)$data['salary_amount'],
        "payment_status" => $data['payment_status']
    ]
];

/* =========================
   RESPONSE
========================= */
response(true, "Assignment details fetched successfully", $response_data);
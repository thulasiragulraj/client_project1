<?php
ob_start();

/* HEADERS */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* PREFLIGHT */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../config/database.php");
require_once("../helpers/auth.php");

/* RESPONSE */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* METHOD */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ROLE */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* INPUT */
$input = json_decode(file_get_contents("php://input"), true);

if (!$input) {
    response(false, "Invalid JSON", null, 400);
}

$quotation_id  = $input['quotation_id'] ?? null;
$work_name     = trim($input['work_name'] ?? '');
$description   = trim($input['description'] ?? '');
$work_location = trim($input['work_location'] ?? '');
$notes         = trim($input['notes'] ?? '');

/* VALIDATIONS */
if (!$quotation_id || !is_numeric($quotation_id)) {
    response(false, "Valid quotation_id required", null, 422);
}

if ($work_name === '') {
    response(false, "work_name required", null, 422);
}

if ($work_location === '') {
    response(false, "work_location required", null, 422);
}

/* CHECK QUOTATION */
$stmt = $pdo->prepare("SELECT id FROM quotations WHERE id=?");
$stmt->execute([$quotation_id]);

if (!$stmt->fetch()) {
    response(false, "Quotation not found", null, 404);
}

/* INSERT */
$stmt = $pdo->prepare("
    INSERT INTO works
    (quotation_id, work_name, description, work_location, status, notes)
    VALUES (?, ?, ?, ?, 'PENDING', ?)
");

$stmt->execute([
    $quotation_id,
    $work_name,
    $description,
    $work_location,
    $notes
]);

$work_id = $pdo->lastInsertId();

/* FETCH */
$stmt = $pdo->prepare("
    SELECT w.*, q.quotation_no
    FROM works w
    LEFT JOIN quotations q ON q.id = w.quotation_id
    WHERE w.id = ?
");

$stmt->execute([$work_id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

response(true, "Work created successfully", $data, 201);
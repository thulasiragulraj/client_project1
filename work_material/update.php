<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, PUT, OPTIONS");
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
require_once("../config/database.php");
require_once("../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode(compact("success","message","data"));
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['POST','PUT'])) {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'STAFF') {
    response(false, "Only staff allowed", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$id = $input['id'] ?? null;

/* =========================
   VALIDATIONS
========================= */
if (!$id || !is_numeric($id)) {
    response(false, "Valid id required", null, 422);
}

/* =========================
   FETCH ITEM
========================= */
$stmt = $pdo->prepare("SELECT * FROM work_material_items WHERE id=?");
$stmt->execute([$id]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    response(false, "Material item not found", null, 404);
}

/* =========================
   CHECK WORK + ASSIGNMENT
========================= */
$stmt = $pdo->prepare("SELECT * FROM works WHERE id=?");
$stmt->execute([$item['work_id']]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

if ($work['assigned_staff_id'] != $current_user_id) {
    response(false, "You are not assigned to this work", null, 403);
}

/* =========================
   VALID LOGIC CHECK
========================= */
if ($item['movement_type'] === 'RETURNED') {
    response(false, "Already marked as RETURNED", null, 409);
}

/* =========================
   CHECK DUPLICATE RETURN
========================= */
$stmt = $pdo->prepare("
    SELECT id FROM work_material_items 
    WHERE work_id=? AND unit_id=? AND movement_type='RETURNED'
");
$stmt->execute([$item['work_id'], $item['unit_id']]);

if ($stmt->fetch()) {
    response(false, "This unit already returned", null, 409);
}

/* =========================
   UPDATE
========================= */
$stmt = $pdo->prepare("
    UPDATE work_material_items 
    SET movement_type='RETURNED'
    WHERE id=?
");

$stmt->execute([$id]);

/* =========================
   FETCH UPDATED DATA
========================= */
$stmt = $pdo->prepare("
    SELECT 
        wmi.*,
        u.name AS unit_name,
        w.work_name
    FROM work_material_items wmi
    JOIN units u ON u.id = wmi.unit_id
    JOIN works w ON w.id = wmi.work_id
    WHERE wmi.id=?
");

$stmt->execute([$id]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

/* =========================
   SUCCESS
========================= */
response(true, "Material marked as RETURNED", $data);
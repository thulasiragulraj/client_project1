<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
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
   RESPONSE FUNCTION
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

$work_id       = $input['work_id'] ?? null;
$unit_ids      = $input['unit_ids'] ?? [];
$movement_type = strtoupper(trim($input['movement_type'] ?? ''));

/* =========================
   VALIDATIONS
========================= */
if (!$work_id || !is_numeric($work_id)) {
    response(false, "Valid work_id required", null, 422);
}

if (!is_array($unit_ids) || empty($unit_ids)) {
    response(false, "unit_ids must be a non-empty array", null, 422);
}

$allowedTypes = ['ISSUED','RETURNED'];
if (!in_array($movement_type, $allowedTypes)) {
    response(false, "Invalid movement_type", null, 422);
}

/* =========================
   CHECK WORK
========================= */
$stmt = $pdo->prepare("SELECT * FROM works WHERE id=?");
$stmt->execute([$work_id]);
$work = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$work) {
    response(false, "Work not found", null, 404);
}

/* =========================
   CHECK STAFF ASSIGNMENT
========================= */
if ($work['assigned_staff_id'] != $current_user_id) {
    response(false, "You are not assigned to this work", null, 403);
}

/* =========================
   PROCESS MULTIPLE UNITS
========================= */
$inserted = [];
$skipped  = [];

$pdo->beginTransaction();

try {

    foreach ($unit_ids as $unit_id) {

        if (!is_numeric($unit_id)) {
            $skipped[] = [
                "unit_id" => $unit_id,
                "reason"  => "Invalid unit_id"
            ];
            continue;
        }

        /* CHECK UNIT EXISTS */
        $stmt = $pdo->prepare("SELECT id, name FROM units WHERE id=? AND status='ACTIVE'");
        $stmt->execute([$unit_id]);
        $unit = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$unit) {
            $skipped[] = [
                "unit_id" => $unit_id,
                "reason"  => "Unit not found or inactive"
            ];
            continue;
        }

        /* DUPLICATE CHECK */
        $stmt = $pdo->prepare("
            SELECT id FROM work_material_items 
            WHERE work_id=? AND unit_id=? AND movement_type=?
        ");
        $stmt->execute([$work_id, $unit_id, $movement_type]);

        if ($stmt->fetch()) {
            $skipped[] = [
                "unit_id" => $unit_id,
                "reason"  => "Already marked as $movement_type"
            ];
            continue;
        }

        /* INSERT */
        $stmt = $pdo->prepare("
            INSERT INTO work_material_items
            (work_id, unit_id, movement_type)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$work_id, $unit_id, $movement_type]);

        $id = $pdo->lastInsertId();

        /* FETCH INSERTED DATA */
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

        $inserted[] = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (empty($inserted)) {
        $pdo->rollBack();
        response(false, "No units inserted", [
            "inserted" => [],
            "skipped"  => $skipped
        ], 400);
    }

    $pdo->commit();

} catch (Exception $e) {
    $pdo->rollBack();
    response(false, "Transaction failed", $e->getMessage(), 500);
}

/* =========================
   SUCCESS RESPONSE
========================= */
response(true, "Materials processed successfully", [
    "inserted" => $inserted,
    "skipped"  => $skipped
], 201);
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
================================ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["success"=>false,"message"=>"Invalid request method"]);
    exit;
}

/* ===============================
   ROLE VALIDATION
================================ */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode(["success"=>false,"message"=>"Only admin can import"]);
    exit;
}

/* ===============================
   FILE VALIDATION
================================ */
if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(["success"=>false,"message"=>"CSV file required"]);
    exit;
}

$ext = strtolower(pathinfo($_FILES['csv_file']['name'], PATHINFO_EXTENSION));

if ($ext !== 'csv') {
    echo json_encode(["success"=>false,"message"=>"Only CSV files allowed"]);
    exit;
}

/* ===============================
   OPEN FILE
================================ */
$handle = fopen($_FILES['csv_file']['tmp_name'], "r");

if (!$handle) {
    echo json_encode(["success"=>false,"message"=>"Unable to read CSV"]);
    exit;
}

/* ===============================
   READ HEADER (BOM SAFE)
================================ */
$rawHeader = fgetcsv($handle);

if (!$rawHeader) {
    echo json_encode(["success"=>false,"message"=>"Empty CSV file"]);
    fclose($handle);
    exit;
}

/* Normalize header: remove BOM, trim, lowercase */
$header = array_map(function($h) {
    $h = trim($h);
    $h = preg_replace('/^\xEF\xBB\xBF/', '', $h); // remove UTF-8 BOM
    return strtolower($h);
}, $rawHeader);

/* Required columns */
$requiredCols = ['product_name', 'product_type', 'location', 'size', 'status'];

/* FIX: Build a column-index map instead of relying on position.
   This way CSV columns can be in ANY order and values still
   get assigned to the right variable. */
$colIndex = array_flip($header); // e.g. ['product_name'=>0, 'status'=>4, ...]

/* Check all required columns are present */
$missingCols = array_diff($requiredCols, $header);
if (!empty($missingCols)) {
    echo json_encode([
        "success" => false,
        "message" => "Invalid CSV header. Missing: " . implode(', ', $missingCols)
    ]);
    fclose($handle);
    exit;
}

/* ===============================
   PROCESS ROWS
================================ */
$inserted = 0;
$errors   = [];
$rowNum   = 1;

while (($row = fgetcsv($handle)) !== false) {

    $rowNum++;

    if (empty(array_filter($row))) continue;

    /* FIX: Read values by column name, not by position */
    $product_name = isset($colIndex['product_name']) ? trim($row[$colIndex['product_name']] ?? '') : '';
    $product_type = isset($colIndex['product_type']) ? trim($row[$colIndex['product_type']] ?? '') : '';
    $location     = isset($colIndex['location'])     ? trim($row[$colIndex['location']]     ?? '') : '';
    $size         = isset($colIndex['size'])         ? trim($row[$colIndex['size']]         ?? '') : '';
    $status       = isset($colIndex['status'])       ? trim($row[$colIndex['status']]       ?? '') : '';

    /* Normalize */
    $product_name = strtolower($product_name);
    $product_type = strtoupper($product_type);
    $location     = $location !== '' ? strtolower($location) : null;
    $size         = $size     !== '' ? strtolower($size)     : null;
    $status       = $status   !== '' ? strtoupper($status)   : 'ACTIVE';

    /* ===============================
       VALIDATION
    =============================== */
    if ($product_name === '' || $product_type === '') {
        $errors[] = ["row"=>$rowNum,"error"=>"Missing required fields (product_name, product_type)"];
        continue;
    }

    if (!in_array($product_type, ['LED','PLACE_RENT'])) {
        $errors[] = ["row"=>$rowNum,"error"=>"Invalid product_type: must be LED or PLACE_RENT"];
        continue;
    }

    if (!in_array($status, ['ACTIVE','INACTIVE'])) {
        $errors[] = ["row"=>$rowNum,"error"=>"Invalid status: must be ACTIVE or INACTIVE"];
        continue;
    }

    if ($product_type === 'PLACE_RENT' && !$location) {
        $errors[] = ["row"=>$rowNum,"error"=>"location is required for PLACE_RENT"];
        continue;
    }

    /* ===============================
       DUPLICATE CHECK
    =============================== */
    if ($product_type === 'LED') {

        $dup = $pdo->prepare("
            SELECT id FROM products
            WHERE LOWER(product_name) = ?
              AND product_type = 'LED'
              AND status = 'ACTIVE'
            LIMIT 1
        ");
        $dup->execute([$product_name]);

    } else {

        $dup = $pdo->prepare("
            SELECT id FROM products
            WHERE LOWER(product_name) = ?
              AND location = ?
              AND product_type = 'PLACE_RENT'
              AND status = 'ACTIVE'
            LIMIT 1
        ");
        $dup->execute([$product_name, $location]);
    }

    if ($dup->fetch()) {
        $errors[] = ["row"=>$rowNum,"error"=>"Duplicate product (already exists as ACTIVE)"];
        continue;
    }

    /* ===============================
       INSERT
    =============================== */
    try {

        $insert = $pdo->prepare("
            INSERT INTO products
            (product_name, product_type, location, size, status)
            VALUES (?, ?, ?, ?, ?)
        ");

        $insert->execute([
            $product_name,
            $product_type,
            $location ?: null,
            $size     ?: null,
            $status
        ]);

        $inserted++;

    } catch (Exception $e) {
        $errors[] = ["row"=>$rowNum,"error"=>"DB insert failed: " . $e->getMessage()];
    }
}

fclose($handle);

/* ===============================
   FINAL RESPONSE
================================ */
echo json_encode([
    "success" => true,
    "message" => "Import completed",
    "summary" => [
        "inserted" => $inserted,
        "failed"   => count($errors)
    ],
    "errors" => $errors
]);
<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($s,$m,$d=null,$c=200){
    http_response_code($c);
    echo json_encode(["success"=>$s,"message"=>$m,"data"=>$d]);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT','POST'])) {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

$input = json_decode(file_get_contents("php://input"), true);

$id = (int)($input['id'] ?? 0);

if ($id <= 0) {
    response(false,"Valid ID required",null,422);
}

/* CHECK EXIST */
$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id=?");
$stmt->execute([$id]);
$existing = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$existing) {
    response(false,"Vehicle not found",null,404);
}

/* FIELDS */
$vehicle_number = isset($input['vehicle_number']) 
    ? strtoupper(trim($input['vehicle_number'])) 
    : $existing['vehicle_number'];

$vehicle_name = array_key_exists('vehicle_name',$input) 
    ? trim($input['vehicle_name']) 
    : $existing['vehicle_name'];

$status = isset($input['status']) 
    ? strtoupper(trim($input['status'])) 
    : $existing['status'];

/* VALIDATION */
if ($vehicle_number === '') {
    response(false,"Vehicle number required",null,422);
}

if (!in_array($status,['ACTIVE','INACTIVE'])) {
    response(false,"Invalid status",null,422);
}

/* DUPLICATE */
$stmt = $pdo->prepare("
    SELECT id FROM vehicles 
    WHERE LOWER(vehicle_number)=LOWER(?) AND id != ?
");
$stmt->execute([$vehicle_number,$id]);

if ($stmt->fetch()) {
    response(false,"Vehicle number already exists",null,409);
}

/* UPDATE */
$stmt = $pdo->prepare("
    UPDATE vehicles 
    SET vehicle_number=?, vehicle_name=?, status=?
    WHERE id=?
");

$stmt->execute([
    $vehicle_number,
    $vehicle_name ?: null,
    $status,
    $id
]);

/* FETCH */
$stmt = $pdo->prepare("SELECT * FROM vehicles WHERE id=?");
$stmt->execute([$id]);

response(true,"Vehicle updated",$stmt->fetch(PDO::FETCH_ASSOC));
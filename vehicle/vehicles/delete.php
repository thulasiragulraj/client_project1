<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: DELETE, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($s,$m,$d=null,$c=200){
    http_response_code($c);
    echo json_encode(["success"=>$s,"message"=>$m,"data"=>$d]);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE','POST'])) {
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

/* CHECK */
$stmt = $pdo->prepare("SELECT id FROM vehicles WHERE id=?");
$stmt->execute([$id]);

if (!$stmt->fetch()) {
    response(false,"Vehicle not found",null,404);
}

/* SOFT DELETE */
$stmt = $pdo->prepare("
    UPDATE vehicles SET status='INACTIVE' WHERE id=?
");
$stmt->execute([$id]);

response(true,"Vehicle deactivated successfully");
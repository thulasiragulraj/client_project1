<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($s,$m,$d=null,$c=200){
    http_response_code($c);
    echo json_encode(["success"=>$s,"message"=>$m,"data"=>$d]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    response(false,"Valid ID required",null,422);
}

$stmt = $pdo->prepare("
    SELECT id, vehicle_number, vehicle_name, status, created_at
    FROM vehicles WHERE id = ?
");
$stmt->execute([$id]);

$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
    response(false,"Vehicle not found",null,404);
}

response(true,"Vehicle fetched",$data);
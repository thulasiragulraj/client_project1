<?php
header("Content-Type: application/json");

require_once __DIR__ . "/jwt.php";

/* ===============================
   READ AUTHORIZATION HEADER (SAFE)
=============================== */
$headers = getallheaders();
$authHeader = null;

foreach ($headers as $key => $value) {
    if (strtolower($key) === 'authorization') {
        $authHeader = trim($value);
        break;
    }
}

if (!$authHeader) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Authorization header missing"
    ]);
    exit;
}

/* ===============================
   EXTRACT BEARER TOKEN
=============================== */
if (!preg_match('/^Bearer\s+(\S+)$/', $authHeader, $matches)) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Invalid authorization format"
    ]);
    exit;
}

$token = $matches[1];

/* ===============================
   DECODE JWT
=============================== */
$authData = decode_jwt($token);

if (
    !$authData ||
    !isset($authData['user_id']) ||
    !isset($authData['role'])
) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Invalid or expired token"
    ]);
    exit;
}

/* ===============================
   EXPOSE USER CONTEXT
=============================== */
$current_user_id   = (int)$authData['user_id'];
$current_user_role = strtoupper($authData['role']);

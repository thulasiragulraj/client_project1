<?php
header("Content-Type: application/json");

require_once "../config/database.php";
require_once "../helpers/jwt.php";

/* ===============================
   HEADERS + CORS
================================ */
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

/* ===============================
   METHOD VALIDATION
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* ===============================
   READ RAW JSON INPUT
=============================== */
$raw = file_get_contents("php://input");
$requestData = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($requestData)) {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "Invalid JSON body"
    ]);
    exit;
}

/* ===============================
   INPUT COLLECTION
=============================== */
$loginInput = isset($requestData['username'])
    ? strtolower(trim($requestData['username']))
    : '';

$password = $requestData['password'] ?? '';

/* ===============================
   REQUIRED FIELD VALIDATION
=============================== */
if ($loginInput === '') {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "username/email field missing"
    ]);
    exit;
}

if ($password === '') {
    http_response_code(400);
    echo json_encode([
        "success" => false,
        "message" => "password field missing"
    ]);
    exit;
}

/* ===============================
   FETCH USER BY USERNAME OR EMAIL
=============================== */
$stmt = $pdo->prepare("
    SELECT id, name, username, email, password, role
    FROM users
    WHERE (LOWER(username) = ? OR LOWER(email) = ?)
      AND status = 'ACTIVE'
    LIMIT 1
");

$stmt->execute([$loginInput, $loginInput]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   AUTH VALIDATION
=============================== */
if (!$user || !password_verify($password, $user['password'])) {
    http_response_code(401);
    echo json_encode([
        "success" => false,
        "message" => "Invalid username/email or password"
    ]);
    exit;
}

/* ===============================
   GENERATE JWT
=============================== */
$token = generate_jwt([
    "user_id" => (int)$user['id'],
    "role"    => strtoupper($user['role'])
]);

/* ===============================
   SUCCESS RESPONSE
=============================== */
echo json_encode([
    "success" => true,
    "message" => "Login successful",
    "data" => [
        "token" => $token,
        "user" => [
            "user_id"  => (int)$user['id'],
            "name"     => $user['name'],
            "username" => $user['username'],
            "email"    => $user['email'],
            "role"     => strtoupper($user['role'])
        ]
    ]
]);
<?php
ob_start();

/* ===============================
   HEADERS
=============================== */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

/* ===============================
   PREFLIGHT
=============================== */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* ===============================
   DB
=============================== */
require_once "../config/database.php";

/* ===============================
   RESPONSE
=============================== */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* ===============================
   METHOD CHECK
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    response(false, "Invalid request method", null, 405);
}

/* ===============================
   READ INPUT
=============================== */
$raw = file_get_contents("php://input");
$requestData = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($requestData)) {
    response(false, "Invalid JSON body", null, 400);
}

/* ===============================
   CHECK FIRST USER
=============================== */
$userCount = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$isFirstUser = ($userCount === 0);

/* ===============================
   INPUT
=============================== */
$name     = trim($requestData['name'] ?? '');
$username = strtolower(trim($requestData['username'] ?? ''));
$password = trim($requestData['password'] ?? '');
$email    = strtolower(trim($requestData['email'] ?? ''));
$mobile   = trim($requestData['mobile'] ?? '');

/* ===============================
   REQUIRED VALIDATION
=============================== */
if ($name === '' || $username === '' || $password === '' || $email === '' || $mobile === '') {
    response(false, "All fields are required", null, 422);
}

/* ===============================
   USERNAME VALIDATION
=============================== */
if (!preg_match('/^[a-z][a-z0-9_]{3,19}$/', $username)) {
    response(false, "Username must start with letter, 4-20 chars, lowercase/numbers/underscore only", null, 422);
}

if (strpos($username, '__') !== false) {
    response(false, "Username cannot contain consecutive underscores", null, 422);
}

if (preg_match('/^([a-z0-9_])\1+$/', $username)) {
    response(false, "Username cannot contain only repeated same character", null, 422);
}

if (preg_match('/(.)\1{4,}/', $username)) {
    response(false, "Username cannot contain excessive repeated characters", null, 422);
}

/* ===============================
   NAME VALIDATION
=============================== */
if (preg_match('/\s{2,}/', $name)) {
    response(false, "Name cannot contain multiple consecutive spaces", null, 422);
}

if (strlen($name) < 3 || strlen($name) > 100) {
    response(false, "Name must be 3-100 characters", null, 422);
}

if (!preg_match("/^[a-zA-Z\s\.\'\-]+$/", $name)) {
    response(false, "Name contains invalid characters", null, 422);
}

/* ===============================
   EMAIL VALIDATION
=============================== */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    response(false, "Invalid email format", null, 422);
}

if (strlen($email) > 150) {
    response(false, "Email too long", null, 422);
}

/* ===============================
   MOBILE VALIDATION
=============================== */
if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
    response(false, "Mobile must be valid 10-digit Indian number", null, 422);
}

if (preg_match('/^(\d)\1{9}$/', $mobile)) {
    response(false, "Mobile cannot contain same digit repeated 10 times", null, 422);
}

$blockedMobiles = ['1234567890','9876543210','0123456789'];

if (in_array($mobile, $blockedMobiles, true)) {
    response(false, "Invalid/fake mobile number", null, 422);
}

/* ===============================
   PASSWORD VALIDATION
=============================== */
if (strlen($password) < 8 || strlen($password) > 64) {
    response(false, "Password must be 8-64 characters", null, 422);
}

if (!preg_match('/[A-Z]/', $password)) {
    response(false, "Password must contain at least 1 uppercase letter", null, 422);
}

if (!preg_match('/[a-z]/', $password)) {
    response(false, "Password must contain at least 1 lowercase letter", null, 422);
}

if (!preg_match('/[0-9]/', $password)) {
    response(false, "Password must contain at least 1 number", null, 422);
}

if (!preg_match('/[\W_]/', $password)) {
    response(false, "Password must contain at least 1 special character", null, 422);
}

/* ===============================
   ROLE LOGIC
=============================== */
$role = $isFirstUser ? 'OWNER' : 'STAFF';

try {

    $stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(username)=?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) response(false, "Username already exists", null, 409);

    $stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(email)=?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) response(false, "Email already exists", null, 409);

    $stmt = $pdo->prepare("SELECT id FROM users WHERE mobile=?");
    $stmt->execute([$mobile]);
    if ($stmt->fetch()) response(false, "Mobile already exists", null, 409);

    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

    $stmt = $pdo->prepare("
        INSERT INTO users
        (name, username, password, email, mobile, role, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'ACTIVE', NOW())
    ");

    $stmt->execute([
        $name,
        $username,
        $hashedPassword,
        $email,
        $mobile,
        $role
    ]);

    $userId = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare("
        SELECT id, name, username, email, mobile, role, status, created_at
        FROM users
        WHERE id=?
    ");
    $stmt->execute([$userId]);

    response(
        true,
        $isFirstUser ? "Owner registered successfully" : "Staff registered successfully",
        $stmt->fetch(PDO::FETCH_ASSOC),
        201
    );

} catch (Exception $e) {

    response(false, "Server error", [
        "error" => $e->getMessage()
    ], 500);
}
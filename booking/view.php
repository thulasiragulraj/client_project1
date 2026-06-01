<?php

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once "../config/database.php";
require_once "../helpers/auth.php";

/* METHOD CHECK */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}

/* INPUT */
$booking_id = $_GET['booking_id'] ?? null;

if (!$booking_id || !is_numeric($booking_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid booking_id required"
    ]);
    exit;
}

/* ROLE FILTER */
$whereRole = "";
$params = [$booking_id];

if ($current_user_role !== 'OWNER') {
    $whereRole = "AND pb.created_by = ?";
    $params[] = $current_user_id;
}

try {

    $sql = "
    SELECT 
        pb.id,
        pb.product_id,
        pb.quotation_id,
        pb.from_date,
        pb.to_date,
        pb.status,
        pb.created_at,

        p.product_name,
        p.status AS product_status,

        q.status AS quotation_status,
        q.from_date AS quotation_from_date,
        q.to_date AS quotation_to_date

    FROM product_bookings pb

    LEFT JOIN products p ON p.id = pb.product_id
    LEFT JOIN quotations q ON q.id = pb.quotation_id

    WHERE pb.id = ?
    $whereRole

    LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        echo json_encode([
            "success" => false,
            "message" => "Booking not found"
        ]);
        exit;
    }

    /* RESPONSE */
    echo json_encode([
        "success" => true,
        "data" => [
            "booking" => [
                "id" => (int)$booking['id'],
                "status" => $booking['status'],
                "from_date" => $booking['from_date'],
                "to_date" => $booking['to_date'],
                "created_at" => $booking['created_at']
            ],
            "product" => [
                "id" => (int)$booking['product_id'],
                "name" => $booking['product_name'],
                "status" => $booking['product_status']
            ],
            "quotation" => [
                "id" => (int)$booking['quotation_id'],
                "status" => $booking['quotation_status'],
                "from_date" => $booking['quotation_from_date'],
                "to_date" => $booking['quotation_to_date']
            ]
        ]
    ]);

} catch (Exception $e) {

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Failed to fetch booking",
        "error" => $e->getMessage()
    ]);
}
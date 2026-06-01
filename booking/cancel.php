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
=============================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        "success" => false,
        "message" => "Invalid request method"
    ]);
    exit;
}
/* ✅ ADD HERE */
if ($current_user_role !== 'OWNER') {
    http_response_code(403);
    echo json_encode([
        "success" => false,
        "message" => "Access denied. OWNER only"
    ]);
    exit;
}
/* ===============================
   READ INPUT (JSON / FORM)
=============================== */
$data = $_POST;
if (empty($data)) {
    $data = json_decode(file_get_contents("php://input"), true);
}

$booking_id = $data['booking_id'] ?? null;

/* ===============================
   INPUT VALIDATION
=============================== */
if (!$booking_id || !is_numeric($booking_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid booking_id required"
    ]);
    exit;
}

try {

    /* ===============================
       FETCH BOOKING (LOCK ROW)
    =============================== */
    $stmt = $pdo->prepare("
        SELECT id, product_id, invoice_id, status, from_date, to_date
        FROM product_bookings
        WHERE id = ?
        LIMIT 1
    ");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        echo json_encode([
            "success" => false,
            "message" => "Booking not found"
        ]);
        exit;
    }

    /* ===============================
       STATUS RULES
    =============================== */

    // Already cancelled → idempotent response
    if ($booking['status'] === 'CANCELLED') {
        echo json_encode([
            "success" => true,
            "message" => "Booking already cancelled",
            "data" => [
                "booking_id" => $booking['id'],
                "status"     => $booking['status']
            ]
        ]);
        exit;
    }

    // Only BOOKED allowed
    if ($booking['status'] !== 'BOOKED') {
        echo json_encode([
            "success" => false,
            "message" => "Only BOOKED bookings can be cancelled"
        ]);
        exit;
    }

    /* ===============================
       INVOICE LINK CHECK (CRITICAL)
       booking → payment → invoice
       invoice created → cancel NOT allowed
    =============================== */
    if (!empty($booking['invoice_id'])) {
        echo json_encode([
            "success" => false,
            "message" => "Cannot cancel booking. Invoice already generated."
        ]);
        exit;
    }

    /* ===============================
       CANCEL BOOKING
    =============================== */
    $upd = $pdo->prepare("
        UPDATE product_bookings
        SET status = 'CANCELLED'
        WHERE id = ?
    ");
    $upd->execute([$booking_id]);

    echo json_encode([
        "success" => true,
        "message" => "Booking cancelled successfully",
        "data" => [
            "booking_id" => $booking['id'],
            "product_id" => $booking['product_id'],
            "from_date"  => $booking['from_date'],
            "to_date"    => $booking['to_date'],
            "status"     => "CANCELLED"
        ]
    ]);

} catch (PDOException $e) {

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Booking cancel failed",
        "error"   => $e->getMessage()
    ]);
}

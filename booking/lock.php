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
   READ INPUT
=============================== */
$data = $_POST;
if (empty($data)) {
    $data = json_decode(file_get_contents("php://input"), true);
}

$quotation_id = $data['quotation_id'] ?? null;

if (!$quotation_id || !is_numeric($quotation_id)) {
    echo json_encode([
        "success" => false,
        "message" => "Valid quotation_id required"
    ]);
    exit;
}

try {

    /* ===============================
       FETCH QUOTATION
    =============================== */
    $q = $pdo->prepare("
        SELECT id, from_date, to_date, status
        FROM quotations
        WHERE id = ?
        LIMIT 1
    ");
    $q->execute([$quotation_id]);
    $quotation = $q->fetch(PDO::FETCH_ASSOC);

    if (!$quotation) {
        echo json_encode([
            "success" => false,
            "message" => "Quotation not found"
        ]);
        exit;
    }

    if (!in_array($quotation['status'], ['DRAFT','SENT'])) {
        echo json_encode([
            "success" => false,
            "message" => "Booking not allowed for this quotation status"
        ]);
        exit;
    }

    $from_date = $quotation['from_date'];
    $to_date   = $quotation['to_date'];

    /* ===============================
       FETCH PRODUCTS FROM QUOTATION
    =============================== */
    $items = $pdo->prepare("
        SELECT product_id
        FROM quotation_items
        WHERE quotation_id = ?
    ");
    $items->execute([$quotation_id]);
    $products = $items->fetchAll(PDO::FETCH_COLUMN);

    if (!$products) {
        echo json_encode([
            "success" => false,
            "message" => "No products found in quotation"
        ]);
        exit;
    }

    $pdo->beginTransaction();

    $bookingResults = []; // 🔥 RESPONSE DATA

    foreach ($products as $product_id) {

        /* ===============================
           CHECK PRODUCT ACTIVE
        =============================== */
        $p = $pdo->prepare("
            SELECT id, product_name
            FROM products
            WHERE id = ? AND status = 'ACTIVE'
            LIMIT 1
        ");
        $p->execute([$product_id]);
        $product = $p->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            $pdo->rollBack();
            echo json_encode([
                "success" => false,
                "message" => "Product {$product_id} not found or inactive"
            ]);
            exit;
        }

        /* ===============================
           DATE OVERLAP CHECK
        =============================== */
        $overlap = $pdo->prepare("
            SELECT id
            FROM product_bookings
            WHERE product_id = ?
              AND status = 'BOOKED'
              AND from_date <= ?
              AND to_date >= ?
            LIMIT 1
        ");
        $overlap->execute([
            $product_id,
            $to_date,
            $from_date
        ]);

        if ($overlap->fetch()) {
            $pdo->rollBack();
            echo json_encode([
                "success" => false,
                "message" => "Product already booked for selected dates",
                "product_id" => $product_id
            ]);
            exit;
        }

        /* ===============================
           INSERT BOOKING
           invoice_id = NULL (BOOKING STAGE)
        =============================== */
       $stmt = $pdo->prepare("
    INSERT INTO product_bookings
    (product_id, quotation_id, invoice_id, from_date, to_date, status)
    VALUES (?, ?, NULL, ?, ?, 'BOOKED')
");

$stmt->execute([
    $product_id,
    $quotation_id,
    $from_date,
    $to_date
]);

        $booking_id = $pdo->lastInsertId();

        /* ===============================
           COLLECT RESPONSE DATA
        =============================== */
        $bookingResults[] = [
            "booking_id" => (int)$booking_id,
            "product_id" => (int)$product_id,
            "product_name" => $product['product_name'],
            "from_date" => $from_date,
            "to_date" => $to_date,
            "status" => "BOOKED"
        ];
    }

    /* ===============================
       UPDATE QUOTATION STATUS → APPROVED
    =============================== */
    $upd = $pdo->prepare("
        UPDATE quotations
        SET status = 'APPROVED'
        WHERE id = ?
    ");
    $upd->execute([$quotation_id]);

    $pdo->commit();

    /* ===============================
       FINAL RESPONSE
    =============================== */
    echo json_encode([
        "success" => true,
        "message" => "Booking locked & quotation approved successfully",
        "quotation_id" => (int)$quotation_id,
        "quotation_status" => "APPROVED",
        "bookings" => $bookingResults
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Booking lock failed",
        "error"   => $e->getMessage()
    ]);
}

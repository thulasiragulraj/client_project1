<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: PUT, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

/* =========================
   PREFLIGHT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

/* =========================
   DB + AUTH
========================= */
require_once("../../config/database.php");
require_once("../../helpers/auth.php");

/* =========================
   RESPONSE
========================= */
function response($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'POST'])) {
    response(false, "Invalid request method", null, 405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false, "Access denied. OWNER only", null, 403);
}

/* =========================
   INPUT
========================= */
$input = json_decode(file_get_contents("php://input"), true);

$invoice_id = (int)($input['invoice_id'] ?? 0);
$from_date  = trim($input['from_date'] ?? '');
$to_date    = trim($input['to_date'] ?? '');
$tax_amount = (float)($input['tax_amount'] ?? 0);
$notes      = trim($input['notes'] ?? '');
$items      = $input['items'] ?? [];

/* =========================
   VALIDATIONS
========================= */
if ($invoice_id <= 0) {
    response(false, "Valid invoice_id required", null, 422);
}

if (!$from_date || !$to_date) {
    response(false, "from_date and to_date required", null, 422);
}

if (strtotime($to_date) < strtotime($from_date)) {
    response(false, "to_date must be after/equal from_date", null, 422);
}

if (!is_array($items) || count($items) === 0) {
    response(false, "At least one item required", null, 422);
}

if ($tax_amount < 0) {
    response(false, "Invalid tax_amount", null, 422);
}

try {

    $pdo->beginTransaction();

    /* =========================
       GET EXISTING INVOICE
    ========================= */
    $stmt = $pdo->prepare("
        SELECT *
        FROM vehicle_invoices
        WHERE id = ?
        FOR UPDATE
    ");
    $stmt->execute([$invoice_id]);

    $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$invoice) {
        throw new Exception("Invoice not found");
    }

    $work_id      = (int)$invoice['work_id'];
    $customer_id  = (int)$invoice['customer_id'];
    $already_paid = (float)$invoice['paid_amount'];

    /* =========================
       GET WORK DATA
    ========================= */
    $stmt = $pdo->prepare("
        SELECT actual_km
        FROM vehicle_works
        WHERE id = ?
    ");
    $stmt->execute([$work_id]);

    $work = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$work) {
        throw new Exception("Related work not found");
    }

    $actual_km = (int)$work['actual_km'];

    /* =========================
       FABRICATION AMOUNT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM work_fabrication_charges
        WHERE work_id = ?
    ");
    $stmt->execute([$work_id]);

    $fabrication_amount = (float)$stmt->fetchColumn();

    /* =========================
       TOTAL DAYS
    ========================= */
    $total_days = ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;

    $subtotal = 0;
    $processedItems = [];

    foreach ($items as $index => $item) {

        $type = strtoupper(trim($item['type'] ?? ''));
        $description = trim($item['description'] ?? '');
        $rent_per_day = (float)($item['rent_per_day'] ?? 0);

        if (!in_array($type, ['VEHICLE', 'PRODUCT'])) {
            throw new Exception("Invalid item type at row " . ($index + 1));
        }

        if ($rent_per_day <= 0) {
            throw new Exception("rent_per_day must be > 0 at row " . ($index + 1));
        }

        $vehicle_id = null;
        $product_id = null;
        $km_limit = 0;
        $extra_km_rate = 0;
        $extra_km = 0;
        $extra_km_amount = 0;

        $line_subtotal = $rent_per_day * $total_days;

        if ($type === 'VEHICLE') {

            $vehicle_id = (int)($item['vehicle_id'] ?? 0);
            $km_limit = (int)($item['km_limit'] ?? 0);
            $extra_km_rate = (float)($item['extra_km_rate'] ?? 0);

            if ($vehicle_id <= 0) {
                throw new Exception("vehicle_id required for VEHICLE");
            }

            if ($actual_km > $km_limit) {
                $extra_km = $actual_km - $km_limit;
                $extra_km_amount = $extra_km * $extra_km_rate;
            }

        } else {

            $product_id = (int)($item['product_id'] ?? 0);

            if ($product_id <= 0) {
                throw new Exception("product_id required for PRODUCT");
            }
        }

        $total = $line_subtotal + $extra_km_amount;

        $subtotal += $total;

        $processedItems[] = [
            'type' => $type,
            'vehicle_id' => $vehicle_id,
            'product_id' => $product_id,
            'description' => $description,
            'rent_per_day' => $rent_per_day,
            'km_limit' => $km_limit,
            'actual_km' => $type === 'VEHICLE' ? $actual_km : 0,
            'extra_km' => $extra_km,
            'extra_km_rate' => $extra_km_rate,
            'extra_km_amount' => $extra_km_amount,
            'line_subtotal' => $line_subtotal,
            'total' => $total
        ];
    }

    /* =========================
       FINAL TOTAL
    ========================= */
    $final_total = $subtotal + $fabrication_amount + $tax_amount;

    if ($final_total < $already_paid) {
        throw new Exception(
            "Final total cannot be less than already paid amount ({$already_paid})"
        );
    }

    $balance_amount = $final_total - $already_paid;

    if ($balance_amount <= 0) {
        $balance_amount = 0;
        $status = 'PAID';
    } elseif ($already_paid > 0) {
        $status = 'PARTIAL';
    } else {
        $status = 'UNPAID';
    }

    /* =========================
       UPDATE INVOICE HEADER
    ========================= */
    $stmt = $pdo->prepare("
        UPDATE vehicle_invoices
        SET
            from_date = ?,
            to_date = ?,
            total_days = ?,
            subtotal = ?,
            fabrication_amount = ?,
            tax_amount = ?,
            final_total = ?,
            balance_amount = ?,
            status = ?,
            notes = ?,
            updated_by = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $from_date,
        $to_date,
        $total_days,
        $subtotal,
        $fabrication_amount,
        $tax_amount,
        $final_total,
        $balance_amount,
        $status,
        $notes ?: null,
        $current_user_id,
        $invoice_id
    ]);

    /* =========================
       REPLACE ITEMS
    ========================= */
    $stmt = $pdo->prepare("
        DELETE FROM vehicle_invoice_items
        WHERE invoice_id = ?
    ");
    $stmt->execute([$invoice_id]);

    foreach ($processedItems as $i => $item) {

        $stmt = $pdo->prepare("
            INSERT INTO vehicle_invoice_items (
                invoice_id,
                item_type,
                vehicle_id,
                product_id,
                description,
                rent_per_day,
                qty,
                km_limit,
                actual_km,
                extra_km,
                extra_km_rate,
                extra_km_amount,
                line_subtotal,
                total,
                sort_order
            ) VALUES (
                ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?
            )
        ");

        $stmt->execute([
            $invoice_id,
            $item['type'],
            $item['vehicle_id'],
            $item['product_id'],
            $item['description'],
            $item['rent_per_day'],
            $item['km_limit'],
            $item['actual_km'],
            $item['extra_km'],
            $item['extra_km_rate'],
            $item['extra_km_amount'],
            $item['line_subtotal'],
            $item['total'],
            $i + 1
        ]);
    }

    $pdo->commit();

    response(true, "Invoice updated successfully", [
        "invoice_id" => $invoice_id,
        "subtotal" => $subtotal,
        "fabrication_amount" => $fabrication_amount,
        "tax_amount" => $tax_amount,
        "final_total" => $final_total,
        "paid_amount" => $already_paid,
        "balance_amount" => $balance_amount,
        "status" => $status
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    response(false, "Failed to update invoice", [
        "error" => $e->getMessage()
    ], 500);
}
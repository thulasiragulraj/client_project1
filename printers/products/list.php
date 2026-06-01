<?php
ob_start();

/* =========================
   HEADERS
========================= */
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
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
function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

/* =========================
   METHOD CHECK
========================= */
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

/* =========================
   ROLE CHECK
========================= */
if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUTS
========================= */
$page         = max((int)($_GET['page'] ?? 1), 1);
$limit        = max((int)($_GET['limit'] ?? 20), 1);
$offset       = ($page - 1) * $limit;

$q            = trim($_GET['q'] ?? '');
$category_id  = (int)($_GET['category_id'] ?? 0);
$pricing_type = strtoupper(trim($_GET['pricing_type'] ?? ''));
$is_active    = $_GET['is_active'] ?? '';

$sort_by      = trim($_GET['sort_by'] ?? 'id');
$sort_order   = strtoupper(trim($_GET['sort_order'] ?? 'DESC'));

/* =========================
   VALIDATIONS
========================= */
$allowed_pricing_types = ['PER_UNIT','PER_SQFT','CUSTOM'];

$allowed_sort_by = [
    'id',
    'name',
    'base_price',
    'min_qty',
    'created_at'
];

if ($pricing_type && !in_array($pricing_type,$allowed_pricing_types)) {
    response(false,"Invalid pricing_type",null,422);
}

if ($is_active !== '' && !in_array((string)$is_active,['0','1'],true)) {
    response(false,"is_active must be 0 or 1",null,422);
}

if (!in_array($sort_by,$allowed_sort_by)) {
    $sort_by = 'id';
}

if (!in_array($sort_order,['ASC','DESC'])) {
    $sort_order = 'DESC';
}

/* =========================
   FILTER BUILD
========================= */
$where  = [];
$params = [];

/* ALWAYS HIDE INACTIVE PRODUCTS */
$where[] = "pp.is_active = 1";

if ($q !== '') {
    $where[] = "(
        pp.name LIKE ?
        OR pp.description LIKE ?
        OR pc.name LIKE ?
        OR pp.id LIKE ?
    )";

    $search = "%{$q}%";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search
    );
}

if ($category_id > 0) {
    $where[] = "pp.category_id = ?";
    $params[] = $category_id;
}

if ($pricing_type) {
    $where[] = "pp.pricing_type = ?";
    $params[] = $pricing_type;
}

/* KEEP OPTIONAL EXTRA FILTER */
if ($is_active !== '') {
    $where[] = "pp.is_active = ?";
    $params[] = (int)$is_active;
}

$where_sql = '';
if (!empty($where)) {
    $where_sql = 'WHERE '.implode(' AND ',$where);
}

try {

    /* =========================
       COUNT
    ========================= */
    $countSql = "
        SELECT COUNT(DISTINCT pp.id)
        FROM print_products pp
        INNER JOIN print_categories pc ON pc.id = pp.category_id
        $where_sql
    ";

    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       FETCH PRODUCTS
    ========================= */
    $sql = "
        SELECT
            pp.*,
            pc.name AS category_name,

            (
                SELECT COUNT(*)
                FROM print_product_variants pv
                WHERE pv.product_id = pp.id
                AND pv.is_active = 1
            ) AS variant_count

        FROM print_products pp
        INNER JOIN print_categories pc
            ON pc.id = pp.category_id

        $where_sql

        ORDER BY pp.$sort_by $sort_order

        LIMIT $limit OFFSET $offset
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       FETCH ACTIVE VARIANTS ONLY
    ========================= */
    foreach ($products as &$product) {

        $stmt = $pdo->prepare("
            SELECT
                id,
                variant_name,
                size_label,
                material,
                color_type,
                extra_price,
                is_active
            FROM print_product_variants
            WHERE product_id = ?
            AND is_active = 1
            ORDER BY id ASC
        ");

        $stmt->execute([$product['id']]);

        $product['variants'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    response(true,"Products fetched successfully",[
        "page" => $page,
        "limit" => $limit,
        "total" => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q" => $q,
            "category_id" => $category_id,
            "pricing_type" => $pricing_type,
            "is_active" => $is_active
        ],
        "data" => $products
    ]);

} catch (Exception $e) {

    response(false,"Failed to fetch products",[
        "error" => $e->getMessage()
    ],500);
}
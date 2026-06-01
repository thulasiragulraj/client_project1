
<?php
ob_start();

header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once("../../config/database.php");
require_once("../../helpers/auth.php");

function response($success,$message,$data=null,$code=200){
    http_response_code($code);
    echo json_encode([
        "success"=>$success,
        "message"=>$message,
        "data"=>$data
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    response(false,"Invalid request method",null,405);
}

if ($current_user_role !== 'OWNER') {
    response(false,"Access denied. OWNER only",null,403);
}

/* =========================
   INPUTS
========================= */
$page       = max((int)($_GET['page'] ?? 1), 1);
$limit      = max(min((int)($_GET['limit'] ?? 20), 100), 1);
$offset     = ($page - 1) * $limit;

$q          = trim($_GET['q'] ?? '');
$product_id = (int)($_GET['product_id'] ?? 0);

$sort_by    = trim($_GET['sort_by'] ?? 'id');
$sort_order = strtoupper(trim($_GET['sort_order'] ?? 'DESC'));

/* =========================
   VALIDATIONS
========================= */
$allowed_sort_by = [
    'id',
    'variant_name',
    'extra_price',
    'created_at'
];

if (!in_array($sort_by,$allowed_sort_by,true)) {
    $sort_by = 'id';
}

if (!in_array($sort_order,['ASC','DESC'],true)) {
    $sort_order = 'DESC';
}

/* =========================
   FILTER BUILD
========================= */
$where = [];
$params = [];

/* ALWAYS ACTIVE ONLY */
$where[] = "pv.is_active = 1";

/* OPTIONAL: Also ensure parent product active */
$where[] = "pp.is_active = 1";

if ($q !== '') {
    $where[] = "(
        pv.variant_name LIKE ?
        OR pv.size_label LIKE ?
        OR pv.material LIKE ?
        OR pv.color_type LIKE ?
        OR pp.name LIKE ?
    )";

    $search = "%{$q}%";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search,
        $search
    );
}

if ($product_id > 0) {
    $where[] = "pv.product_id = ?";
    $params[] = $product_id;
}

$where_sql = 'WHERE ' . implode(' AND ', $where);

try {

    /* =========================
       COUNT
    ========================= */
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM print_product_variants pv
        INNER JOIN print_products pp
            ON pp.id = pv.product_id
        $where_sql
    ");

    $stmt->execute($params);

    $total = (int)$stmt->fetchColumn();

    /* =========================
       FETCH VARIANTS
    ========================= */
    $stmt = $pdo->prepare("
        SELECT
            pv.*,
            pp.name AS product_name
        FROM print_product_variants pv
        INNER JOIN print_products pp
            ON pp.id = pv.product_id
        $where_sql
        ORDER BY pv.$sort_by $sort_order
        LIMIT $limit OFFSET $offset
    ");

    $stmt->execute($params);

    $variants = $stmt->fetchAll(PDO::FETCH_ASSOC);

    response(true,"Variants fetched successfully",[
        "page"        => $page,
        "limit"       => $limit,
        "total"       => $total,
        "total_pages" => ceil($total / $limit),
        "filters" => [
            "q"          => $q,
            "product_id" => $product_id,
            "active_only"=> true
        ],
        "data" => $variants
    ]);

} catch(Exception $e){

    response(false,"Failed to fetch variants",[
        "error"=>$e->getMessage()
    ],500);
}


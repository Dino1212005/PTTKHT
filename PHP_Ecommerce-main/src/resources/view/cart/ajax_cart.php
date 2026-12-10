<?php
session_start();
include '../../../app/model/connectdb.php';
include '../../../app/model/product.php';
include '../../../app/model/cart.php';

ob_start();
header('Content-Type: application/json; charset=utf-8');

/* ---------------------------------------------------------------------
 * Lấy tồn kho của 1 biến thể (pro_id + size_id + color_id) trong pro_chitiet.
 * Bọc function_exists để không lỗi "Cannot redeclare" nếu model đã có hàm này.
 * ------------------------------------------------------------------- */
if (!function_exists('get_bien_the')) {
    function get_bien_the($pro_id, $size_id, $color_id) {
        $sql = "SELECT COUNT(ct.ctiet_pro_id)      AS so_dong,
                       COALESCE(SUM(ct.soluong), 0) AS soluong,
                       MAX(s.size_name)             AS size_name,
                       MAX(c.color_name)            AS color_name
                FROM pro_chitiet ct
                JOIN size  s ON s.size_id  = ct.size_id
                JOIN color c ON c.color_id = ct.color_id
                WHERE ct.pro_id = ? AND ct.size_id = ? AND ct.color_id = ?";
        return pdo_query_one($sql, $pro_id, $size_id, $color_id);
    }
}

function tra_ve_json($response) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

$response = array('success' => false, 'message' => '');

$size    = isset($_POST['size'])     ? intval($_POST['size'])     : 0;
$color   = isset($_POST['color'])    ? intval($_POST['color'])    : 0;
$soluong = isset($_POST['cart_qty']) ? intval($_POST['cart_qty']) : 0;
$pro_id  = isset($_POST['pro_id'])   ? intval($_POST['pro_id'])   : 0;
$kh_id   = isset($_POST['kh_id'])    ? intval($_POST['kh_id'])    : 0;

if ($size <= 0 || $color <= 0) {
    $response['message'] = 'Vui lòng chọn size và màu sắc';
    tra_ve_json($response);
}
if ($soluong <= 0) {
    $response['message'] = 'Số lượng phải lớn hơn 0';
    tra_ve_json($response);
}
if ($pro_id <= 0 || $kh_id <= 0) {
    $response['message'] = 'Vui lòng nhập đầy đủ thông tin sản phẩm';
    tra_ve_json($response);
}

try {
    $pro_cart = queryonepro($pro_id);
    if (!$pro_cart) {
        $response['message'] = 'Không tìm thấy sản phẩm';
        tra_ve_json($response);
    }

    /* ===== KIỂM TRA TỒN KHO BIẾN THỂ (trước khi đụng tới giỏ hàng) ===== */
    $bien_the = get_bien_the($pro_id, $size, $color);

    if (!$bien_the || (int)$bien_the['so_dong'] === 0) {
        $response['message'] = 'Sản phẩm không có phiên bản với màu và size bạn chọn';
        tra_ve_json($response);
    }

    $ton_kho = (int)$bien_the['soluong'];
    $ten_bt  = 'màu ' . $bien_the['color_name'] . ', size ' . $bien_the['size_name'];

    if ($ton_kho <= 0) {
        $response['message'] = 'Sản phẩm (' . $ten_bt . ') đã hết hàng';
        $response['ton_kho'] = 0;
        $response['co_the_them'] = 0;
        tra_ve_json($response);
    }

    /* ===== Giỏ hàng (tạo mới nếu chưa có) ===== */
    $cart_kh = querycart_kh($kh_id);
    if (!$cart_kh) {
        addcart_kh($kh_id, 0);
        $cart_kh = querycart_kh($kh_id);
    }
    if (!$cart_kh) {
        throw new Exception('Không thể tạo giỏ hàng');
    }

    // Số lượng cùng biến thể đã có trong giỏ
    $check_cart      = check_cart($size, $pro_id, $color, $cart_kh['cart_id']);
    $da_co_trong_gio = is_array($check_cart) ? (int)$check_cart['soluong'] : 0;
    $co_the_them     = max(0, $ton_kho - $da_co_trong_gio);

    $response['ton_kho']         = $ton_kho;
    $response['da_co_trong_gio'] = $da_co_trong_gio;
    $response['co_the_them']     = $co_the_them;

    if ($co_the_them <= 0) {
        $response['message'] = 'Giỏ hàng đã có ' . $da_co_trong_gio . ' sản phẩm (' . $ten_bt
                             . '), bằng toàn bộ số lượng còn trong kho.';
        tra_ve_json($response);
    }

    if ($soluong > $co_the_them) {
        $response['message'] = 'Sản phẩm (' . $ten_bt . ') chỉ còn ' . $ton_kho . ' trong kho'
                             . ($da_co_trong_gio > 0 ? ', giỏ hàng đã có ' . $da_co_trong_gio : '')
                             . '. Bạn chỉ có thể thêm tối đa ' . $co_the_them . ' sản phẩm.';
        tra_ve_json($response);
    }

    /* ===== ĐỦ HÀNG -> THÊM / CỘNG DỒN ===== */
    if (is_array($check_cart)) {
        update_soluong_cart($soluong, $pro_cart['pro_price'], $check_cart['cart_chitiet_id'], $check_cart['soluong']);
    } else {
        add_cartchitiet($cart_kh['cart_id'], $pro_id, $color, $size, $pro_cart['pro_price'], $soluong);
    }

    $response['success']     = true;
    $response['message']     = 'Đã thêm sản phẩm vào giỏ hàng thành công!';
    $response['co_the_them'] = $co_the_them - $soluong;

    // Tổng số lượng trong giỏ để cập nhật badge (dùng tham số, không nối chuỗi)
    $result = pdo_query_one(
        "SELECT SUM(soluong) AS total_quantity FROM cart_chitiet WHERE cart_id = ?",
        $cart_kh['cart_id']
    );
    $response['cartQuantity'] = isset($result['total_quantity']) ? (int)$result['total_quantity'] : 0;

} catch (Exception $e) {
    $response['message'] = 'Lỗi xử lý: ' . $e->getMessage();
}

tra_ve_json($response);
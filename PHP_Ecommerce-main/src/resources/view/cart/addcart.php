<?php
/* =====================================================================
 * THÊM SẢN PHẨM VÀO GIỎ HÀNG (trả về JSON)
 * - Form gửi lên ID size / ID màu (cart_chitiet lưu size_id, color_id)
 * - Kiểm tra tồn kho của đúng biến thể (pro_id + color_id + size_id)
 *   trong bảng pro_chitiet trước khi thêm / cộng dồn vào giỏ.
 * ===================================================================== */

ob_start();
header('Content-Type: application/json; charset=utf-8');

/* ---------------------------------------------------------------------
 * Hàm lấy thông tin biến thể. Khai báo TRƯỚC khi dùng, có bọc
 * function_exists để không bị lỗi "Cannot redeclare" nếu model cũng có.
 * Dùng SUM + COUNT để vẫn đúng khi pro_chitiet lỡ có dòng trùng biến thể.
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

if (!function_exists('tra_ve_json')) {
  function tra_ve_json($response) {
    // Xóa mọi output trước đó (kể cả buffer của index.php nếu có)
    while (ob_get_level() > 0) {
      ob_end_clean();
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
  }
}

$response = array('success' => false, 'message' => '');
$response['debug'] = 'addcart-moi';

/* ---------------- Lấy & kiểm tra dữ liệu đầu vào ---------------- */
$size_id  = isset($_POST['size'])     ? (int)$_POST['size']     : 0;  // "null" -> 0
$color_id = isset($_POST['color'])    ? (int)$_POST['color']    : 0;
$soluong  = isset($_POST['cart_qty']) ? (int)$_POST['cart_qty'] : 0;
$pro_id   = isset($_GET['pro_id'])    ? (int)$_GET['pro_id']    : 0;
$kh_id    = isset($_GET['kh_id'])     ? (int)$_GET['kh_id']     : 0;

if ($size_id <= 0 || $color_id <= 0) {
  $response['message'] = 'Vui lòng chọn size và màu sắc';
  tra_ve_json($response);
}
if ($soluong <= 0) {
  $response['message'] = 'Số lượng phải lớn hơn 0';
  tra_ve_json($response);
}
if ($kh_id <= 0) {
  $response['message'] = 'Vui lòng đăng nhập để thêm vào giỏ hàng';
  tra_ve_json($response);
}
if ($pro_id <= 0) {
  $response['message'] = 'Sản phẩm không hợp lệ';
  tra_ve_json($response);
}

try {
  /* ---------------- Sản phẩm & giỏ hàng ---------------- */
  $pro_cart = queryonepro($pro_id);
  if (!$pro_cart) {
    throw new Exception('Sản phẩm không tồn tại');
  }

  $cart_kh = querycart_kh($kh_id);
  if (!$cart_kh) {
    throw new Exception('Không tìm thấy giỏ hàng của khách hàng');
  }

  /* ---------------- KIỂM TRA TỒN KHO BIẾN THỂ ---------------- */
  $bien_the = get_bien_the($pro_id, $size_id, $color_id);

  if (!$bien_the || (int)$bien_the['so_dong'] === 0) {
    $response['message'] = 'Sản phẩm không có phiên bản với màu và size bạn chọn';
    tra_ve_json($response);
  }

  $ton_kho  = (int)$bien_the['soluong'];
  $ten_bt   = 'màu ' . $bien_the['color_name'] . ', size ' . $bien_the['size_name'];

  // Số lượng cùng biến thể đã nằm trong giỏ
  $check_cart      = check_cart($size_id, $pro_id, $color_id, $cart_kh['cart_id']);
  $da_co_trong_gio = is_array($check_cart) ? (int)$check_cart['soluong'] : 0;
  $co_the_them     = max(0, $ton_kho - $da_co_trong_gio);

  $response['ton_kho']         = $ton_kho;
  $response['da_co_trong_gio'] = $da_co_trong_gio;
  $response['co_the_them']     = $co_the_them;

  if ($ton_kho <= 0) {
    $response['message'] = 'Sản phẩm (' . $ten_bt . ') đã hết hàng';
    tra_ve_json($response);
  }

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

  /* ---------------- ĐỦ HÀNG -> THÊM / CỘNG DỒN ---------------- */
  if (is_array($check_cart)) {
    update_soluong_cart($soluong, $pro_cart['pro_price'], $check_cart['cart_chitiet_id'], $check_cart['soluong']);
  } else {
    add_cartchitiet($cart_kh['cart_id'], $pro_cart['pro_id'], $color_id, $size_id, $pro_cart['pro_price'], $soluong);
  }

  $response['success']     = true;
  $response['message']     = 'Đã thêm sản phẩm vào giỏ hàng thành công!';
  $response['co_the_them'] = $co_the_them - $soluong;

} catch (Exception $e) {
  $response['message'] = 'Lỗi xử lý: ' . $e->getMessage();
}

tra_ve_json($response);
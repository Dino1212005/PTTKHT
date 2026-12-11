<?php

if (!isset($_POST['placeordered'])) {
    return;
}

$account = isset($_SESSION['acount']) ? $_SESSION['acount'] : null;
$hasCustomerId = is_array($account) && array_key_exists('kh_id', $account);
$customerId = $hasCustomerId ? (int)$account['kh_id'] : 0;
$paymentMethod = isset($_POST['thanhtoan']) ? (int)$_POST['thanhtoan'] : 0;
$productId = isset($_POST['pro_id']) ? filter_var($_POST['pro_id'], FILTER_VALIDATE_INT) : false;
$colorId = isset($_POST['color']) ? filter_var($_POST['color'], FILTER_VALIDATE_INT) : false;
$sizeId = isset($_POST['size']) ? filter_var($_POST['size'], FILTER_VALIDATE_INT) : false;
$quantity = isset($_POST['soluong']) ? filter_var($_POST['soluong'], FILTER_VALIDATE_INT) : false;
$deliveryAddress = build_delivery_address(
    trim((string)($_POST['address'] ?? '')),
    trim((string)($_POST['ward_name'] ?? '')),
    trim((string)($_POST['district_name'] ?? '')),
    trim((string)($_POST['city_name'] ?? ''))
);

if (!$hasCustomerId || $customerId < 0 || !isset($_POST['kh_id']) || (int)$_POST['kh_id'] !== $customerId ||
    !in_array($paymentMethod, array(1, 2), true) || !$productId || !$colorId || !$sizeId ||
    !$quantity || $quantity < 1 || $quantity > 99 || $deliveryAddress === false) {
    http_response_code(400);
    exit('Thông tin đặt hàng không hợp lệ.');
}

if ($paymentMethod === 2) {
    vnpay_get_config();
}

$product = queryonepro($productId);
$stock = query_pro_soluong($productId, $colorId, $sizeId);
if (!$product || !$stock || $quantity > (int)$stock['soluong']) {
    http_response_code(400);
    exit('Sản phẩm không còn đủ tồn kho.');
}

$totalPrice = (int)$product['pro_price'] * $quantity + 10;
date_default_timezone_set('Asia/Ho_Chi_Minh');
$status = $paymentMethod === 2 ? 'Chờ thanh toán' : 'Đang chờ xác nhận';
$orderId = add_order($customerId, date('d-m-y'), $status, $deliveryAddress, $totalPrice);

add_chitietdonhang($orderId, $productId, $colorId, $sizeId, (int)$product['pro_price'], $quantity);

if ($paymentMethod === 2) {
    $paymentUrl = vnpay_create_payment_url(
        $orderId,
        $totalPrice,
        isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1'
    );
    header('Location: ' . $paymentUrl);
    exit;
}

pdo_execute(
    'UPDATE pro_chitiet SET soluong = soluong - ? WHERE pro_id = ? AND size_id = ? AND color_id = ? AND soluong >= ?',
    $quantity,
    $productId,
    $sizeId,
    $colorId,
    $quantity
);

$isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array(
        'status' => 'success',
        'message' => 'Đặt hàng thành công! Cảm ơn bạn đã mua sắm.',
        'order_id' => $orderId
    ));
    exit;
}
?>
<script>
alert('Đặt hàng thành công! Cảm ơn bạn đã mua sắm.');
window.location.href = 'index.php?act=home';
</script>

<?php

if (!isset($_POST['placeordered'])) {
    return;
}

$account = isset($_SESSION['acount']) ? $_SESSION['acount'] : null;
$hasCustomerId = is_array($account) && array_key_exists('kh_id', $account);
$customerId = $hasCustomerId ? (int)$account['kh_id'] : 0;
$paymentMethod = isset($_POST['thanhtoan']) ? (int)$_POST['thanhtoan'] : 0;
$sizes = isset($_POST['size']) && is_array($_POST['size']) ? $_POST['size'] : array();
$colors = isset($_POST['color']) && is_array($_POST['color']) ? $_POST['color'] : array();
$quantities = isset($_POST['soluong']) && is_array($_POST['soluong']) ? $_POST['soluong'] : array();
$productIds = isset($_POST['pro_id']) && is_array($_POST['pro_id']) ? $_POST['pro_id'] : array();
$deliveryAddress = build_delivery_address(
    trim((string)($_POST['address'] ?? '')),
    trim((string)($_POST['ward_name'] ?? '')),
    trim((string)($_POST['district_name'] ?? '')),
    trim((string)($_POST['city_name'] ?? ''))
);

if (!$hasCustomerId || $customerId < 0 || !isset($_POST['kh_id']) || (int)$_POST['kh_id'] !== $customerId ||
    !in_array($paymentMethod, array(1, 2), true) || empty($sizes) ||
    count($sizes) !== count($colors) || count($sizes) !== count($quantities) ||
    count($sizes) !== count($productIds) || $deliveryAddress === false) {
    http_response_code(400);
    exit('Thông tin đặt hàng không hợp lệ.');
}

if ($paymentMethod === 2) {
    vnpay_get_config();
}

$cart = querycart_kh($customerId);
if (!$cart) {
    http_response_code(400);
    exit('Không tìm thấy giỏ hàng.');
}

$cartItems = querycart_chitiet($cart['cart_id']);
$orderItems = array();
$totalPrice = 10;

foreach ($sizes as $index => $size) {
    $productId = filter_var($productIds[$index], FILTER_VALIDATE_INT);
    $colorId = filter_var($colors[$index], FILTER_VALIDATE_INT);
    $sizeId = filter_var($size, FILTER_VALIDATE_INT);
    $quantity = filter_var($quantities[$index], FILTER_VALIDATE_INT);

    if (!$productId || !$colorId || !$sizeId || !$quantity || $quantity < 1 || $quantity > 99) {
        http_response_code(400);
        exit('Sản phẩm hoặc số lượng không hợp lệ.');
    }

    $isInCart = false;
    foreach ($cartItems as $cartItem) {
        if ((int)$cartItem['pro_id'] === $productId && (int)$cartItem['color_id'] === $colorId &&
            (int)$cartItem['size_id'] === $sizeId) {
            $isInCart = true;
            break;
        }
    }

    $product = queryonepro($productId);
    $stock = query_pro_soluong($productId, $colorId, $sizeId);
    if (!$isInCart || !$product || !$stock || $quantity > (int)$stock['soluong']) {
        http_response_code(400);
        exit('Sản phẩm không còn đủ tồn kho hoặc không có trong giỏ hàng.');
    }

    $totalPrice += (int)$product['pro_price'] * $quantity;
    $orderItems[] = array(
        'pro_id' => $productId,
        'color_id' => $colorId,
        'size_id' => $sizeId,
        'quantity' => $quantity,
        'price' => (int)$product['pro_price']
    );
}

date_default_timezone_set('Asia/Ho_Chi_Minh');
$status = $paymentMethod === 2 ? 'Chờ thanh toán' : 'Đang chờ xác nhận';
$orderId = add_order($customerId, date('d-m-y'), $status, $deliveryAddress, $totalPrice);

foreach ($orderItems as $item) {
    add_chitietdonhang(
        $orderId,
        $item['pro_id'],
        $item['color_id'],
        $item['size_id'],
        $item['price'],
        $item['quantity']
    );

    del_cart_order($item['pro_id'], $cart['cart_id'], $item['color_id'], $item['size_id']);

    if ($paymentMethod === 1) {
        pdo_execute(
            'UPDATE pro_chitiet SET soluong = soluong - ? WHERE pro_id = ? AND size_id = ? AND color_id = ? AND soluong >= ?',
            $item['quantity'],
            $item['pro_id'],
            $item['size_id'],
            $item['color_id'],
            $item['quantity']
        );
    }
}

if ($paymentMethod === 2) {
    $paymentUrl = vnpay_create_payment_url(
        $orderId,
        $totalPrice,
        isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1'
    );
    header('Location: ' . $paymentUrl);
    exit;
}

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

<?php
$customerId = isset($_SESSION['acount']['kh_id']) ? (int)$_SESSION['acount']['kh_id'] : 0;
$orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);

if ($customerId < 1 || !$orderId) {
    header('Location:index.php?act=login');
    exit;
}

$pdo = get_connect();
if (!$pdo) {
    throw new RuntimeException('Không thể kết nối cơ sở dữ liệu để hủy đơn hàng.');
}

try {
    $pdo->beginTransaction();
    $orderStatement = $pdo->prepare(
        "SELECT order_trangthai FROM `order` WHERE order_id = ? AND kh_id = ? FOR UPDATE"
    );
    $orderStatement->execute(array($orderId, $customerId));
    $order = $orderStatement->fetch(PDO::FETCH_ASSOC);

    if (!$order || $order['order_trangthai'] !== 'Đang chờ xác nhận') {
        $pdo->rollBack();
        $_SESSION['order_message'] = 'Không thể hủy đơn hàng này.';
        header('Location:index.php?act=myAccount');
        exit;
    }

    $paymentStatement = $pdo->prepare(
        "SELECT payment_status FROM vnpay_transactions WHERE order_id = ? AND payment_status = 'paid' LIMIT 1"
    );
    $paymentStatement->execute(array($orderId));
    if ($paymentStatement->fetch(PDO::FETCH_ASSOC)) {
        $pdo->rollBack();
        $_SESSION['order_message'] = 'Đơn VNPay đã thanh toán; vui lòng liên hệ cửa hàng để yêu cầu hoàn tiền.';
        header('Location:index.php?act=myAccount');
        exit;
    }

    $detailsStatement = $pdo->prepare(
        'SELECT pro_id, color_id, size_id, soluong FROM order_chitiet WHERE order_id = ?'
    );
    $detailsStatement->execute(array($orderId));
    $restockStatement = $pdo->prepare(
        'UPDATE pro_chitiet SET soluong = soluong + ? WHERE pro_id = ? AND color_id = ? AND size_id = ?'
    );
    foreach ($detailsStatement->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $restockStatement->execute(array(
            (int)$item['soluong'],
            (int)$item['pro_id'],
            (int)$item['color_id'],
            (int)$item['size_id']
        ));
        if ($restockStatement->rowCount() < 1) {
            throw new RuntimeException('Không thể hoàn tồn kho cho đơn hàng.');
        }
    }

    $cancelStatement = $pdo->prepare(
        "UPDATE `order` SET order_trangthai = 'Đã hủy' WHERE order_id = ? AND kh_id = ? AND order_trangthai = 'Đang chờ xác nhận'"
    );
    $cancelStatement->execute(array($orderId, $customerId));
    if ($cancelStatement->rowCount() !== 1) {
        throw new RuntimeException('Trạng thái đơn hàng đã thay đổi.');
    }

    $pdo->commit();
    $_SESSION['order_message'] = 'Đã hủy đơn hàng và hoàn lại tồn kho.';
} catch (PDOException | RuntimeException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Order cancellation failed: ' . $exception->getMessage());
    $_SESSION['order_message'] = 'Không thể hủy đơn hàng lúc này. Vui lòng thử lại.';
}

header('Location:index.php?act=myAccount');
exit;
?>
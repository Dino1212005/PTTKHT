<?php

function vnpay_get_config()
{
    $tmnCode = getenv('VNPAY_TMN_CODE');
    $hashSecret = getenv('VNPAY_HASH_SECRET');
    $returnUrl = getenv('VNPAY_RETURN_URL');
    $usdToVndRate = getenv('VNPAY_USD_TO_VND_RATE');
    if ($usdToVndRate === false || $usdToVndRate === '') {
        $usdToVndRate = '30000';
    }

    if (!$tmnCode || !$hashSecret || !$returnUrl) {
        throw new RuntimeException('Thiếu cấu hình VNPAY_TMN_CODE, VNPAY_HASH_SECRET hoặc VNPAY_RETURN_URL.');
    }
    if (!ctype_digit((string)$usdToVndRate) || (int)$usdToVndRate <= 0) {
        throw new RuntimeException('VNPAY_USD_TO_VND_RATE phải là số nguyên dương.');
    }

    return array(
        'tmn_code' => $tmnCode,
        'hash_secret' => $hashSecret,
        'return_url' => $returnUrl,
        'usd_to_vnd_rate' => (int)$usdToVndRate,
        'payment_url' => getenv('VNPAY_URL') ?: 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'
    );
}

function vnpay_amount_from_usd($amountUsd, $usdToVndRate)
{
    return (int)$amountUsd * (int)$usdToVndRate * 100;
}

function vnpay_signed_query(array $parameters)
{
    ksort($parameters);
    $parts = array();

    foreach ($parameters as $key => $value) {
        $parts[] = urlencode($key) . '=' . urlencode((string)$value);
    }

    return implode('&', $parts);
}

function vnpay_create_payment_url($orderId, $orderTotal, $clientIp)
{
    $config = vnpay_get_config();
    $orderId = (int)$orderId;
    $amount = vnpay_amount_from_usd($orderTotal, $config['usd_to_vnd_rate']);

    if ($orderId < 1 || $amount < 500000) {
        throw new InvalidArgumentException('Mã đơn hàng hoặc số tiền VNPAY không hợp lệ.');
    }
    if (!filter_var($clientIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $clientIp = '127.0.0.1';
    }

    $transactionReference = $orderId . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4));
    $conn = get_connect();
    $statement = $conn->prepare(
        "INSERT INTO vnpay_transactions (vnp_txn_ref, order_id, amount, payment_status) VALUES (?, ?, ?, 'pending')"
    );
    $statement->execute(array($transactionReference, $orderId, $amount));

    $parameters = array(
        'vnp_Version' => '2.1.0',
        'vnp_Command' => 'pay',
        'vnp_TmnCode' => $config['tmn_code'],
        'vnp_Amount' => $amount,
        'vnp_CurrCode' => 'VND',
        'vnp_TxnRef' => $transactionReference,
        'vnp_OrderInfo' => 'Thanh toan don hang ' . $orderId,
        'vnp_OrderType' => 'other',
        'vnp_Locale' => 'vn',
        'vnp_ReturnUrl' => $config['return_url'],
        'vnp_IpAddr' => $clientIp,
        'vnp_CreateDate' => date('YmdHis')
    );

    $signedQuery = vnpay_signed_query($parameters);
    $secureHash = hash_hmac('sha512', $signedQuery, $config['hash_secret']);

    return $config['payment_url'] . '?' . $signedQuery . '&vnp_SecureHash=' . $secureHash;
}

function vnpay_verify_response(array $parameters)
{
    if (!isset($parameters['vnp_SecureHash']) || !is_string($parameters['vnp_SecureHash']) ||
        !preg_match('/^[a-f0-9]{128}$/i', $parameters['vnp_SecureHash'])) {
        return false;
    }

    $receivedHash = strtolower($parameters['vnp_SecureHash']);
    $signedParameters = array();
    foreach ($parameters as $key => $value) {
        if (strpos($key, 'vnp_') === 0) {
            if (!is_scalar($value)) {
                return false;
            }
            $signedParameters[$key] = $value;
        }
    }
    $parameters = $signedParameters;
    unset($parameters['vnp_SecureHash'], $parameters['vnp_SecureHashType']);
    $expectedHash = hash_hmac('sha512', vnpay_signed_query($parameters), vnpay_get_config()['hash_secret']);

    return hash_equals($expectedHash, $receivedHash);
}

function vnpay_restore_order_to_cart(PDO $conn, array $order)
{
    $statement = $conn->prepare('SELECT cart_id FROM cart WHERE kh_id = ? LIMIT 1');
    $statement->execute(array($order['kh_id']));
    $cart = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$cart) {
        $statement = $conn->prepare('INSERT INTO cart (kh_id, tongtien) VALUES (?, 0)');
        $statement->execute(array($order['kh_id']));
        $cartId = $conn->lastInsertId();
    } else {
        $cartId = $cart['cart_id'];
    }

    $statement = $conn->prepare('SELECT pro_id, color_id, size_id, pro_price, soluong FROM order_chitiet WHERE order_id = ?');
    $statement->execute(array($order['order_id']));
    $items = $statement->fetchAll(PDO::FETCH_ASSOC);

    foreach ($items as $item) {
        $statement = $conn->prepare(
            'SELECT cart_chitiet_id, soluong FROM cart_chitiet WHERE cart_id = ? AND pro_id = ? AND color_id = ? AND size_id = ? LIMIT 1'
        );
        $statement->execute(array($cartId, $item['pro_id'], $item['color_id'], $item['size_id']));
        $existingItem = $statement->fetch(PDO::FETCH_ASSOC);

        if ($existingItem) {
            $quantity = (int)$existingItem['soluong'] + (int)$item['soluong'];
            $statement = $conn->prepare('UPDATE cart_chitiet SET soluong = ?, price = ?, total_price = ? WHERE cart_chitiet_id = ?');
            $statement->execute(array($quantity, $item['pro_price'], $quantity * $item['pro_price'], $existingItem['cart_chitiet_id']));
        } else {
            $statement = $conn->prepare(
                'INSERT INTO cart_chitiet (cart_id, pro_id, color_id, size_id, price, soluong, total_price) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute(array(
                $cartId,
                $item['pro_id'],
                $item['color_id'],
                $item['size_id'],
                $item['pro_price'],
                $item['soluong'],
                (int)$item['pro_price'] * (int)$item['soluong']
            ));
        }
    }
}

function vnpay_process_response(array $parameters)
{
    $config = vnpay_get_config();
    if (!vnpay_verify_response($parameters) || !isset($parameters['vnp_TmnCode']) ||
        !hash_equals($config['tmn_code'], (string)$parameters['vnp_TmnCode'])) {
        return array('RspCode' => '97', 'Message' => 'Invalid signature');
    }

    $transactionReference = isset($parameters['vnp_TxnRef']) ? $parameters['vnp_TxnRef'] : '';
    $responseCode = isset($parameters['vnp_ResponseCode']) ? $parameters['vnp_ResponseCode'] : '';
    $transactionStatus = isset($parameters['vnp_TransactionStatus']) ? $parameters['vnp_TransactionStatus'] : '';
    $amount = isset($parameters['vnp_Amount']) && ctype_digit((string)$parameters['vnp_Amount'])
        ? (int)$parameters['vnp_Amount']
        : 0;

    if ($transactionReference === '') {
        return array('RspCode' => '01', 'Message' => 'Order not found');
    }

    $conn = get_connect();
    $conn->beginTransaction();

    try {
        $statement = $conn->prepare(
            'SELECT t.vnp_txn_ref, t.amount, t.payment_status, o.order_id, o.kh_id, o.order_trangthai, o.order_totalprice
             FROM vnpay_transactions t
             INNER JOIN `order` o ON o.order_id = t.order_id
             WHERE t.vnp_txn_ref = ? FOR UPDATE'
        );
        $statement->execute(array($transactionReference));
        $transaction = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$transaction) {
            $conn->rollBack();
            return array('RspCode' => '01', 'Message' => 'Order not found');
        }

        if ((int)$transaction['amount'] !== $amount ||
            vnpay_amount_from_usd($transaction['order_totalprice'], $config['usd_to_vnd_rate']) !== $amount) {
            $conn->rollBack();
            return array('RspCode' => '04', 'Message' => 'Invalid amount');
        }

        if ($transaction['payment_status'] !== 'pending') {
            $conn->commit();
            $isSuccessResponse = $responseCode === '00' && $transactionStatus === '00';
            if (($transaction['payment_status'] === 'paid') !== $isSuccessResponse) {
                return array('RspCode' => '04', 'Message' => 'Payment status does not match');
            }
            return array('RspCode' => '00', 'Message' => 'Confirm Success');
        }

        if ($responseCode === '00' && $transactionStatus === '00') {
            if ($transaction['order_trangthai'] !== 'Chờ thanh toán') {
                $conn->rollBack();
                return array('RspCode' => '04', 'Message' => 'Order is not awaiting payment');
            }

            $statement = $conn->prepare('SELECT pro_id, color_id, size_id, soluong FROM order_chitiet WHERE order_id = ?');
            $statement->execute(array($transaction['order_id']));
            $items = $statement->fetchAll(PDO::FETCH_ASSOC);
            $decreaseStock = $conn->prepare(
                'UPDATE pro_chitiet SET soluong = soluong - ? WHERE pro_id = ? AND color_id = ? AND size_id = ? AND soluong >= ?'
            );

            foreach ($items as $item) {
                $quantity = (int)$item['soluong'];
                $decreaseStock->execute(array(
                    $quantity,
                    $item['pro_id'],
                    $item['color_id'],
                    $item['size_id'],
                    $quantity
                ));

                if ($decreaseStock->rowCount() !== 1) {
                    $conn->rollBack();
                    error_log('VNPAY payment succeeded but inventory is insufficient for order ' . $transaction['order_id']);
                    return array('RspCode' => '04', 'Message' => 'Insufficient inventory');
                }
            }

            $statement = $conn->prepare("UPDATE vnpay_transactions SET payment_status = 'paid' WHERE vnp_txn_ref = ?");
            $statement->execute(array($transactionReference));
            $statement = $conn->prepare("UPDATE `order` SET order_trangthai = 'Đang chờ xác nhận' WHERE order_id = ?");
            $statement->execute(array($transaction['order_id']));
        } else {
            $statement = $conn->prepare("UPDATE vnpay_transactions SET payment_status = 'failed' WHERE vnp_txn_ref = ?");
            $statement->execute(array($transactionReference));
            $statement = $conn->prepare("UPDATE `order` SET order_trangthai = 'Đã hủy' WHERE order_id = ?");
            $statement->execute(array($transaction['order_id']));
            vnpay_restore_order_to_cart($conn, $transaction);
        }

        $conn->commit();
        return array('RspCode' => '00', 'Message' => 'Confirm Success');
    } catch (Exception $exception) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $exception;
    }
}

function vnpay_handle_return()
{
    try {
        $parameters = array_merge($_GET, $_POST);
        $result = vnpay_process_response($parameters);
        $isPaid = $result['RspCode'] === '00' && isset($parameters['vnp_ResponseCode']) &&
            $parameters['vnp_ResponseCode'] === '00' && isset($parameters['vnp_TransactionStatus']) &&
            $parameters['vnp_TransactionStatus'] === '00';

        if ($isPaid) {
            $message = 'Thanh toán thành công. Đơn hàng đang chờ xác nhận.';
        } elseif ($result['RspCode'] === '00') {
            $message = 'Thanh toán chưa thành công. Đơn hàng đã được hủy và sản phẩm được trả lại giỏ hàng.';
        } else {
            $message = 'Không thể xác nhận kết quả thanh toán. Vui lòng liên hệ quản trị viên.';
        }
    } catch (Exception $exception) {
        error_log('VNPAY return processing failed: ' . $exception->getMessage());
        $isPaid = false;
        $message = 'Không thể xác nhận kết quả thanh toán. Vui lòng liên hệ quản trị viên.';
    }
    ?>
    <!doctype html>
    <html lang="vi">
    <head><meta charset="utf-8"><title>Kết quả thanh toán</title></head>
    <body>
        <main>
            <h1><?= $isPaid ? 'Thanh toán thành công' : 'Thanh toán chưa thành công' ?></h1>
            <p><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
            <a href="index.php?act=myAccount">Xem đơn hàng</a>
            <a href="index.php?act=home">Tiếp tục mua sắm</a>
        </main>
    </body>
    </html>
    <?php
}

function vnpay_handle_ipn()
{
    header('Content-Type: application/json; charset=utf-8');

    try {
        $result = vnpay_process_response(array_merge($_GET, $_POST));
    } catch (Exception $exception) {
        error_log('VNPAY IPN processing failed: ' . $exception->getMessage());
        $result = array('RspCode' => '99', 'Message' => 'Unknown error');
    }

    echo json_encode($result);
    exit;
}

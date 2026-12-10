<?php
// Set (60 seconds)
$view_interval = 60;

if (isset($_POST['guibl'])) {
    $kh_id = $_SESSION['acount']['kh_id'];
    $pro_id = $_POST['pro_id'];
    $cmt_content = $_POST['cmt_content'];
    insert_binhluan($pro_id, $kh_id, $cmt_content);
}

$size = array();
$color = array();
if (isset($_GET['pro_id'])) {
    setlocale(LC_MONETARY, 'en_US');

    $pro_id = (int)$_GET['pro_id'];
    $results = queryonepro($pro_id);
    extract($results);
    $size = query_allsize();
    $color = query_allcolor();
    $dsbl = loadall_binhluan($pro_id);
    $pro_chitiet = query_prochitiet($pro_id);

    /* ===== Gom danh sách size / màu (không trùng) và tồn kho từng biến thể ===== */
    $ds_size = array();        // size_id  => thông tin size
    $ds_color = array();       // color_id => thông tin màu
    $ton_bien_the = array();   // "sizeId_colorId" => số lượng tồn
    foreach ($pro_chitiet as $ct) {
        $sid = (int)$ct['size_id'];
        $cid = (int)$ct['color_id'];
        if (!isset($ds_size[$sid])) {
            $ds_size[$sid] = query_onesize($sid);
        }
        if (!isset($ds_color[$cid])) {
            $ds_color[$cid] = query_onecolor($cid);
        }
        $key = $sid . '_' . $cid;
        $ton_bien_the[$key] = (isset($ton_bien_the[$key]) ? $ton_bien_the[$key] : 0) + (int)$ct['soluong'];
    }

    if (!isset($_SESSION['last_view'][$pro_id]) || (time() - $_SESSION['last_view'][$pro_id]) > $view_interval) {
        updateProductViews($pro_id);
        $_SESSION['last_view'][$pro_id] = time();
    }
?>

    <?php
    if (isset($_SESSION['acount'])) {
    ?>
        <form method="post" action="resources/view/cart/ajax_cart.php" id="addToCartForm">
            <input type="hidden" name="pro_id" value="<?= $pro_id ?>">
            <input type="hidden" name="kh_id" value="<?= $_SESSION['acount']['kh_id'] ?>">
        <?php
    } else {
        ?>
            <form action="" method="post">
            <?php
        }
            ?>
            <div class="row">
                <div class="col-lg-5 col-md-6 col-12 mb-4">
                    <img class="w-100 rounded-4 " src="<?php echo "./Admin/sanpham/img/" . $pro_img ?>"
                        alt="<?php echo $pro_name; ?>" />
                </div>

                <div class="col-lg-7 col-md-6 col-12">
                    <h4 class="fs-4 fw-normal"><?php echo $pro_name; ?></h4>
                    <p class="fs-6 text-dark text-decoration-underline">By <?php echo $pro_brand; ?></p>
                    <h2 class="fw-bold fs-2">$<?php echo number_format($pro_price, 2, '.'); ?></h2>
                    <div class="d-flex mt-4">
                        <span class="me-4">
                            <i class="bi bi-check"></i>
                            Instock: <span class="fw-bold" id="variantStock">Chọn size và màu để xem số lượng</span>
                        </span>
                        <span class="ms-4">
                            <i class="fa fa-eye" aria-hidden="true"></i>
                            Amount of people: <span class="fw-bold">
                                <?php echo $pro_viewer; ?></span>
                            viewer
                        </span>
                    </div>
                    <div class="mt-4">
                        <label id="text-des" class="me-3" for="cart_qty">Quantity: </label>
                        <input class="form-control w-25" type="number" id="cart_qty" name="cart_qty" min="1"
                            size="3" value="1">
                    </div>

                    <H6 class="me-3 mt-3">
                        Size:
                    </H6>
                    <select name="size" id="sizeSelect" required>
                        <option value="" disabled selected>Please select size</option>
                        <?php foreach ($ds_size as $s) { ?>
                            <option value="<?= $s['size_id'] ?>"><?= $s['size_name'] ?></option>
                        <?php } ?>
                    </select>

                    <div class="mt-4 d-flex">
                        <H6 class="me-3 mt-1">
                            Color:
                        </H6>
                        <?php foreach ($ds_color as $c) { ?>
                            <div class="d-flex">
                                <div class="form-check abc-checkbox mt-1">
                                    <input class="form-check-input color-checkbox" id="color_<?= $c['color_id'] ?>"
                                        name="color" type="radio" value="<?= $c['color_id'] ?>" required>
                                </div>
                                <button type="button" class="btn text-dark me-2 border-primary mb-3 color-button"
                                    data-color-id="<?= $c['color_id'] ?>"
                                    style="background-color: <?= $c['color_ma'] ?>"><?= $c['color_name'] ?></button>
                            </div>
                        <?php } ?>
                    </div>
                    <div class="d-flex flex-column">
                        <div class="d-flex">
                            <button
                                class="btn btn-dark mt-4 btn-md w-25 me-4  <?php echo !isset($_SESSION['acount']) ? 'disabled ' : '' ?>"
                                type="submit" name="buy" hidden>
                                By Product
                            </button>
                            <button
                                class="btn btn-dark mt-4 btn-md w-25 me-4  <?php echo !isset($_SESSION['acount']) ? 'disabled ' : '' ?>"
                                type="submit" name="addtocart" id="addToCartBtn">
                                Add to Cart
                            </button>
                        </div>

                        <span class="text-danger fs-6 mt-2">
                            <?php echo !isset($_SESSION['acount']) ? 'You must be logged in to add products to your cart ' : '' ?></span>
                        <span id="cartMessage" class="fs-6 mt-2"></span>
                    </div>
                </div>
            </div>
            </form>

            <?php
            if (isset($_SESSION['acount'])) {
            ?>
                <form action="index.php?act=addlike" method="POST">
                    <?php
                    $kh_id = isset($_SESSION['acount']['kh_id']) ? $_SESSION['acount']['kh_id'] : '';
                    $pro_id = (int)$_GET['pro_id'];
                    ?>
                    <input type="hidden" value="<?= $kh_id ?>" name="kh_id">
                    <input type="hidden" value="<?= $pro_id ?>" name="pro_id">

                    <?php
                    $sql = "select * from products_favourite where pro_id = $pro_id and kh_id = $kh_id";
                    $like = pdo_query_one($sql);
                    if (is_array($like) == false) {
                        echo '<button style="width: 41%;" class="btn bg-info bg-opacity-20 border border-info border-start-0 mt-4 btn-md text-dark fw-bold text-center" type="submit" name="like">Add to Favorites <i class="fa fa-heart text-danger" aria-hidden="true"></i></button>';
                    } else {
                        echo '<button style="width: 41%;" class="btn bg-info bg-opacity-20 border border-info border-start-0 mt-4 btn-md text-dark fw-bold text-center disabled" type="button">Added to Favorites <i class="fa fa-heart text-danger" aria-hidden="true"></i></button>';
                    }
                    ?>

                </form>

            <?php
            }
            ?>
            <div class="mt-5">
                <h4 class="fs-5 mb-4">Products Details</h4>
                <p><?php
                    $proDesc = $pro_name . $pro_desc;
                    $proDesc = nl2br(htmlspecialchars($proDesc));
                    echo $proDesc;
                    ?></p>
            </div>
        <?php
    }
        ?>
        <div class="container">
            <div class="card card-header bg-info bg-opacity-20">
                <h5>Comments</h5>
            </div>
            <div class="card card-body w-100 mb-5" style="height: 300px; overflow: scroll;">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <?php
                        foreach ($dsbl as $bl) {
                            extract($bl);
                        ?>
                            <tr>
                                <td><?= $cmt_content ?></td>
                                <td><?= $kh_name ?></td>
                                <td><?= date("d/m/Y", strtotime($cmt_date)) ?></td>
                            </tr>
                        <?php } ?>
                    </table>
                </div>
            </div>
            <?php
            if (isset($_SESSION['acount'])) {
                echo '
          
    <form action="index.php?act=productinformation&pro_id=' . $pro_id . '" method="post" >
    <div class="mb-3 mt-3">
      <input type="hidden" name="pro_id" value="' . $pro_id . '">
      <label for="comment">Comments:</label>
      <textarea class="form-control" rows="5" id="comment" name="cmt_content"></textarea>
    </div>
    <button type="submit" class="btn btn-primary" name="guibl" >Submit</button>
  </form>
  ';
            } else {
                echo '<div class="card card-body text-bg-secondary">You need to be logged in to be able to comment</div>';
            }
            ?>
        </div>

        <script>
            // Tồn kho từng biến thể: { "sizeId_colorId": soLuong }
            const tonBienThe = <?= json_encode(isset($ton_bien_the) ? (object)$ton_bien_the : new stdClass()) ?>;

            const sizeSelect = document.getElementById('sizeSelect');
            const qtyInput = document.getElementById('cart_qty');
            const stockEl = document.getElementById('variantStock');
            const addBtn = document.getElementById('addToCartBtn');
            const daDangNhap = <?= isset($_SESSION['acount']) ? 'true' : 'false' ?>;

            function layMauDangChon() {
                const r = document.querySelector('input[name="color"]:checked');
                return r ? r.value : '';
            }

            // Cập nhật số lượng hiển thị theo size + màu đang chọn
            function capNhatTonKho() {
                if (!stockEl) return;
                const sizeId = sizeSelect ? sizeSelect.value : '';
                const colorId = layMauDangChon();

                if (!sizeId || !colorId) {
                    stockEl.textContent = 'Chọn size và màu để xem số lượng';
                    stockEl.className = 'fw-bold';
                    if (qtyInput) qtyInput.removeAttribute('max');
                    if (addBtn && daDangNhap) addBtn.disabled = false;
                    return;
                }

                const key = sizeId + '_' + colorId;
                if (!(key in tonBienThe)) {
                    stockEl.textContent = 'Không có phiên bản này';
                    stockEl.className = 'fw-bold text-danger';
                    if (addBtn) addBtn.disabled = true;
                    return;
                }

                const ton = parseInt(tonBienThe[key], 10) || 0;
                if (ton <= 0) {
                    stockEl.textContent = 'Hết hàng';
                    stockEl.className = 'fw-bold text-danger';
                    if (addBtn) addBtn.disabled = true;
                    return;
                }

                stockEl.textContent = ton + ' items';
                stockEl.className = 'fw-bold';
                if (qtyInput) {
                    qtyInput.max = ton;
                    if (parseInt(qtyInput.value, 10) > ton) qtyInput.value = ton;
                }
                if (addBtn && daDangNhap) addBtn.disabled = false;
            }

            document.addEventListener("DOMContentLoaded", function() {
                // Bấm nút tên màu cũng chọn radio tương ứng
                document.querySelectorAll('.color-button').forEach(function(button) {
                    button.addEventListener('click', function() {
                        const colorId = this.getAttribute('data-color-id');
                        document.querySelectorAll('.color-checkbox').forEach(function(radio) {
                            radio.checked = (radio.value == colorId);
                        });
                        capNhatTonKho();
                    });
                });

                if (sizeSelect) sizeSelect.addEventListener('change', capNhatTonKho);
                document.querySelectorAll('.color-checkbox').forEach(function(radio) {
                    radio.addEventListener('change', capNhatTonKho);
                });
            });

            // Function to update cart badge count
            function updateCartBadge(newCount) {
                const badgeElement = document.querySelector('.badge.rounded-pill.bg-danger');
                if (badgeElement) {
                    badgeElement.textContent = newCount;
                }
            }

            const addToCartForm = document.getElementById('addToCartForm');
            if (addToCartForm) {
                addToCartForm.addEventListener('submit', function(e) {
                    if (e.submitter && e.submitter.name === 'addtocart') {
                        e.preventDefault();

                        const formData = new FormData(this);

                        fetch(this.action, {
                                method: 'POST',
                                body: formData
                            })
                            .then(response => {
                                if (!response.ok) {
                                    throw new Error('Network response was not ok');
                                }
                                return response.text();
                            })
                            .then(text => {
                                console.log('Raw response:', text);
                                try {
                                    return JSON.parse(text);
                                } catch (e) {
                                    throw new Error('Invalid JSON: ' + e + '\nRaw response: ' + text);
                                }
                            })
                            .then(data => {
                                const messageElement = document.getElementById('cartMessage');
                                messageElement.textContent = data.message;
                                messageElement.className = data.success ? 'text-success fs-6 mt-2' : 'text-danger fs-6 mt-2';

                                if (data.success && data.cartQuantity !== undefined) {
                                    updateCartBadge(data.cartQuantity);
                                }

                                setTimeout(() => {
                                    messageElement.textContent = '';
                                }, 3000);
                            })
                            .catch(error => {
                                console.error('Error details:', error);
                                document.getElementById('cartMessage').textContent = 'Có lỗi xảy ra: ' + error.message;
                                document.getElementById('cartMessage').className = 'text-danger fs-6 mt-2';
                            });
                    }
                });
            }
        </script>
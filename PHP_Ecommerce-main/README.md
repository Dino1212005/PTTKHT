# PHP_ECOMMERCE

## Cấu hình thanh toán VNPAY sandbox

Giá sản phẩm và đơn hàng được tính bằng **USD** (ví dụ `300` là `$300.00`); phí giao hàng là `$10.00`. VNPAY nhận VND, vì vậy tổng đơn USD được đổi theo `VNPAY_USD_TO_VND_RATE` (mặc định `30000` VND/USD), rồi gửi theo đơn vị API VNPAY là VND × 100. Đơn hàng vẫn được lưu bằng USD và callback kiểm tra lại số tiền sau quy đổi. Tồn kho chỉ bị trừ khi giao dịch thành công; giao dịch bị từ chối sẽ hủy đơn và đưa hàng lại vào giỏ.

1. Đăng ký thông tin tích hợp sandbox với VNPAY để nhận `TMN_CODE` và `HASH_SECRET`. Không đưa các giá trị này vào Git.
2. Khai báo biến môi trường cho Apache, ví dụ thêm vào cấu hình Apache cục bộ rồi khởi động lại Apache:

   ```apache
   SetEnv VNPAY_TMN_CODE "TMN_CODE_DO_VNPAY_CAP"
   SetEnv VNPAY_HASH_SECRET "HASH_SECRET_DO_VNPAY_CAP"
   SetEnv VNPAY_USD_TO_VND_RATE "30000"
   SetEnv VNPAY_RETURN_URL "http://localhost/PTTKHT/PHP_Ecommerce-main/src/index.php?act=vnpay_return"
   SetEnv VNPAY_URL "https://sandbox.vnpayment.vn/paymentv2/vpcpay.html"
   ```
```powershell
$env:VNPAY_TMN_CODE = "<TMN_CODE_DO_VNPAY_CAP>"
$env:VNPAY_HASH_SECRET = "<HASH_SECRET_DO_VNPAY_CAP>"
$env:VNPAY_RETURN_URL = "http://localhost/PTTKHT/PHP_Ecommerce-main/src/index.php?act=vnpay_return"
$env:VNPAY_URL = "https://sandbox.vnpayment.vn/paymentv2/vpcpay.html"
$env:VNPAY_USD_TO_VND_RATE = "30000"

php -S localhost:8000
```

3. Nếu database `da1` đã được import trước khi thêm VNPAY, chạy `vnpay_migration.sql` trong phpMyAdmin. Bản import mới từ `da1.sql` đã có bảng giao dịch này.
4. Cấu hình URL trả kết quả là `VNPAY_RETURN_URL`. URL localhost dùng được cho trình duyệt trên máy đang chạy đồ án. Nếu cấu hình thêm **IPN** trong cổng VNPAY, endpoint `index.php?act=vnpay_ipn` phải truy cập được công khai qua HTTPS; localhost cần một tunnel phát triển như ngrok. Không dùng tunnel hoặc khóa sandbox trên môi trường thật.
5. Đăng nhập bằng tài khoản khách hàng, thêm sản phẩm vào giỏ (hoặc chọn mua một sản phẩm), chọn **Thanh Toán Online (VnPay)**. Kiểm tra trạng thái đơn trong mục tài khoản sau khi trở về.

Nếu trang báo thiếu cấu hình, kiểm tra biến môi trường đã được Apache nhận và đã khởi động lại. Nếu thanh toán trả về lỗi chữ ký, xác nhận `TMN_CODE`, `HASH_SECRET`, URL sandbox và URL trả kết quả đúng với cấu hình merchant. Kiểm tra thêm log Apache/PHP khi xử lý callback lỗi.


## Hệ thống Phân quyền và Đăng nhập

### 1. Phân loại người dùng

- **Người dùng thông thường (Khách hàng)**: `vaitro_id = 2`
- **Quản trị viên (Admin)**: `vaitro_id = 1`
- **Nhân viên**: `vaitro_id = 3, 4` và các vai trò khác

### 2. Đường dẫn đăng nhập

- **Trang đăng nhập người dùng**: `http://localhost/PTTKHT/PHP_Ecommerce-main/src/index.php?act=login`
- **Trang đăng nhập quản trị**: `http://localhost/PTTKHT/PHP_Ecommerce-main/src/Admin/admin_login.php`

### 3. Lưu ý quan trọng

- Người dùng thông thường **CHỈ** có thể đăng nhập vào hệ thống bán hàng thông qua trang đăng nhập người dùng.
- Admin và nhân viên **PHẢI** đăng nhập qua trang đăng nhập quản trị riêng.
- Nếu admin cố gắng đăng nhập tại trang người dùng, hệ thống sẽ báo lỗi sai thông tin đăng nhập.
- Nếu người dùng thông thường cố gắng truy cập trang quản trị, hệ thống sẽ từ chối và hiển thị thông báo lỗi.

### 4. Điều hướng

- Để quản lý hệ thống, admin và nhân viên phải truy cập trực tiếp vào trang quản trị.
- Từ trang đăng nhập admin có thể quay lại trang chủ người dùng thông qua đường dẫn ở phía dưới form đăng nhập.

### 5. Mặc định tài khoản

- **Admin**: email: `admin@gmail.com`, password: `Phonglb2004@`
- **Nhân viên**: email: `luongbaphong20041@gmail.com`, password: `Phonglb2004@`
- **Người dùng thông thường**: email: `trung@gmail.com`, password: `Quan123@`

### 6. Quyền truy cập

- Admin có toàn quyền quản lý hệ thống
- Nhân viên được phân quyền theo chức năng cụ thể
- Người dùng thông thường chỉ có thể sử dụng các chức năng mua sắm trên trang người dùng

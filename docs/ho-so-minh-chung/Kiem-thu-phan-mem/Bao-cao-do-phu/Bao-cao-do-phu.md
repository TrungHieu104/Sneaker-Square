# Báo cáo độ phủ mã nguồn

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Báo cáo ghi độ phủ của bộ test tự động trên thư mục `app/`, đo ngày 13/12/2026 trên commit 7fe9138. Số liệu từng class nằm trong coverage.txt cùng thư mục.

## 1. Cách đo

Lệnh: `XDEBUG_MODE=coverage php vendor/bin/phpunit --coverage-text`. PHPUnit chạy hai suite Unit và Feature trong `phpunit.xml`; Xdebug ghi lại dòng nào của thư mục `app/` đã chạy. Độ phủ dòng là tỉ lệ dòng lệnh thực thi được chạy ít nhất một lần; dòng trống, chú thích và khai báo không tính.

## 2. Kết quả tổng

| Chỉ số | Đã phủ / tổng | Tỉ lệ |
|---|---|---|
| Dòng lệnh | 10.361 / 10.943 | 94,68% |
| Method (phủ toàn bộ method) | 1.408 / 1.632 | 86,27% |
| Class (phủ toàn bộ class) | 218 / 314 | 69,43% |

Ngưỡng cam kết M3 là ≥ 70% độ phủ dòng; ngưỡng Mức 5 của rubric là ≥ 70% cho mô-đun cốt lõi. Cả hai đều đạt.

## 3. Độ phủ theo mô-đun

Theo thư mục cấp 1:

| Mô-đun | Dòng đã phủ | Tổng dòng | Tỉ lệ |
|---|---|---|---|
| app/Http | 5.196 | 5.589 | 92,97% |
| app/Services | 3.489 | 3.573 | 97,65% |
| app/Actions | 511 | 526 | 97,15% |
| app/Models | 363 | 398 | 91,21% |
| app/Console | 370 | 392 | 94,39% |
| app/Mail | 119 | 138 | 86,23% |
| app/Exports | 124 | 124 | 100,00% |
| app/Enums | 92 | 100 | 92,00% |
| app/Providers | 27 | 31 | 87,10% |
| app/Listeners | 21 | 21 | 100,00% |
| app/Jobs | 17 | 18 | 94,44% |
| app/Events | 16 | 16 | 100,00% |
| app/Exceptions | 9 | 10 | 90,00% |
| app/Rules | 4 | 4 | 100,00% |
| app/Support | 3 | 3 | 100,00% |

Mô-đun cốt lõi (từ 80 dòng trở lên):

| Mô-đun cốt lõi | Dòng đã phủ | Tổng dòng | Tỉ lệ |
|---|---|---|---|
| app/Http/Controllers | 3.793 | 4.116 | 92,15% |
| app/Http/Requests | 1.354 | 1.421 | 95,29% |
| app/Services/Assistant | 780 | 802 | 97,26% |
| app/Services/Analytics | 453 | 454 | 99,78% |
| app/Console/Commands | 355 | 377 | 94,16% |
| app/Services/Shipping | 334 | 354 | 94,35% |
| app/Services/CartReminders | 292 | 292 | 100,00% |
| app/Services/Wallet | 265 | 277 | 95,67% |
| app/Services/Payment | 259 | 271 | 95,57% |
| app/Services/CustomerSegments | 129 | 129 | 100,00% |
| app/Services/Returns | 102 | 102 | 100,00% |

## 4. File có độ phủ thấp nhất

File từ 15 dòng trở lên:

| File | Dòng phủ / tổng | Tỉ lệ |
|---|---|---|
| app/Http/Requests/Backend/InfoRequest.php | 0/16 | 0,0% |
| app/Http/Requests/Backend/InfoUpRequest.php | 0/16 | 0,0% |
| app/Http/Requests/Frontend/DeliveryInfoRequest.php | 0/31 | 0,0% |
| app/Mail/AssistantReplyMail.php | 2/16 | 12,5% |
| app/Http/Controllers/Backend/WalletAdminController.php | 24/44 | 54,5% |
| app/Http/Controllers/Frontend/ShippingController.php | 12/20 | 60,0% |
| app/Http/Controllers/Backend/OrderAdminController.php | 155/246 | 63,0% |
| app/Http/Controllers/Frontend/CommentController.php | 14/20 | 70,0% |
| app/Http/Controllers/Backend/ProductQuantityController.php | 147/204 | 72,1% |
| app/Http/Controllers/Frontend/ShippingWebhookController.php | 21/28 | 75,0% |

- **OrderAdminController:** thuộc luồng quản lý đơn, dưới 70% nếu xét riêng file.
- **WalletAdminController:** đã có test cho duyệt, từ chối và chặn quyền; phần còn thiếu là trang danh sách với bộ lọc.
- **InfoRequest, InfoUpRequest, DeliveryInfoRequest:** 0% vì không còn nơi nào trong mã nguồn dùng tới (mã thừa).

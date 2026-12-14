# Tài liệu coding convention

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Tài liệu ghi các quy ước viết mã mà nhóm áp dụng cho Sneaker Square (Laravel 12, PHP 8.2, MySQL, Blade). Quy ước được công bố trong repository ở hai tệp [CONTRIBUTING.md](https://github.com/TrungHieu104/Sneaker-Square/blob/main/CONTRIBUTING.md) và [CLAUDE.md](https://github.com/TrungHieu104/Sneaker-Square/blob/main/CLAUDE.md). Phần định dạng và phân tích tĩnh được CI kiểm tra tự động ở mỗi pull request.

## 1. Định dạng và phân tích tĩnh

| Quy ước | Công cụ và cấu hình | Kiểm tra |
|---|---|---|
| Định dạng mã PHP theo chuẩn Laravel | Laravel Pint, preset `laravel` (pint.json), bỏ qua thư mục public | `./vendor/bin/pint --test` phải sạch |
| Không có lỗi kiểu | Larastan mức 2 trên app/ (phpstan.neon) | `./vendor/bin/phpstan analyse` phải báo 0 lỗi |
| Không tắt lỗi để qua kiểm tra | Không dùng baseline, không dùng `@phpstan-ignore`, không ép kiểu chỉ để tắt lỗi | Review pull request |
| Độ phức tạp nhận thức của một hàm không quá 15 | Ngưỡng của SonarQube; hàm dài hơn thì tách | SonarQube trước mỗi mốc báo cáo |

Nâng mức Larastan từng bậc, mỗi bậc chỉ khi mã đã đạt mà không cần baseline.

## 2. Comment và ngôn ngữ

- Comment và docblock viết bằng tiếng Anh. Tiếng Việt chỉ dùng cho chữ người dùng đọc: nội dung giao diện, thông báo validation, flash message, và tên phương thức test.
- File migration không có comment, kể cả docblock mặc định của Laravel.
- Comment chỉ ghi điều mã không tự nói được. Không viết comment đọc lại chữ ký hàm, không kể mã trước đây ra sao (Git đã lưu), không giải thích điều hiển nhiên.
- Không để lại mã đã comment, biến hay phương thức không dùng.

## 3. Cấu trúc mã

- Controller mỏng. Nghiệp vụ đặt trong `app/Actions` hoặc `app/Services`.
- Quan hệ Eloquent khai báo kiểu trả về và generic, ví dụ `/** @return BelongsTo<OrderModel, $this> */ public function order(): BelongsTo`.
- Chuỗi lặp từ 3 lần trở lên trong một lớp đưa vào hằng `private const`.
- Dùng lại khối có sẵn thay vì chép lại:

| Việc | Khối dùng chung |
|---|---|
| Sắp xếp danh sách trang quản trị | `$this->listingSort()` trong `Controller` |
| Header, menu, footer của storefront | trait `SharesStorefrontLayout` |
| Xuất file Excel | kế thừa `App\Exports\Sheets\ListingSheet` |
| Nút trong cột Thao tác của danh sách quản trị | component `<x-admin.row-action>` trong `<div class="row-actions">` |
| Hỏi xác nhận trước khi xoá, huỷ, thoát | thuộc tính `data-confirm` trên `<form>` hoặc `<a>`, dùng modal chung `admin-confirm`; không dùng `confirm()`, `alert()` của JavaScript |

## 4. Cơ sở dữ liệu

- Đổi schema thì sửa thẳng file migration gốc, không tạo migration vá.
- Khi thêm migration, xuất lại tệp database/sneaker_square.sql để hai cách cài đặt trong README cho cùng một schema.

## 5. Kiểm thử

- Mọi thay đổi hành vi phải có feature test.
- Tên phương thức test viết tiếng Việt không dấu, nối bằng gạch dưới, mô tả hành vi, ví dụ `test_nhap_kho_hop_le_cong_them_vao_ton`.
- Trước khi refactor đoạn mã chưa có test, viết test đặc tả trên mã cũ và thấy pass, rồi mới sửa.
- Thay đổi giao diện phải chạy thật và xem màn hình trước khi mở pull request; xong thì dọn tệp tạm trong public, dev server và dữ liệu thử.

## 6. Bảo mật và cấu hình

- Không viết secret vào mã. Khoá, token, mật khẩu đọc từ .env.
- Biến môi trường mới thêm vào .env.example với giá trị rỗng và một dòng giải thích.
- Tệp khoá (JSON, PEM) đặt trong storage, không bao giờ trong public: mọi thứ trong public đều tải được qua web.

## 7. Git và pull request

| Quy ước | Nội dung |
|---|---|
| Nhánh | Không commit thẳng lên `main`. Mỗi việc một nhánh tách từ `main`, đặt tên tiếng Anh dạng `<type>/<kebab-case>`, ví dụ `feat/foot-measure`, `fix/trash-sorting` |
| Commit message | Theo Conventional Commits, viết tiếng Anh, mỗi commit một việc: `feat:`, `fix:`, `refactor:`, `test:`, `docs:`, `chore:`, `style:` |
| Nhịp commit | Việc làm trong tuần có commit trong tuần đó, không dồn nhiều ngày vào một commit |
| Pull request | Điền mẫu pull request; cần ít nhất một thành viên khác duyệt và CI đạt mới được merge |
| Merge | Squash and merge, mỗi pull request thành một commit trên `main` |
| Kiểm tra trước khi mở pull request | Chạy đúng các lệnh CI chạy: `pint --test`, `phpstan analyse`, `php artisan test` |

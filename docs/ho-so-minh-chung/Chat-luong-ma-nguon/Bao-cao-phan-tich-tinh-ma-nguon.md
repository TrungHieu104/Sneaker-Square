# Báo cáo phân tích tĩnh mã nguồn

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Báo cáo trình bày kết quả phân tích tĩnh mã nguồn Sneaker Square ngày 13/12/2026, trên commit 3981216 của nhánh `main`, đối chiếu với tiêu chí TC2.4 của rubric và các metric M4, M5 trong bản cam kết.

## 1. Kết quả theo metric

| # | Metric | Công cụ | Cam kết | Mức 5 của rubric | Kết quả ngày 13/12/2026 |
|---|---|---|---|---|---|
| M4 | Lỗi định dạng mã và lỗi phân tích tĩnh | Laravel Pint, Larastan | 0 lỗi | 0 lỗi lint | 0 lỗi Pint, 0 lỗi Larastan |
| — | Số lỗi lint trên 1.000 dòng mã | Pint, Larastan, SonarQube | — | 0 | 0 |
| M5 | Issue Blocker và Critical | SonarQube, bộ luật Sonar way extended | 0 | 0 | 0 Blocker, 1 Critical |
| M5 | Bugs và Vulnerabilities | SonarQube | 0; 0 | — | 0; 0 |
| M5 | Tỷ lệ mã trùng lặp | SonarQube | ≤ 3% | ≤ 3% | 1,7% |

Số lỗi lint trên 1.000 dòng lấy tổng lỗi của Pint và Larastan (0) chia cho 24.220 dòng mã PHP mà SonarQube đếm. M4 và tỷ lệ trùng lặp đạt cam kết. M5 còn 1 issue Critical nên chưa đạt mức 0 đã cam kết; issue này nằm trong ngưỡng Mức 4 của rubric (≤ 2) và có cách sửa ở mục 4.

## 2. Lint và phân tích kiểu

| Công cụ | Cấu hình | Phạm vi | Kết quả |
|---|---|---|---|
| Laravel Pint | preset `laravel` (pint.json) | 802 tệp PHP trong repository, trừ thư mục public | 0 tệp sai định dạng |
| Larastan (PHPStan) | mức 2 (phpstan.neon), không dùng baseline | 346 tệp trong app/ | 0 lỗi |

Hai lệnh `./vendor/bin/pint --test` và `./vendor/bin/phpstan analyse` chạy ở job "Tests, lint, static analysis" mỗi lần push và mỗi pull request. Pull request chỉ được merge khi job này đạt. Lần chạy gần nhất trên `main`: [run 49067308498, job Tests, lint, static analysis](https://github.com/TrungHieu104/Sneaker-Square/actions/runs/49067308498/job/150932546851). Toàn bộ lịch sử chạy: [workflow CI](https://github.com/TrungHieu104/Sneaker-Square/actions/workflows/ci.yml).

## 3. SonarQube

Phân tích bằng SonarQube Community Build 26.12 chạy trong Docker, bộ luật PHP "Sonar way extended" như đã cam kết ở M5. Độ phủ test lấy từ báo cáo clover của bộ PHPUnit.

| Chỉ số | Kết quả |
|---|---|
| Dòng mã PHP được phân tích | 24.220 (421 tệp) |
| Blocker / Critical / Major / Minor | 0 / 1 / 0 / 0 |
| Bugs / Vulnerabilities / Security Hotspots | 0 / 0 / 0 |
| Xếp hạng Reliability / Security / Maintainability | A / A / A |
| Mã trùng lặp | 1,7% (636 / 38.169 dòng) |
| Quality gate | Passed |

![Hình 1: Tổng quan dự án trên SonarQube](Phan-tich-tinh-SonarQube-tong-quan.png)

*Hình 1: Tổng quan dự án trên SonarQube*

![Hình 2: Danh sách issue còn mở](Phan-tich-tinh-SonarQube-danh-sach-issue.png)

*Hình 2: Danh sách issue còn mở*

Kiểm tra thêm với bộ luật chặt nhất "Sonar way comprehensive" (176 luật PHP): 0 Blocker, vẫn 1 Critical như trên, 44 Major và 8 Minor. Major chủ yếu là hàm có nhiều hơn 3 lệnh `return` (29), tham số không dùng do chữ ký route bắt buộc (6) và lớp có quá nhiều phương thức (5).

**Phạm vi phân tích** (sonar-project.properties): mã nguồn là app, routes, config, database; test là tests. Loại khỏi phân tích:

- vendor, public, storage, bootstrap/cache, node_modules: mã thư viện hoặc tệp sinh ra;
- resources/views: SonarQube không có bộ phân tích Blade, độ trùng lặp của Blade đo riêng ở mục 4;
- database/seeders: dữ liệu mẫu cho môi trường phát triển;
- migration bảng phân quyền: chép nguyên từ gói spatie/laravel-permission.

## 4. Nợ kỹ thuật và kế hoạch xử lý

| # | Nợ kỹ thuật | Kế hoạch | Trạng thái |
|---|---|---|---|
| 1 | Issue Critical php:S1192: chuỗi thông báo "Opps!!! Sản phẩm trong giỏ hàng…" lặp 3 lần trong CheckoutController | Đưa chuỗi vào hằng `private const` của lớp, đúng quy ước "chuỗi lặp từ 3 lần" | Chưa sửa |
| 2 | Larastan mới ở mức 2; mức 3–5 còn khoảng 70 lỗi, phần lớn do gán 0/1 cho cột boolean | Thêm cast `boolean` cho các cột cờ, nâng từng mức, không dùng baseline | Kế hoạch |
| 3 | Blade trùng lặp 23,05% (7.493 / 32.501 dòng, đo bằng jscpd ngày 13/12/2026) | Tách form tạo/sửa và bảng danh sách trang quản trị thành Blade component | Kế hoạch |
| 4 | Controller quản trị lớn: OrderAdminController, ProductQuantityController, AuthAdminController | Tách theo trách nhiệm như đã làm với ProductController | Kế hoạch |
| 5 | Code smell Major còn lại (bộ luật comprehensive): nhiều `return`, tên biến snake_case, tham số không dùng | Sửa dần khi chạm vào tệp | Kế hoạch |
| 6 | Trình soạn thảo quản trị CKEditor 4.22.1, bản miễn phí cuối, không còn bản vá bảo mật | Chuyển sang CKEditor 5 | Kế hoạch |
| 7 | Lịch sử Git cũ commit thẳng lên `main`, không qua pull request | Từ 05/10/2026 mọi thay đổi đi qua pull request có review và CI đạt | Đang áp dụng |

Danh mục đầy đủ được duy trì trong repository: [docs/technical/technical-debt.md](https://github.com/TrungHieu104/Sneaker-Square/blob/main/docs/technical/technical-debt.md).

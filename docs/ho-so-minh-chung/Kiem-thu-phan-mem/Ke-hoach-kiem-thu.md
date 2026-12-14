# Kế hoạch kiểm thử

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Kế hoạch mô tả cách nhóm kiểm thử website Sneaker Square: kiểm thử cái gì, theo tầng nào, bằng công cụ gì, trên môi trường nào và khi nào thì coi là đạt. Cấu trúc theo IEEE 829 rút gọn. Kết quả các lần chạy xem trên [GitHub Actions](https://github.com/TrungHieu104/Sneaker-Square/actions/workflows/ci.yml?query=branch%3Amain+event%3Apush).

## 1. Tài liệu tham chiếu

| Tài liệu | Vai trò trong kiểm thử |
|---|---|
| Tài liệu đặc tả yêu cầu và thiết kế (SRS/SDD) | Nguồn của use case và tiêu chí chấp nhận (AC); mỗi AC là một test case |
| Bản cam kết sản phẩm và bộ metric | Tiêu chí ra: M2, M3, M24, M25, M26, NFR2, NFR3 |
| Rubric đồ án, tiêu chí TC2.5 | Thang đánh giá: số tầng, độ phủ, tỉ lệ tự động hoá, tỉ lệ đạt, defect Critical |
| Bo-test-case.xlsx | Danh sách test case, truy vết UC → AC → test method |
| Danh-sach-defect-va-trang-thai.xlsx | Defect, mức độ, trạng thái, bản sửa và regression test |

## 2. Đối tượng kiểm thử

Mã nguồn trên nhánh `main` của [repository](https://github.com/TrungHieu104/Sneaker-Square): Laravel 12, PHP 8.2, MySQL khi vận hành và SQLite khi kiểm thử. Phạm vi chức năng là năm nhóm use case trong SRS: mua sắm và tài khoản khách hàng; đơn hàng, thanh toán, giao hàng, trả hàng; ví SPay; trợ lý AI chăm sóc khách hàng; quản trị và quản lý thông minh.

## 3. Phạm vi

### 3.1. Được kiểm thử

- **Tiêu chí chấp nhận:** toàn bộ AC của các use case trong SRS, gồm ca dương, ca âm và ca biên.
- **Phân quyền:** khách vãng lai, khách hàng, nhân viên theo vai trò, quản trị (metric M7).
- **Tích hợp ngoài qua bản giả lập:** GHN (phí, vận đơn, webhook), VNPay và MoMo (return URL, IPN), Claude API (trợ lý AI), SMTP.
- **Hiệu năng trang danh sách sản phẩm:** số truy vấn (NFR2) và thời gian phản hồi khi tải đồng thời (NFR3).
- **Giao diện:** các luồng chính trên trình duyệt thật (E2E).

### 3.2. Không kiểm thử tự động

- **Dịch vụ thật:** giao dịch thật với cổng thanh toán, vận đơn GHN thật và câu trả lời của Claude thật có tính phí hoặc tạo dữ liệu thật; chỉ kiểm tay trên sandbox.
- **Đo cỡ chân trên ảnh thật:** độ chính xác so với thước đo (metric M11) kiểm tay.
- **Ngoài phạm vi:** giao diện email trên hộp thư thật, trình duyệt ngoài Chromium, kiểm thử xâm nhập.

## 4. Chiến lược theo tầng

| Tầng | Mục tiêu | Công cụ, vị trí | Chạy ở đâu |
|---|---|---|---|
| Unit | Logic thuần không cần cơ sở dữ liệu: enum trạng thái, phân hạng khách RFM, quy đổi | PHPUnit, [tests/Unit](https://github.com/TrungHieu104/Sneaker-Square/tree/main/tests/Unit) | CI mỗi push và pull request |
| Tích hợp và API | Gọi route thật qua HTTP kernel, kiểm cơ sở dữ liệu, phân quyền, JSON API, webhook và callback | PHPUnit và Laravel, [tests/Feature](https://github.com/TrungHieu104/Sneaker-Square/tree/main/tests/Feature), SQLite in-memory | CI mỗi push và pull request |
| E2E giao diện | Luồng trên trình duyệt thật: trang chủ, danh sách, đăng nhập, đo chân, yêu thích | Playwright, [tests/E2E](https://github.com/TrungHieu104/Sneaker-Square/tree/main/tests/E2E) | CI mỗi push và pull request (job e2e) |
| Phi chức năng | Tải đồng thời (NFR3), số truy vấn (NFR2), quét secret | k6 ([tests/Performance](https://github.com/TrungHieu104/Sneaker-Square/tree/main/tests/Performance)), PageQueryCountTest, gitleaks | k6 đầy đủ chạy tay trên staging; bản rút gọn, số truy vấn và gitleaks trên CI |
| Thủ công | Các mục ở 3.2 | Kiểm tay trên sandbox | Khi cần |

Mỗi lỗi đã sửa có ít nhất một regression test tái hiện lỗi đó. Tên test viết bằng tiếng Việt không dấu theo hành vi, ví dụ `test_nhap_kho_hop_le_cong_them_vao_ton`.

Cột "Loại ca" (dương, âm, biên) trong bộ test case được phân loại theo từ khoá trong câu AC, ví dụ "bị từ chối", "403" là ca âm; "tối đa", "hết hạn", "bằng 0" là ca biên.

## 5. Môi trường và dữ liệu kiểm thử

| Môi trường | Mô tả |
|---|---|
| Test tự động | SQLite in-memory, cấu hình trong `phpunit.xml`; mỗi test dựng lại cơ sở dữ liệu (RefreshDatabase); dữ liệu tạo bằng factory và trait ShopFixtures; mail ghi vào bộ nhớ; HTTP ra ngoài được giả lập |
| CI | GitHub Actions ([ci.yml](https://github.com/TrungHieu104/Sneaker-Square/blob/main/.github/workflows/ci.yml)): Pint, Larastan, PHPUnit, gitleaks và job e2e (bản sao SQLite có dữ liệu mẫu, chạy Playwright và k6 rút gọn); đạt hết mới deploy |
| Local | MySQL hoặc SQLite với dữ liệu mẫu, dùng chạy E2E và k6 trước khi đẩy lên; mail ghi log, không gửi thật |
| Staging | <https://shop.fulltechapp.com>, deploy tự động từ `main` sau khi CI đạt; dùng cho k6 đầy đủ (NFR3). Không có cookie đồng ý theo dõi nên k6 không ghi lượt xem hay sự kiện vào dữ liệu thật |

## 6. Tiêu chí vào và tiêu chí ra

Tiêu chí vào: thay đổi đi qua pull request, CI đạt (Pint, Larastan 0 lỗi, toàn bộ test đạt, gitleaks không thấy secret).

Tiêu chí ra theo bản cam kết:

| Metric | Nội dung | Ngưỡng ra |
|---|---|---|
| M2 | Test tự động đạt trên CI | 100% |
| M3 | Độ phủ dòng lệnh thư mục `app/` | ≥ 70% |
| M24 | Số tầng kiểm thử | 4 tầng: unit, tích hợp và API, E2E, phi chức năng |
| M25 | Tỉ lệ test case được tự động hoá | ≥ 70% |
| M26 | Defect Critical hoặc Blocker còn tồn khi bảo vệ | 0 |
| NFR2 | Số truy vấn trang danh sách sản phẩm | ≤ 15, không tăng theo số sản phẩm |
| NFR3 | Thời gian phản hồi trang danh sách và chi tiết, 50 người đồng thời trên staging | p95 ≤ 2 giây |

## 7. Quản lý defect

- **Nơi ghi:** GitHub Issues của repository, theo mẫu "Báo lỗi" ([bug_report.yml](https://github.com/TrungHieu104/Sneaker-Square/blob/main/.github/ISSUE_TEMPLATE/bug_report.yml)): mức độ, phân hệ, mã test case, môi trường, các bước tái hiện, kết quả mong đợi và thực tế. Pull request sửa ghi "Fixes #số" để liên kết. Defect trước ngày 13/12/2026 nằm trong Danh-sach-defect-va-trang-thai.xlsx.
- **Mức độ:** Critical là mất tiền, sai đơn, lộ dữ liệu hoặc lỗ hổng phân quyền; Major là hỏng một chức năng hoặc số liệu nhưng có cách tránh; Minor là lỗi hiển thị, thông báo hoặc số liệu phụ.
- **Vòng đời:** Mới → Đã xác nhận → Đang sửa → Đã sửa → Đã kiểm lại → Đóng. Trên GitHub dùng nhãn "trạng thái: mới", "trạng thái: đã xác nhận", "trạng thái: đang sửa", "trạng thái: chờ kiểm lại"; đóng issue là đóng defect.

## 8. Vai trò

| Thành viên | Vai trò |
|---|---|
| Trần Ngô Bảo Quân | Phụ trách kiểm thử: kế hoạch, bộ test case, E2E, kiểm thử tải, danh sách defect |
| Trần Trung Hiếu | Viết test tích hợp và API chạy trên CI, sửa lỗi và viết regression test |

## 9. Lịch kiểm thử

| Mốc | Công việc |
|---|---|
| 03/11/2026 | Kiểm thử chéo giữa các thành viên (ghi log, CI, BI) |
| 16/11 – 20/11/2026 | Sửa lỗi trang chính sách, bộ lọc, chọn size ([PR #7](https://github.com/TrungHieu104/Sneaker-Square/pull/7), [PR #8](https://github.com/TrungHieu104/Sneaker-Square/pull/8)) |
| 25/11/2026 | Bổ sung test cho các module cũ và sửa lỗi tìm thấy ([PR #9](https://github.com/TrungHieu104/Sneaker-Square/pull/9)) |
| 27/11/2026 | Đợt sửa lỗi thứ hai ([PR #13](https://github.com/TrungHieu104/Sneaker-Square/pull/13), [PR #14](https://github.com/TrungHieu104/Sneaker-Square/pull/14)) |
| 07/12 – 12/12/2026 | Sửa lỗi từ thực nghiệm người dùng và rà soát ([PR #19](https://github.com/TrungHieu104/Sneaker-Square/pull/19) đến [PR #31](https://github.com/TrungHieu104/Sneaker-Square/pull/31)) |
| 13/12/2026 | Merge bản sửa đợt kiểm thử chéo ([PR #32](https://github.com/TrungHieu104/Sneaker-Square/pull/32)); tự động hoá các ca thủ công, đưa E2E và k6 rút gọn vào CI, chuyển ghi defect sang GitHub Issues ([PR #33](https://github.com/TrungHieu104/Sneaker-Square/pull/33)); chạy lại toàn bộ test, đo độ phủ, chạy k6 trên staging |

## 10. Rủi ro và cách giảm

| Rủi ro | Cách giảm |
|---|---|
| SQLite khác MySQL (so sánh chuỗi có dấu, khoá dòng, đồng thời) | Viết test không phụ thuộc collation; các ca đồng thời kiểm thêm trên MySQL local |
| Dịch vụ ngoài (GHN, cổng thanh toán, Claude) không ổn định hoặc tính phí | Giả lập bằng `Http::fake` trong test; kiểm thật trên sandbox bằng tay |
| E2E chạy trên SQLite với dữ liệu mẫu, khác dữ liệu thật trên staging | Kịch bản chỉ dựa vào cấu trúc trang, không dựa vào tên sản phẩm cụ thể; k6 đầy đủ chạy lại trên staging trước mỗi đợt nộp |
| k6 trên staging chạy vào chính website đang bán (staging cũng là production) | Chạy ngoài giờ cao điểm, thời gian ngắn, chỉ trang đọc; theo dõi tải máy và log trong lúc chạy |
| Bản sửa lỗi nằm lâu trên nhánh riêng | Mỗi bản sửa đi qua pull request và merge ngay khi CI đạt; sau khi merge chạy lại toàn bộ test |

## 11. Tài liệu kèm theo

| File | Nội dung |
|---|---|
| Bo-test-case.xlsx | Test case truy vết UC → AC → test method, kết quả lần chạy |
| Mã nguồn test | <https://github.com/TrungHieu104/Sneaker-Square/tree/main/tests> |
| Bao-cao-do-phu/ | Báo cáo độ phủ và số liệu từng class (coverage.txt) |
| Danh-sach-defect-va-trang-thai.xlsx | Danh sách defect và trạng thái |

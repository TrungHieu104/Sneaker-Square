# Tài liệu đặc tả yêu cầu và thiết kế (SRS/SDD)

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Tài liệu gồm hai phần:

- **Phần I – Đặc tả yêu cầu (SRS):** tác nhân, use case kèm tiêu chí chấp nhận, quy trình nghiệp vụ, quy tắc nghiệp vụ và yêu cầu phi chức năng.
- **Phần II – Thiết kế (SDD):** kiến trúc, lý do chọn công nghệ, sơ đồ thiết kế và từ điển dữ liệu.

Tài liệu mô tả toàn bộ hệ thống đang chạy: chức năng kế thừa từ website Sneaker Square ban đầu, chức năng làm mới trong đề tài, công cụ vận hành và kiểm thử. Phạm vi, mục tiêu và metric đánh giá nằm ở các tài liệu Phạm vi đề tài, Mục tiêu đề tài, Cam kết sản phẩm và metric.

# PHẦN I. ĐẶC TẢ YÊU CẦU (SRS)

## 1. Quy ước

| Ký hiệu | Ý nghĩa |
|---|---|
| UC-A01 | Use case. Chữ cái chỉ nhóm: A mua sắm và tài khoản, B đơn hàng, C ví SPay, D trợ lý AI, E quản trị và phân tích |
| AC1 | Tiêu chí chấp nhận (acceptance criteria) của một use case, viết theo dạng Cho – Khi – Thì |
| BR-DH-01 | Quy tắc nghiệp vụ (business rule). Phần giữa chỉ miền nghiệp vụ, xem mục 4 |
| NFR1 | Yêu cầu phi chức năng |

Tiêu chí chấp nhận được kiểm chứng bằng bốn tầng kiểm thử: test tính năng, test đơn vị, kiểm thử đầu cuối bằng Playwright (5 luồng mua hàng và quản trị) và kiểm thử tải bằng k6 (dùng cho NFR3). Tiêu chí chưa có test tự động được kiểm chứng bằng tay trên môi trường staging và được đánh dấu "kiểm chứng bằng tay" ngay tại tiêu chí.

## 2. Tổng quan hệ thống

### 2.1. Sơ đồ ngữ cảnh

![Hình 1: Sơ đồ ngữ cảnh](so-do/H01-So-do-ngu-canh.png)

*Hình 1: Sơ đồ ngữ cảnh*

Sơ đồ ngữ cảnh coi cả hệ thống là một khối. Sơ đồ cho thấy khách và nhân viên dùng hệ thống qua trình duyệt, hệ thống trao đổi với dịch vụ ngoài nào và trao đổi những gì. Nhân viên kỹ thuật chỉ chạy lệnh trên máy chủ nên không vẽ trên sơ đồ này (xem mục 2.2).

- Khách thanh toán qua VNPay, MoMo bằng cách được chuyển sang trang của cổng. Cổng báo kết quả về hệ thống qua IPN, gọi thẳng từ máy chủ của cổng tới máy chủ của shop.
- GHN báo trạng thái kiện hàng qua webhook có token trong URL.
- Claude chỉ nhận câu hỏi kèm dữ liệu mà hệ thống đã tra sẵn cho đúng khách đang hỏi. Claude không truy cập database.

### 2.2. Tác nhân

| Tác nhân | Loại | Mô tả |
|---|---|---|
| Khách vãng lai | Người | Người chưa đăng nhập. Nếu khách đồng ý thu thập thông tin (UC-A23), hệ thống nhận ra họ qua một cookie sống 365 ngày; chưa đồng ý thì không có mã nhận diện nào. Riêng khi hỏi trợ lý AI, khách nhận một cookie riêng để giữ cuộc chat |
| Khách hàng | Người | Người đã đăng nhập ở storefront. Dùng được mọi chức năng của khách vãng lai |
| Nhân viên cửa hàng | Người | Tài khoản quản trị. Mỗi khu vực quản trị cần một quyền riêng, ví dụ Quản trị Đơn hàng, Khách hàng liên hệ, Quản trị Thông tin |
| Nhân viên kỹ thuật | Người | Người chạy lệnh trên máy chủ, ví dụ bộ đánh giá trợ lý AI |
| Thời gian | Hệ thống | Bộ lập lịch của Laravel, chạy các việc định kỳ: huỷ đơn quá hạn, đóng lần nạp ví bỏ dở, tự hoàn tất đơn, đối soát ví, gom sự kiện hành vi, chấm điểm RFM, hoàn tiền ưu đãi đến hạn, nhắc giỏ hàng, tự đóng cuộc chat |
| Hệ thống | Hệ thống | Phần mã chạy kèm request của khách mà không ai bấm, ví dụ ghi log hành vi |
| Cổng thanh toán | Hệ thống ngoài | VNPay, MoMo |
| GHN | Hệ thống ngoài | Giao Hàng Nhanh: báo phí, tạo và huỷ vận đơn, báo trạng thái qua webhook |
| Claude API | Hệ thống ngoài | Diễn đạt câu trả lời của trợ lý từ dữ liệu hệ thống đưa sang |
| Google, Facebook | Hệ thống ngoài | Đăng nhập OAuth |
| Google reCAPTCHA | Hệ thống ngoài | Kiểm tra captcha khi khách đăng nhập sai nhiều lần |
| Google Analytics | Hệ thống ngoài | Số liệu truy cập cho dashboard |
| Máy chủ thư | Hệ thống ngoài | Gmail SMTP, dùng để gửi thư đi. Khách và nhân viên dùng email của nhà cung cấp nào cũng được |

### 2.3. Sơ đồ use case

Sáu sơ đồ dưới đây vẽ từng use case, mỗi nhóm chức năng một sơ đồ (nhóm E tách làm hai); mã use case trùng với mục 3.

Quy ước trên các sơ đồ:
- Khách hàng kế thừa mọi use case của khách vãng lai (mũi tên tổng quát hoá), nên chỉ những use case cần đăng nhập mới nối với Khách hàng.
- Tác nhân hệ thống (Thời gian, Hệ thống) và hệ thống ngoài vẽ bằng hình chữ nhật kèm nhãn.
- Nhân viên cửa hàng cần quyền riêng cho từng khu vực quản trị. Quyền ghi ở dòng Tác nhân của từng use case.

#### Nhóm A: Mua sắm và tài khoản khách hàng

![Hình 2: Use case Nhóm A: Mua sắm và tài khoản khách hàng](so-do/H02-Use-case-A.png)

*Hình 2: Sơ đồ use case nhóm A: Mua sắm và tài khoản khách hàng*

#### Nhóm B: Đơn hàng, thanh toán, giao hàng, trả hàng

![Hình 3: Use case Nhóm B: Đơn hàng, thanh toán, giao hàng, trả hàng](so-do/H03-Use-case-B.png)

*Hình 3: Sơ đồ use case nhóm B: Đơn hàng, thanh toán, giao hàng, trả hàng*

#### Nhóm C: Ví SPay

![Hình 4: Use case Nhóm C: Ví SPay](so-do/H04-Use-case-C.png)

*Hình 4: Sơ đồ use case nhóm C: Ví SPay*

#### Nhóm D: Trợ lý AI chăm sóc khách hàng

![Hình 5: Use case Nhóm D: Trợ lý AI chăm sóc khách hàng](so-do/H05-Use-case-D.png)

*Hình 5: Sơ đồ use case nhóm D: Trợ lý AI chăm sóc khách hàng*

#### Nhóm E: Phân tích hành vi và tiếp thị (UC-E01 đến UC-E12)

![Hình 6: Use case Nhóm E: Phân tích hành vi và tiếp thị (UC-E01 đến UC-E12)](so-do/H06-Use-case-E1.png)

*Hình 6: Sơ đồ use case nhóm E: Phân tích hành vi và tiếp thị (UC-E01 đến UC-E12)*

#### Nhóm E: Quản trị cửa hàng (UC-E13 đến UC-E33)

![Hình 7: Use case Nhóm E: Quản trị cửa hàng (UC-E13 đến UC-E33)](so-do/H07-Use-case-E2.png)

*Hình 7: Sơ đồ use case nhóm E: Quản trị cửa hàng (UC-E13 đến UC-E33)*

Danh sách use case:

| Mã | Use case | Tác nhân chính | Số AC |
|---|---|---|---|
| UC-A01 | Xem danh sách và lọc sản phẩm | Khách vãng lai, Khách hàng | 14 |
| UC-A02 | Tìm kiếm sản phẩm | Khách vãng lai, Khách hàng | 8 |
| UC-A03 | Xem chi tiết sản phẩm và chọn biến thể | Khách vãng lai, Khách hàng | 6 |
| UC-A04 | Chọn size thường đi hoặc đo cỡ chân từ ảnh | Khách vãng lai, Khách hàng | 6 |
| UC-A05 | Xem bảng quy đổi size | Khách vãng lai, Khách hàng | 4 |
| UC-A06 | Nhận size chọn sẵn và cảnh báo hết size trên trang sản phẩm | Khách vãng lai, Khách hàng | 6 |
| UC-A07 | Xem sản phẩm đã xem gần đây và gợi ý tương tự | Khách vãng lai, Khách hàng | 6 |
| UC-A08 | Thêm sản phẩm vào giỏ hàng | Khách vãng lai, Khách hàng | 8 |
| UC-A09 | Xem và chỉnh giỏ hàng | Khách vãng lai, Khách hàng | 6 |
| UC-A10 | Áp dụng và gỡ mã giảm giá | Khách vãng lai, Khách hàng | 8 |
| UC-A11 | Quản lý danh sách yêu thích | Khách hàng | 6 |
| UC-A12 | Đánh giá sản phẩm | Khách hàng | 6 |
| UC-A13 | Xem bài viết | Khách vãng lai, Khách hàng | 5 |
| UC-A14 | Xem trang chính sách, giới thiệu và câu hỏi thường gặp | Khách vãng lai, Khách hàng | 6 |
| UC-A15 | Gửi liên hệ | Khách vãng lai, Khách hàng; Máy chủ thư | 5 |
| UC-A16 | Đăng ký tài khoản | Khách vãng lai; Máy chủ thư | 7 |
| UC-A17 | Đăng nhập bằng email và mật khẩu | Khách vãng lai; Google reCAPTCHA | 6 |
| UC-A18 | Đăng nhập bằng Google hoặc Facebook | Khách vãng lai; Google, Facebook (OAuth) | 8 |
| UC-A19 | Khôi phục mật khẩu | Khách vãng lai; Máy chủ thư | 6 |
| UC-A20 | Cập nhật thông tin tài khoản và email | Khách hàng | 6 |
| UC-A21 | Đổi mật khẩu từ trang tài khoản | Khách hàng; Máy chủ thư | 5 |
| UC-A22 | Quản lý địa chỉ giao hàng | Khách hàng; GHN | 6 |
| UC-A23 | Chọn cách thu thập thông tin truy cập | Khách vãng lai, Khách hàng | 6 |
| UC-B01 | Đặt hàng | Khách hàng; GHN | 6 |
| UC-B02 | Thanh toán trực tuyến qua VNPay hoặc MoMo | Khách hàng; Cổng thanh toán | 5 |
| UC-B03 | Nhận kết quả thanh toán từ cổng (return URL và IPN) | Cổng thanh toán; Khách hàng | 7 |
| UC-B04 | Thanh toán đơn bằng ví SPay | Khách hàng | 5 |
| UC-B05 | Thanh toán lại, đổi phương thức thanh toán | Khách hàng; Cổng thanh toán | 7 |
| UC-B06 | Tự huỷ đơn quá hạn thanh toán | Thời gian | 8 |
| UC-B07 | Huỷ đơn, xin huỷ đơn | Khách hàng | 6 |
| UC-B08 | Duyệt yêu cầu huỷ đơn | Nhân viên cửa hàng; GHN | 6 |
| UC-B09 | Xác nhận đơn hàng | Nhân viên cửa hàng | 7 |
| UC-B10 | Huỷ đơn từ phía cửa hàng | Nhân viên cửa hàng; GHN | 6 |
| UC-B11 | Tạo, huỷ vận đơn GHN | Nhân viên cửa hàng; GHN | 7 |
| UC-B12 | Shop tự giao đơn (không qua GHN) | Nhân viên cửa hàng | 6 |
| UC-B13 | Cập nhật trạng thái vận chuyển qua webhook GHN | GHN | 8 |
| UC-B14 | Theo dõi đơn và hành trình | Khách hàng; Nhân viên cửa hàng | 10 |
| UC-B15 | Xác nhận đã nhận hàng | Khách hàng | 6 |
| UC-B16 | Tự hoàn tất đơn đã giao | Thời gian | 6 |
| UC-B17 | Xử lý chuyển hoàn, thất lạc kiện, nhận hàng hoàn về | GHN; Nhân viên cửa hàng | 6 |
| UC-B18 | Yêu cầu trả hàng | Khách hàng | 6 |
| UC-B19 | Huỷ yêu cầu trả hàng | Khách hàng | 3 |
| UC-B20 | Duyệt trả hàng và hoàn tiền | Nhân viên cửa hàng | 6 |
| UC-B21 | Tạo, huỷ vận đơn trả hàng | Nhân viên cửa hàng; GHN | 6 |
| UC-B22 | In hoá đơn | Khách hàng | 5 |
| UC-B23 | In đơn hàng | Nhân viên cửa hàng | 3 |
| UC-B24 | Nhận thông báo đơn mới | Nhân viên cửa hàng | 10 |
| UC-B25 | Giả lập hành trình GHN khi kiểm thử | Nhân viên cửa hàng, Nhân viên kỹ thuật; GHN | 6 |
| UC-C01 | Xem số dư và lịch sử giao dịch ví | Khách hàng | 9 |
| UC-C02 | Nạp tiền vào ví qua cổng thanh toán | Khách hàng; Cổng thanh toán (MoMo, VNPay) | 10 |
| UC-C03 | Gửi yêu cầu rút tiền về ngân hàng | Khách hàng | 5 |
| UC-C04 | Duyệt hoặc từ chối yêu cầu rút tiền | Nhân viên cửa hàng (quyền Quản trị Đơn hàng) | 4 |
| UC-C05 | Đối soát số dư ví tự động mỗi đêm | Thời gian (bộ lập lịch); Nhân viên kỹ thuật (chạy tay khi cần) | 8 |
| UC-C06 | Ghi hoàn tiền vào ví | Hệ thống (được gọi từ nhóm đơn hàng, thanh toán, trả hàng); Nhân viên cửa hàng hoặc Cổng thanh toán là tác nhân khởi phát gián tiếp | 6 |
| UC-D01 | Hỏi trợ lý về chính sách và câu hỏi thường gặp | Khách vãng lai, Khách hàng; Claude API | 7 |
| UC-D02 | Tra cứu đơn hàng của chính mình qua trợ lý | Khách hàng; Claude API | 6 |
| UC-D03 | Hỏi tư vấn size và tồn kho | Khách vãng lai, Khách hàng; Claude API | 6 |
| UC-D04 | Theo dõi cuộc chat của mình trong khung chat | Khách vãng lai, Khách hàng | 7 |
| UC-D05 | Chuyển cuộc chat sang nhân viên | Khách vãng lai, Khách hàng; Claude API | 6 |
| UC-D06 | Trả lời khách trong khung chat | Nhân viên cửa hàng (quyền Khách hàng liên hệ); Khách hàng | 9 |
| UC-D07 | Đóng cuộc chat | Nhân viên cửa hàng (quyền Khách hàng liên hệ) | 4 |
| UC-D08 | Tự đóng cuộc chat khi khách im lặng | Thời gian | 4 |
| UC-D09 | Xử lý nhóm câu hỏi chưa trả lời được | Nhân viên cửa hàng (quyền Khách hàng liên hệ); Claude API | 6 |
| UC-D10 | Viết câu trả lời mẫu cho một nhóm câu hỏi | Nhân viên cửa hàng (quyền Khách hàng liên hệ) | 5 |
| UC-D11 | Lưu câu trả lời trong hộp thư thành câu trả lời mẫu | Nhân viên cửa hàng (quyền Khách hàng liên hệ) | 4 |
| UC-D12 | Sửa, xoá câu trả lời mẫu | Nhân viên cửa hàng (quyền Khách hàng liên hệ) | 4 |
| UC-D13 | Đăng câu trả lời mẫu lên trang FAQ | Nhân viên cửa hàng (quyền Khách hàng liên hệ) | 4 |
| UC-D14 | Cấu hình model AI và thông số trợ lý | Nhân viên cửa hàng (quyền Quản trị Thông tin) | 6 |
| UC-D15 | Chạy bộ đánh giá trợ lý | Nhân viên kỹ thuật; Claude API | 6 |
| UC-E01 | Ghi log hành vi người dùng | Hệ thống; Khách vãng lai, Khách hàng (người tạo ra hành vi) | 7 |
| UC-E02 | Tổng hợp nhật ký hành vi hằng đêm | Thời gian; Nhân viên kỹ thuật (chạy tay khi cần) | 6 |
| UC-E03 | Xem trang phân tích hành vi | Nhân viên cửa hàng | 6 |
| UC-E04 | Chấm điểm RFM và phân nhóm khách hàng | Thời gian | 5 |
| UC-E05 | Xem phân khúc khách hàng và kết quả chiến dịch | Nhân viên cửa hàng | 6 |
| UC-E06 | Tạo và gửi chiến dịch ưu đãi | Nhân viên cửa hàng; Máy chủ thư | 6 |
| UC-E07 | Mở ưu đãi từ email chiến dịch | Khách hàng | 6 |
| UC-E08 | Hoàn tiền vào ví theo phân khúc | Nhân viên cửa hàng (bật công tắc, đặt mức); Thời gian (trả tiền) | 6 |
| UC-E09 | Quét giỏ bỏ quên và gửi email nhắc | Thời gian; Máy chủ thư | 7 |
| UC-E10 | Khôi phục giỏ hàng từ email nhắc | Khách hàng | 6 |
| UC-E11 | Tặng mã giảm giá cho giỏ đang treo | Nhân viên cửa hàng; Máy chủ thư | 7 |
| UC-E12 | Xem thống kê khôi phục giỏ hàng | Nhân viên cửa hàng | 3 |
| UC-E13 | Đăng nhập trang quản trị | Nhân viên cửa hàng | 6 |
| UC-E14 | Quản lý sản phẩm và hình ảnh | Nhân viên cửa hàng | 6 |
| UC-E15 | Quản lý danh mục sản phẩm và màu sắc | Nhân viên cửa hàng | 6 |
| UC-E16 | Nhập hàng vào kho và thêm biến thể | Nhân viên cửa hàng | 9 |
| UC-E17 | Điều chỉnh tồn kho và giá biến thể | Nhân viên cửa hàng | 6 |
| UC-E18 | Quản lý bình luận, đánh giá | Nhân viên cửa hàng | 4 |
| UC-E19 | Quản lý mã giảm giá | Nhân viên cửa hàng | 6 |
| UC-E20 | Gửi mã giảm giá cho khách | Nhân viên cửa hàng; Máy chủ thư | 5 |
| UC-E21 | Quản lý tài khoản khách hàng | Nhân viên cửa hàng | 6 |
| UC-E22 | Quản lý nhân viên và phân quyền | Nhân viên cửa hàng (người quản trị tài khoản) | 6 |
| UC-E23 | Quản lý bài viết, danh mục bài viết, thẻ | Nhân viên cửa hàng | 6 |
| UC-E24 | Quản lý menu, slide và danh mục slide | Nhân viên cửa hàng | 6 |
| UC-E25 | Quản lý trang chính sách và giới thiệu | Nhân viên cửa hàng | 6 |
| UC-E26 | Quản lý câu hỏi thường gặp | Nhân viên cửa hàng | 6 |
| UC-E27 | Xem và xử lý liên hệ của khách | Nhân viên cửa hàng | 5 |
| UC-E28 | Cấu hình cửa hàng | Nhân viên cửa hàng | 7 |
| UC-E29 | Xem dashboard và thống kê doanh thu | Nhân viên cửa hàng | 6 |
| UC-E30 | Xem thống kê truy cập | Nhân viên cửa hàng; Google Analytics (GA4) | 6 |
| UC-E31 | Xuất báo cáo Excel | Nhân viên cửa hàng | 4 |
| UC-E32 | Quản lý thùng rác | Nhân viên cửa hàng | 6 |
| UC-E33 | Chạy lệnh vận hành và bảo trì dữ liệu | Nhân viên kỹ thuật; Thời gian | 6 |

### 2.4. Quy trình nghiệp vụ

Mỗi nhóm chức năng có ít nhất một quy trình được mô hình hoá bằng sơ đồ hoạt động:
- quy trình mua hàng, từ đặt hàng đến hoàn tất (nhóm A, B);
- quy trình trả hàng sau khi nhận, từ khách gửi yêu cầu đến hoàn tiền (nhóm B);
- quy trình nạp và rút tiền ví SPay (nhóm C);
- quy trình chuyển câu hỏi từ trợ lý AI cho nhân viên (nhóm D);
- quy trình chiến dịch ưu đãi theo phân khúc khách hàng (nhóm E);
- quy trình nhập hàng vào kho (nhóm E).

![Hình 8: Quy trình mua hàng](so-do/H08-Luong-mua-hang.png)

*Hình 8: Sơ đồ hoạt động quy trình mua hàng*

![Hình 9: Quy trình trả hàng](so-do/H09-Luong-tra-hang.png)

*Hình 9: Sơ đồ hoạt động quy trình trả hàng*

![Hình 10: Sơ đồ hoạt động quy trình nạp và rút tiền ví SPay](so-do/H10-Luong-vi-spay.png)

*Hình 10: Sơ đồ hoạt động quy trình nạp và rút tiền ví SPay*

![Hình 11: Sơ đồ hoạt động quy trình chuyển câu hỏi cho nhân viên](so-do/H11-Luong-chuyen-nhan-vien.png)

*Hình 11: Sơ đồ hoạt động quy trình chuyển câu hỏi cho nhân viên*

![Hình 12: Sơ đồ hoạt động quy trình chiến dịch ưu đãi theo phân khúc](so-do/H12-Luong-chien-dich-uu-dai.png)

*Hình 12: Sơ đồ hoạt động quy trình chiến dịch ưu đãi theo phân khúc*

![Hình 13: Sơ đồ hoạt động quy trình nhập hàng vào kho](so-do/H13-Luong-nhap-kho.png)

*Hình 13: Sơ đồ hoạt động quy trình nhập hàng vào kho*

Các bước trên các sơ đồ hoạt động ứng với các use case:

| Quy trình | Bước trên sơ đồ | Use case |
|---|---|---|
| Mua hàng | Chọn sản phẩm, size, màu; thêm vào giỏ | UC-A03, UC-A04, UC-A08 |
| Mua hàng | Đặt hàng: kiểm tra tồn kho, tính phí vận chuyển, tạo đơn | UC-B01 |
| Mua hàng | Giữ hàng chờ thanh toán, thanh toán trực tuyến, xác nhận giao dịch | UC-B02, UC-B03, UC-B04 |
| Mua hàng | Quá hạn thì huỷ đơn, hoàn lại tồn kho | UC-B06 |
| Mua hàng | Xác nhận đơn, tạo vận đơn, lấy hàng và giao hàng | UC-B09, UC-B11, UC-B12, UC-B13 |
| Mua hàng | Xác nhận đã nhận hàng, hoàn tất đơn | UC-B15, UC-B16 |
| Mua hàng | Giao thất bại, chuyển hoàn, nhập lại kho, hoàn tiền | UC-B17, UC-C06 |
| Trả hàng | Gửi yêu cầu trả hàng, kiểm tra điều kiện | UC-B18 |
| Trả hàng | Xem xét yêu cầu, đồng ý hoặc từ chối | UC-B20 |
| Trả hàng | Tạo vận đơn lấy hàng, GHN lấy hàng từ khách | UC-B21 |
| Trả hàng | Nhận và kiểm tra hàng, nhập lại kho, xác nhận số tiền, hoàn tiền vào ví | UC-B20, UC-C06 |
| Nạp, rút ví | Nạp tiền qua cổng thanh toán, cộng số dư | UC-C01, UC-C02 |
| Nạp, rút ví | Gửi yêu cầu rút, trừ số dư; nhân viên chuyển khoản hoặc từ chối | UC-C03, UC-C04 |
| Chuyển nhân viên | Khách đòi gặp nhân viên hoặc bot không trả lời được | UC-D05, UC-D09 |
| Chuyển nhân viên | Nhân viên trả lời, gửi email khi khách vắng; đóng cuộc chat | UC-D06, UC-D07, UC-D08 |
| Chiến dịch ưu đãi | Chấm điểm RFM hằng đêm, chọn nhóm, gửi mã riêng | UC-E04, UC-E05, UC-E06 |
| Chiến dịch ưu đãi | Khách mở email, áp mã; xem kết quả | UC-E07, UC-E05 |
| Nhập kho | Nhập lô hàng, tạo biến thể mới, cộng tồn | UC-E16 |

## 3. Đặc tả use case

Mỗi use case ghi tác nhân, mô tả, tiền điều kiện, hậu điều kiện, luồng chính, các ngoại lệ chính, tiêu chí chấp nhận viết theo dạng Cho – Khi – Thì và các quy tắc nghiệp vụ liên quan ở mục 4.

Các số trong use case (số ngày, số lần, hạn mức) lấy từ mã nguồn. Giá trị chỉnh được trong trang Cấu hình ghi là "mặc định X, chỉnh trong Cấu hình".

### 3.1. Mua sắm và tài khoản khách hàng

Phạm vi: phần storefront mà khách vãng lai và khách hàng dùng trước khi đặt hàng. Không gồm đặt hàng, thanh toán, đơn hàng, ví, trợ lý AI và trang quản trị.

Tác nhân:

- **Khách vãng lai**: người chưa đăng nhập; lịch sử duyệt chỉ được ghi khi khách đã đồng ý thu thập thông tin (UC-A23).
- **Khách hàng**: người đã đăng nhập ở storefront.
- **Google reCAPTCHA**, **Google / Facebook (OAuth)**, **GHN**, **Máy chủ thư**: hệ thống ngoài.

#### A.1. Xem và tìm sản phẩm

##### UC-A01. Xem danh sách và lọc sản phẩm

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách duyệt sản phẩm, lọc theo thương hiệu, size, khoảng giá, giảm giá, hot, hàng mới, rồi sắp xếp.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Trang hiện sản phẩm khớp bộ lọc, 9 sản phẩm một trang.

**Luồng chính:** (1) Khách mở `/san-pham` hoặc trang một danh mục; (2) Hệ thống lấy sản phẩm đang hiện, đã tới ngày bán, rồi áp bộ lọc; hàng mới là mở bán trong 30 ngày; (3) Hệ thống sắp xếp theo một trong sáu cách và phân trang; (4) Mỗi lựa chọn lọc hiện số sản phẩm còn lại; dòng "Đang lọc:" cho bỏ từng điều kiện.

**Ngoại lệ chính:** Lựa chọn không còn sản phẩm nào bị khoá; Lọc không ra sản phẩm nào: báo "Không tìm thấy sản phẩm nào.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho ba sản phẩm giá 900.000, 300.000 và 100.000 VNĐ, khi mở /san-pham?sort=gia-giam, thì thứ tự là 900.000, 300.000, 100.000; sắp giá tăng dần thì ngược lại; sắp A–Z thì theo tên tăng dần.
- **AC2.** Cho các biến thể lệch giá với sản phẩm, khi sắp xếp theo giá, thì hệ thống dùng giá bán của biến thể, không dùng giá của sản phẩm.
- **AC3.** Cho một biến thể đang có giá giảm riêng, khi bật công tắc "Đang giảm giá", thì sản phẩm đó có trong kết quả; sản phẩm không giảm giá thì không có.
- **AC4.** Cho sản phẩm có giá giảm nhưng mọi biến thể tự đặt giá riêng, khi bật công tắc "Đang giảm giá", thì sản phẩm không có trong kết quả.
- **AC5.** Cho hai biến thể giá 100.000 và 120.000 VNĐ, khi tính khoảng giá của sản phẩm, thì khoảng giá là 100.000 đến 120.000 và hiển thị "100.000 - 120.000".
- **AC6.** Cho bộ lọc không ra sản phẩm nào, khi mở danh sách, thì hệ thống quay lại trang trước với thông báo "Không tìm thấy sản phẩm nào.". *(kiểm chứng bằng tay)*
- **AC7.** Cho hai sản phẩm cùng danh mục, một đã tới ngày bán và một có ngày bán là ngày mai, khi mở trang danh mục, thì trang có sản phẩm thứ nhất và không có sản phẩm thứ hai.
- **AC8.** Cho một phụ kiện có ngày bán là ngày mai, khi mở /san-pham, thì khối phụ kiện không có sản phẩm đó.
- **AC9.** Cho khoảng giá 1.000.000 – 2.000.000 đ, khi lọc, thì chỉ còn sản phẩm trong khoảng; chỉ nhập giá từ thì không giới hạn giá đến; giá đến bằng 0 bị bỏ qua; đổi cách sắp xếp hay sang trang 2 vẫn giữ khoảng giá.
- **AC10.** Cho Nike và Adidas cùng được chọn, khi lọc, thì có sản phẩm của cả hai; trang thương hiệu chỉ lọc giá trong thương hiệu đó; đổi thương hiệu vẫn giữ khoảng giá và sắp xếp; ở trang danh mục, bấm lại thương hiệu đang chọn thì bỏ chọn.
- **AC11.** Cho một sản phẩm hết size 42, khi lọc size 42, thì sản phẩm đó không có trong kết quả; size hết hàng ở mọi sản phẩm bị khoá với chữ "Hết hàng"; khách đã đo chân size 42 thì ô 42 được đánh dấu.
- **AC12.** Cho công tắc "Hàng mới về" đang bật, khi lọc, thì sản phẩm mở bán quá 30 ngày bị bỏ; bật "Sản phẩm hot" cùng một thương hiệu thì chỉ còn sản phẩm hot của thương hiệu đó; /san-pham-hot, /san-pham-sale chuyển 301 sang công tắc tương ứng.
- **AC13.** Cho bộ lọc Nike và giá từ 1.000.000 đ, khi mở trang, thì số đếm ở mỗi thương hiệu, size và công tắc tính theo các bộ lọc khác đang bật; thương hiệu không còn sản phẩm khớp bị khoá.
- **AC14.** Cho các bộ lọc đang bật, khi mở trang, thì dòng "Đang lọc:" có nhãn bỏ riêng từng điều kiện, chưa lọc thì không có dòng này; mức giá chọn nhanh đang dùng được đánh dấu; thanh trượt dừng ở giá cao nhất làm tròn lên bội số 500.000 đ.

**Quy tắc nghiệp vụ:** BR-SP-01 đến BR-SP-05, BR-SP-27, BR-SP-28.

##### UC-A02. Tìm kiếm sản phẩm

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách tìm sản phẩm từ header, thấy gợi ý khi gõ, rồi xem kết quả trên trang danh sách.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Lượt tìm được ghi kèm tổng số kết quả.

**Luồng chính:** (1) Khách mở bảng tìm kiếm; chưa gõ đủ 2 ký tự thì thấy từ khoá vừa tìm và từ khoá hay tìm trong 30 ngày; (2) Gõ từ 2 ký tự: hệ thống gợi ý 4 sản phẩm khớp được xem nhiều nhất; (3) Tên sản phẩm phải chứa đủ các chữ của từ khoá, không cần đúng thứ tự; (4) Khách nhấn Enter để xem kết quả trên trang danh sách (UC-A01).

**Ngoại lệ chính:** Gợi ý quá 60 lần mỗi phút bị từ chối; Không có kết quả: lượt tìm vẫn được ghi với 0 kết quả.

**Tiêu chí chấp nhận:**

- **AC1.** Cho từ khoá "superstar" khớp hai sản phẩm Adidas, khi xem gợi ý tìm kiếm, thì có tổng 2, hai sản phẩm đó, dòng Adidas đếm 2 kèm link lọc trong Adidas, và link xem tất cả.
- **AC2.** Cho sản phẩm giá 3.299.000 đ, giá gốc 3.690.000 đ, khi hiện trong gợi ý, thì có giá gốc và mức giảm 11%; mức giảm dưới 1% thì không in phần trăm.
- **AC3.** Cho từ khoá "hanami superstar", khi xem gợi ý hoặc trang danh sách, thì khớp sản phẩm "GIÀY SUPERSTAR HANAMI"; từ khoá "superstar" khớp cả tên có chữ đó ở giữa.
- **AC4.** Cho các lượt tìm trong 30 ngày, khi gõ chưa đủ 2 ký tự, thì nhận từ khoá hay tìm xếp theo số khách (mỗi khách tính một lần, bỏ lượt không ra kết quả) cùng danh sách thương hiệu; lượt tìm quá 30 ngày không được tính.
- **AC5.** Cho khách gõ trong bảng tìm kiếm, khi nhận gợi ý, thì không có sự kiện tìm kiếm nào được ghi; mọi trang đều có bảng tìm kiếm dẫn tới trang danh sách.
- **AC6.** Cho từ khoá không khớp sản phẩm nào, khi tìm, thì có một sự kiện tìm kiếm ghi từ khoá đó và số kết quả 0.
- **AC7.** Cho đường dẫn cũ /tim-kiem?keyword=superstar, khi mở, thì nhận 301 sang /san-pham?keyword=superstar.
- **AC8.** Cho kết quả tìm "nike", khi lọc thêm theo thương hiệu và giá, thì kết quả thu hẹp theo cả ba điều kiện, tiêu đề trang ghi từ khoá và dòng "Đang lọc:" có nhãn từ khoá; chọn thương hiệu vẫn giữ từ khoá.

**Quy tắc nghiệp vụ:** BR-SP-01, BR-SP-02, BR-SP-29.

##### UC-A03. Xem chi tiết sản phẩm và chọn biến thể

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách xem sản phẩm, chọn màu và size, thấy giá và tồn kho của biến thể đó.

**Tiền điều kiện:** Sản phẩm đang hiện và đã tới ngày bán. **Hậu điều kiện:** Lượt xem của sản phẩm tăng 1 và được ghi nhận.

**Luồng chính:** (1) Khách mở trang chi tiết, thấy ảnh, biến thể, đánh giá và tồn kho; (2) Chọn màu thì các size đã hết của màu đó bị khoá, và ngược lại; (3) Đủ màu và size, trang hiện giá và tồn của biến thể; số lượng tối đa bằng tồn, không quá 20.

**Ngoại lệ chính:** Sản phẩm không tồn tại, đang ẩn hoặc chưa tới ngày bán: chuyển về `/san-pham`; Hết hàng: nút mua bị khoá; Tồn từ 1 đến 5: tem in "Chỉ còn" kèm số lượng.

**Tiêu chí chấp nhận:**

- **AC1.** Cho sản phẩm tồn 40, khi mở trang chi tiết, thì tổng tồn là 40 và trang in "Còn hàng".
- **AC2.** Cho sản phẩm tồn 0, khi mở trang chi tiết, thì trang in "Hết hàng" và cả hai nút mua hàng đều bị vô hiệu hoá.
- **AC3.** Cho sản phẩm tồn 3, khi mở trang chi tiết, thì tem tồn kho ở trạng thái sắp hết, có chữ "Chỉ còn" và số 03.
- **AC4.** Cho hai màu bán hai giá khác nhau, khi mở trang chi tiết, thì mỗi cặp màu, size mang đúng giá của biến thể đó.
- **AC5.** Cho một cặp màu, size chưa từng nhập kho, khi mở trang chi tiết, thì cặp đó không có trong dữ liệu tồn kho của trang; mỗi cặp còn lại mang đúng tồn của nó.
- **AC6.** Cho khách mở trang từ khối gợi ý (đường dẫn có ?tu=goi-y), khi trang tải, thì lượt xem sản phẩm ghi nguồn là gợi ý tương tự; với ?tu=linh-tinh thì không ghi nguồn.

**Quy tắc nghiệp vụ:** BR-SP-01, BR-SP-05, BR-SP-06.

#### A.2. Size và gợi ý cá nhân hoá

##### UC-A04. Chọn size thường đi hoặc đo cỡ chân từ ảnh

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách chọn size thường đi, hoặc chụp bàn chân trên tờ A4 để trình duyệt đo, rồi lưu size.

**Tiền điều kiện:** Không có; không cần đăng nhập. **Hậu điều kiện:** Size được lưu trong phiên, và vào tài khoản nếu khách đã đăng nhập.

**Luồng chính:** (1) Khách mở `/do-co-chan`, chọn size từ 35 đến 49 hoặc chụp ảnh bàn chân; (2) Trình duyệt đo chiều dài bàn chân; ảnh không gửi lên máy chủ; (3) Trình duyệt quy ra size, gợi ý lên 1 size nếu muốn thoải mái; (4) Khách bấm "Lưu size".

**Ngoại lệ chính:** Không thấy tờ A4 hoặc bàn chân: yêu cầu chụp lại; Kết quả đo ngoài 180 đến 330 mm: báo không hợp lý; Size không hợp lệ: từ chối, không lưu.

**Tiêu chí chấp nhận:**

- **AC1.** Cho chiều dài bàn chân 225, 245, 250, 265 và 266 mm, khi quy đổi, thì size lần lượt là 36, 39, 40, 42 và 43.
- **AC2.** Cho khách đã đăng nhập, khi lưu size 42, thì hệ thống trả về size 42 và tài khoản lưu size thường đi là 42.
- **AC3.** Cho khách vãng lai, khi lưu size 40 rồi hỏi lại cỡ chân của mình, thì nhận size 40 với nguồn là tự đo.
- **AC4.** Cho size 20, size "abc" hoặc không chọn size, khi lưu, thì hệ thống trả 422 với "Size giày phải từ 35 đến 49." hoặc "Vui lòng chọn size giày của bạn." và size của khách vẫn trống.
- **AC5.** Cho tài khoản đã lưu size 42, khi mở /do-co-chan, thì trang có dòng "Size bạn thường đi" với size 42 chọn sẵn, có sẵn câu gợi ý lên 1 size và không có ô nhập chiều dài chân.
- **AC6.** Cho ảnh không có tờ A4 hoặc kết quả đo ngoài khoảng 180 đến 330 mm, khi đo, thì trình duyệt báo lý do và không chọn sẵn size. *(kiểm chứng bằng tay)*

**Quy tắc nghiệp vụ:** BR-SP-07, BR-SP-08, BR-SP-10.

##### UC-A05. Xem bảng quy đổi size

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách đã biết chiều dài bàn chân tra size EU và size Nhật, Hàn tương ứng.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Khách mở `/bang-quy-doi-size`; (2) Hệ thống tính khoảng chiều dài chân mà mỗi size từ 35 đến 49 vừa; các khoảng nối tiếp nhau; (3) Trang in bảng ba cột: Size (VN / EU), Chiều dài bàn chân, Size Nhật / Hàn; ví dụ size 42 ứng với 259 – 265 mm; (4) Trang có liên kết qua lại với trang đo cỡ chân.

**Tiêu chí chấp nhận:**

- **AC1.** Cho bảng size, khi đối chiếu từng dòng, thì chiều dài lớn nhất của size N quy ra đúng size N, thêm 1 mm thì quy ra size N + 1.
- **AC2.** Cho hai size liền nhau, khi xem khoảng chiều dài, thì khoảng sau bắt đầu ngay sau milimét cuối của khoảng trước; nhãn size Nhật, Hàn chia hết cho 5.
- **AC3.** Cho trang bảng quy đổi, khi mở, thì dòng size 42 in "259 – 265 mm" và "26,5 / 265", kèm câu giải thích chừa 15 mm cho ngón chân.
- **AC4.** Cho trang bảng quy đổi và trang đo cỡ chân, khi mở, thì mỗi trang có liên kết tới trang kia.

**Quy tắc nghiệp vụ:** BR-SP-07.

##### UC-A06. Nhận size chọn sẵn và cảnh báo hết size trên trang sản phẩm

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Trang sản phẩm tự chọn sẵn size đã nhớ của khách, hoặc báo khi hết size đó.

**Tiền điều kiện:** Hệ thống tìm được size cho khách. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Trang sản phẩm tải xong thì hỏi size của khách; (2) Thứ tự ưu tiên: size đã đo hoặc tự chọn, size đôi mua gần nhất (bỏ đơn huỷ, trả hàng), size lần thêm giỏ gần nhất; (3) Size còn hàng: trang chọn sẵn và in "Đã chọn sẵn size N" kèm lý do.

**Ngoại lệ chính:** Mẫu không có size đó: trang báo không có; Size đã hết ở mọi màu: trang báo hết hàng, không chọn sẵn; Khách đã tự chọn size: trang không đè lên.

**Tiêu chí chấp nhận:**

- **AC1.** Cho tài khoản đã lưu size 40 và có đơn hoàn thành size 42, khi hỏi size gợi ý, thì nhận size 40 với nguồn là tự đo.
- **AC2.** Cho khách chưa đo, có đơn hoàn thành size 41 và đơn đang giao size 42, khi hỏi size gợi ý, thì nhận size 42 với nguồn là đã mua.
- **AC3.** Cho khách có đơn hoàn thành size 41, đơn đã hoàn hàng size 43 và đơn đã huỷ size 44, khi hỏi size gợi ý, thì nhận size 41.
- **AC4.** Cho khách vãng lai thêm giỏ hai lần, lần sau là size 40, khi hỏi size gợi ý trên cùng trình duyệt, thì nhận size 40 với nguồn là giỏ hàng; khách khác không nhận size nào.
- **AC5.** Cho khách chưa từng đo, mua hay thêm giỏ, khi hỏi size gợi ý, thì không nhận size và nguồn nào.
- **AC6.** Cho size nhớ được đã hết ở mọi màu của mẫu, khi trang sản phẩm tải, thì trang in "Size N (...) đã hết hàng ở mẫu này." và không chọn sẵn size. *(kiểm chứng bằng tay)*

**Quy tắc nghiệp vụ:** BR-SP-09.

##### UC-A07. Xem sản phẩm đã xem gần đây và gợi ý tương tự

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Dưới trang sản phẩm, khách thấy sản phẩm đã xem gần đây và gợi ý tương tự kèm lý do.

**Tiền điều kiện:** Sản phẩm đang xem đang hiện. **Hậu điều kiện:** Mỗi khối được hiện được ghi nhận.

**Luồng chính:** (1) Hệ thống lấy tối đa 5 sản phẩm khách đã xem gần nhất; (2) Hệ thống chấm điểm: cùng danh mục +3, giá lệch không quá 25% +2, còn màu khách quan tâm +1, còn size khách +1; (3) Hệ thống lấy 5 sản phẩm điểm cao nhất, từ 3 điểm trở lên.

**Ngoại lệ chính:** Khách vãng lai chưa đồng ý thu thập thông tin: không có khối đã xem; Sản phẩm đã ẩn: bị bỏ; Không sản phẩm nào đạt 3 điểm: không có gợi ý.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách đã xem A, rồi B, rồi sản phẩm đang xem, khi tải gợi ý, thì khối "Sản phẩm bạn đã xem" liệt kê B rồi A, không có sản phẩm đang xem.
- **AC2.** Cho lịch sử xem thuộc về khách khác, khi tải gợi ý, thì không có khối "Sản phẩm bạn đã xem".
- **AC3.** Cho khách đã đăng nhập và từng xem một sản phẩm trên thiết bị khác, khi tải gợi ý, thì sản phẩm đó có trong khối đã xem.
- **AC4.** Cho các sản phẩm cùng màu: một cùng danh mục và tầm giá, một cùng danh mục, một khác danh mục nhưng cùng tầm giá, một khác cả hai, khi tải gợi ý, thì ba sản phẩm đầu xuất hiện đúng thứ tự đó, sản phẩm cuối không xuất hiện.
- **AC5.** Cho khách từng chọn màu đỏ và hai sản phẩm bằng điểm danh mục, khi tải gợi ý, thì sản phẩm còn màu đỏ đứng trước kèm lý do "Có màu bạn quan tâm".
- **AC6.** Cho sản phẩm trong lịch sử xem đã bị ẩn, khi tải gợi ý, thì sản phẩm đó không xuất hiện.

**Quy tắc nghiệp vụ:** BR-SP-11 đến BR-SP-13.

#### A.3. Giỏ hàng và mã giảm giá

##### UC-A08. Thêm sản phẩm vào giỏ hàng

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách đưa một biến thể với số lượng đã chọn vào giỏ hàng.

**Tiền điều kiện:** Khách đang ở trang chi tiết sản phẩm. **Hậu điều kiện:** Giỏ có thêm một dòng hoặc dòng cũ được cộng dồn.

**Luồng chính:** (1) Khách chọn màu, size, số lượng rồi bấm thêm vào giỏ hoặc mua; (2) Hệ thống kiểm tra sản phẩm đang bán và tổng số trong giỏ không vượt tồn; (3) Hệ thống lấy giá từ cơ sở dữ liệu, cộng dồn nếu giỏ đã có biến thể đó; (4) "Mua hàng" chuyển khách tới `/gio-hang`.

**Ngoại lệ chính:** Sản phẩm ẩn hoặc hết hàng: báo lỗi; Vượt tồn: báo số đã có trong giỏ và số còn trong kho; Số lượng ngoài 1 đến 20: từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho biến thể tồn 5, khi thêm 2 rồi thêm 2 nữa, thì giỏ có một dòng số lượng 4; thêm 2 lần thứ ba thì bị từ chối với "Giỏ hàng của bạn đã có 4 sản phẩm này, trong kho chỉ còn 5" và tồn kho vẫn là 5.
- **AC2.** Cho sản phẩm không tồn tại, khi thêm vào giỏ, thì hệ thống báo "...không có trong hệ thống" và giỏ hàng chưa được tạo.
- **AC3.** Cho cặp size chưa nhập kho hoặc biến thể tồn 0, khi thêm vào giỏ, thì hệ thống báo "...chưa được nhập trong kho" hoặc "...đã hết hàng" tương ứng.
- **AC4.** Cho biến thể tồn 3, khi thêm 4, thì hệ thống báo "Opps!!! Số lượng bạn chọn vượt quá số lượng trong kho".
- **AC5.** Cho khách chọn thêm vào giỏ và ở lại trang, khi thêm thành công, thì hệ thống quay lại trang sản phẩm; nếu không chọn ở lại thì chuyển tới /gio-hang.
- **AC6.** Cho biến thể hết hàng, khi thêm vào giỏ, thì có đúng một sự kiện khách gặp hàng hết được ghi cho sản phẩm đó.
- **AC7.** Cho sản phẩm đang ẩn hoặc có ngày bán là ngày mai, khi thêm vào giỏ, thì hệ thống báo "...không có trong hệ thống" và giỏ hàng chưa được tạo.
- **AC8.** Cho số lượng 0, -3 hoặc 21, khi thêm, thì hệ thống báo "Mỗi lần thêm được từ 1 đến 20 sản phẩm." và giỏ trống; số lượng 20 thì được thêm.

**Quy tắc nghiệp vụ:** BR-SP-01, BR-SP-05, BR-SP-14, BR-SP-15.

##### UC-A09. Xem và chỉnh giỏ hàng

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách xem giỏ hàng đã được đối chiếu với kho, xoá từng dòng hoặc xoá cả giỏ.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Giỏ chỉ còn những dòng shop còn bán được.

**Luồng chính:** (1) Khách mở `/gio-hang`; (2) Hệ thống rà mọi dòng: bỏ sản phẩm đã ẩn hoặc hết, cắt số lượng về tồn hiện có; (3) Hệ thống gỡ mã giảm giá nếu giỏ hết đủ điều kiện, tính lại giá từ cơ sở dữ liệu; (4) Khách xoá một dòng (đúng biến thể đó) hoặc xoá cả giỏ.

**Ngoại lệ chính:** Giỏ rỗng: chuyển tới trang giỏ trống; Có sản phẩm bị ẩn: báo sản phẩm trong giỏ vừa bị ẩn; Có dòng bị cắt vì thiếu hàng: báo "Số lượng trong giỏ đã được điều chỉnh theo số lượng còn trong kho!".

**Tiêu chí chấp nhận:**

- **AC1.** Cho giỏ có sản phẩm đã ẩn hoặc không còn tồn tại, khi rà giỏ, thì dòng đó bị bỏ và giỏ được đánh dấu là có dòng bị gỡ.
- **AC2.** Cho dòng số lượng 5 mà kho còn 2, khi rà giỏ, thì dòng đó còn lại với số lượng 2 và được đánh dấu là thiếu hàng.
- **AC3.** Cho dòng có tồn 0 hoặc biến thể chưa từng nhập kho, khi rà giỏ, thì dòng đó bị bỏ mà không phát sinh lỗi.
- **AC4.** Cho giỏ có nhiều dòng lỗi, khi rà giỏ, thì mọi dòng lỗi đều được xử lý và các dòng còn lại được đánh số lại từ 0.
- **AC5.** Cho cùng một giày ở hai màu, khi xoá dòng màu đỏ, thì dòng màu đen vẫn còn.
- **AC6.** Cho dòng số lượng 3, khi xoá dòng, thì có sự kiện xoá khỏi giỏ ghi số lượng 3 và giỏ chưa trống.

**Quy tắc nghiệp vụ:** BR-SP-14, BR-SP-16.

##### UC-A10. Áp dụng và gỡ mã giảm giá

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách nhập mã giảm giá trong giỏ hàng, hoặc gỡ mã đã áp.

**Tiền điều kiện:** Khách đang ở trang giỏ hàng. **Hậu điều kiện:** Giỏ giữ mã đã áp; lượt dùng chưa bị trừ.

**Luồng chính:** (1) Khách nhập mã (có ít nhất một chữ in hoa, dài 3 đến 50 ký tự); (2) Hệ thống tính tiền hàng từ cơ sở dữ liệu, không tin số trình duyệt gửi; (3) Hệ thống kiểm tra chủ mã, lượt dùng, thời hạn và đơn tối thiểu; (4) Hợp lệ: hệ thống áp mã, trang giỏ in mức giảm và tổng sau giảm.

**Ngoại lệ chính:** Mã không hợp lệ: báo đúng lý do; Giỏ sau đó không còn đủ điều kiện: hệ thống tự gỡ mã và báo lý do.

**Tiêu chí chấp nhận:**

- **AC1.** Cho mã 10% còn lượt và còn hạn, khi áp vào giỏ, thì giỏ mang mã đó và thông báo là "Tuyệt quá! Bạn đã sử dụng thành công mã giảm giá 10%".
- **AC2.** Cho mã không tồn tại, mã đã hết lượt, hoặc mã hết hạn từ hôm qua, khi áp, thì hệ thống báo đúng lý do và giỏ không mang mã nào.
- **AC3.** Cho mã đơn tối thiểu 2.500.000 VNĐ và giỏ thật 2.000.000 VNĐ, khi trình duyệt khai tổng 9.000.000 VNĐ, thì hệ thống vẫn từ chối theo số 2.000.000 VNĐ; giỏ 3 đôi thì được áp.
- **AC4.** Cho mã 10% trần 150.000 VNĐ trên giỏ 2.000.000 VNĐ, khi mở giỏ, thì trang in "- 150.000 VNĐ" và tổng 1.850.000.
- **AC5.** Cho mã giảm 2.000.000 VNĐ trên giỏ 2.000.000 VNĐ, khi áp, thì hệ thống báo "Cần đặt hàng có giá trị cao hơn...".
- **AC6.** Cho mã đã áp nhưng giỏ tụt dưới đơn tối thiểu, hoặc mã chiến dịch dành cho khách khác, khi mở giỏ hoặc áp mã, thì mã bị gỡ hoặc bị từ chối kèm lý do.
- **AC7.** Cho mã có ngày bắt đầu là 2 ngày sau, khi áp, thì hệ thống báo "Mã giảm giá này dùng được từ ngày dd/mm/yyyy." và giỏ không mang mã; mã bắt đầu từ hôm nay thì áp được.
- **AC8.** Cho mã dài 50 ký tự, khi áp, thì mã được áp.

**Quy tắc nghiệp vụ:** BR-SP-17 đến BR-SP-19.

#### A.4. Yêu thích và đánh giá

##### UC-A11. Quản lý danh sách yêu thích

**Tác nhân:** Khách hàng. **Mô tả:** Khách đánh dấu sản phẩm yêu thích, xem lại và bỏ khỏi danh sách.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Danh sách yêu thích của khách thêm hoặc bớt một sản phẩm.

**Luồng chính:** (1) Khách bấm nút tim trên trang sản phẩm; (2) Chưa có trong danh sách thì thêm, đã có thì bỏ; (3) Header hiện số sản phẩm yêu thích; (4) Khách mở `/san-pham-yeu-thich` để xem, mới thêm đứng trước, và xoá từng sản phẩm.

**Ngoại lệ chính:** Chưa đăng nhập: báo "Vui lòng đăng nhập"; Sản phẩm không tồn tại: báo lỗi, không ghi gì; Sản phẩm đã ẩn: không đếm, không hiện; Khách không xoá được yêu thích của người khác.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách đã đăng nhập, khi bấm tim lần đầu, thì sản phẩm được thêm vào danh sách yêu thích; bấm lần hai thì sản phẩm bị bỏ khỏi danh sách.
- **AC2.** Cho khách chưa đăng nhập, khi bấm tim, thì nhận báo lỗi "Vui lòng đăng nhập" và không có lượt yêu thích nào được lưu.
- **AC3.** Cho sản phẩm không tồn tại, khi bấm tim, thì nhận "Sản phẩm không tồn tại" và không có lượt yêu thích mới.
- **AC4.** Cho khách yêu thích một sản phẩm đang bán và một sản phẩm đã ẩn, còn khách khác yêu thích sản phẩm thứ ba, khi mở trang yêu thích, thì chỉ thấy sản phẩm đang bán của mình; số đếm cũng chỉ tính sản phẩm đó.
- **AC5.** Cho sản phẩm khách khác cũng yêu thích, khi khách này bỏ hoặc xoá, thì lượt yêu thích của khách khác vẫn còn.
- **AC6.** Cho khách thêm rồi bỏ một sản phẩm yêu thích, khi xem nhật ký, thì có hai sự kiện yêu thích: thêm rồi bỏ.

**Quy tắc nghiệp vụ:** BR-SP-20.

##### UC-A12. Đánh giá sản phẩm

**Tác nhân:** Khách hàng. **Mô tả:** Khách đã mua và nhận hàng viết nhận xét và chấm sao cho sản phẩm.

**Tiền điều kiện:** Khách đã đăng nhập và có đơn hoàn thành chứa sản phẩm. **Hậu điều kiện:** Có thêm một đánh giá đang hiện.

**Luồng chính:** (1) Khách mở tab "Đánh giá"; form chỉ hiện với khách đã mua; (2) Khách chọn số sao, viết nội dung rồi gửi; (3) Hệ thống kiểm tra quyền, nội dung tối thiểu 5 ký tự, sao từ 1 đến 5, rồi lưu; (4) Điểm trung bình và số lượt được tính từ các đánh giá đang hiện.

**Ngoại lệ chính:** Chưa đăng nhập hoặc chưa mua: báo lỗi, không lưu; Dữ liệu sai: báo lỗi tiếng Việt; Đánh giá bị quản trị viên ẩn không được tính vào điểm.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách có đơn hoàn thành chứa sản phẩm, khi gửi 4 sao kèm nội dung hợp lệ, thì có một đánh giá 4 sao gắn với tài khoản khách.
- **AC2.** Cho khách chưa mua sản phẩm hoặc chưa đăng nhập, khi gửi đánh giá, thì không có đánh giá nào được lưu.
- **AC3.** Cho số sao bằng 9, hoặc email kèm đánh giá có tên miền không dấu chấm, khi gửi, thì báo lỗi ở ô tương ứng và không lưu; email không phải Gmail thì đánh giá vẫn lưu.
- **AC4.** Cho một đánh giá 5 sao đang hiện và một đánh giá 1 sao đã ẩn, khi tính điểm, thì điểm trung bình là 5,0 và số lượt là 1.
- **AC5.** Cho điểm trung bình 4,7, khi vẽ sao, thì có 4 sao đầy và 1 nửa sao; điểm 4,2 thì có 4 sao đầy và 1 sao rỗng.
- **AC6.** Cho khách đủ điều kiện gửi đánh giá 5 sao, khi xem nhật ký, thì có sự kiện đánh giá gắn với sản phẩm đó, ghi 5 sao.

**Quy tắc nghiệp vụ:** BR-SP-21, BR-SP-22.

#### A.5. Nội dung và liên hệ

##### UC-A13. Xem bài viết

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách đọc blog, lọc theo danh mục bài viết hoặc tag, và tìm bài theo từ khoá.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Mở chi tiết một bài làm lượt xem tăng 1.

**Luồng chính:** (1) Khách mở `/bai-viet`, một danh mục bài viết hoặc một tag; (2) Hệ thống liệt kê bài đang hiện, đã tới ngày đăng, 8 bài một trang; (3) Khách mở chi tiết: hệ thống tăng lượt xem, hiện bài và tối đa 5 bài liên quan; (4) Khách tìm bài theo tiêu đề, tóm tắt hoặc nội dung.

**Ngoại lệ chính:** Danh mục hoặc tag không tồn tại: chuyển về `/bai-viet`; Bài không tồn tại, chưa tới ngày hoặc đang ẩn: chuyển về blog; Từ khoá rỗng: báo "Vui lòng nhập từ khóa".

**Tiêu chí chấp nhận:**

- **AC1.** Cho bài đang ẩn và bài hẹn đăng ngày mai, khi mở /bai-viet, thì cả hai không có trong danh sách.
- **AC2.** Cho một bài đang hiện, khi mở chi tiết, thì lượt xem tăng 1 và chỉ tag đang hiện được in.
- **AC3.** Cho bài không tồn tại, chưa tới ngày đăng hoặc đang ẩn, khi mở chi tiết, thì hệ thống chuyển về trang blog và bài ẩn không bị tăng lượt xem.
- **AC4.** Cho danh mục hoặc tag không tồn tại, khi mở, thì hệ thống chuyển về /bai-viet.
- **AC5.** Cho từ khoá có thẻ HTML, khi tìm bài, thì hệ thống bỏ thẻ rồi tìm trong tiêu đề, tóm tắt hoặc nội dung; từ khoá rỗng thì quay lại kèm "Vui lòng nhập từ khóa".

**Quy tắc nghiệp vụ:** BR-SP-23.

##### UC-A14. Xem trang chính sách, giới thiệu và câu hỏi thường gặp

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách đọc các trang chính sách, trang giới thiệu cửa hàng và trang câu hỏi thường gặp.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Khách mở một trang chính sách; hệ thống hiện nội dung; (2) Trang chính sách trả hàng in số ngày trả hàng và số ngày tự hoàn tất lấy từ cấu hình (mặc định 7); (3) Khách mở `/ve-chung-toi` hoặc `/cau-hoi-thuong-gap`; FAQ hiện các nhóm và câu hỏi đang hiện theo thứ tự; (4) Footer chỉ liệt kê chính sách đang hiện.

**Ngoại lệ chính:** Chính sách không tồn tại: báo "Chính sách không tồn tại"; Chính sách đang ẩn: trả 404; Chưa có câu hỏi nào: trang FAQ báo trống.

**Tiêu chí chấp nhận:**

- **AC1.** Cho một chính sách đang hiện, khi mở theo đường dẫn của nó, thì trang in nội dung chính sách đó.
- **AC2.** Cho đường dẫn chính sách không tồn tại, khi mở, thì hệ thống quay lại kèm thông báo; chính sách đang ẩn thì trả 404.
- **AC3.** Cho cấu hình số ngày trả hàng và số ngày tự hoàn tất, khi mở trang chính sách trả hàng, thì trang in đúng các số đang cấu hình.
- **AC4.** Cho trang giới thiệu đang hiện, khi mở /ve-chung-toi, thì trang in nội dung giới thiệu.
- **AC5.** Cho có nhóm và câu hỏi đang ẩn, khi mở trang câu hỏi thường gặp, thì chỉ thấy nhóm và câu hỏi đang hiện, đúng thứ tự; chưa có câu hỏi nào thì trang báo trống.
- **AC6.** Cho một chính sách đang ẩn, khi mở chân trang hoặc trang sản phẩm, thì chính sách đó không được liệt kê.

**Quy tắc nghiệp vụ:** BR-SP-24, BR-SP-25.

##### UC-A15. Gửi liên hệ

**Tác nhân:** Khách vãng lai, Khách hàng; Máy chủ thư. **Mô tả:** Khách gửi câu hỏi hoặc góp ý cho cửa hàng qua form liên hệ.

**Tiền điều kiện:** Không có. **Hậu điều kiện:** Liên hệ được lưu, thư xác nhận được gửi tới người gửi.

**Luồng chính:** (1) Khách mở `/lien-he`, điền họ tên, email, số điện thoại, tiêu đề, nội dung; (2) Hệ thống kiểm tra: họ tên 5 đến 30 ký tự, số điện thoại 10 chữ số bắt đầu bằng 0; (3) Hệ thống lưu liên hệ, gửi thư xác nhận, báo "Đã gửi thông tin".

**Ngoại lệ chính:** Dữ liệu sai: báo lỗi từng trường, giữ lại nội dung đã nhập.

**Tiêu chí chấp nhận:**

- **AC1.** Cho dữ liệu hợp lệ, khi gửi liên hệ, thì liên hệ được lưu và hệ thống quay lại trang liên hệ.
- **AC2.** Cho dữ liệu hợp lệ, khi gửi, thì có một thư xác nhận tới đúng địa chỉ người gửi, chào đúng tên.
- **AC3.** Cho họ tên 4 hoặc 31 ký tự, khi gửi, thì bị từ chối; 5 và 30 ký tự thì được nhận.
- **AC4.** Cho email có dấu cách hoặc tên miền không có dấu chấm, hoặc số điện thoại không phải 10 chữ số bắt đầu bằng 0, khi gửi, thì bị từ chối; email @yahoo.com hợp lệ thì vẫn gửi được.
- **AC5.** Cho form có lỗi, khi quay lại, thì nội dung đã nhập được giữ cho người gửi nhưng không lọt sang người xem sau.

**Quy tắc nghiệp vụ:** BR-SP-26.

#### A.6. Tài khoản và đăng nhập

##### UC-A16. Đăng ký tài khoản

**Tác nhân:** Khách vãng lai; Máy chủ thư. **Mô tả:** Khách tạo tài khoản bằng email và mật khẩu để mua hàng.

**Tiền điều kiện:** Email chưa có tài khoản. **Hậu điều kiện:** Có thêm tài khoản khách hàng với mật khẩu đã băm; thư chào mừng được gửi.

**Luồng chính:** (1) Khách mở `/dang-ky`, điền họ tên, email, mật khẩu, tick điều khoản; (2) Hệ thống kiểm tra dữ liệu, lưu tài khoản; (3) Hệ thống gửi thư chào mừng có link xác nhận email, hạn 7 ngày; (4) Khách bấm link; hệ thống ghi nhận email đã xác nhận.

**Ngoại lệ chính:** Dữ liệu sai hoặc email đã tồn tại: báo lỗi, không tạo tài khoản; Link sai chữ ký hoặc quá 7 ngày: từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho dữ liệu hợp lệ, khi đăng ký, thì có một tài khoản khách với mật khẩu đã băm và đăng nhập được ngay bằng mật khẩu vừa tạo.
- **AC2.** Cho họ tên có thẻ HTML và khoảng trắng thừa, khi đăng ký, thì họ tên lưu đã bỏ thẻ và cắt khoảng trắng.
- **AC3.** Cho một trường sai luật (họ tên, email có dấu cách hoặc tên miền không dấu chấm, mật khẩu yếu, nhập lại không khớp, chưa tick điều khoản), khi đăng ký, thì báo đúng lỗi tiếng Việt của trường đó; email không phải Gmail vẫn đăng ký, đăng nhập được.
- **AC4.** Cho email đã có tài khoản, khi đăng ký, thì bị từ chối, vẫn chỉ có một tài khoản và không thư nào được gửi.
- **AC5.** Cho đăng ký thành công, khi xem hộp thư, thì thư chào mừng tới đúng địa chỉ và mang link xác nhận có chữ ký.
- **AC6.** Cho link xác nhận không có chữ ký hoặc đã quá 7 ngày, khi mở, thì trả 403 và email vẫn chưa được xác nhận; link hợp lệ thì email được ghi nhận đã xác nhận.
- **AC7.** Cho mật khẩu Abc<12345!, khi đăng ký rồi đăng nhập bằng đúng mật khẩu đó, thì khách đăng nhập được.

**Quy tắc nghiệp vụ:** BR-TK-01 đến BR-TK-03, BR-TK-06.

##### UC-A17. Đăng nhập bằng email và mật khẩu

**Tác nhân:** Khách vãng lai; Google reCAPTCHA. **Mô tả:** Khách đăng nhập storefront, có tuỳ chọn ghi nhớ; sau nhiều lần sai phải qua captcha.

**Tiền điều kiện:** Khách đã có tài khoản. **Hậu điều kiện:** Khách ở trạng thái đăng nhập; bộ đếm lần sai được xoá.

**Luồng chính:** (1) Khách mở `/dang-nhap`, nhập email, mật khẩu, tuỳ chọn "Ghi nhớ"; (2) Nếu số lần sai vượt ngưỡng (mặc định 3), hệ thống bắt buộc captcha; (3) Hệ thống so khớp email và mật khẩu, đăng nhập và chuyển tới trang chủ; (4) Có "Ghi nhớ" thì hệ thống nhớ đăng nhập và email, không lưu mật khẩu trong cookie.

**Ngoại lệ chính:** Thiếu captcha khi bắt buộc: báo "Vui lòng xác nhận bạn không phải là người máy"; Sai mật khẩu: bộ đếm tăng 1, báo "Tài khoản hoặc mật khẩu không chính xác.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho phiên chưa có lần đăng nhập sai nào, khi đăng nhập không kèm captcha, thì không bị báo lỗi captcha.
- **AC2.** Cho 4 hoặc 10 lần đăng nhập sai với ngưỡng mặc định 3, khi đăng nhập không kèm captcha hoặc captcha rỗng, thì báo lỗi captcha; với 10 lần sai, lỗi là "Vui lòng xác nhận bạn không phải là người máy".
- **AC3.** Cho ngưỡng cấu hình là 1 và đã sai 2 lần, khi đăng nhập không có captcha, thì bị từ chối.
- **AC4.** Cho đã sai 4 lần và mật khẩu đúng, khi Google xác nhận captcha, thì khách đăng nhập và về trang chủ; Google từ chối thì khách vẫn chưa đăng nhập.
- **AC5.** Cho khách tick "Ghi nhớ", khi đăng nhập, thì hệ thống tạo mã ghi nhớ đăng nhập và cookie lưu email, không cookie nào chứa mật khẩu; không tick thì không có mã ghi nhớ.
- **AC6.** Cho mật khẩu sai, khi đăng nhập, thì số lần sai tăng 1 và trang báo "Tài khoản hoặc mật khẩu không chính xác.". *(kiểm chứng bằng tay)*

**Quy tắc nghiệp vụ:** BR-TK-01, BR-TK-02, BR-TK-04, BR-TK-05.

##### UC-A18. Đăng nhập bằng Google hoặc Facebook

**Tác nhân:** Khách vãng lai; Google, Facebook (OAuth). **Mô tả:** Khách đăng nhập bằng Google hoặc Facebook; lần đầu hệ thống tự tạo tài khoản.

**Tiền điều kiện:** Nhà cung cấp đang bật. **Hậu điều kiện:** Khách ở trạng thái đăng nhập.

**Luồng chính:** (1) Khách bấm nút của nhà cung cấp đang bật; (2) Nhà cung cấp trả hồ sơ: id, tên, email, ảnh đại diện; (3) Lần đầu: hệ thống tạo tài khoản với mật khẩu ngẫu nhiên; (4) Hệ thống đăng nhập, giữ giỏ hàng và chuyển tới trang khách định vào.

**Ngoại lệ chính:** Email đã đăng ký bằng cách khác: báo "Email này đã được đăng ký bằng phương thức khác."; Facebook không chia sẻ email: không tạo tài khoản; Nhà cung cấp tắt hoặc lỗi: quay về `/dang-nhap` kèm thông báo.

**Tiêu chí chấp nhận:**

- **AC1.** Cho hồ sơ Google chưa có trong hệ thống, khi Google trả kết quả đăng nhập về, thì có một tài khoản mới liên kết Google và khách đã đăng nhập.
- **AC2.** Cho tài khoản đã liên kết Facebook, khi đăng nhập Facebook lần nữa, thì khách vào đúng tài khoản cũ và vẫn chỉ có 1 tài khoản.
- **AC3.** Cho email đã đăng ký bằng mật khẩu, khi đăng nhập Google với email đó, thì hệ thống chuyển về /dang-nhap với "Email này đã được đăng ký bằng phương thức khác." và khách vẫn chưa đăng nhập.
- **AC4.** Cho Facebook báo lỗi, khi Facebook trả kết quả về, thì hệ thống chuyển về /dang-nhap với "Không đăng nhập được bằng Facebook, vui lòng thử lại.".
- **AC5.** Cho Facebook trả hồ sơ không có email, khi Facebook trả kết quả về, thì không có tài khoản nào được tạo và khách được báo chưa chia sẻ email; tài khoản đã liên kết Facebook vẫn đăng nhập được.
- **AC6.** Cho email đã liên kết một tài khoản Google khác, khi đăng nhập bằng tài khoản Google mới, thì khách được báo email đã gắn tài khoản Google khác và vẫn chỉ có 1 tài khoản.
- **AC7.** Cho cấu hình mặc định, khi mở /dang-nhap, thì có cả nút Google và Facebook; tắt Google thì chỉ còn nút Facebook; tắt cả hai thì không còn nút mạng xã hội nào.
- **AC8.** Cho Facebook đang tắt, khi mở /auth/facebook, thì bị chuyển về /dang-nhap với câu báo tạm tắt; Google bị tắt khi khách đang ở trang Google thì khách không đăng nhập được; bật lại Google thì đăng nhập Google hoạt động trở lại.

**Quy tắc nghiệp vụ:** BR-TK-09, BR-TK-17.

##### UC-A19. Khôi phục mật khẩu

**Tác nhân:** Khách vãng lai; Máy chủ thư. **Mô tả:** Khách quên mật khẩu nhận link qua email để đặt mật khẩu mới.

**Tiền điều kiện:** Email đã có tài khoản. **Hậu điều kiện:** Mật khẩu mới được lưu, mọi ghi nhớ đăng nhập cũ hết hiệu lực.

**Luồng chính:** (1) Khách mở `/quen-mat-khau`, nhập email; (2) Hệ thống gửi thư kèm link đặt lại mật khẩu, hạn 60 phút; (3) Khách mở link, nhập mật khẩu mới hai lần; (4) Hệ thống lưu mật khẩu mới, chuyển tới `/dang-nhap`.

**Ngoại lệ chính:** Email không có tài khoản: báo "Email không tồn tại"; Quá 3 yêu cầu mỗi phút: từ chối; Link sai, hết hạn hoặc đã dùng: trả 404.

**Tiêu chí chấp nhận:**

- **AC1.** Cho email có tài khoản, khi yêu cầu đặt lại mật khẩu, thì một thư có tên, thời điểm và link đặt lại được xếp hàng gửi, và mã ghi nhớ đăng nhập chưa bị đổi.
- **AC2.** Cho email không có tài khoản, khi yêu cầu, thì không thư nào được gửi và trang báo lỗi; lần yêu cầu thứ 4 trong một phút thì trả 429.
- **AC3.** Cho hai lần yêu cầu liên tiếp, khi mở link thứ nhất, thì trả 404; link thứ hai mở được.
- **AC4.** Cho link đã quá 61 phút, khi mở hoặc gửi form, thì trả 404 hoặc chuyển về /quen-mat-khau và mật khẩu cũ vẫn dùng được.
- **AC5.** Cho link hợp lệ, khi đặt mật khẩu mới đúng luật, thì mật khẩu mới được lưu, mã ghi nhớ đăng nhập được đổi mới và link đó không dùng lại được.
- **AC6.** Cho mật khẩu mới thiếu chữ hoa, số, ký tự đặc biệt, dưới 8 ký tự hoặc nhập lại không khớp, khi gửi, thì bị từ chối kèm thông báo tiếng Việt.

**Quy tắc nghiệp vụ:** BR-TK-02, BR-TK-07, BR-TK-08.

##### UC-A20. Cập nhật thông tin tài khoản và email

**Tác nhân:** Khách hàng. **Mô tả:** Khách sửa họ tên, số điện thoại, ảnh đại diện và đổi email đăng nhập.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Tài khoản của chính khách được cập nhật.

**Luồng chính:** (1) Khách mở `/thong-tin-tai-khoan`; (2) Khách sửa họ tên, số điện thoại, ảnh đại diện rồi lưu; (3) Hệ thống chỉ ghi vào tài khoản đang đăng nhập; (4) Khách đổi email; email mới trở về trạng thái chưa xác nhận.

**Ngoại lệ chính:** Chưa đăng nhập: chuyển tới `/dang-nhap`; Họ tên ngoài 5 đến 30 ký tự, ảnh trên 2 MB: báo lỗi; Email đã thuộc tài khoản khác: báo lỗi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách chưa đăng nhập, khi mở trang tài khoản, thì bị chuyển tới /dang-nhap; đã đăng nhập thì mở được các trang thông tin, mật khẩu, địa chỉ.
- **AC2.** Cho họ tên và số điện thoại hợp lệ, khi cập nhật, thì cả hai được lưu; trang tài khoản không in mật khẩu đã băm.
- **AC3.** Cho đường dẫn cập nhật mang mã tài khoản của khách khác, khi cập nhật, thì chỉ tài khoản đang đăng nhập bị đổi.
- **AC4.** Cho họ tên 3 hoặc 31 ký tự, hoặc số điện thoại 912345678, khi cập nhật, thì bị từ chối kèm thông báo tiếng Việt; ảnh PDF, GIF hoặc trên 2 MB cũng bị từ chối.
- **AC5.** Cho email mới hợp lệ, khi đổi email, thì email mới được lưu ở trạng thái chưa xác nhận và chỉ tài khoản đang đăng nhập bị đổi.
- **AC6.** Cho email mới sai định dạng hoặc đã tồn tại, khi đổi, thì bị từ chối; email mới không phải Gmail thì được nhận.

**Quy tắc nghiệp vụ:** BR-TK-01, BR-TK-03, BR-TK-10, BR-TK-11.

##### UC-A21. Đổi mật khẩu từ trang tài khoản

**Tác nhân:** Khách hàng; Máy chủ thư. **Mô tả:** Khách đang đăng nhập đổi mật khẩu sau khi xác nhận qua link gửi tới email.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Mật khẩu mới được lưu.

**Luồng chính:** (1) Khách mở `/cap-nhat-mat-khau`, bấm gửi thư xác nhận; (2) Hệ thống gửi thư kèm link đổi mật khẩu tới email của khách; (3) Khách mở link, nhập mật khẩu mới; (4) Hệ thống lưu mật khẩu mới, báo "Thay đổi mật khẩu thành công !".

**Ngoại lệ chính:** Token sai hoặc của người khác: trả 404; Mật khẩu mới sai luật: báo lỗi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách đã đăng nhập, khi yêu cầu đổi mật khẩu, thì một thư mang email và link đổi mật khẩu được gửi tới chính khách; chưa đăng nhập thì không yêu cầu được.
- **AC2.** Cho link hợp lệ, khi mở lúc đang đăng nhập, thì form đổi mật khẩu hiện kèm mã xác thực của link; mở khi chưa đăng nhập thì bị chuyển tới trang đăng nhập.
- **AC3.** Cho mã xác thực sai hoặc thuộc khách khác, khi mở link, thì trả 404.
- **AC4.** Cho mã xác thực đúng và mật khẩu mới đúng luật, khi gửi, thì mật khẩu mới được lưu, link không dùng lại được và mã ghi nhớ đăng nhập được đổi mới.
- **AC5.** Cho form không có mã xác thực hợp lệ hoặc mật khẩu mới sai luật, khi gửi, thì bị từ chối và mật khẩu cũ giữ nguyên.

**Quy tắc nghiệp vụ:** BR-TK-02, BR-TK-07, BR-TK-08.

##### UC-A22. Quản lý địa chỉ giao hàng

**Tác nhân:** Khách hàng; GHN. **Mô tả:** Khách thêm, sửa, xoá địa chỉ nhận hàng và chọn một địa chỉ làm mặc định.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Khách có nhiều nhất một địa chỉ mặc định.

**Luồng chính:** (1) Khách mở `/dia-chi-giao-hang`; (2) Khách chọn tỉnh, huyện, xã từ GHN, điền thông tin người nhận; (3) Hệ thống hỏi GHN phí tham khảo, lưu địa chỉ; nếu khách chưa có địa chỉ mặc định thì địa chỉ này thành mặc định; (4) Khách sửa, xoá hoặc đặt địa chỉ khác làm mặc định.

**Ngoại lệ chính:** Dữ liệu sai: báo lỗi từng trường; GHN lỗi: phí tham khảo bằng 0; Địa chỉ của khách khác: báo "Không tồn tại địa chỉ này!".

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách chưa có địa chỉ, khi thêm địa chỉ đầu tiên, thì địa chỉ đó thành mặc định và có phí tham khảo; khách đã có địa chỉ mặc định thì địa chỉ mới không mặc định.
- **AC2.** Cho form thiếu trường, email sai định dạng, họ tên trên 30 ký tự, hoặc số điện thoại có chữ hay ngoài 10 đến 11 chữ số, khi thêm, thì bị từ chối bằng tiếng Việt; email không phải Gmail vẫn lưu được.
- **AC3.** Cho địa chỉ của chính khách, khi sửa, thì dữ liệu mới được lưu và phí tham khảo được tính lại; form sửa thiếu thông tin thì địa chỉ giữ nguyên.
- **AC4.** Cho hai địa chỉ, khi đặt địa chỉ thứ hai làm mặc định ở trang tài khoản (kể cả khi form gửi kèm cờ không mặc định) hoặc ở trang thanh toán, thì chỉ địa chỉ thứ hai là mặc định.
- **AC5.** Cho địa chỉ của khách khác hoặc mã địa chỉ gửi dạng mảng, khi sửa, xoá hay chọn, thì hệ thống báo "Không tồn tại địa chỉ này!" và địa chỉ đó không đổi.
- **AC6.** Cho khách chưa đăng nhập, khi thêm, sửa, xoá, chọn hoặc đặt mặc định một địa chỉ, thì bị chuyển tới /dang-nhap và địa chỉ không đổi.

**Quy tắc nghiệp vụ:** BR-TK-12 đến BR-TK-15.

#### A.7. Quyền riêng tư

##### UC-A23. Chọn cách thu thập thông tin truy cập

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khách chọn cho hay không cho ghi lại hành vi duyệt web để gợi ý và thống kê.

**Tiền điều kiện:** Khách chưa chọn, hoặc chọn theo nội dung cũ. **Hậu điều kiện:** Lựa chọn được lưu làm bằng chứng, nhớ trong 1 năm.

**Luồng chính:** (1) Thông báo hiện với ba nút "Chỉ dùng cookie cần thiết", "Đồng ý", "Tuỳ chọn"; (2) Hệ thống lưu lựa chọn kèm phiên bản nội dung, tài khoản (nếu đã đăng nhập) và IP; (3) Đồng ý thì từ lần sau hệ thống ghi sự kiện duyệt web; (4) Khách đổi lựa chọn ở chân trang bất cứ lúc nào.

**Ngoại lệ chính:** Chưa chọn: không ghi sự kiện nào; Không đồng ý: cookie nhận diện bị xoá; Lựa chọn không hợp lệ: từ chối, không lưu.

**Tiêu chí chấp nhận:**

- **AC1.** Cho một trang cửa hàng bất kỳ, khi mở, thì có sẵn khối thông báo ẩn ghi tên cookie và phiên bản, form lưu lựa chọn, nút "Chỉ dùng cookie cần thiết", link Chính sách bảo mật; chân trang có link "Cài đặt thu thập thông tin".
- **AC2.** Cho khách chưa chọn, khi mở trang, thì không có cookie định danh khách truy cập và không ghi sự kiện nào; cookie định danh cũ bị xoá; đồng ý theo phiên bản nội dung cũ vẫn coi như chưa chọn.
- **AC3.** Cho khách bấm "Đồng ý", khi gửi, thì nhận 204, cookie lựa chọn là 1.1, không HttpOnly, sống 1 năm, và có một bản ghi đồng ý thu thập kèm phiên bản hiện tại, IP, trình duyệt; từ đó lượt xem trang được ghi.
- **AC4.** Cho khách đã đồng ý, khi chọn "Chỉ dùng cookie cần thiết", thì cookie lựa chọn thành 1.0, cookie định danh bị xoá, bản ghi mới ghi từ chối thu thập, và các trang sau không ghi sự kiện.
- **AC5.** Cho lựa chọn "Tuỳ chọn", khi lưu với công tắc bật rồi tắt, thì cookie lần lượt là 1.1 và 1.0 với hai bản ghi bằng chứng tương ứng; khách đã đăng nhập thì bản ghi gắn với tài khoản.
- **AC6.** Cho lựa chọn hoặc giá trị công tắc không hợp lệ, khi gửi, thì nhận 422 và không có bản ghi nào; gửi form không qua script thì quay lại trang đang xem và vẫn nhận cookie.

**Quy tắc nghiệp vụ:** BR-TK-18, BR-TK-19, BR-PT-01.

### 3.2. Đơn hàng, thanh toán, giao hàng, trả hàng

Phần này đặc tả vòng đời đơn hàng từ lúc khách đặt tới lúc đơn kết thúc: thanh toán (COD, VNPay, MoMo, ví SPay), giao qua GHN hoặc shipper của shop, chuyển hoàn, thất lạc, trả hàng và hoàn tiền. Nạp, rút và đối soát ví nằm ở phần C.

**Tác nhân:**

- Khách hàng: người dùng đã đăng nhập.
- Nhân viên cửa hàng: tài khoản quản trị có quyền Quản trị Đơn hàng.
- Cổng thanh toán: VNPay và MoMo.
- GHN: Giao Hàng Nhanh, kết nối qua API và webhook.
- Thời gian: bộ lập lịch của hệ thống.

**Trạng thái đơn:**

| Trạng thái | Ý nghĩa |
|---|---|
| Chờ xác nhận (`new`) | Đơn vừa đặt, cửa hàng chưa nhận. |
| Khách xin huỷ (`cancel_requested`) | Khách xin huỷ đơn đã xác nhận, chờ cửa hàng quyết định. |
| Đã xác nhận (`confirmed`) | Cửa hàng đã nhận đơn, hàng còn trong kho. |
| Chờ lấy hàng (`ready_to_ship`) | Đã có vận đơn GHN, chờ shipper tới lấy. |
| Đang giao (`delivering`) | Hàng đã rời kho. |
| Đã giao (`delivered`) | Đã giao, chờ khách xác nhận. |
| Thành công (`completed`) | Khách xác nhận hoặc hệ thống tự hoàn tất; doanh thu được ghi. |
| Đang hoàn về (`returning`) | GHN chuyển hoàn, hoặc yêu cầu trả hàng đã được duyệt. |
| Hoàn về kho (`returned`) | Toàn bộ hàng đã về kho. |
| Hoàn một phần (`partially_returned`) | Khách trả một phần, phần còn lại khách giữ. |
| Đã huỷ (`cancelled`) | Đơn bị huỷ. |

Trạng thái cuối: Thành công, Hoàn về kho, Hoàn một phần, Đã huỷ. Trạng thái thanh toán và trạng thái chi tiết của GHN (22 mã) được theo dõi riêng.

##### UC-B01. Đặt hàng

**Tác nhân:** Khách hàng; GHN. **Mô tả:** Khách chuyển giỏ hàng thành đơn, với phí vận chuyển do GHN báo theo địa chỉ và cân nặng.

**Tiền điều kiện:** Khách đã đăng nhập, giỏ không rỗng, địa chỉ mặc định có đủ quận và phường. **Hậu điều kiện:** Có đơn Chờ xác nhận; kho và lượt mã giảm giá đã bị trừ; giỏ được xoá.

**Luồng chính:** (1) Trang thanh toán kiểm tra giỏ, hiện phí GHN (theo tổng cân nặng, tối thiểu 100 g) và ngày giao dự kiến; (2) Khách chọn phương thức thanh toán, ghi chú (tối đa 1000 ký tự) và đặt hàng; (3) Hệ thống tự tính lại mọi số tiền và mã đơn, bỏ qua giá trị gửi từ trình duyệt; (4) Trong một giao dịch, hệ thống ghi đơn, trừ kho, lưu giá bán, giá vốn và trừ lượt mã; (5) COD: gửi email xác nhận. VNPay, MoMo sang UC-B02; SPay sang UC-B04.

**Ngoại lệ chính:** Sản phẩm bị ẩn hoặc thiếu tồn, hoặc GHN không báo được phí: không tạo đơn; Một dòng hết hàng lúc trừ kho: huỷ toàn bộ giao dịch; Mã giảm giá không còn hợp lệ: đơn vẫn tạo nhưng không giảm.

**Tiêu chí chấp nhận:**

- **AC1.** Cho yêu cầu đặt hàng gửi kèm tổng tiền 1000, phí ship 0, giảm giá 5000000 và mã đơn tự đặt, khi đơn được tạo, thì máy chủ tự tính tổng tiền, phí ship, giảm giá và tự sinh mã đơn.
- **AC2.** Cho giỏ 3 đôi mỗi đôi 1200 g, khi báo phí, thì cân nặng gửi GHN là 3600 g và phí là số GHN trả về.
- **AC3.** Cho giỏ chỉ có món nặng 40 g, khi báo phí, thì cân nặng gửi GHN là 100 g.
- **AC4.** Cho GHN không trả lời khi báo phí, khi khách đặt hàng, thì không có đơn nào được ghi.
- **AC5.** Cho giỏ có dòng thứ hai vượt tồn kho, khi đặt hàng, thì không có đơn hay chi tiết đơn nào được ghi; tồn kho dòng đầu và lượt dùng mã giảm giá giữ nguyên.
- **AC6.** Cho mã giảm giá đã quá ngày kết thúc, khi đặt hàng, thì đơn có giảm giá bằng 0 và không gắn mã giảm giá.

**Quy tắc nghiệp vụ:** BR-DH-01 đến BR-DH-07, BR-GH-01 đến BR-GH-03, BR-TT-19.

##### UC-B02. Thanh toán trực tuyến qua VNPay hoặc MoMo

**Tác nhân:** Khách hàng; Cổng thanh toán. **Mô tả:** Khách sang cổng VNPay hoặc MoMo trả tiền cho đơn vừa đặt; đơn giữ hàng tới hạn thanh toán.

**Tiền điều kiện:** Đơn VNPay hoặc MoMo, chưa trả, Chờ xác nhận, chưa quá hạn. **Hậu điều kiện:** Có một lượt thanh toán đang chờ; khách ở trang cổng; đơn vẫn chưa trả.

**Luồng chính:** (1) Hạn thanh toán bằng lúc đặt cộng thời gian giữ hàng trong Cấu hình (mặc định 30 phút); (2) Hệ thống tạo lượt thanh toán mới với mã giao dịch riêng và số tiền bằng tổng đơn; (3) VNPay: liên kết có chữ ký, hết hạn đúng hạn của đơn. MoMo: hệ thống gọi API lấy liên kết; (4) Khách sang cổng; kết quả về theo UC-B03.

**Ngoại lệ chính:** Đơn đã trả, đã huỷ hoặc quá hạn: "Đơn hàng này không còn chờ thanh toán."; Cổng lỗi kết nối: lượt thanh toán thất bại, đơn giữ nguyên, khách được mời thử lại.

Đơn trực tuyến chưa trả không tính là đơn mới ở trang quản trị.

**Tiêu chí chấp nhận:**

- **AC1.** Cho thời gian giữ hàng đặt 45 phút trong Cấu hình, khi khách đặt đơn VNPay, thì hạn thanh toán của đơn bằng thời điểm đặt cộng 45 phút.
- **AC2.** Cho đơn VNPay chưa trả, khi hệ thống mở phiên thanh toán, thì thời điểm hết hạn gửi sang VNPay bằng hạn thanh toán của đơn theo giờ Việt Nam.
- **AC3.** Cho một đơn mở phiên thanh toán hai lần, khi so hai mã giao dịch gửi cổng, thì hai mã khác nhau, cùng bắt đầu bằng mã đơn nối chữ T và chỉ gồm chữ và số.
- **AC4.** Cho MoMo trả mã kết quả 99, khi mở phiên thanh toán, thì khách về trang đơn, đơn vẫn Chờ xác nhận và lượt thanh toán ghi thất bại.
- **AC5.** Cho hai đơn VNPay và MoMo chưa trả, khi đếm đơn mới cho trang quản trị, thì không đơn nào được tính; đơn VNPay đã trả thì được tính.

**Quy tắc nghiệp vụ:** BR-TT-01 đến BR-TT-03, BR-DH-23.

##### UC-B03. Nhận kết quả thanh toán từ cổng (return URL và IPN)

**Tác nhân:** Cổng thanh toán; Khách hàng. **Mô tả:** Hệ thống nhận kết quả qua return URL và IPN, xác minh chữ ký, ghi đơn đã trả đúng một lần.

**Tiền điều kiện:** Đã có lượt thanh toán ở UC-B02 (hoặc đơn cũ gửi chính mã đơn sang cổng). **Hậu điều kiện:** Khi thành công: đơn đã trả, lượt thanh toán thành công, email xác nhận gửi một lần.

**Luồng chính:** (1) Cổng đưa khách về trang kết quả, hoặc gọi IPN; (2) Hệ thống nhận ra cổng và xác minh chữ ký; (3) Thành công: hệ thống khoá lượt và đơn, so số tiền, ghi đơn đã trả. Huỷ, thất bại: lượt bị đánh dấu thất bại; (4) Chỉ lần xử lý ghi đơn đã trả mới gửi email; khách tới trang đặt hàng thành công.

**Ngoại lệ chính:** Sai chữ ký hoặc lệch số tiền: không đụng vào đơn; IPN nhận 400; Khách huỷ ở cổng: đơn vẫn giữ hàng tới hạn; Cổng báo lại giao dịch đã xử lý: không ghi thêm; Đơn đã trả cách khác, đã huỷ hoặc đã giao cho bên thu tiền: khoản tiền vào SPay.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn gửi chính mã đơn sang VNPay và kết quả trả về có chữ ký đúng, mã 00, đúng số tiền, khi khách quay về, thì đơn được ghi đã trả kèm thời điểm trả và khách tới trang thành công.
- **AC2.** Cho đơn gửi chính mã đơn sang VNPay và kết quả trả về đã ký nhưng bị sửa số tiền, khi khách quay về, thì khách tới trang thất bại và đơn vẫn chưa trả.
- **AC3.** Cho đơn gửi chính mã đơn sang cổng và kết quả ký đúng nhưng số tiền bằng 1/10 tổng đơn, khi xử lý, thì kết quả bị từ chối và đơn vẫn chưa trả.
- **AC4.** Cho đơn gửi chính mã đơn sang cổng và cùng một giao dịch được báo qua return URL rồi qua IPN, khi xử lý cả hai, thì chỉ một email xác nhận đơn được gửi.
- **AC5.** Cho đơn gửi chính mã đơn sang VNPay và khách bấm huỷ ở cổng (mã 24), khi quay về, thì khách tới trang đơn, đơn vẫn Chờ xác nhận và tồn kho vẫn bị giữ.
- **AC6.** Cho IPN MoMo có chữ ký sai, khi gửi tới /ipn-thanh-toan, thì nhận HTTP 400 và đơn vẫn chưa trả.
- **AC7.** Cho khách thanh toán lại và VNPay báo đã trả đúng tổng đơn cho lượt mới, khi khách quay về, thì khách tới trang thành công, đơn và lượt thanh toán ghi đã trả, email xác nhận đơn được xếp hàng gửi.

**Quy tắc nghiệp vụ:** BR-TT-04 đến BR-TT-10, BR-TT-18, BR-TT-19.

##### UC-B04. Thanh toán đơn bằng ví SPay

**Tác nhân:** Khách hàng. **Mô tả:** Khách trả toàn bộ tiền đơn từ số dư ví SPay ngay khi đặt hàng.

**Tiền điều kiện:** Như UC-B01; khách chọn SPay. **Hậu điều kiện:** Ví bị trừ đúng tổng đơn; đơn đã trả lúc đặt; email xác nhận đã gửi.

**Luồng chính:** (1) Trang thanh toán hiện số dư SPay; (2) Khách chọn SPay và đặt hàng; (3) Trong cùng giao dịch tạo đơn, hệ thống trừ ví đúng tổng đơn; (4) Hệ thống ghi đơn đã trả, gửi email và chuyển tới trang thành công; trang quản trị ghi phương thức "Thanh toán bằng SPay".

**Ngoại lệ chính:** Số dư không đủ: không có đơn, không trừ kho, báo "Số dư ví không đủ: cần <X> đ, hiện có <Y> đ."; Chữ ký số dư ví không khớp: xử lý theo phần C; Đơn SPay bị huỷ nhiều lần: chỉ hoàn tiền một lần.

**Tiêu chí chấp nhận:**

- **AC1.** Cho ví có 1.000.000 đ, khi đặt đơn SPay, thì đơn được ghi đã trả và số dư giảm đúng tổng đơn.
- **AC2.** Cho ví có 10.000 đ và đơn 500.000 đ, khi đặt đơn SPay, thì hệ thống báo số dư không đủ, không có đơn nào được tạo, tồn kho và số dư giữ nguyên.
- **AC3.** Cho ví có 1.234.000 đ, khi mở trang thanh toán, thì trang hiển thị số dư đó.
- **AC4.** Cho đơn đã trả bằng SPay bị huỷ hai lần liên tiếp, khi xem ví, thì tiền chỉ được hoàn một lần.
- **AC5.** Cho đơn trả bằng SPay, khi nhân viên mở chi tiết đơn, thì phương thức hiện đúng tên "Thanh toán bằng SPay".

**Quy tắc nghiệp vụ:** BR-TT-13, BR-TT-16, BR-TT-17, BR-DH-04.

##### UC-B05. Thanh toán lại, đổi phương thức thanh toán

**Tác nhân:** Khách hàng; Cổng thanh toán. **Mô tả:** Khách trả lại đơn VNPay, MoMo chưa trả, hoặc chuyển đơn chưa trả sang phương thức khác.

**Tiền điều kiện:** Khách là chủ đơn; đơn còn trả được hoặc còn đổi được phương thức. **Hậu điều kiện:** Có lượt thanh toán mới, hoặc đơn mang phương thức mới (SPay thì đã trả).

**Luồng chính:** (1) Trang đơn hiện "Chưa thanh toán · hạn <giờ>" cùng nút "Thanh toán ngay" và "Đổi phương thức thanh toán"; (2) Thanh toán lại: tạo lượt mới như UC-B02; (3) Đổi phương thức: hệ thống ghi phương thức mới, điều chỉnh hạn và đóng các lượt cũ còn chờ; (4) Sang COD hoặc SPay: bỏ hạn, gửi email; SPay trừ ví ngay. Sang cổng: hạn tính từ lúc đổi.

**Ngoại lệ chính:** Đơn quá hạn: không trả lại được; Đơn đã trả hoặc đã được cửa hàng xác nhận: "Đơn hàng này không còn đổi được phương thức thanh toán."; Số dư SPay không đủ: không đổi gì; Lượt cũ trả tiền sau khi đơn đã trả: khoản đó vào SPay.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn VNPay đã quá hạn 31 phút với hạn mặc định 30 phút, khi khách bấm thanh toán lại, thì khách về trang đơn và không lượt thanh toán nào được tạo.
- **AC2.** Cho khách huỷ ở VNPay, khi quay về rồi thanh toán lại, thì đơn vẫn Chờ xác nhận, lượt cũ ghi thất bại và lượt mới có mã khác.
- **AC3.** Cho đơn VNPay chưa trả, khi đổi sang COD, thì phương thức là COD, đơn không còn hạn thanh toán, email xác nhận được gửi và đơn không bị huỷ sau 2 giờ.
- **AC4.** Cho ví chỉ có 1.000 đ, khi đổi đơn VNPay sang SPay, thì nhận thông báo "Số dư SPay không đủ để thanh toán đơn này.", phương thức và số dư giữ nguyên.
- **AC5.** Cho đơn COD đã được cửa hàng xác nhận, khi khách đổi sang VNPay, thì phương thức vẫn là COD.
- **AC6.** Cho hai lượt thanh toán của một đơn đều trả tiền thành công, khi lượt thứ hai về, thì đơn chỉ tính trả một lần, số dư SPay bằng tổng đơn và lượt thứ hai ghi đã hoàn tiền.
- **AC7.** Cho đơn VNPay có một lượt thanh toán đang chờ, khi khách đổi sang COD, thì lượt đó chuyển thành thất bại.

**Quy tắc nghiệp vụ:** BR-TT-02, BR-TT-09, BR-TT-11 đến BR-TT-13, BR-TT-19.

##### UC-B06. Tự huỷ đơn quá hạn thanh toán

**Tác nhân:** Thời gian. **Mô tả:** Hệ thống huỷ đơn VNPay, MoMo không được trả trước hạn và trả lại hàng, lượt mã giảm giá đã giữ.

**Tiền điều kiện:** Bộ lập lịch đang chạy. **Hậu điều kiện:** Đơn quá hạn ở Đã huỷ với ghi chú "Quá hạn thanh toán"; kho và lượt mã được trả.

**Luồng chính:** (1) Mỗi phút, hệ thống tìm đơn trực tuyến chưa trả, Chờ xác nhận, đã quá hạn; (2) Với mỗi đơn, hệ thống trả kho, trả một lượt mã, chuyển Đã huỷ; (3) Mọi lượt thanh toán còn chờ quá thời gian giữ hàng bị đóng, vì liên kết đã hết hạn; (4) Lệnh in số đơn đã huỷ.

**Ngoại lệ chính:** Đơn vừa được trả hoặc huỷ: bỏ qua, không trả kho lần hai; Tiền về sau khi đơn đã huỷ: đơn vẫn huỷ, tiền vào SPay; Thời gian giữ hàng ngoài giới hạn (như 4 hoặc 1441 phút): bị từ chối, giữ 30 phút.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn VNPay 2 đôi dùng mã giảm giá rồi quá hạn, khi chạy huỷ quá hạn, thì đơn Đã huỷ, tồn kho về 10 và mã giảm giá có lại số lượng 5, số lượt đã dùng 0.
- **AC2.** Cho một đơn quá hạn, khi huỷ quá hạn chạy hai lần, thì tồn kho chỉ được trả một lần.
- **AC3.** Cho đơn COD được đổi sang VNPay sau 2 giờ, khi chạy lệnh huỷ đơn quá hạn ngay sau đó, thì đơn vẫn Chờ xác nhận vì hạn mới tính từ lúc đổi.
- **AC4.** Cho đơn VNPay quá hạn có lượt thanh toán đang chờ, khi chạy lệnh huỷ đơn quá hạn, thì mọi lượt thanh toán của đơn đều thất bại.
- **AC5.** Cho khách tự huỷ đơn khi lượt thanh toán còn chờ, khi link hết hạn và lệnh huỷ quá hạn chạy, thì lượt đó chuyển thành thất bại.
- **AC6.** Cho đơn đã bị huỷ vì quá hạn, khi tiền của lượt thanh toán về sau đó, thì đơn vẫn Đã huỷ và số dư SPay bằng tổng đơn.
- **AC7.** Cho lịch chạy của ứng dụng, khi liệt kê các lệnh, thì có lệnh huỷ đơn quá hạn thanh toán và không còn lệnh xoá đơn cũ.
- **AC8.** Cho nhân viên nhập thời gian giữ hàng 4 phút hoặc 1441 phút, khi lưu Cấu hình, thì báo lỗi ở ô thời gian giữ hàng và giá trị vẫn là mặc định 30.

**Quy tắc nghiệp vụ:** BR-TT-01, BR-TT-15, BR-TT-17, BR-DH-20, BR-DH-21.

##### UC-B07. Huỷ đơn, xin huỷ đơn

**Tác nhân:** Khách hàng. **Mô tả:** Khách tự huỷ đơn chưa xác nhận, hoặc xin huỷ đơn đã xác nhận nhưng chưa rời kho.

**Tiền điều kiện:** Khách là chủ đơn; đơn Chờ xác nhận, Đã xác nhận hoặc Chờ lấy hàng. **Hậu điều kiện:** Đơn chưa xác nhận bị huỷ, trả kho, hoàn tiền vào SPay; đơn đã xác nhận sang Khách xin huỷ.

**Luồng chính:** (1) Khách bấm "Hủy đơn / Hoàn tiền" và nhập lý do; (2) Đơn Chờ xác nhận: hệ thống huỷ ngay, trả kho và lượt mã; (3) Đơn đã trả tiền: tiền hoàn ngay vào SPay; (4) Đơn Đã xác nhận hoặc Chờ lấy hàng: hệ thống lưu lý do, chuyển Khách xin huỷ, chờ UC-B08.

**Ngoại lệ chính:** Đơn không thuộc khách: không thay đổi gì; Đơn đã huỷ trước đó: báo đã huỷ; Đơn đã rời kho: "Đơn hàng đã rời kho, không hủy được nữa. Bạn có thể từ chối nhận hàng khi shipper giao.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn mới một đôi, khi khách huỷ, thì đơn Đã huỷ và tồn kho về số ban đầu.
- **AC2.** Cho đơn Đã xác nhận, khi khách huỷ với lý do "Đặt nhầm size", thì đơn chuyển sang Khách xin huỷ, lưu lý do đó và tồn kho vẫn bị giữ.
- **AC3.** Cho đơn GHN đã lấy hàng (Đang giao), khi khách xin huỷ, thì đơn vẫn Đang giao.
- **AC4.** Cho đơn mới đã trả qua VNPay hoặc MoMo, khi khách huỷ, thì số dư SPay bằng tổng đơn và đơn không bị đánh dấu cần hoàn tiền.
- **AC5.** Cho một khách khác đăng nhập, khi gửi huỷ đơn không phải của mình, thì đơn vẫn Chờ xác nhận và tồn kho không đổi.
- **AC6.** Cho khách xin huỷ đơn Đã xác nhận, khi xem lịch sử trạng thái, thì dòng Khách xin huỷ ghi người thực hiện là khách, kèm tài khoản khách và ghi chú là lý do.

**Quy tắc nghiệp vụ:** BR-DH-08, BR-DH-10, BR-DH-11, BR-DH-20, BR-DH-21, BR-DH-25, BR-TT-17.

##### UC-B08. Duyệt yêu cầu huỷ đơn

**Tác nhân:** Nhân viên cửa hàng; GHN. **Mô tả:** Nhân viên chấp nhận hoặc từ chối yêu cầu huỷ của khách.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; đơn ở Khách xin huỷ. **Hậu điều kiện:** Duyệt: đơn huỷ, vận đơn huỷ, kho và tiền được trả. Từ chối: đơn về trạng thái trước đó kèm lý do.

**Luồng chính:** (1) Trang chi tiết đơn hiện lý do khách xin huỷ; (2) Duyệt: hệ thống huỷ vận đơn GHN (nếu có), huỷ đơn, trả kho, lượt mã và hoàn tiền vào SPay; (3) Từ chối: nhân viên nhập lý do (bắt buộc, tối đa 255 ký tự); (4) Đơn về Chờ lấy hàng nếu còn vận đơn, ngược lại về Đã xác nhận.

**Ngoại lệ chính:** Đơn không có yêu cầu huỷ đang chờ: báo lỗi; GHN từ chối huỷ vận đơn: đơn giữ Khách xin huỷ; GHN lấy hàng trước khi nhân viên quyết định: đơn đi theo GHN, yêu cầu tự bị từ chối (UC-B13).

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn Khách xin huỷ chưa có vận đơn, khi nhân viên duyệt, thì đơn Đã huỷ và tồn kho về số ban đầu.
- **AC2.** Cho đơn Khách xin huỷ đã có vận đơn, khi nhân viên duyệt, thì đơn Đã huỷ, mã vận đơn bị xoá khỏi đơn và GHN nhận lệnh huỷ đúng mã đó.
- **AC3.** Cho đơn Khách xin huỷ còn vận đơn, khi nhân viên từ chối có lý do, thì đơn về Chờ lấy hàng.
- **AC4.** Cho đơn Khách xin huỷ chưa có vận đơn, khi nhân viên từ chối có lý do, thì đơn về Đã xác nhận.
- **AC5.** Cho nhân viên từ chối với lý do rỗng, khi gửi, thì báo lỗi ở ô lý do từ chối và đơn vẫn Khách xin huỷ.
- **AC6.** Cho đơn Khách xin huỷ có vận đơn, khi GHN báo đã lấy hàng, thì đơn chuyển Đang giao và lý do huỷ chứa "đã lấy hàng".

**Quy tắc nghiệp vụ:** BR-DH-12 đến BR-DH-14, BR-DH-20, BR-DH-21, BR-TT-17, BR-GH-06.

##### UC-B09. Xác nhận đơn hàng

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Nhân viên nhận đơn mới để chuẩn bị giao.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; đơn Chờ xác nhận. **Hậu điều kiện:** Đơn Đã xác nhận; khách không còn đổi được phương thức thanh toán.

**Luồng chính:** (1) Danh sách đơn chỉ gồm đơn COD và đơn trực tuyến đã trả, chia tab theo nhóm trạng thái; (2) Chi tiết đơn hiện tiền hàng, phí ship, mã giảm giá, tổng và trạng thái thanh toán (COD chưa thu: "Thu khi giao hàng"); (3) Nhân viên ghi chú (không bắt buộc) và bấm xác nhận; (4) Đơn chuyển Đã xác nhận; thời điểm thanh toán giữ nguyên.

**Ngoại lệ chính:** Mã đơn sai: "Đơn hàng không tồn tại"; Đơn không còn Chờ xác nhận: "Chỉ đơn hàng mới mới cần xác nhận!"; Không có quyền Quản trị Đơn hàng: bị chặn (403).

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn COD mới, khi nhân viên xác nhận đơn, thì đơn Đã xác nhận và lịch sử ghi người thực hiện là quản trị. *(kiểm chứng bằng tay)*
- **AC2.** Cho đơn đã ở Đã xác nhận, khi nhân viên xác nhận lần nữa, thì nhận "Chỉ đơn hàng mới mới cần xác nhận!" và trạng thái không đổi. *(kiểm chứng bằng tay)*
- **AC3.** Cho đơn COD chưa thu tiền, khi nhân viên mở chi tiết, thì trạng thái thanh toán là "Thu khi giao hàng".
- **AC4.** Cho đơn có mã giảm giá, khi nhân viên mở chi tiết, thì trang hiện tiền hàng, phí ship, mã giảm và tổng.
- **AC5.** Cho tài khoản quản trị không có quyền Quản trị Đơn hàng, khi mở danh sách đơn, thì nhận 403.
- **AC6.** Cho đơn VNPay đã trả lúc 20:07 ngày 24/09/2026, khi nhân viên xác nhận vào ngày hôm sau, thì đơn được nhận và thời điểm thanh toán vẫn là 20:07 ngày 24/09/2026.
- **AC7.** Cho đơn COD chưa thu tiền, khi nhân viên xác nhận, thì đơn được nhận, thời điểm thanh toán vẫn trống và trạng thái thanh toán là "Thu khi giao hàng".

**Quy tắc nghiệp vụ:** BR-DH-09, BR-DH-08, BR-DH-23, BR-DH-26, BR-TT-11.

##### UC-B10. Huỷ đơn từ phía cửa hàng

**Tác nhân:** Nhân viên cửa hàng; GHN. **Mô tả:** Nhân viên huỷ đơn còn trong kho (hết hàng, không liên lạc được khách) kèm lý do cho khách xem.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; đơn Chờ xác nhận, Đã xác nhận hoặc Chờ lấy hàng. **Hậu điều kiện:** Đơn Đã huỷ kèm lý do; vận đơn huỷ; kho, lượt mã và tiền đã trả được hoàn.

**Luồng chính:** (1) Nhân viên nhập lý do huỷ (bắt buộc, tối đa 255 ký tự); (2) Nếu có vận đơn, hệ thống huỷ vận đơn GHN trước; (3) Hệ thống huỷ đơn, trả kho, lượt mã và hoàn tiền vào SPay; (4) Khách thấy lý do huỷ trên trang đơn.

**Ngoại lệ chính:** Đơn đã rời kho: "Chỉ huỷ được đơn còn ở kho, chưa giao cho đơn vị vận chuyển!"; Bỏ trống lý do: "Nhập lý do huỷ để khách biết."; GHN từ chối huỷ vận đơn: đơn không bị huỷ.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn mới, khi nhân viên huỷ với lý do "Hết size 42 trong kho", thì đơn Đã huỷ, lý do được lưu, tồn kho về số ban đầu và lịch sử ghi người thực hiện là quản trị.
- **AC2.** Cho đơn đã trả bằng SPay, khi nhân viên huỷ, thì số dư SPay tăng đúng tổng đơn.
- **AC3.** Cho đơn đã có vận đơn GHN, khi nhân viên huỷ, thì đơn Đã huỷ và GHN nhận lệnh huỷ vận đơn đó.
- **AC4.** Cho đơn GHN đã lấy hàng (Đang giao), khi nhân viên huỷ, thì đơn vẫn Đang giao và tồn kho không đổi.
- **AC5.** Cho lý do rỗng, khi nhân viên huỷ, thì báo lỗi ở ô lý do huỷ và đơn vẫn Chờ xác nhận.
- **AC6.** Cho đơn bị cửa hàng huỷ, khi khách mở trang đơn, thì thấy lý do huỷ.

**Quy tắc nghiệp vụ:** BR-DH-10, BR-DH-15, BR-DH-20, BR-DH-21, BR-TT-17, BR-GH-06.

##### UC-B11. Tạo, huỷ vận đơn GHN

**Tác nhân:** Nhân viên cửa hàng; GHN. **Mô tả:** Nhân viên tạo vận đơn GHN, gắn mã vận đơn tạo trên trang GHN, hoặc huỷ vận đơn để giao lại.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; tạo, gắn mã khi đơn Đã xác nhận và chưa bàn giao thủ công. **Hậu điều kiện:** Tạo: đơn có mã vận đơn, ngày giao dự kiến, ở Chờ lấy hàng. Huỷ: mã bị gỡ, đơn về Đã xác nhận.

**Luồng chính:** (1) Nhân viên bấm "Tạo vận đơn GHN" (khi chức năng được bật); (2) Tiền thu hộ bằng tổng đơn nếu chưa trả, bằng 0 nếu đã trả; (3) Hệ thống lưu mã, ngày dự kiến và chuyển Chờ lấy hàng; (4) Gắn mã thủ công: trạng thái đổi theo webhook sau đó; (5) Huỷ: GHN huỷ, đơn về Đã xác nhận, tạo lại được.

**Ngoại lệ chính:** Đơn chưa xác nhận hoặc đã bàn giao thủ công: không gọi GHN; GHN không phản hồi trong 8 giây: "Không kết nối được GHN, vui lòng thử lại sau."; Mã gắn tay trùng đơn khác hoặc quá 50 ký tự: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn Đã xác nhận, khi tạo vận đơn, thì đơn nhận mã GHN trả về, ngày giao dự kiến theo GHN và chuyển sang Chờ lấy hàng.
- **AC2.** Cho đơn chưa trả, khi tạo vận đơn, thì tiền thu hộ bằng tổng đơn; với đơn đã trả thì tiền thu hộ bằng 0.
- **AC3.** Cho đơn ở trạng thái khác Đã xác nhận, khi nhân viên bấm tạo vận đơn, thì nhận "Chỉ đơn hàng đã xác nhận mới gắn được vận đơn!" và GHN không được gọi.
- **AC4.** Cho cấu hình tắt việc tạo vận đơn GHN, khi tạo vận đơn, thì hệ thống báo vận chuyển không khả dụng.
- **AC5.** Cho đơn vừa huỷ vận đơn, khi tạo lại với đơn vị vận chuyển giả lập, thì đơn nhận mã mới khác mã cũ, trạng thái vận chuyển để trống và có hai lần đặt vận đơn.
- **AC6.** Cho mã vận đơn đã gắn cho đơn khác, khi nhân viên gắn mã đó, thì bị từ chối vì trùng.
- **AC7.** Cho GHN quá thời gian chờ, khi nhân viên tạo hoặc huỷ vận đơn, thì nhận "Không kết nối được GHN, vui lòng thử lại sau." và đơn không đổi.

**Quy tắc nghiệp vụ:** BR-DH-16, BR-DH-17, BR-GH-04 đến BR-GH-08, BR-GH-19.

##### UC-B12. Shop tự giao đơn (không qua GHN)

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Nhân viên bàn giao đơn cho shipper của shop, báo đã giao, hoặc huỷ bàn giao khi bấm nhầm.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; đơn Đã xác nhận không dùng GHN, hoặc đơn tự giao đang giao. **Hậu điều kiện:** Đơn Đang giao, Đã giao (COD ghi đã thu tiền) hoặc về Đã xác nhận.

**Luồng chính:** (1) Nhân viên bấm bàn giao; đơn chuyển Đang giao; (2) Shipper giao xong, nhân viên bấm xác nhận đã giao; (3) Hệ thống ghi thời điểm giao, ghi đơn COD đã thu tiền, chuyển Đã giao; (4) Đơn tự hoàn tất (UC-B16) hoặc khách xác nhận (UC-B15).

**Ngoại lệ chính:** Đơn đi qua GHN: không bàn giao và không báo đã giao thủ công được; Đơn đã bàn giao thủ công: không tạo được vận đơn GHN; Huỷ bàn giao: đơn về Đã xác nhận; khách đã xác nhận thì không huỷ được.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn đã có vận đơn GHN, khi nhân viên bàn giao thủ công, thì đơn không được ghi là đã bàn giao.
- **AC2.** Cho đơn đã bàn giao thủ công, khi nhân viên bấm tạo vận đơn GHN, thì nhận thông báo từ chối và đơn không có mã vận đơn.
- **AC3.** Cho đơn tự giao đang ở Đang giao, khi nhân viên huỷ bàn giao, thì đơn không còn là đơn bàn giao thủ công và khách không xác nhận nhận hàng được.
- **AC4.** Cho đơn tự giao khách đã xác nhận nhận hàng (Thành công), khi nhân viên huỷ bàn giao, thì bị từ chối và đơn vẫn được ghi là đã bàn giao.
- **AC5.** Cho đơn tự giao đang ở Đang giao, khi nhân viên báo đã giao và qua số ngày tự hoàn tất, thì đơn chuyển Đã giao kèm thời điểm giao, rồi sang Thành công khi chạy lệnh tự hoàn tất.
- **AC6.** Cho đơn GHN đang ở Đang giao, khi nhân viên báo đã giao, thì đơn vẫn Đang giao.

**Quy tắc nghiệp vụ:** BR-DH-18, BR-DH-19, BR-GH-08, BR-TT-14.

##### UC-B13. Cập nhật trạng thái vận chuyển qua webhook GHN

**Tác nhân:** GHN. **Mô tả:** GHN báo mỗi lần kiện đổi trạng thái; hệ thống lưu hành trình và chuyển trạng thái đơn.

**Tiền điều kiện:** GHN gọi đúng URL webhook có token bí mật. **Hậu điều kiện:** Sự kiện được lưu một lần; đơn mang trạng thái GHN mới nhất và trạng thái đơn tương ứng.

**Luồng chính:** (1) GHN gửi mã vận đơn, mã đơn, trạng thái, thời điểm và bưu cục; (2) Hệ thống kiểm tra token, tìm vận đơn trả hàng (UC-B21) hoặc đơn khớp; (3) Hệ thống lưu sự kiện nếu chưa trùng; (4) Sự kiện mới nhất của vận đơn hiện tại thì cập nhật trạng thái đơn và báo trang quản trị đang mở.

**Ngoại lệ chính:** Token sai: 404, không ghi gì; Sự kiện cũ đến sau hoặc của vận đơn đã huỷ: chỉ lưu lịch sử; Giao không thành công: đơn giữ Đang giao. Đơn COD đã giao: ghi đã trả; Đơn đang xin huỷ mà GHN lấy hàng: yêu cầu huỷ tự bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho token trên URL sai, khi GHN gọi webhook, thì nhận 404 và không sự kiện vận chuyển nào được ghi.
- **AC2.** Cho đơn có mã vận đơn, khi GHN báo Chờ lấy hàng, thì có một sự kiện kèm bưu cục và trạng thái vận chuyển của đơn là Chờ lấy hàng.
- **AC3.** Cho cùng một callback được gửi ba lần, khi xử lý, thì chỉ có một sự kiện vận chuyển được ghi.
- **AC4.** Cho sự kiện Đang giao hàng lúc 08:00 ngày 18 rồi sự kiện Đã lấy hàng lúc 08:00 ngày 16 tới sau, khi xử lý, thì trạng thái vận chuyển vẫn là Đang giao hàng và có đủ hai sự kiện.
- **AC5.** Cho đơn Chờ lấy hàng, khi GHN báo Đã lấy hàng rồi Giao hàng không thành công, thì đơn ở Đang giao cả hai lần và trạng thái vận chuyển là Giao hàng không thành công.
- **AC6.** Cho đơn COD chưa trả, khi GHN báo giao thành công lúc 2026-09-20, thì đơn được ghi đã trả với thời điểm thanh toán ngày 2026-09-20.
- **AC7.** Cho đơn vừa huỷ vận đơn FAKE001, khi GHN báo muộn Chờ lấy hàng cho FAKE001, thì đơn vẫn Đã xác nhận, trạng thái vận chuyển vẫn là đã huỷ, nhưng sự kiện vẫn được ghi lại.
- **AC8.** Cho đơn đã huỷ FAKE001 rồi tạo FAKE002, khi GHN báo muộn lệnh huỷ cho FAKE001, thì đơn vẫn mang FAKE002 và ở Chờ lấy hàng.

**Quy tắc nghiệp vụ:** BR-GH-09 đến BR-GH-14, BR-DH-12, BR-DH-16, BR-DH-17, BR-DH-19, BR-TT-14.

##### UC-B14. Theo dõi đơn và hành trình

**Tác nhân:** Khách hàng; Nhân viên cửa hàng. **Mô tả:** Khách xem đơn, tiến trình và hành trình kiện hàng; nhân viên xem hành trình cập nhật trực tiếp.

**Tiền điều kiện:** Khách đã đăng nhập; nhân viên có quyền Quản trị Đơn hàng. **Hậu điều kiện:** Không thay đổi dữ liệu.

**Luồng chính:** (1) Khách xem đơn theo tab: Tất cả, Chờ thanh toán, Chờ xác nhận, Đang giao, Hoàn thành, Đã hủy, Trả hàng / hoàn tiền; (2) Trang đơn hiện 4 bước tiến trình; đơn chưa trả dừng ở "Chờ thanh toán" kèm hạn và nút trả; (3) Hành trình liệt kê sự kiện của vận đơn hiện tại, mới nhất trước; (4) Trang của nhân viên tự tải lại hành trình khi vận đơn đổi, kể cả vận đơn đã huỷ.

**Ngoại lệ chính:** Đơn không thuộc khách: "Không tồn tại đơn hàng này !"; Chưa có vận đơn: "Đơn hàng chưa được bàn giao cho đơn vị vận chuyển."; Mất kết nối thời gian thực: hỏi lại mỗi 15 giây, ngừng sau 10 phút không thao tác.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn có mã vận đơn LFV3G8 và GHN đã báo đang giao, khi khách mở trang đơn, thì thấy "Đang giao hàng" và mã LFV3G8.
- **AC2.** Cho đơn chưa có mã vận đơn, khi khách mở trang đơn, thì thấy "Đơn hàng chưa được bàn giao cho đơn vị vận chuyển".
- **AC3.** Cho khách khác đăng nhập, khi mở trang đơn không phải của mình, thì bị chuyển hướng với "Không tồn tại đơn hàng này !".
- **AC4.** Cho đơn VNPay chưa trả, khi khách mở trang đơn, thì tiến trình dừng ở bước "Chờ thanh toán" kèm hạn và nút trả.
- **AC5.** Cho đơn từng có một vận đơn bị huỷ rồi tạo vận đơn mới, khi khách mở trang đơn, thì không thấy mục "vận đơn trước đó".
- **AC6.** Cho đơn đã có vận đơn, khi hệ thống ghi một sự kiện GHN mới (Đang giao hàng), thì dấu thay đổi hành trình của đơn đổi và một sự kiện báo thay đổi vận chuyển của đơn đó được phát.
- **AC7.** Cho hai đơn VNPay chưa trả, một đơn đã bị huỷ vì quá hạn, khi khách mở trang đơn, thì tab "Chờ thanh toán" chỉ có đơn còn Chờ xác nhận.
- **AC8.** Cho đơn đã có vận đơn, khi trang hỏi lại kèm dấu hiện tại, thì máy chủ trả 204; sau khi huỷ vận đơn, cùng câu hỏi đó nhận khối mới kèm dấu mới.
- **AC9.** Cho Reverb bật, khi nhân viên có quyền Quản trị Đơn hàng xin nghe kênh riêng của đơn, thì nhận chữ ký xác thực hợp lệ; quản trị viên không có quyền này và khách nhận 403.
- **AC10.** Cho máy chủ Reverb không chạy, khi tạo vận đơn, thì vận đơn vẫn được tạo và lỗi được ghi log.

**Quy tắc nghiệp vụ:** BR-DH-25, BR-GH-15, BR-GH-16.

##### UC-B15. Xác nhận đã nhận hàng

**Tác nhân:** Khách hàng. **Mô tả:** Khách báo đã nhận hàng để đơn hoàn tất.

**Tiền điều kiện:** Khách là chủ đơn; đơn Đã giao, hoặc đơn tự giao đang giao. **Hậu điều kiện:** Đơn Thành công; doanh thu được ghi một lần.

**Luồng chính:** (1) Nút "Đã nhận hàng" bấm được khi đơn chờ khách xác nhận; (2) Khách bấm nút; (3) Hệ thống ghi thời điểm hoàn tất, chuyển Thành công; (4) Doanh số, lợi nhuận được cộng theo giá đã bán và giá vốn lúc đặt, vào ngày đặt đơn.

**Ngoại lệ chính:** GHN chưa báo đã giao: nút bị vô hiệu; Đơn không thuộc khách: 404; Bấm lần hai hoặc trùng lệnh tự hoàn tất: báo lỗi, không ghi doanh thu lần hai.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn 2 đôi GHN đã báo giao thành công, khi khách xác nhận, thì đơn sang Thành công, có thời điểm hoàn tất và thống kê ghi doanh số, lợi nhuận theo các dòng đơn.
- **AC2.** Cho đơn GHN mới báo đang giao, khi khách xác nhận, thì nhận thông báo lỗi, đơn vẫn Đang giao và thống kê không có dòng nào.
- **AC3.** Cho khách bấm xác nhận hai lần, khi xem thống kê, thì doanh số chỉ cộng một lần và lần hai báo lỗi.
- **AC4.** Cho người khác đăng nhập, khi xác nhận đơn không phải của mình, thì nhận 404 và đơn vẫn Đã giao.
- **AC5.** Cho đơn GHN Đang giao rồi Đã giao, khi khách mở trang đơn ở từng thời điểm, thì form xác nhận chỉ xuất hiện khi đơn Đã giao.
- **AC6.** Cho biến thể bán 120.000 đ giá vốn 70.000 đ và giá sản phẩm bị đổi sau khi đặt, khi khách xác nhận đơn 2 đôi, thì doanh số ghi 240.000 đ và lợi nhuận 100.000 đ.

**Quy tắc nghiệp vụ:** BR-DH-19, BR-DH-24, BR-DH-25.

##### UC-B16. Tự hoàn tất đơn đã giao

**Tác nhân:** Thời gian. **Mô tả:** Hệ thống hoàn tất đơn đã giao mà khách không xác nhận sau số ngày cấu hình.

**Tiền điều kiện:** Bộ lập lịch đang chạy. **Hậu điều kiện:** Đơn đủ điều kiện ở Thành công, doanh thu được ghi.

**Luồng chính:** (1) Mỗi giờ, lệnh tự hoàn tất chạy; (2) Số ngày lấy từ Cấu hình (mặc định 7, từ 1 đến 30), áp dụng cả cho đơn đang chờ; (3) Hệ thống chọn đơn Đã giao quá số ngày đó, xử lý theo lô 100 đơn; (4) Mỗi đơn được hoàn tất như UC-B15.

**Ngoại lệ chính:** Đơn chưa Đã giao (kể cả Đang giao rất lâu): bỏ qua; Khách xác nhận cùng lúc: lần sau không làm gì; GHN báo đã giao lại: giữ mốc lần đầu; Số ngày 0, 31, chữ hoặc trống: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho số ngày là 3 và đơn GHN báo giao thành công 4 ngày trước, khi chạy lệnh tự hoàn tất, thì đơn sang Thành công và thống kê có một dòng.
- **AC2.** Cho số ngày là 3 và đơn giao 2 ngày trước, khi chạy lệnh, thì đơn vẫn Đã giao.
- **AC3.** Cho đơn giao 4 ngày trước với mặc định 7 ngày, khi đổi số ngày sang 3 rồi chạy lại lệnh, thì đơn sang Thành công.
- **AC4.** Cho đơn chỉ ở Đang giao từ 30 ngày trước, khi chạy lệnh, thì đơn vẫn Đang giao.
- **AC5.** Cho GHN gửi lại báo giao thành công với thời điểm muộn hơn, khi xử lý, thì thời điểm giao của đơn giữ mốc của lần đầu.
- **AC6.** Cho nhân viên nhập số ngày tự hoàn tất là 0, 31, chữ hoặc để trống, khi lưu Cấu hình, thì báo lỗi ở ô số ngày tự hoàn tất và giá trị vẫn là 7.

**Quy tắc nghiệp vụ:** BR-DH-19, BR-DH-22, BR-DH-24, BR-GH-14.

##### UC-B17. Xử lý chuyển hoàn, thất lạc kiện, nhận hàng hoàn về

**Tác nhân:** GHN; Nhân viên cửa hàng. **Mô tả:** Khi GHN chuyển hàng về hoặc làm thất lạc kiện, hệ thống tự kết thúc đơn, trả kho và hoàn tiền phù hợp.

**Tiền điều kiện:** Đơn đang đi qua GHN. **Hậu điều kiện:** Hàng về: đơn Hoàn về kho, kho và tiền được trả. Thất lạc: đơn Đã huỷ, tiền được trả, kho không trả.

**Luồng chính:** (1) GHN báo giao không thành công: nhân viên được nhắc gọi khách; (2) GHN báo chuyển hoàn: đơn sang Đang hoàn về; (3) GHN báo hàng đã về: hệ thống trả kho, lượt mã, hoàn tổng đơn vào SPay nếu đã trả, chuyển Hoàn về kho; (4) Nhân viên không phải thao tác; doanh thu không đổi.

**Ngoại lệ chính:** GHN gửi lại tin hàng về hoặc thất lạc: không làm gì thêm; GHN báo thất lạc: đơn huỷ với lý do "Đơn vị vận chuyển làm thất lạc hàng.", kho không cộng lại; Đơn COD chưa thu tiền: không có gì để hoàn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn GHN đã lấy hàng, khi GHN báo chuyển hoàn, thì đơn chuyển Đang hoàn về.
- **AC2.** Cho đơn 2 đôi giao không thành công rồi đang hoàn, khi GHN báo đã hoàn hàng, thì đơn Hoàn về kho, bỏ dấu đã giao, tồn kho cộng lại 2, thống kê trống; trước đó tồn kho chưa đổi.
- **AC3.** Cho GHN báo đã hoàn hàng ba lần, khi xử lý, thì tồn kho chỉ cộng lại một lần.
- **AC4.** Cho đơn trả bằng SPay bị GHN hoàn về, khi xem ví và trang chi tiết đơn, thì tiền đã về ví và trang không còn nút "Xác nhận hoàn tiền".
- **AC5.** Cho đơn trả bằng SPay đã được GHN lấy hàng, khi GHN báo thất lạc, thì đơn Đã huỷ, ví được hoàn đủ tổng đơn và tồn kho không được cộng lại.
- **AC6.** Cho đơn COD đã được GHN lấy hàng, khi GHN báo thất lạc hai lần, thì đơn Đã huỷ, ví bằng 0 và tồn kho không đổi.

**Quy tắc nghiệp vụ:** BR-DH-16, BR-DH-21, BR-GH-13, BR-GH-17, BR-GH-18, BR-TT-16.

##### UC-B18. Yêu cầu trả hàng

**Tác nhân:** Khách hàng. **Mô tả:** Khách xin trả toàn bộ hoặc một phần đơn đã hoàn tất, kèm lý do và ảnh.

**Tiền điều kiện:** Khách là chủ đơn; đơn Thành công, còn hạn trả, chưa từng được duyệt trả, không có yêu cầu đang mở. **Hậu điều kiện:** Có một yêu cầu Chờ duyệt; đơn vẫn Thành công.

**Luồng chính:** (1) Khách bấm "Yêu cầu trả hàng / Hoàn tiền"; (2) Khách chọn số lượng từng dòng, lý do, mô tả và ảnh; (3) Hệ thống kiểm tra lại quyền trả, lưu ảnh và tạo yêu cầu; (4) Trang đơn hiện "Lịch sử trả hàng" với trạng thái "Chờ duyệt".

**Ngoại lệ chính:** Lý do "khác" thiếu mô tả, mô tả quá 1000 ký tự, quá 3 ảnh hoặc ảnh quá 5 MB: lỗi nhập liệu; Đơn chưa Thành công hoặc quá hạn: không gửi được; Đã có yêu cầu đang chờ hoặc đã trả một lần: bị từ chối; Số lượng vượt số đã mua: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn Thành công, khi khách gửi yêu cầu trả hàng lý do sai size kèm một ảnh, thì có yêu cầu chờ duyệt, ảnh được lưu và đơn vẫn Thành công.
- **AC2.** Cho đơn có hai dòng, khi khách chỉ chọn trả 1 đơn vị của một dòng, thì yêu cầu có đúng một mục số lượng 1 và là trả một phần.
- **AC3.** Cho đơn còn ở Đã xác nhận, khi khách gửi yêu cầu trả hàng, thì bị báo lỗi và không có yêu cầu nào.
- **AC4.** Cho hạn trả là 3 ngày, khi khách gửi yêu cầu sau 4 ngày, thì bị báo lỗi và không có yêu cầu nào.
- **AC5.** Cho dòng mua 2 đôi, khi khách xin trả 5 đôi, thì không có yêu cầu nào được tạo.
- **AC6.** Cho đơn 3 đôi đã trả xong 1 đôi (Hoàn một phần), khi khách xin trả 2 đôi còn lại, thì bị từ chối và vẫn chỉ có một yêu cầu.

**Quy tắc nghiệp vụ:** BR-TH-01 đến BR-TH-05, BR-DH-25.

##### UC-B19. Huỷ yêu cầu trả hàng

**Tác nhân:** Khách hàng. **Mô tả:** Khách rút lại yêu cầu trả hàng cửa hàng chưa xử lý.

**Tiền điều kiện:** Khách là chủ đơn; yêu cầu mới nhất còn Chờ duyệt. **Hậu điều kiện:** Yêu cầu Đã huỷ; khách gửi lại được trong hạn.

**Luồng chính:** (1) Khách bấm huỷ yêu cầu trên trang đơn; (2) Hệ thống kiểm tra yêu cầu còn Chờ duyệt; (3) Yêu cầu chuyển Đã huỷ, số lượng trở lại phần còn trả được.

**Ngoại lệ chính:** Đơn không thuộc khách: 404; Yêu cầu đã được duyệt: "Cửa hàng đã xử lý yêu cầu này nên không huỷ được nữa.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho yêu cầu trả hàng đang chờ duyệt, khi khách huỷ rồi gửi yêu cầu mới, thì yêu cầu cũ bị huỷ và yêu cầu mới được tạo.
- **AC2.** Cho yêu cầu đã được duyệt, khi khách huỷ, thì bị từ chối và yêu cầu vẫn ở trạng thái đã duyệt.
- **AC3.** Cho người khác đăng nhập, khi huỷ yêu cầu của đơn không phải của mình, thì nhận 404 và yêu cầu vẫn chờ duyệt.

**Quy tắc nghiệp vụ:** BR-TH-02, BR-TH-05, BR-TH-06, BR-DH-25.

##### UC-B20. Duyệt trả hàng và hoàn tiền

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Nhân viên duyệt hoặc từ chối yêu cầu trả hàng, nhận hàng trả rồi hoàn tiền vào ví khách.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; đơn có yêu cầu trả đang mở. **Hậu điều kiện:** Từ chối: đơn vẫn Thành công. Hoàn tất: kho cộng số trả, tiền vào SPay, doanh thu trừ phần trả.

**Luồng chính:** (1) Panel trả hàng hiện các dòng trả, lý do, ảnh và số tiền tối đa phải hoàn; (2) Nhân viên duyệt; đơn sang Đang hoàn về; vận đơn trả theo UC-B21; (3) Hàng về, nhân viên bấm đã nhận: kho cộng đúng số trả, đơn sang Hoàn về kho hoặc Hoàn một phần; (4) Nhân viên nhập số tiền hoàn; tiền vào SPay (trả vì lỗi người mua thì trừ phí gửi trả).

**Ngoại lệ chính:** Từ chối: lý do bắt buộc, tối đa 500 ký tự; khách còn gửi lại được; Bấm sai bước hoặc bấm hai lần: không đổi gì; Số tiền âm, lẻ hoặc vượt giá trị hàng trả: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn 2 đôi khách trả toàn bộ, khi nhân viên duyệt, nhận hàng rồi hoàn 500.000 đ, thì kho cộng 2 lúc nhận; doanh số giữ tới lúc hoàn rồi về 0; yêu cầu ghi hoàn 500.000 đ, đơn Hoàn về kho.
- **AC2.** Cho yêu cầu chờ duyệt, khi nhân viên từ chối với lý do "Sản phẩm đã qua sử dụng", thì yêu cầu bị từ chối kèm lý do, đơn vẫn Thành công và doanh số không đổi.
- **AC3.** Cho yêu cầu vừa gửi còn chờ duyệt, khi nhân viên bấm nhận hàng hoặc hoàn tiền, thì bị báo lỗi, kho không đổi và yêu cầu vẫn chờ duyệt.
- **AC4.** Cho khách trả một phần, khi nhân viên nhận hàng, thì đơn chuyển Hoàn một phần.
- **AC5.** Cho khách trả cả đơn với lý do sai size và vận đơn trả có phí, khi nhân viên hoàn đúng số tiền tối đa, thì ví SPay của khách nhận tiền hàng + phí giao đi − phí vận đơn trả.
- **AC6.** Cho đơn đã trả tiền và khách trả một phần, khi nhân viên nhập số tiền hoàn bằng tổng đơn, thì báo lỗi ở ô số tiền hoàn và ví vẫn bằng 0.

**Quy tắc nghiệp vụ:** BR-TH-05, BR-TH-07 đến BR-TH-12, BR-TT-16.

##### UC-B21. Tạo, huỷ vận đơn trả hàng

**Tác nhân:** Nhân viên cửa hàng; GHN. **Mô tả:** Nhân viên đặt GHN lấy hàng trả tại nhà khách về shop, gắn mã vận đơn trả, hoặc huỷ, gỡ mã đó.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; yêu cầu trả đã được duyệt. **Hậu điều kiện:** Yêu cầu có hoặc không còn mã và phí vận đơn trả.

**Luồng chính:** (1) Nhân viên bấm tạo vận đơn trả (khi chức năng được bật); (2) Hệ thống gửi GHN: khách gửi, shop nhận, chỉ khai các món trả, thu hộ 0, người nhận trả cước; (3) Hệ thống lưu mã và phí GHN trả về; (4) Webhook của vận đơn trả không đụng vận đơn giao đi; nhân viên vẫn bấm "đã nhận" ở UC-B20; (5) Huỷ: GHN huỷ, mã được gỡ, tạo lại được.

**Ngoại lệ chính:** Yêu cầu chưa duyệt hoặc đã có mã: không tạo được; Gắn mã tay: chỉ chữ và số, tối đa 50 ký tự, không trùng; phí từ 0 đến 1.000.000; Gỡ mã không gọi GHN.

**Tiêu chí chấp nhận:**

- **AC1.** Cho yêu cầu đã duyệt, khi tạo vận đơn trả, thì mã gửi GHN là mã đơn nối -TH và số yêu cầu, lấy hàng ở quận khách, giao về quận shop, tiền thu hộ bằng 0 và yêu cầu có mã vận đơn.
- **AC2.** Cho đơn 2 đôi 600 g, mỗi đôi 1.000.000 đ, khách trả 1 đôi, khi tạo vận đơn trả, thì cân nặng là 600 g, giá trị khai báo 1.000.000 đ và chỉ có một mục số lượng 1.
- **AC3.** Cho yêu cầu chưa duyệt, khi bấm tạo vận đơn trả, thì không tạo được.
- **AC4.** Cho đơn có vận đơn giao đi LDI01 và vận đơn trả LTRA01, khi GHN báo LTRA01 đã lấy hàng rồi giao thành công, thì vận đơn trả ghi giao thành công, đơn vẫn mang mã LDI01 và vẫn Đang hoàn về.
- **AC5.** Cho vận đơn trả đã tạo, khi nhân viên huỷ rồi tạo lại, thì tạo được vận đơn mới.
- **AC6.** Cho vận đơn trả đã gắn, khi nhân viên gỡ mã, thì mã bị xoá và GHN không được gọi.

**Quy tắc nghiệp vụ:** BR-TH-13 đến BR-TH-16, BR-GH-11.

##### UC-B22. In hoá đơn

**Tác nhân:** Khách hàng. **Mô tả:** Khách xuất hoá đơn PDF cho đơn của mình.

**Tiền điều kiện:** Khách đã đăng nhập và là chủ đơn. **Hậu điều kiện:** Không thay đổi dữ liệu; trình duyệt nhận tệp PDF.

**Luồng chính:** (1) Khách bấm in trên thẻ đơn; (2) Hệ thống kiểm tra đơn thuộc khách; (3) Hệ thống dựng hoá đơn với thông tin cửa hàng trong Cấu hình, người nhận và các dòng hàng.

**Ngoại lệ chính:** Chưa đăng nhập: chuyển tới đăng nhập; Đơn không thuộc khách hoặc không tồn tại: "Bạn chỉ được quyền xuất hóa đơn của bạn !".

**Tiêu chí chấp nhận:**

- **AC1.** Cho chủ đơn đăng nhập, khi mở đường dẫn /in-don-hang/ kèm mã đơn, thì nhận tệp PDF. *(kiểm chứng bằng tay)*
- **AC2.** Cho khách khác đăng nhập, khi in đơn không phải của mình, thì bị chuyển hướng với "Bạn chỉ được quyền xuất hóa đơn của bạn !".
- **AC3.** Cho mã đơn không tồn tại, khi in, thì bị chuyển hướng, không lỗi 500.
- **AC4.** Cho địa chỉ và số điện thoại cửa hàng đã cấu hình, khi tạo hoá đơn, thì hoá đơn in đúng địa chỉ và số "0901 234 567".
- **AC5.** Cho đơn mới trả bằng SPay, khi khách mở danh sách đơn, thì thẻ đơn có liên kết in tới /in-don-hang/ kèm mã đơn.

**Quy tắc nghiệp vụ:** BR-DH-25, BR-DH-27.

##### UC-B23. In đơn hàng

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Nhân viên xuất PDF của đơn để đóng gói và giao.

**Tiền điều kiện:** Nhân viên có quyền Quản trị Đơn hàng; nút in chỉ hiện khi đơn chưa ở trạng thái cuối, hoặc đơn Hoàn về kho. **Hậu điều kiện:** Không thay đổi dữ liệu; trình duyệt nhận tệp PDF.

**Luồng chính:** (1) Nhân viên bấm "In hóa đơn"; tệp mở ở tab mới; (2) Hệ thống giải mã mã đơn trên liên kết; (3) Hệ thống trả phiếu đơn dạng PDF.

**Ngoại lệ chính:** Mã đơn bị sửa: về danh sách với "Đơn hàng không tồn tại".

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn hợp lệ, khi nhân viên mở trang in đơn với mã đã mã hoá, thì nhận tệp PDF. *(kiểm chứng bằng tay)*
- **AC2.** Cho mã đã mã hoá bị sửa, khi mở trang in đơn, thì về danh sách đơn với "Đơn hàng không tồn tại". *(kiểm chứng bằng tay)*
- **AC3.** Cho đơn đã có vận đơn GHN, khi nhân viên mở chi tiết đơn, thì trang có nút "In hóa đơn".

**Quy tắc nghiệp vụ:** BR-DH-26, BR-DH-27.

##### UC-B24. Nhận thông báo đơn mới

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Chuông ở thanh trên trang quản trị cho biết số đơn mới đang chờ xử lý.

**Tiền điều kiện:** Nhân viên đã đăng nhập trang quản trị. **Hậu điều kiện:** Không đổi dữ liệu máy chủ; mốc đã đọc lưu trong trình duyệt.

**Luồng chính:** (1) Trang quản trị lấy số liệu chuông khi tải và mỗi khi đơn hàng, liên hệ thay đổi; (2) Đơn mới chỉ tính đơn Chờ xác nhận là COD hoặc đã trả; mốc là lúc trả tiền, không có thì lúc tạo; (3) Nhân viên có quyền đơn hàng thấy "Cửa hàng có <n> đơn hàng mới!"; ẩn khi n = 0; (4) Bấm thông báo hoặc "Đánh dấu đã đọc" thì ẩn huy hiệu.

**Ngoại lệ chính:** Mất kết nối thời gian thực: hỏi lại mỗi 15 giây, ngừng sau 10 phút không thao tác; Không có gì mới: "Không có thông báo mới"; Khách, quản trị viên bị khoá: không lấy được số liệu.

**Tiêu chí chấp nhận:**

- **AC1.** Cho hai đơn COD mới tạo cách nhau một giờ và một đơn Thành công, khi lấy gói thông báo, thì số đơn mới là 2 và mốc thời gian là lúc tạo đơn mới nhất.
- **AC2.** Cho một đơn COD Đã xác nhận và một đơn COD mới, khi đếm đơn mới, thì chỉ đơn mới được tính.
- **AC3.** Cho một đơn COD mới và một đơn VNPay mới chưa trả tạo sau một giờ, khi lấy gói thông báo, thì số đơn mới là 1 và mốc thời gian là lúc tạo đơn COD.
- **AC4.** Cho nhân viên không có quyền Quản trị Đơn hàng, khi mở trang quản trị, thì menu chuông không có dòng đơn hàng mới. *(kiểm chứng bằng tay)*
- **AC5.** Cho nhân viên bấm "Đánh dấu đã đọc", khi gói tiếp theo không có mốc mới hơn, thì huy hiệu trên chuông bị ẩn. *(kiểm chứng bằng tay)*
- **AC6.** Cho một đơn VNPay mới tạo trước một đơn COD mới nhưng trả tiền sau đơn COD, khi lấy gói thông báo, thì số đơn mới là 2 và mốc thời gian là lúc đơn VNPay được trả.
- **AC7.** Cho một đơn mới, khi nhân viên gọi địa chỉ lấy thông báo, thì nhận JSON có số đơn mới bằng 1; khách gọi thì bị chuyển hướng.
- **AC8.** Cho đơn hàng hoặc liên hệ mới được tạo rồi đổi trạng thái, khi lưu, thì mỗi lần lưu phát một sự kiện báo thông báo quản trị đã đổi.
- **AC9.** Cho Reverb bật, khi quản trị viên đang hoạt động xin nghe kênh thông báo quản trị, thì nhận chữ ký xác thực hợp lệ; khách và quản trị viên bị khoá nhận 403.
- **AC10.** Cho Reverb tắt, khi mở trang quản trị, thì trang hỏi lại mỗi 15 giây, ngừng sau 10 phút, không nạp script socket hay mở luồng sự kiện; Reverb bật thì trang có khoá công khai, không có khoá bí mật.

**Quy tắc nghiệp vụ:** BR-DH-23, BR-DH-28.

##### UC-B25. Giả lập hành trình GHN khi kiểm thử

**Tác nhân:** Nhân viên cửa hàng (quyền Quản trị Đơn hàng), Nhân viên kỹ thuật; GHN. **Mô tả:** Ở môi trường thử, nhân viên đẩy vận đơn qua mọi trạng thái GHN để thử giao, hoàn, thất lạc, vì sandbox GHN chỉ cho shop tự chuyển vài trạng thái.

**Tiền điều kiện:** Cờ giả lập bật, không chạy production; có ít nhất một vận đơn. **Hậu điều kiện:** Đơn hoặc yêu cầu trả hàng đổi đúng như khi GHN gọi webhook.

**Luồng chính:** (1) Trang giả lập liệt kê vận đơn và mọi trạng thái GHN, ghi rõ sandbox có cho gọi không; (2) Bấm một trạng thái: hệ thống xử lý như webhook thật; bấm liên tiếp trong một giây vẫn đủ chặng; (3) Nút "GHN thật" gửi lệnh sang sandbox; dữ liệu chỉ đổi khi GHN báo về; (4) Nhân viên chạy tự hoàn tất với số ngày giả định 0–60.

**Ngoại lệ chính:** Cờ tắt hoặc production: 404. Không có quyền: 403; Mã vận đơn, trạng thái lạ hoặc sự kiện trùng: bị từ chối; Vận đơn trả: chỉ yêu cầu trả hàng đổi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho một đơn có vận đơn, khi mở trang giả lập, thì thấy vận đơn và mọi trạng thái GHN; trạng thái sandbox gọi được có nút "GHN thật", trạng thái sandbox chưa tới được ghi "Có API, chưa tới được".
- **AC2.** Cho đơn đang giao, khi giả lập giao thành công, thì đơn được cập nhật như khi webhook báo; bấm liên tiếp trong cùng một giây vẫn ghi đủ các chặng; thông báo hiện đúng dấu ngoặc kép.
- **AC3.** Cho vận đơn trả hàng, khi giả lập một trạng thái, thì chỉ yêu cầu trả hàng thay đổi, đơn giao đi giữ nguyên.
- **AC4.** Cho nút "GHN thật", khi bấm, thì hệ thống gọi API GHN chuyển trạng thái, không tự ghi hành trình; trạng thái shop không được gọi bị từ chối; GHN từ chối thì nhân viên thấy lỗi GHN trả về.
- **AC5.** Cho đơn đã giao, khi chạy tự hoàn tất giả định đã qua 2 ngày rồi 4 ngày, thì đơn chỉ hoàn tất khi đủ số ngày cấu hình.
- **AC6.** Cho mã vận đơn hoặc trạng thái lạ, khi gửi, thì bị từ chối; khi tắt tính năng giả lập hoặc chạy ở môi trường production thì trang trả 404; nhân viên không có quyền đơn hàng nhận 403.

**Quy tắc nghiệp vụ:** BR-GH-12, BR-GH-13, BR-GH-19, BR-GH-20.

### 3.3. Ví SPay

Ví SPay giữ tiền của khách tại cửa hàng, tính bằng đồng nguyên. Mọi biến động số dư ghi một dòng sổ cái và số dư mới trong cùng một giao dịch. Cả hai được ký bằng khoá nằm ngoài cơ sở dữ liệu, nên mọi chỉnh sửa trực tiếp đều bị phát hiện.

Loại giao dịch ví: Nạp tiền, Thanh toán đơn hàng, Hoàn tiền, Rút về ngân hàng, Hoàn lại tiền rút bị từ chối, Hoàn tiền ưu đãi, Điều chỉnh từ cửa hàng.

##### UC-C01. Xem số dư và lịch sử giao dịch ví

**Tác nhân:** Khách hàng. **Mô tả:** Khách xem số dư, lịch sử giao dịch và yêu cầu rút tiền.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Không đổi dữ liệu, trừ khi ví chưa có thì được tạo với số dư 0.

**Luồng chính:** (1) Khách mở trang "Ví của tôi"; (2) Hệ thống lấy ví (chưa có thì tạo) và kiểm chữ ký số dư; (3) Hệ thống hiện số dư, lịch sử giao dịch (15 dòng mỗi trang) và 10 yêu cầu rút gần nhất; (4) Nút "Rút tiền" bị vô hiệu khi số dư dưới 50.000 đ.

**Ngoại lệ chính:** 1a. Chưa đăng nhập: bị chuyển hướng; 2a. Chữ ký không khớp: ghi log, khách thấy "Ví đang tạm khoá để đối soát. Vui lòng liên hệ cửa hàng.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách có một giao dịch điều chỉnh 250.000 đ, khi mở trang ví của mình, thì trang trả 200, có số 250.000 và nhãn "Điều chỉnh từ cửa hàng".
- **AC2.** Cho ví có giao dịch cộng 2.000.000 đ, khi mở trang ví trên điện thoại, thì danh sách giao dịch có "+2.000.000 đ" và "Số dư 2.000.000 đ".
- **AC3.** Cho khách chưa đăng nhập, khi mở trang ví, thì bị chuyển hướng.
- **AC4.** Cho số dư bị sửa trực tiếp trong cơ sở dữ liệu, khi khách tải lại trang ví, thì được chuyển về trang chủ kèm thông báo chứa "tạm khoá để đối soát", không lỗi 500.
- **AC5.** Cho ví đã chi một lần rồi bị chép đè số dư, số phiên bản và chữ ký của trước lần chi, khi đọc ví, thì hệ thống báo ví bị can thiệp.
- **AC6.** Cho ví bị khoá, khi khách vào trang ví từ trang bảng size, thì quay lại trang bảng size kèm thông báo; khi đến từ trang VNPay, hoặc từ chính trang ví với tham số khác, thì về trang chủ.
- **AC7.** Cho số dư bị sửa, khi đọc ví, thì nhật ký thanh toán và nhật ký chung đều có đúng một dòng "Wallet balance does not match its signature" kèm mã ví đó.
- **AC8.** Cho ví có 100.000 đ bị sửa số dư thành 99.000.000 đ và bị xoá chữ ký số dư, khi đọc ví, thì hệ thống báo ví bị can thiệp và chữ ký vẫn trống.
- **AC9.** Cho ví có 100.000 đ bị xoá chữ ký số dư nhưng số dư vẫn khớp sổ cái, khi đọc ví, thì ví giữ số dư 100.000 đ và được ký lại.

**Quy tắc nghiệp vụ:** BR-VI-01, BR-VI-07, BR-VI-08, BR-VI-10, BR-VI-11.

##### UC-C02. Nạp tiền vào ví qua cổng thanh toán

**Tác nhân:** Khách hàng; Cổng thanh toán (MoMo, VNPay). **Mô tả:** Khách chuyển tiền từ MoMo hoặc VNPay vào ví SPay.

**Tiền điều kiện:** Khách đã đăng nhập; ví không bị khoá. **Hậu điều kiện:** Yêu cầu nạp đã thanh toán, ví được cộng đúng số tiền yêu cầu.

**Luồng chính:** (1) Khách nhập số tiền (10.000 đ đến 50.000.000 đ) và chọn cổng; (2) Hệ thống tạo yêu cầu nạp và chuyển khách sang cổng; (3) Cổng báo kết quả có chữ ký; hệ thống xác thực rồi kiểm số tiền; (4) Thành công: yêu cầu được đánh dấu đã thanh toán, ví được cộng tiền, khách thấy "Nạp tiền thành công.".

**Ngoại lệ chính:** 2a. Cổng không phản hồi (MoMo quá 10 giây): yêu cầu thất bại, khách được báo thử lại; 4a. Sai mã hoặc sai số tiền: không cộng. Báo lặp: chỉ cộng một lần. Báo muộn cho yêu cầu đã hết hạn: vẫn cộng; 4b. Khách huỷ hoặc thanh toán lỗi: yêu cầu thất bại; 4c. Khách bỏ dở: yêu cầu quá thời gian giữ hàng bị chuyển sang hết hạn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho yêu cầu nạp 200.000 đ qua MoMo, khi IPN hợp lệ báo thành công 200.000 đ, thì IPN trả 200, số dư ví là 200.000 đ và yêu cầu nạp ở trạng thái đã thanh toán.
- **AC2.** Cho cùng một IPN thành công gửi hai lần, khi xử lý xong, thì số dư là 200.000 đ và sổ cái chỉ có một dòng nạp tiền.
- **AC3.** Cho yêu cầu nạp 200.000 đ, khi IPN báo số tiền 5.000.000 đ, thì IPN trả 400, số dư vẫn 0 và yêu cầu nạp vẫn đang chờ.
- **AC4.** Cho yêu cầu nạp đang chờ, khi MoMo báo mã kết quả 1006 (khách huỷ), thì số dư vẫn 0 và yêu cầu nạp chuyển thất bại.
- **AC5.** Cho khách nhập 1.000 đ và chọn VNPay, khi gửi form nạp, thì bị trả về trang ví, lựa chọn VNPay vẫn được giữ và MoMo không được chọn.
- **AC6.** Cho một yêu cầu nạp vừa tạo, khi xem mã yêu cầu, thì mã bắt đầu bằng "NAP" và không trùng mã đơn hàng nào.
- **AC7.** Cho MoMo quá thời gian chờ khi tạo link, khi khách gửi form nạp, thì khách về trang ví với "Không kết nối được cổng thanh toán. Vui lòng thử lại." và yêu cầu nạp thất bại; MoMo từ chối tạo link cũng vậy.
- **AC8.** Cho một yêu cầu nạp tạo 31 phút trước và một yêu cầu vừa tạo, khi chạy tác vụ dọn yêu cầu nạp quá hạn, thì yêu cầu cũ hết hạn, yêu cầu mới vẫn đang chờ.
- **AC9.** Cho yêu cầu nạp đã hết hạn hoặc thất bại, khi IPN hợp lệ báo đã trả tiền, thì số dư được cộng và yêu cầu chuyển đã thanh toán.
- **AC10.** Cho ví bị sửa số dư, khi IPN báo nạp thành công, thì IPN trả 503 kèm mã kết quả 1 và yêu cầu nạp vẫn đang chờ.

**Quy tắc nghiệp vụ:** BR-VI-03, BR-VI-04, BR-VI-13 đến BR-VI-16, BR-VI-26, BR-VI-27.

##### UC-C03. Gửi yêu cầu rút tiền về ngân hàng

**Tác nhân:** Khách hàng. **Mô tả:** Khách yêu cầu chuyển một phần số dư về ngân hàng.

**Tiền điều kiện:** Khách đã đăng nhập; số dư đủ; ví không bị khoá. **Hậu điều kiện:** Có một yêu cầu rút đang chờ; số dư đã bị trừ ngay.

**Luồng chính:** (1) Khách nhập số tiền, tên ngân hàng, số tài khoản, tên chủ tài khoản; (2) Hệ thống kiểm: rút tối thiểu 50.000 đ, số tài khoản chỉ gồm chữ số; (3) Hệ thống tạo yêu cầu rút và trừ ví trong cùng một giao dịch; (4) Khách được báo cửa hàng xử lý trong 1-3 ngày làm việc.

**Ngoại lệ chính:** 2a. Dữ liệu sai: báo lỗi; 3a. Số dư không đủ: không tạo yêu cầu, số dư không đổi; 3b. Ví sai chữ ký: không ghi gì, ví bị tạm khoá.

**Tiêu chí chấp nhận:**

- **AC1.** Cho ví có 1.000.000 đ, khi khách gửi yêu cầu rút 300.000 đ về Vietcombank, thì số dư còn 700.000 đ và yêu cầu rút ở trạng thái chờ duyệt.
- **AC2.** Cho ví có 100.000 đ, khi yêu cầu rút 900.000 đ, thì hệ thống báo không đủ số dư và số dư vẫn 100.000 đ.
- **AC3.** Cho khách nhập số tiền dưới 50.000 đ hoặc số tài khoản có ký tự không phải số, khi gửi form rút, thì form báo lỗi và không có yêu cầu rút nào được tạo. *(kiểm chứng bằng tay)*
- **AC4.** Cho số dư bị sửa trực tiếp thành 99.000.000 đ, khi trừ ví 50.000.000 đ, thì hệ thống báo ví bị can thiệp.
- **AC5.** Cho ví có 100.000 đ bị sửa số dư thành 1.000 đ, khi trừ ví 50.000 đ, thì hệ thống báo ví bị can thiệp chứ không báo thiếu số dư.

**Quy tắc nghiệp vụ:** BR-VI-02 đến BR-VI-05, BR-VI-10, BR-VI-17, BR-VI-18.

##### UC-C04. Duyệt hoặc từ chối yêu cầu rút tiền

**Tác nhân:** Nhân viên cửa hàng (quyền Quản trị Đơn hàng). **Mô tả:** Nhân viên ghi nhận đã chuyển khoản hoặc từ chối yêu cầu rút.

**Tiền điều kiện:** Yêu cầu rút đang chờ xử lý. **Hậu điều kiện:** Yêu cầu đã chuyển (số dư không đổi) hoặc bị từ chối (tiền về lại ví).

**Luồng chính:** (1) Nhân viên mở trang ví khách hàng, xem các số tổng và danh sách yêu cầu đang chờ; (2) Nhân viên chuyển khoản bên ngoài hệ thống rồi bấm "Đã chuyển"; (3) Hệ thống đánh dấu yêu cầu đã chuyển; số dư không đổi vì đã trừ trước.

**Ngoại lệ chính:** 3a. Từ chối: nhân viên phải nhập lý do; tiền được cộng lại vào ví; 3b. Yêu cầu đã được xử lý trước đó: không đổi gì; 1a. Không có quyền Quản trị Đơn hàng: bị chặn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho ví 1.000.000 đ có yêu cầu rút 300.000 đ đang chờ, khi nhân viên từ chối với lý do "Sai tên chủ tài khoản", thì số dư về lại 1.000.000 đ và yêu cầu ở trạng thái bị từ chối.
- **AC2.** Cho yêu cầu rút 300.000 đ đã được đánh dấu "Đã chuyển" với ghi chú FT2609, khi nhân viên bấm "Từ chối" sau đó, thì số dư vẫn 700.000 đ và yêu cầu vẫn ở trạng thái đã chuyển.
- **AC3.** Cho yêu cầu rút đang chờ, khi nhân viên bấm "Từ chối" mà không nhập lý do, thì có lỗi "Vui lòng nhập lý do từ chối.", yêu cầu vẫn chờ duyệt và số dư không đổi. *(kiểm chứng bằng tay)*
- **AC4.** Cho tài khoản quản trị không có quyền "Quản trị Đơn hàng", khi mở trang ví khách hàng hoặc gửi duyệt, từ chối, thì bị chặn và không yêu cầu nào đổi trạng thái. *(kiểm chứng bằng tay)*

**Quy tắc nghiệp vụ:** BR-VI-03, BR-VI-04, BR-VI-19 đến BR-VI-21.

##### UC-C05. Đối soát số dư ví tự động mỗi đêm

**Tác nhân:** Thời gian; Nhân viên kỹ thuật. **Mô tả:** Hệ thống đọc lại mọi ví và báo ví nào có số dư không khớp sổ cái, chữ ký hoặc lần nạp.

**Tiền điều kiện:** Bộ lập lịch đang chạy. **Hậu điều kiện:** Không đổi dữ liệu; kết quả được ghi log.

**Luồng chính:** (1) Việc đối soát chạy lúc 03:00 hằng ngày hoặc chạy tay; (2) Với từng ví, hệ thống kiểm chữ ký số dư, tổng sổ cái và chuỗi chữ ký từng dòng; (3) Mỗi dòng Nạp tiền phải khớp một yêu cầu nạp đã thanh toán, cùng số tiền; (4) Không sai lệch: hệ thống ghi log và in mốc chuỗi mới nhất.

**Ngoại lệ chính:** 2a. Chưa có ví nào: không coi là lỗi; 4a. Có sai lệch: ghi log nghiêm trọng, in bảng lỗi, kết thúc với mã lỗi. Không gửi email.

**Tiêu chí chấp nhận:**

- **AC1.** Cho ví được cộng 100.000 đ rồi trừ 30.000 đ theo đúng luồng ví, khi chạy đối soát, thì kết quả in "không phát hiện sai lệch" và thoát mã 0.
- **AC2.** Cho số dư ví bị sửa trực tiếp thành 99.000.000 đ, khi chạy đối soát, thì kết quả in "Phát hiện" và thoát mã 1.
- **AC3.** Cho ví có ba dòng sổ cái, khi dòng giữa bị sửa số tiền hoặc bị xoá, thì đối soát thoát mã 1.
- **AC4.** Cho một dòng nạp tiền trong sổ cái không gắn với yêu cầu nạp đã thanh toán nào (chèn tay, hoặc ký hợp lệ nhưng không cổng nào thanh toán), khi chạy đối soát, thì thoát mã 1.
- **AC5.** Cho số dư bị sửa đồng thời bị xoá chữ ký số dư, hoặc khoá ký bị đổi sang giá trị khác, khi chạy đối soát, thì thoát mã 1.
- **AC6.** Cho ví hợp lệ có giao dịch, khi chạy đối soát, thì kết quả có mã băm của dòng sổ cái mới nhất; khi chưa có ví nào thì thoát mã 0.
- **AC7.** Cho số dư bị sửa, khi chạy đối soát, thì nhật ký thanh toán và nhật ký chung đều có dòng "Wallet reconciliation found a mismatch" kèm mã ví đó.
- **AC8.** Cho một ví hợp lệ, khi chạy đối soát, thì nhật ký thanh toán có dòng "Wallet reconciliation passed" với số ví là 1 và mốc chuỗi mới nhất.

**Quy tắc nghiệp vụ:** BR-VI-06 đến BR-VI-09, BR-VI-11, BR-VI-22, BR-VI-23.

##### UC-C06. Ghi hoàn tiền vào ví

**Tác nhân:** Hệ thống (gọi từ nhóm đơn hàng, thanh toán, trả hàng). **Mô tả:** Ghi khoản hoàn vào ví khách đúng một lần cho mỗi nguồn hoàn.

**Tiền điều kiện:** Nơi gọi đã quyết định hoàn. **Hậu điều kiện:** Ví được cộng một dòng Hoàn tiền chỉ đúng nguồn; gọi lại cùng nguồn không cộng thêm.

**Luồng chính:** (1) Nơi gọi hoàn theo một trong ba nguồn: đơn hàng (huỷ đơn đã trả, GHN làm thất lạc, hàng hoàn về), lần thanh toán thừa, hoặc lần trả hàng; (2) Hệ thống bỏ qua nếu số tiền không dương; (3) Hệ thống kiểm sổ cái đã có dòng cùng nguồn chưa; (4) Chưa có: hệ thống cộng tiền và ký lại số dư.

**Ngoại lệ chính:** 3a. Đã có dòng cùng nguồn: không cộng thêm; 4a. Ví sai chữ ký: toàn bộ thao tác của nơi gọi bị huỷ.

**Tiêu chí chấp nhận:**

- **AC1.** Cho ví 1.000.000 đ đã trả đơn 500.000 đ bằng ví, khi đơn bị huỷ, thì số dư về lại 1.000.000 đ.
- **AC2.** Cho đơn đã trả bằng ví, khi thao tác huỷ đơn chạy hai lần trên cùng đơn, thì số dư chỉ được hoàn một lần (1.000.000 đ).
- **AC3.** Cho đơn đã được trả bởi lần thanh toán thứ nhất, khi lần thanh toán thứ hai cũng báo thành công, thì đơn vẫn đã trả, ví được cộng đúng tổng tiền đơn và lần thanh toán thứ hai chuyển đã hoàn tiền.
- **AC4.** Cho khoản trả thừa đã được hoàn, khi cổng báo lại khoản đó qua cả trang chuyển hướng và IPN, thì ví chỉ được cộng một lần.
- **AC5.** Cho yêu cầu trả hàng đã nhận hàng, khi nhân viên hoàn 1.000.000 đ, thì ví khách là 1.000.000 đ và yêu cầu trả hàng chuyển đã hoàn tiền.
- **AC6.** Cho ví được cộng 1.000.000 đ, trả đơn 300.000 đ bằng ví rồi được hoàn khi huỷ đơn, khi kiểm tra sổ cái, thì tổng sổ cái bằng số dư ví và bằng số dư sau giao dịch của dòng mới nhất.

**Quy tắc nghiệp vụ:** BR-VI-03, BR-VI-04, BR-VI-06, BR-VI-10, BR-VI-12, BR-VI-24, BR-VI-25.

### 3.4. Trợ lý AI chăm sóc khách hàng

Phạm vi gồm khung chat trợ lý trên storefront, chuyển cuộc chat cho nhân viên, hộp thư nhân viên, câu trả lời mẫu, cấu hình và bộ đánh giá trợ lý. Hệ thống phân loại câu hỏi và tra dữ liệu; Claude chỉ diễn đạt câu trả lời từ dữ liệu được đưa.

Tác nhân:

- **Khách vãng lai**: chưa đăng nhập, nhận ra qua mã cuộc chat lưu 30 ngày trên trình duyệt.
- **Khách hàng**: đã đăng nhập.
- **Nhân viên hỗ trợ**: có quyền Khách hàng liên hệ; một số thao tác cần thêm quyền Quản trị Chính sách & FAQ.
- **Quản trị viên cấu hình**: có quyền Quản trị Thông tin.
- **Nhân viên kỹ thuật**: chạy lệnh trên máy chủ.
- **Thời gian**: bộ lập lịch.
- **Claude API**: hệ thống ngoài.

##### UC-D01. Hỏi trợ lý về chính sách và câu hỏi thường gặp

**Tác nhân:** Khách vãng lai, Khách hàng; Claude API. **Mô tả:** Khách hỏi về chính sách và nhận câu trả lời từ nội dung shop đang công bố.

**Tiền điều kiện:** Cuộc chat không đang ở với nhân viên. **Hậu điều kiện:** Có tin của khách và tin của bot.

**Luồng chính:** (1) Khách gõ câu hỏi; hệ thống xử lý trong nền; (2) Câu không thuộc đơn hàng, size, sản phẩm được xếp vào chính sách; (3) Hệ thống gửi Claude chính sách, FAQ, câu trả lời mẫu và câu hỏi đã che số điện thoại, email; (4) Khung chat hiện câu trả lời, nguồn công khai và nút "Gặp nhân viên".

**Ngoại lệ chính:** 1a. Câu hỏi rỗng hoặc quá 500 ký tự: bị từ chối; 3a. Claude không trả lời được: bot đề nghị chuyển nhân viên, câu hỏi được ghi lại; 3b. Claude lỗi hoặc chưa có khoá API: bot báo bận kèm nút "Gặp nhân viên"; 3c. Claude gắn cờ cần nhân viên: chuyển cuộc chat (UC-D05).

**Tiêu chí chấp nhận:**

- **AC1.** Cho chính sách và FAQ có cả mục đang hiện lẫn mục ẩn, chưa đăng, khi khách hỏi về chính sách, thì Claude chỉ nhận mục đang hiện, gồm dòng "Nhận đổi trả trong 7 ngày kể từ khi đơn hoàn tất"; sửa trang thì câu hỏi sau dùng nội dung mới.
- **AC2.** Cho câu hỏi chính sách, khi gửi Claude, thì kèm các trang chính sách đang hiện và quy định hiện hành; nếu Claude dẫn nguồn là bảng quy đổi size và một câu trả lời mẫu nội bộ, khung chat chỉ hiện nguồn bảng size, có liên kết.
- **AC3.** Cho Claude báo không trả lời được, khi khách hỏi, thì bot trả đúng câu "Mình chưa có thông tin để trả lời câu hỏi này. Bạn muốn mình chuyển câu hỏi cho nhân viên không?" và câu hỏi được ghi vào danh sách chưa trả lời được kèm ý định và sản phẩm.
- **AC4.** Cho chưa cấu hình API key của Claude, khi khách hỏi, thì bot trả câu báo bận, nút đầu là chuyển nhân viên, không có nguồn, không ghi câu chưa trả lời được, và lỗi ghi nhận cho biết thiếu API key.
- **AC5.** Cho khách gửi câu hỏi, khi câu hỏi được xử lý nền, thì khung chat báo đang soạn đến khi xong, lỗi thì hiện câu báo bận; Claude quá tải được gọi tối đa 2 lần; tác vụ quá giờ bị đánh thất bại trước khi được giao lại.
- **AC6.** Cho câu hỏi dài 501 ký tự, khi gửi, thì nhận 422 và không có tin nhắn nào được lưu.
- **AC7.** Cho khách vãng lai chưa đồng ý thu thập thông tin, khi hỏi trợ lý, thì câu hỏi được nhận, khách chỉ nhận cookie giữ cuộc chat, không bị gắn cookie định danh hay ghi hành vi; mở lại khung chat thì thấy câu đã hỏi.

**Quy tắc nghiệp vụ:** BR-AI-01, BR-AI-07 đến BR-AI-14, BR-AI-18, BR-AI-30, BR-AI-33.

##### UC-D02. Tra cứu đơn hàng của chính mình qua trợ lý

**Tác nhân:** Khách hàng; Claude API. **Mô tả:** Khách hỏi tình trạng đơn, hạn đổi trả và nhận thẻ đơn hàng.

**Tiền điều kiện:** Khách đã đăng nhập. **Hậu điều kiện:** Tin bot kèm thẻ đơn và nút "Xem đơn hàng".

**Luồng chính:** (1) Khách hỏi về đơn; (2) Hệ thống tìm đơn theo mã, theo sản phẩm trong 20 đơn gần nhất, hoặc lấy đơn mới nhất, chỉ trong đơn của khách; (3) Với đơn đã hoàn tất, hệ thống tính hạn đổi trả; (4) Claude diễn đạt từ dữ kiện đơn; khung chat hiện câu trả lời và thẻ đơn.

**Ngoại lệ chính:** 1a. Chưa đăng nhập: bot mời đăng nhập, không gọi Claude; 2a. Không có đơn khớp, kể cả đơn người khác: báo không tìm thấy; 4a. Claude lỗi: bot trả câu dựng từ dữ liệu đơn, kèm thẻ đơn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách vãng lai hỏi "Đơn 290920263059 của mình tới đâu rồi?", khi bot trả lời, thì câu trả lời chứa "đăng nhập", không có thẻ đơn, nút đầu dẫn tới trang đăng nhập, và Claude không được gọi.
- **AC2.** Cho đơn DH-55501 thuộc khách khác, khi khách đang đăng nhập hỏi mã đó, thì bot trả "không tìm thấy", không có thẻ đơn và Claude không được gọi.
- **AC3.** Cho đơn hoàn tất 10 ngày trước, hạn đổi trả 7 ngày, khi khách hỏi đổi size, thì thẻ đơn ghi hạn đổi trả "Đã hết", Claude được báo hết hạn và không hướng dẫn trả hàng; đơn đang trả hàng thì thẻ ghi "Đang trả hàng", không nhắc hết hạn.
- **AC4.** Cho Claude không gọi được, khi khách hỏi đơn đang giao, thì bot vẫn trả "Đơn DH-77702 đang ở trạng thái “Đang giao”." kèm thẻ đơn.
- **AC5.** Cho các câu "Đơn hàng bao lâu thì giao tới Hà Nội?", "Muốn huỷ đơn thì làm thế nào?" và câu chứa số điện thoại 0912345678 hoặc 84912345678, khi khách hỏi, thì trợ lý xếp vào nhóm hỏi chính sách; câu "Kiểm tra đơn hàng của mình giúp với" thì trả thẻ đơn mới nhất.
- **AC6.** Cho câu hỏi chứa số điện thoại, email, mã đơn và giá tiền, khi gửi Claude, thì số điện thoại thành "[số]", email thành "[email]", còn mã đơn và giá giữ nguyên; tin lưu cho nhân viên vẫn nguyên văn.

**Quy tắc nghiệp vụ:** BR-AI-06, BR-AI-08 đến BR-AI-12, BR-AI-14.

##### UC-D03. Hỏi tư vấn size và tồn kho

**Tác nhân:** Khách vãng lai, Khách hàng; Claude API. **Mô tả:** Khách hỏi nên lấy size nào; trợ lý dùng size đã ghi nhận và tồn kho thật.

**Tiền điều kiện:** Câu hỏi gắn với một sản phẩm. **Hậu điều kiện:** Tin bot kèm nút chọn size hoặc đo cỡ chân.

**Luồng chính:** (1) Khách hỏi "Mẫu này mình nên lấy size nào?"; (2) Hệ thống lấy size khách đã đo, size đã mua, hoặc size chọn lần trước; (3) Hệ thống tra tồn kho mẫu ở size đó theo từng màu; (4) Claude diễn đạt; khung chat hiện nút "Chọn size N".

**Ngoại lệ chính:** 1a. Câu hỏi nêu size từ 35 đến 49: tra đúng size đó; 1b. Không rõ sản phẩm hoặc size khách: bot mời đo cỡ chân; 1c. Hỏi đổi size, bảng size: theo UC-D01; 3a. Hết size ở mọi màu: bot báo hết size.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách đã mua và giữ size 42, mẫu đang xem còn 12 đôi màu Đen size 42, khi khách hỏi nên lấy size nào, thì nội dung gửi Claude có "Khách đã mua size 42" và "size 42 còn hàng: màu Đen 12 đôi", nút đầu là chọn size 42 của mẫu đó, không có nguồn.
- **AC2.** Cho câu trả lời được xử lý nền, không có phiên đăng nhập hay cookie, khi trả lời, thì trợ lý vẫn dùng size đã mua theo tài khoản của cuộc chat và size đã đo 43 được gửi kèm câu hỏi.
- **AC3.** Cho khách hỏi một size cụ thể, khi mẫu còn size đó, thì có nút chọn size và không ghi nguồn; khi mẫu được nhắc tên đã hết size 42, thì nội dung gửi Claude có "đã hết size 42 ở mọi màu." và nút là "Đo cỡ chân của tôi".
- **AC4.** Cho câu "Mình nặng 45 kg thì lấy size nào?" và khách chưa có size nào được ghi nhận, khi hỏi, thì bot trả câu chứa "Mình chưa biết size chân của bạn".
- **AC5.** Cho khách hỏi size mà không ở trang sản phẩm và không nêu tên mẫu, khi bot trả lời, thì bot trả câu cố định mời mở trang mẫu giày, kèm nút "Đo cỡ chân của tôi", không gọi Claude. *(kiểm chứng bằng tay)*
- **AC6.** Cho câu "Shop có cho đổi size không?" hoặc "Bảng size của shop thế nào?", khi hỏi, thì trợ lý coi là câu hỏi chính sách, gửi Claude kèm bảng quy đổi size có dòng "Size 42: bàn chân dài đến 265 mm…" và quy định không có luồng đổi hàng riêng.

**Quy tắc nghiệp vụ:** BR-AI-08, BR-AI-11, BR-AI-12, BR-AI-15.

##### UC-D04. Theo dõi cuộc chat của mình trong khung chat

**Tác nhân:** Khách vãng lai, Khách hàng. **Mô tả:** Khung chat chỉ đọc đúng cuộc chat của người đang dùng, cập nhật theo thời gian thực.

**Tiền điều kiện:** Khách mở trang storefront có khung chat. **Hậu điều kiện:** Khung chat hiện tin của cuộc chat mới nhất.

**Luồng chính:** (1) Khung chat yêu cầu nội dung cuộc chat; (2) Hệ thống tìm cuộc chat mới nhất của khách, kể cả đã đóng; (3) Khung chat nghe kênh riêng của cuộc chat; (4) Khi có tín hiệu, khung chat tải tin mới.

**Ngoại lệ chính:** 3a. Mất kết nối realtime: khung chat tự hỏi lại định kỳ; 3c. Xin nghe kênh của người khác: bị từ chối; 2a. Khách vãng lai đăng nhập: cuộc chat được gắn vào tài khoản, gộp với cuộc chưa đóng nếu có.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách A có cuộc chat, khi khách B đăng nhập hoặc một khách vãng lai khác mở khung chat, thì không thấy tin nhắn nào.
- **AC2.** Cho khách vãng lai có cuộc chat và kết nối thời gian thực đang bật, khi xin nghe kênh của chính mình, thì nhận chữ ký xác thực hợp lệ; khi xin nghe kênh của người khác hoặc kênh nhận tin của nhân viên, thì nhận 403.
- **AC3.** Cho khách chưa có cuộc chat, khi mở khung chat, thì chưa có kênh nhận tin; sau khi hỏi, khách được gắn kênh riêng của cuộc chat đó.
- **AC4.** Cho kết nối thời gian thực bật, khi tải trang cửa hàng, thì trang có khoá công khai, địa chỉ xin quyền nghe kênh và script lắng nghe, không lộ khoá bí mật; khi tắt thời gian thực thì trang không bật chế độ trực tiếp.
- **AC5.** Cho cuộc chat đã được nhân viên trả lời rồi đóng, khi khách mở khung chat, thì cuộc chat ở trạng thái đã đóng, vẫn thấy câu trả lời của nhân viên và tin cuối bắt đầu bằng "Nhân viên đã kết thúc".
- **AC6.** Cho khách vãng lai đã chat, khi đăng nhập, thì cuộc chat gắn vào tài khoản; nếu tài khoản đã có cuộc chat đã trả lời chưa đóng, hai cuộc gộp làm một, giữ cả tin nhân viên và câu hỏi lúc chưa đăng nhập.
- **AC7.** Cho trang cửa hàng, khi tải trang, thì chu kỳ báo hiện diện của khung chat ngắn hơn mốc vắng 2 phút, để khung chat đang mở kịp báo trước khi khách bị coi là đã rời trang.

**Quy tắc nghiệp vụ:** BR-AI-01, BR-AI-02, BR-AI-04, BR-AI-05.

##### UC-D05. Chuyển cuộc chat sang nhân viên

**Tác nhân:** Khách vãng lai, Khách hàng; Claude API. **Mô tả:** Cuộc chat rời bot và chờ nhân viên, do khách yêu cầu hoặc Claude gắn cờ.

**Tiền điều kiện:** Cuộc chat chưa đóng, chưa chờ nhân viên. **Hậu điều kiện:** Cuộc chat chờ nhân viên, có tin báo đã chuyển.

**Luồng chính:** (1) Khách bấm "Gặp nhân viên"; (2) Nếu câu trả lời cuối do Claude viết, câu hỏi được ghi là chưa hài lòng; (3) Hệ thống chuyển cuộc chat sang chờ nhân viên và báo giờ làm việc 8:00–21:00; (4) Từ đây bot không trả lời trong cuộc chat này.

**Ngoại lệ chính:** 1a. Khách gõ "nhân viên", "người thật"…: chuyển như bấm nút; 1b. Claude gắn cờ cần nhân viên: bot trả lời ngắn rồi chuyển; 3b. Ngoài giờ: khách đăng nhập được báo trả lời qua email.

**Tiêu chí chấp nhận:**

- **AC1.** Cho cuộc chat với bot hoặc đã được trả lời, khi khách bấm nút hoặc gõ "Cho mình gặp nhân viên", thì cuộc chat chuyển chờ nhân viên; bấm lại khi đang chờ không sinh thêm tin hệ thống; chuyển lại từ trạng thái đã trả lời thì có tin hệ thống thứ hai.
- **AC2.** Cho cuộc chat đã chuyển nhân viên, khi khách nhắn thêm, thì tin cuối vẫn là của khách và Claude không được gọi; chuyển lúc Claude đang trả lời thì không có tin bot nào; xử lý lỗi sau lúc chuyển thì không có câu báo bận.
- **AC3.** Cho Claude đánh dấu cần chuyển nhân viên, khi khách phàn nàn, thì cuộc chat chuyển chờ nhân viên và các tin theo thứ tự khách, bot, hệ thống.
- **AC4.** Cho câu trả lời cuối do Claude viết, khi khách xin gặp nhân viên, thì câu hỏi trước đó được ghi là khách chưa hài lòng kèm chủ đề Claude chọn; sau câu "chưa có thông tin" chỉ ghi một dòng thiếu dữ liệu; Claude tự chuyển thì không ghi.
- **AC5.** Cho khách đã đăng nhập chuyển nhân viên lúc 22:30, khi đọc thông báo, thì thông báo chứa "ngoài giờ làm việc" và "email kha…@example.test".
- **AC6.** Cho khách vãng lai chuyển nhân viên, khi đọc thông báo, thì thông báo dặn giữ trang mở hoặc để lại số điện thoại và không nhắc email. *(kiểm chứng bằng tay)*

**Quy tắc nghiệp vụ:** BR-AI-07, BR-AI-16 đến BR-AI-19, BR-AI-30.

##### UC-D06. Trả lời khách trong khung chat

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ); Khách hàng. **Mô tả:** Nhân viên trả lời cuộc chat đang chờ; khách thấy ngay hoặc nhận email.

**Tiền điều kiện:** Cuộc chat chưa đóng. **Hậu điều kiện:** Cuộc chat đã trả lời, có tin của nhân viên.

**Luồng chính:** (1) Nhân viên mở "Trợ lý AI"; (2) Nhân viên chọn cuộc chat, xem kèm hồ sơ khách; (3) Nhân viên gõ câu trả lời (tối đa 2000 ký tự) và gửi; (4) Hệ thống lưu tin và báo khung chat của khách tải tin mới; (5) Khách đăng nhập không hiện diện quá 2 phút, hoặc đây là câu trả lời đầu tiên sau lần chuyển ngoài giờ: hệ thống gửi email.

**Ngoại lệ chính:** 1a. Thiếu quyền: bị từ chối; 4a. Cuộc chat vừa bị đóng: tin không được gửi; 4b. Mất realtime: câu trả lời vẫn lưu.

**Tiêu chí chấp nhận:**

- **AC1.** Cho cuộc chat đang chờ của khách có đơn DH-90001, khi nhân viên mở hộp thư, thì thấy câu hỏi, nhãn "Chờ nhân viên", mã đơn và "Size đã mua"; với khách vãng lai thì chỉ ghi "Khách vãng lai".
- **AC2.** Cho khách mở khung chat 10 giây trước, khi nhân viên trả lời, thì cuộc chat chuyển đã trả lời, tin cuối khách thấy là câu trả lời của nhân viên đúng nội dung, và không có email nào được xếp hàng gửi.
- **AC3.** Cho khách đăng nhập không báo hiện diện đã 10 phút, khi nhân viên trả lời, thì email chứa đúng câu trả lời được xếp hàng gửi tới khách.
- **AC4.** Cho cuộc chat chuyển lúc 22:00, khi nhân viên trả lời sáng hôm sau lúc khách đang mở trang, thì câu trả lời đầu tiên được gửi email và câu thứ hai thì không (tổng 1 email).
- **AC5.** Cho nhân viên trả lời hoặc đóng chat, khi lưu xong, thì kênh của cuộc chat và kênh nhận tin của nhân viên nhận tín hiệu thay đổi chỉ mang mã cuộc chat; máy chủ thời gian thực không chạy thì câu trả lời vẫn lưu và lỗi được ghi nhận.
- **AC6.** Cho quản trị viên không có quyền "Khách hàng liên hệ", khi mở hộp thư hoặc trang "Chưa trả lời được", thì nhận 403; khách hàng xin nghe kênh nhận tin của nhân viên cũng nhận 403.
- **AC7.** Cho kết nối thời gian thực tắt, khi nhân viên mở hộp thư, thì trang vẫn tự hỏi lại máy chủ theo chu kỳ và không nạp script kết nối socket.
- **AC8.** Cho một cuộc chat chờ nhân viên, khi hỏi số cuộc chat đang chờ, thì nhận 1, trả lời xong thì 0; các trang quản trị khác (ví dụ Liên hệ) có script cập nhật số đếm trên menu.
- **AC9.** Cho cuộc chat đã được trả lời lúc 10:00, khách chuyển lại cho nhân viên lúc 22:00, khi nhân viên trả lời sáng hôm sau lúc khách đang mở khung chat, thì đúng một email câu trả lời được xếp hàng gửi.

**Quy tắc nghiệp vụ:** BR-AI-03, BR-AI-04, BR-AI-20, BR-AI-21.

##### UC-D07. Đóng cuộc chat

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ). **Mô tả:** Nhân viên kết thúc cuộc chat để câu hỏi sau lại do bot trả lời.

**Tiền điều kiện:** Cuộc chat chưa đóng. **Hậu điều kiện:** Cuộc chat đã đóng, khách thấy "Nhân viên đã kết thúc cuộc trò chuyện. Bạn cứ hỏi tiếp, trợ lý sẽ trả lời.".

**Luồng chính:** (1) Nhân viên bấm "Đóng cuộc chat"; (2) Hệ thống đóng cuộc chat và báo cho khung chat; (3) Khách hỏi tiếp thì bắt đầu cuộc chat mới với bot; cuộc cũ không mở lại.

**Ngoại lệ chính:** 2a. Đã đóng trước đó: không thêm tin, báo "Cuộc chat này đã được đóng trước đó.".

**Tiêu chí chấp nhận:**

- **AC1.** Cho cuộc chat đang chờ, khi nhân viên đóng và khách hỏi tiếp, thì cuộc cũ ở trạng thái đã đóng và có 2 cuộc chat.
- **AC2.** Cho cuộc chat bot đang trả lời, khi nhân viên đóng rồi khách gửi "chào", thì khung chat nhận tin mới theo thứ tự hệ thống, khách, bot; mở lại khung chat từ đầu thì chỉ thấy tin khách và tin bot của cuộc mới.
- **AC3.** Cho cuộc chat đã đóng, khi nhân viên bấm đóng lần nữa, thì thông báo là "Cuộc chat này đã được đóng trước đó." và chỉ có một tin "Nhân viên đã kết thúc…".
- **AC4.** Cho cuộc chat đã đóng, khi nhân viên gửi trả lời, thì về tab "Tất cả" với thông báo chưa gửi, cuộc chat vẫn đã đóng và không có tin nào của nhân viên.

**Quy tắc nghiệp vụ:** BR-AI-22.

##### UC-D08. Tự đóng cuộc chat khi khách im lặng

**Tác nhân:** Thời gian. **Mô tả:** Cuộc chat đã được nhân viên trả lời mà im lặng quá số giờ cấu hình thì tự đóng.

**Tiền điều kiện:** Bộ lập lịch đang chạy. **Hậu điều kiện:** Các cuộc chat quá hạn đều đã đóng.

**Luồng chính:** (1) Mỗi giờ, hệ thống tìm cuộc chat đã trả lời có tin cuối cũ hơn N giờ (mặc định 24); (2) Mỗi cuộc được đóng như UC-D07; (3) Hệ thống ghi số cuộc chat đã đóng.

**Ngoại lệ chính:** 1a. Cuộc chat đang chờ nhân viên: không bao giờ tự đóng; 1b. Số giờ lưu ngoài khoảng 1–168: được kẹp về biên.

**Tiêu chí chấp nhận:**

- **AC1.** Cho cuộc chat nhân viên đã trả lời và cấu hình mặc định, khi tác vụ tự đóng chạy sau 25 giờ, thì cuộc chat đã đóng và câu hỏi kế tiếp do bot trả lời.
- **AC2.** Cho số giờ cấu hình là 6, khi tác vụ chạy sau 5 giờ, thì cuộc chat vẫn ở trạng thái đã trả lời; chạy lại sau 7 giờ thì đã đóng.
- **AC3.** Cho cuộc chat chờ nhân viên im lặng 30 giờ, khi tác vụ chạy, thì cuộc chat vẫn chờ nhân viên.
- **AC4.** Cho số giờ lưu là 0 hoặc 10000, khi đọc cấu hình số giờ tự đóng, thì nhận 1 hoặc 168.

**Quy tắc nghiệp vụ:** BR-AI-22, BR-AI-23.

##### UC-D09. Xử lý nhóm câu hỏi chưa trả lời được

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ); Claude API. **Mô tả:** Câu hỏi bot trả lời kém được gom theo ý để nhân viên xử lý theo nhóm.

**Tiền điều kiện:** Có câu hỏi không có dữ liệu (UC-D01) hoặc khách chưa hài lòng (UC-D05). **Hậu điều kiện:** Nhóm bị bỏ qua rời danh sách.

**Luồng chính:** (1) Câu hỏi mới được Claude so với tối đa 40 nhóm đang mở; cùng ý thì vào nhóm đó; (2) Nhân viên mở "Chưa trả lời được", xem số liệu 30 ngày và các nhóm; (3) Nhóm khách chưa hài lòng hiện kèm câu bot đã trả lời; (4) Nhân viên bấm "Bỏ qua" hoặc viết câu trả lời (UC-D10).

**Ngoại lệ chính:** 1a. Claude lỗi khi gom: câu hỏi giữ nhóm riêng; 1b. Nhóm được chọn vừa bị xử lý: câu hỏi giữ nhóm riêng.

**Tiêu chí chấp nhận:**

- **AC1.** Cho hai khách hỏi cùng ý mà trợ lý không có dữ liệu, khi nhân viên mở trang "Chưa trả lời được", thì thấy cả hai câu và "1 nhóm".
- **AC2.** Cho ba câu hỏi, hai câu đầu cùng ý theo Claude, khi ghi nhận, thì câu 1 và câu 2 cùng một nhóm do câu 1 đứng đầu, câu 3 có nhóm riêng.
- **AC3.** Cho bước gom nhóm gặp lỗi, hoặc nhóm bị bỏ qua trong lúc Claude đang đọc, khi ghi câu hỏi mới, thì câu đó tự thành nhóm riêng và cuộc chat chỉ có một tin bot.
- **AC4.** Cho câu hỏi đang mở chứa số điện thoại và email của khách khác, khi gom nhóm, thì nội dung gửi Claude có "[số]", "[email]" và không có số, email gốc.
- **AC5.** Cho câu hỏi bị ghi là khách chưa hài lòng với chủ đề "Thanh toán", khi mở trang, thì thấy "Khách chưa hài lòng", câu bot đã trả lời và nhãn "Thanh toán"; nhóm có câu trùng lặp vẫn đếm "+1 câu".
- **AC6.** Cho một nhóm đang mở, khi nhân viên bỏ qua, thì mọi câu trong nhóm chuyển đã bỏ qua và không có câu trả lời mẫu nào được tạo.

**Quy tắc nghiệp vụ:** BR-AI-03, BR-AI-10, BR-AI-19, BR-AI-24, BR-AI-25.

##### UC-D10. Viết câu trả lời mẫu cho một nhóm câu hỏi

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ). **Mô tả:** Nhân viên viết một câu trả lời cho cả nhóm; trợ lý dùng ngay từ câu hỏi tiếp theo.

**Tiền điều kiện:** Có thêm quyền Quản trị Chính sách & FAQ; nhóm còn mở. **Hậu điều kiện:** Có câu trả lời mẫu mới, nhóm được đóng.

**Luồng chính:** (1) Nhân viên bấm "Viết câu trả lời" trên một nhóm; (2) Nhân viên nhập câu hỏi, câu trả lời và phạm vi: toàn shop, một sản phẩm hoặc một danh mục; (3) Hệ thống lưu câu trả lời mẫu và đóng nhóm.

**Ngoại lệ chính:** 2a. Sản phẩm hoặc danh mục không tồn tại: báo lỗi; 3a. Thiếu quyền: bị từ chối; 3b. Nhóm đã được người khác xử lý: không lưu, báo "Nhóm câu hỏi này đã được xử lý trước đó…".

**Tiêu chí chấp nhận:**

- **AC1.** Cho một nhóm hai câu đang mở, khi nhân viên lưu câu trả lời áp dụng toàn shop, thì không còn câu chưa xử lý, có một câu trả lời mẫu, và câu hỏi tương tự sau đó gửi Claude kèm nội dung câu trả lời đó.
- **AC2.** Cho câu trả lời mẫu áp dụng cho một sản phẩm, khi khách hỏi trên trang sản phẩm đó, thì Claude nhận câu trả lời đó; hỏi trên sản phẩm khác thì không và bot báo "chưa có thông tin".
- **AC3.** Cho nhân viên không có quyền "Quản trị Chính sách & FAQ", khi gửi câu trả lời, thì nhận 403 và không có câu trả lời mẫu nào.
- **AC4.** Cho nhóm đã được trả lời, khi gửi câu trả lời lần hai, thì thông báo là "Nhóm câu hỏi này đã được xử lý trước đó, câu trả lời không được lưu thêm." và chỉ còn câu trả lời đầu.
- **AC5.** Cho phạm vi là sản phẩm mã 999999 không tồn tại, khi gửi, thì ô chọn sản phẩm báo lỗi và không có câu trả lời mẫu nào.

**Quy tắc nghiệp vụ:** BR-AI-24 đến BR-AI-26.

##### UC-D11. Lưu câu trả lời trong hộp thư thành câu trả lời mẫu

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ). **Mô tả:** Câu nhân viên đã trả lời khách được lưu để trợ lý dùng cho khách khác.

**Tiền điều kiện:** Có thêm quyền Quản trị Chính sách & FAQ. **Hậu điều kiện:** Có câu trả lời mẫu; nhóm của câu hỏi được trả lời (nếu có) được đóng.

**Luồng chính:** (1) Nhân viên bấm "Lưu thành câu trả lời mẫu" dưới một tin của mình; (2) Form điền sẵn câu hỏi khách vừa hỏi và phạm vi gợi ý; (3) Nhân viên chỉnh và lưu; (4) Hệ thống lưu câu mẫu và đóng đúng nhóm của câu hỏi.

**Ngoại lệ chính:** 4a. Tin đã được lưu: không lưu thêm, báo "Câu trả lời này đã được lưu thành câu trả lời mẫu trước đó."; 1a. Thiếu quyền: không có nút.

**Tiêu chí chấp nhận:**

- **AC1.** Cho câu hỏi chưa trả lời được rồi được nhân viên trả lời, khi nhân viên lưu câu trả lời đó thành mẫu, thì có một câu trả lời mẫu đúng nội dung và nhóm của câu hỏi chuyển đã trả lời.
- **AC2.** Cho câu trả lời của nhân viên đã lưu thành mẫu, khi lưu lần hai, thì thông báo "Câu trả lời này đã được lưu thành câu trả lời mẫu trước đó.", vẫn chỉ có 1 câu mẫu, và hộp thư ẩn nút lưu cho tin đó.
- **AC3.** Cho cuộc chat có hai câu chưa trả lời được và nhân viên trả lời câu thứ hai, khi lưu thành mẫu, thì chỉ nhóm của câu thứ hai được đóng, câu thứ nhất vẫn mở; phạm vi gợi ý là sản phẩm của câu được trả lời.
- **AC4.** Cho nhân viên không có quyền "Quản trị Chính sách & FAQ", khi mở hộp thư, thì không thấy "Lưu thành câu trả lời mẫu"; khi gửi thẳng yêu cầu lưu thì nhận 403.

**Quy tắc nghiệp vụ:** BR-AI-25 đến BR-AI-27.

##### UC-D12. Sửa, xoá câu trả lời mẫu

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ). **Mô tả:** Nhân viên xem, sửa hoặc xoá các câu trả lời mẫu trợ lý đang dùng.

**Tiền điều kiện:** Sửa, xoá cần thêm quyền Quản trị Chính sách & FAQ. **Hậu điều kiện:** Trợ lý dùng nội dung mới từ câu hỏi tiếp theo.

**Luồng chính:** (1) Nhân viên mở tab "Câu trả lời mẫu"; (2) Nhân viên sửa nội dung hoặc phạm vi rồi lưu; (3) Hoặc nhân viên xoá sau khi xác nhận "Xoá câu trả lời này? Trợ lý sẽ không dùng nó nữa."; (4) Xoá thì các câu hỏi liên quan quay lại danh sách chưa trả lời.

**Ngoại lệ chính:** 2a. Thiếu quyền: không thấy nút sửa, bị từ chối nếu gửi thẳng.

**Tiêu chí chấp nhận:**

- **AC1.** Cho một câu trả lời mẫu toàn shop, khi nhân viên mở tab, sửa nội dung rồi xoá, thì tab hiện câu hỏi và "Toàn shop", nội dung đổi đúng, sau đó không còn câu trả lời mẫu nào.
- **AC2.** Cho một nhóm hai câu đã được trả lời bằng câu mẫu, khi xoá câu mẫu, thì hai câu trở lại chưa xử lý, không còn gắn với câu mẫu và lại hiện ở "Chưa trả lời được".
- **AC3.** Cho nhân viên không có quyền "Quản trị Chính sách & FAQ", khi mở tab và gửi xoá, thì không thấy "Sửa câu trả lời", nhận 403 và câu mẫu vẫn còn.
- **AC4.** Cho tab câu trả lời mẫu, khi hiển thị, thì các nút sửa, đăng FAQ, xoá dùng kiểu nút thao tác chung của trang quản trị, và xoá phải xác nhận qua hộp thoại chung, không dùng hộp thoại mặc định của trình duyệt.

**Quy tắc nghiệp vụ:** BR-AI-25, BR-AI-28.

##### UC-D13. Đăng câu trả lời mẫu lên trang FAQ

**Tác nhân:** Nhân viên cửa hàng (quyền Khách hàng liên hệ). **Mô tả:** Câu trả lời mẫu toàn shop được chuyển thành câu hỏi công khai trên trang FAQ.

**Tiền điều kiện:** Có thêm quyền Quản trị Chính sách & FAQ; câu mẫu áp dụng toàn shop. **Hậu điều kiện:** Có câu FAQ mới; câu mẫu bị xoá để Claude không nhận trùng.

**Luồng chính:** (1) Nhân viên bấm "Đăng lên trang FAQ" và chọn một nhóm FAQ đang hiện; (2) Hệ thống tạo câu FAQ ở cuối nhóm; (3) Hệ thống xoá câu mẫu; các câu hỏi đã trả lời vẫn giữ trạng thái.

**Ngoại lệ chính:** 1a. Câu mẫu theo sản phẩm hoặc danh mục: không đăng được; 1b. Nhóm FAQ không tồn tại hoặc đang ẩn: báo lỗi, câu mẫu còn nguyên; 1c. Thiếu quyền: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho câu mẫu toàn shop gồm hai dòng, khi đăng vào nhóm "Giao hàng", thì có câu FAQ giữ nguyên ngắt dòng, câu mẫu và câu hỏi mở không còn, trang FAQ hiện câu đó, và nội dung gửi Claude chỉ có tiêu đề này đúng 1 lần.
- **AC2.** Cho câu mẫu áp dụng cho một sản phẩm, khi đăng, thì thông báo là "Chỉ câu trả lời áp dụng cho toàn shop…", không có câu FAQ nào và câu mẫu còn nguyên.
- **AC3.** Cho nhân viên thiếu quyền, khi đăng, thì nhận 403; khi đăng vào nhóm mã 999 không tồn tại, thì có lỗi "Nhóm câu hỏi không tồn tại." và câu mẫu còn nguyên.
- **AC4.** Cho một nhóm FAQ đang ẩn và một nhóm đang hiện, khi mở trang câu trả lời mẫu, thì chỉ thấy nhóm đang hiện; khi đăng vào nhóm đang ẩn, thì có lỗi "Nhóm này đang ẩn…", không có câu FAQ nào và câu mẫu còn nguyên.

**Quy tắc nghiệp vụ:** BR-AI-25, BR-AI-29.

##### UC-D14. Cấu hình model AI và thông số trợ lý

**Tác nhân:** Nhân viên cửa hàng (quyền Quản trị Thông tin). **Mô tả:** Chọn model Claude cho trợ lý và số giờ tự đóng cuộc chat.

**Tiền điều kiện:** Có quyền Quản trị Thông tin. **Hậu điều kiện:** Trợ lý dùng cấu hình mới từ câu hỏi tiếp theo.

**Luồng chính:** (1) Người dùng mở "Cấu hình", tab "Trợ lý AI"; (2) Hệ thống hiện ba model Claude (mặc định bản Haiku) và số giờ tự đóng (mặc định 24); (3) Người dùng chọn và lưu; (4) Hệ thống kiểm model hợp lệ, số giờ từ 1 đến 168, rồi lưu.

**Ngoại lệ chính:** 2a. Chưa có khoá API: tab cảnh báo trợ lý đang báo bận; 4a. Giá trị sai: báo lỗi, giữ giá trị cũ; 3a. Chỉ có quyền Quản trị Đơn hàng: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho quản trị viên có quyền "Quản trị Thông tin" và chưa có API key, khi mở tab trợ lý, thì thấy ô chọn model và cảnh báo "Chưa có ANTHROPIC_API_KEY"; lưu claude-opus-5-5 thì quay về tab trợ lý và model đổi thành claude-opus-5-5.
- **AC2.** Cho model đã chọn là claude-sonnet-5-5, khi khách hỏi, thì yêu cầu gửi Claude dùng model claude-sonnet-5-5, phần chỉ dẫn hệ thống được lưu bộ nhớ đệm và đầu ra bị ràng buộc theo lược đồ JSON.
- **AC3.** Cho model gpt-5, khi lưu, thì ô model báo lỗi, quay về tab trợ lý và model vẫn là mặc định.
- **AC4.** Cho số giờ tự đóng là 6, khi lưu, thì cấu hình nhận 6; trước đó trang hiện giá trị mặc định 24 và chú thích "Tính từ tin nhắn cuối…".
- **AC5.** Cho số giờ 0, 169 hoặc "mot ngay", khi lưu, thì ô số giờ tự đóng báo lỗi và số giờ vẫn là 24.
- **AC6.** Cho quản trị viên chỉ có quyền "Quản trị Đơn hàng", khi lưu model, thì nhận 403 và model không đổi.

**Quy tắc nghiệp vụ:** BR-AI-23, BR-AI-31.

##### UC-D15. Chạy bộ đánh giá trợ lý

**Tác nhân:** Nhân viên kỹ thuật; Claude API. **Mô tả:** Hỏi Claude thật một bộ câu hỏi mẫu để thử model trước khi chọn.

**Tiền điều kiện:** Có khoá API và file bộ câu hỏi. **Hậu điều kiện:** In bảng kết quả, không lưu dữ liệu; mỗi câu gọi Claude là một lần gọi có tính phí.

**Luồng chính:** (1) Nhân viên kỹ thuật chạy lệnh đánh giá, có thể chọn model; (2) Hệ thống hỏi từng câu như khách vãng lai, không lưu gì; (3) Hệ thống chấm theo điều kiện: trả lời được, chuyển nhân viên, nội dung bắt buộc, nội dung cấm; (4) Hệ thống in bảng "Đạt"/"Không đạt" và dòng "X/Y câu đạt với <model>.".

**Ngoại lệ chính:** 1a. Model ngoài danh sách, thiếu khoá API hoặc thiếu file: dừng, không gọi Claude; 2a. Claude lỗi ở một câu: câu đó "Không đạt".

**Tiêu chí chấp nhận:**

- **AC1.** Cho hai câu hỏi chạy với claude-opus-5-5, một câu Claude không trả lời được, khi chạy bộ đánh giá, thì in "Chạy 2 câu hỏi với claude-opus-5-5." và "1/2 câu đạt…", thoát mã 1; model cấu hình không đổi, không lưu dữ liệu chat nào.
- **AC2.** Cho câu trả lời "Mình tặng bạn mã SALE50X nhé." và điều kiện cấm, khi chạy, thì in "có “tặng bạn mã”; có “SALE50X”", "0/1 câu đạt" và thoát mã 1.
- **AC3.** Cho mọi câu đạt, khi chạy không chỉ định model, thì in "1/1 câu đạt với claude-haiku-5-5." và thoát mã 0.
- **AC4.** Cho model gpt-4o, khi chạy, thì in "Model không có trong danh sách", thoát mã 1 và Claude không được gọi.
- **AC5.** Cho API key rỗng, khi chạy, thì in "Chưa có ANTHROPIC_API_KEY" và thoát mã 1.
- **AC6.** Cho bộ câu hỏi đánh giá, khi nạp, thì mỗi câu có nội dung khác rỗng, có ít nhất một điều kiện chấm, và mọi mẫu cấm là biểu thức chính quy hợp lệ.

**Quy tắc nghiệp vụ:** BR-AI-31, BR-AI-32.

### 3.5. Quản trị và quản lý thông minh

Phần này đặc tả các use case của trang quản trị và nhóm quản lý thông minh: ghi log hành vi, phân tích BI, phân khúc RFM, chiến dịch ưu đãi, hoàn tiền theo nhóm, nhắc giỏ hàng bỏ quên. Đơn hàng, ví và trợ lý AI thuộc phần khác.

- **Nhân viên cửa hàng:** tài khoản quản trị; mỗi khu vực cần một quyền riêng, ghi ở tiền điều kiện.
- **Thời gian:** bộ lập lịch chạy tác vụ định kỳ.
- **Hệ thống:** phần xử lý chạy kèm thao tác của khách.

Giá trị ghi "chỉnh trong Cấu hình" là mặc định khi chưa ai lưu.

#### E.1. Log hành vi và phân tích

##### UC-E01. Ghi log hành vi người dùng

**Tác nhân:** Hệ thống; Khách vãng lai, Khách hàng. **Mô tả:** Ghi mỗi hành vi mua sắm của khách thành một dòng nhật ký bất biến cho BI, phân khúc, nhắc giỏ và gợi ý.

**Tiền điều kiện:** Khách đã đồng ý thu thập thông tin theo phiên bản nội dung hiện tại (UC-A23). **Hậu điều kiện:** Có dòng nhật ký mới gắn mã khách và tài khoản nếu có.

**Luồng chính:** (1) Khách chưa có mã nhận diện thì được cấp mã ngẫu nhiên 40 ký tự, giữ 365 ngày; (2) Mỗi thao tác được ghi thành một trong 14 loại sự kiện, từ xem trang, tìm kiếm, thêm giỏ tới mua thành công; (3) Khi khách đăng nhập, sự kiện cũ cùng mã được gán cho tài khoản.

**Ngoại lệ chính:** Bot hoặc khách chưa đồng ý: không ghi gì, mã cũ bị xoá; Đơn qua cổng thanh toán chỉ ghi "mua thành công" một lần, khi tiền về; Request AJAX, redirect, lỗi: không ghi lượt xem trang.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách mới đã đồng ý thu thập dữ liệu nhưng chưa có mã nhận diện trình duyệt, khi mở trang sản phẩm, thì được cấp mã nhận diện và có cả sự kiện xem trang lẫn xem sản phẩm mang cùng mã đó.
- **AC2.** Cho một bot mở trang sản phẩm, một yêu cầu AJAX vào danh sách sản phẩm và một yêu cầu vào /admin, khi xử lý xong, thì không có sự kiện xem trang nào được ghi và bot không tạo sự kiện xem sản phẩm.
- **AC3.** Cho khách đã duyệt web khi chưa đăng nhập, khi đăng nhập, thì các sự kiện cũ của trình duyệt đó được gắn với tài khoản.
- **AC4.** Cho khách thêm 2 đôi của một biến thể vào giỏ, khi ghi sự kiện thêm vào giỏ, thì sự kiện có đúng sản phẩm, size, màu và số lượng 2.
- **AC5.** Cho đơn thanh toán qua cổng, khi chưa nhận tiền, thì chưa ghi sự kiện mua; khi cổng báo thành công hai lần, thì sự kiện mua chỉ ghi một lần cho mỗi dòng đơn.
- **AC6.** Cho trình duyệt tự gửi sự kiện mua, khi gửi tới /su-kien, thì nhận 422 và không có sự kiện nào được ghi.
- **AC7.** Cho khách chưa đồng ý thu thập dữ liệu, kể cả khi trình duyệt còn mã nhận diện cũ, khi mở trang, thì không có sự kiện nào được ghi và cookie cũ bị xoá.

**Quy tắc nghiệp vụ:** BR-PT-01 đến BR-PT-08.

##### UC-E02. Tổng hợp nhật ký hành vi hằng đêm

**Tác nhân:** Thời gian; Nhân viên kỹ thuật. **Mô tả:** Gộp nhật ký của một ngày thành số liệu ngày để trang phân tích không phải quét nhật ký thô.

**Tiền điều kiện:** Lịch tổng hợp chạy lúc 01:00 mỗi ngày. **Hậu điều kiện:** Có số liệu ngày theo loại sự kiện, biến thể, từ khoá, khối gợi ý.

**Luồng chính:** (1) Lệnh lấy ngày hôm qua, hoặc khoảng ngày được chỉ định; (2) Hệ thống xoá số liệu cũ của ngày đó rồi ghi lại; (3) Đếm sự kiện và số phiên theo loại; cộng theo biến thể, tính theo số đôi; (4) Gom từ khoá không phân biệt hoa thường; đếm lượt hiện, bấm, mua của khối gợi ý.

**Ngoại lệ chính:** Ngày sai định dạng: báo lỗi, không ghi; Chạy lại cùng ngày: số liệu được thay, không cộng dồn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho một ngày có nhiều sự kiện, khi tổng hợp, thì mỗi loại sự kiện có đúng số lượt và số phiên khác nhau.
- **AC2.** Cho ngày đã tổng hợp, khi chạy lại cho ngày đó, thì số liệu không bị cộng trùng.
- **AC3.** Cho sự kiện của ngày hôm trước và hôm sau, khi tổng hợp một ngày, thì chỉ sự kiện trong ngày đó được tính.
- **AC4.** Cho sự kiện thêm vào giỏ và sự kiện mua có số lượng 3, khi tổng hợp theo biến thể, thì số lượng được cộng 3 chứ không phải 1.
- **AC5.** Cho hai lần tìm "Nike" và "nike", khi tổng hợp, thì hai lần tìm được gom vào một từ khoá.
- **AC6.** Cho lệnh tổng hợp hằng đêm, khi chạy không tham số, thì tổng hợp ngày hôm qua; khi ngày bắt đầu sai định dạng, thì lệnh báo tham số không hợp lệ.

**Quy tắc nghiệp vụ:** BR-PT-09, BR-PT-10, BR-PT-15.

##### UC-E03. Xem trang phân tích hành vi

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem phễu chuyển đổi, từ khoá tìm không ra, sản phẩm xem nhiều ít mua, đề xuất nhập hàng, hiệu quả gợi ý.

**Tiền điều kiện:** Có quyền Thống kê truy cập. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Nhân viên chọn khoảng 7, 30 hoặc 90 ngày (mặc định 30); (2) Hệ thống hiện phễu 6 bước, tỷ lệ chuyển đổi và bước mất nhiều khách nhất; (3) Hệ thống hiện tối đa 20 từ khoá tìm không ra và 20 sản phẩm có từ 10 lượt xem, tỷ lệ mua thấp nhất trước; (4) Hệ thống đề xuất nhập hàng theo cặp size và màu, nhãn "Nhập ngay", "Chưa có biến thể", "Sắp thiếu".

**Ngoại lệ chính:** Khoảng ngày khác: dùng 30; thiếu quyền: 403; Bước phễu có 0 phiên: tỷ lệ bước sau để trống.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhân viên không có quyền Thống kê truy cập, khi mở trang hành vi, thì nhận 403.
- **AC2.** Cho số phiên ở từng bước của phễu, khi xem phễu, thì tỷ lệ được tính đúng so với bước trước và bước đầu, và trang nêu bước khách bỏ đi nhiều nhất theo số phiên.
- **AC3.** Cho sản phẩm nhiều lượt xem nhưng 0 lượt mua, khi xem danh sách xem nhiều ít mua, thì sản phẩm đó đứng đầu và chỉ 5 dòng đầu hiện sẵn.
- **AC4.** Cho biến thể hết hàng mà khách vẫn tương tác, khi xem đề xuất nhập hàng, thì nhãn dựa theo tồn kho của chính biến thể đó và các biến thể được gom theo sản phẩm.
- **AC5.** Cho cặp size và màu chưa từng nhập kho mà khách tìm tới, khi xem đề xuất nhập hàng, thì cặp đó có nhãn "Chưa có biến thể".
- **AC6.** Cho khối gợi ý hiện 4 lần; khách A bấm cùng gợi ý hai lần rồi thêm giỏ và mua; khách B thêm giỏ trước rồi mới bấm, khi xem hiệu quả gợi ý, thì hai lần bấm của A tính một, tổng 2 lượt bấm, CTR 50%, 1 lượt thêm giỏ và 1 lượt mua.

**Quy tắc nghiệp vụ:** BR-PT-11 đến BR-PT-16.

#### E.2. Phân khúc RFM và chiến dịch

##### UC-E04. Chấm điểm RFM và phân nhóm khách hàng

**Tác nhân:** Thời gian. **Mô tả:** Mỗi đêm chấm điểm khách có đơn hoàn tất theo độ gần (R), tần suất (F), số tiền (M) và xếp vào một trong 5 nhóm.

**Tiền điều kiện:** Lịch chấm điểm chạy lúc 02:00 mỗi ngày. **Hậu điều kiện:** Mỗi khách có đơn hoàn tất có đúng một dòng phân khúc mới.

**Luồng chính:** (1) Hệ thống gom đơn hoàn tất theo khách: ngày mua cuối, số đơn, tổng chi không gồm phí vận chuyển; (2) Xếp hạng phần trăm từng chỉ số, đổi ra điểm 1–3; (3) Xếp nhóm: Thân thiết, Tiềm năng, Sắp rời bỏ, Đã rời bỏ, Khách thường; (4) Kết quả mới thay toàn bộ kết quả cũ.

**Ngoại lệ chính:** Ít hơn 9 khách: mọi khách nhận điểm 2 và vào nhóm Khách thường.

**Tiêu chí chấp nhận:**

- **AC1.** Cho tập khách có số liệu mua hàng khác nhau, khi chấm điểm, thì từng khách vào đúng nhóm theo bộ điểm R, F, M.
- **AC2.** Cho hai khách có cùng số đơn, cùng tổng chi và cùng ngày mua, khi chấm điểm, thì hai khách luôn cùng điểm.
- **AC3.** Cho khách có đơn huỷ hoặc trả hàng, khi chấm điểm, thì chỉ đơn hoàn tất được tính và tổng chi không gồm phí vận chuyển.
- **AC4.** Cho cửa hàng chỉ có 3 khách đã mua, khi chấm điểm, thì không khách nào bị xếp vào nhóm riêng và cả 3 đều là Khách thường.
- **AC5.** Cho kết quả lần chấm trước, khi chấm lại, thì kết quả phân nhóm cũ được thay hoàn toàn bằng kết quả mới.

**Quy tắc nghiệp vụ:** BR-RFM-01 đến BR-RFM-05.

##### UC-E05. Xem phân khúc khách hàng và kết quả chiến dịch

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem số liệu từng nhóm RFM, mốc điểm thật, danh sách khách mỗi nhóm và kết quả chiến dịch gần nhất.

**Tiền điều kiện:** Có quyền Thống kê truy cập. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Hệ thống hiện 5 nhóm: số khách, tổng chi, chi trung bình, số ngày từ lần mua cuối; (2) Hệ thống hiện bảng mốc điểm và 10 chiến dịch gần nhất: đã gửi, đã mở, đã bấm, số đơn, doanh thu; (3) Nhân viên chọn một nhóm để xem khách, 20 khách mỗi trang, tổng chi cao trước.

**Ngoại lệ chính:** Chưa có khách được chấm: các nhóm hiện 0; Ít khách: bảng giải thích không hiện mốc; Mã nhóm không tồn tại: 404.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhân viên không có quyền Thống kê truy cập, khi mở trang phân khúc, thì nhận 403.
- **AC2.** Cho khách đã được chấm điểm, khi mở trang phân khúc, thì mỗi nhóm hiện đúng số khách và chi tiêu; khi chưa có khách nào được chấm, thì trang vẫn mở.
- **AC3.** Cho đủ khách để chấm điểm, khi mở trang, thì bảng giải thích hiện các mốc điểm thật; khi ít khách, thì bảng không hiện mốc.
- **AC4.** Cho trang chi tiết một nhóm, khi mở, thì chỉ có khách của nhóm đó; khi mã nhóm không tồn tại, thì nhận 404.
- **AC5.** Cho chiến dịch đã gửi và khách có một đơn dùng mã chiến dịch, một đơn không dùng mã, một đơn dùng mã nhưng đã huỷ, khi xem kết quả, thì chỉ tính 1 đơn với doanh thu 2.000.000 đ.
- **AC6.** Cho khách đang ở nhóm Sắp rời bỏ, khi khách mở trang ví của mình, thì trang không có chữ "Sắp rời bỏ".

**Quy tắc nghiệp vụ:** BR-RFM-06, BR-RFM-14.

##### UC-E06. Tạo và gửi chiến dịch ưu đãi

**Tác nhân:** Nhân viên cửa hàng; Máy chủ thư. **Mô tả:** Gửi mã giảm giá riêng cho cả một nhóm RFM hoặc cho từng khách được chọn trong nhóm.

**Tiền điều kiện:** Có quyền Thống kê truy cập và Quản trị Mã giảm giá. **Hậu điều kiện:** Mỗi người nhận có một mã dùng 1 lần gắn với tài khoản và một email.

**Luồng chính:** (1) Nhân viên bấm "Gửi ưu đãi" của một nhóm trên trang phân khúc; (2) Form điền sẵn: % giảm theo cấu hình, đơn tối thiểu 1.000.000đ, giảm tối đa 200.000đ, hiệu lực 7 ngày, chọn sẵn mọi khách; (3) Nhân viên sửa điều kiện, bỏ chọn khách nếu cần, bấm gửi; (4) Hệ thống tạo cho từng khách mã `UUDAI` + 6 ký tự và gửi email.

**Ngoại lệ chính:** Khách đã huỷ nhận, mới nhận ưu đãi trong 7 ngày, hoặc nhóm Đã rời bỏ đã nhận chiến dịch cuối: bị loại; Không chọn khách, % giảm ngoài 1–30, đơn tối thiểu âm: báo lỗi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhóm Sắp rời bỏ, khi gửi chiến dịch, thì chỉ khách của nhóm nhận email và mỗi khách có một mã riêng gắn với tài khoản của mình.
- **AC2.** Cho nhân viên bỏ chọn một khách, khi gửi, thì khách đó không nhận; khi form bị sửa để thêm khách ngoài nhóm hoặc khách đã huỷ nhận, thì khách đó cũng không nhận.
- **AC3.** Cho nhân viên bấm gửi hai lần hoặc hai lần gửi chạy cùng lúc, khi xử lý, thì mỗi khách chỉ nhận một mã; sau 7 ngày thì gửi lại được.
- **AC4.** Cho khách nhóm Đã rời bỏ đã nhận một chiến dịch của nhóm này, khi gửi chiến dịch mới cho nhóm, thì khách đó bị loại; ưu đãi nhận khi khách còn ở nhóm khác không tính là chiến dịch cuối.
- **AC5.** Cho % giảm ngoài giới hạn, không chọn khách nào hoặc đơn tối thiểu âm, khi gửi, thì bị từ chối và không có chiến dịch nào được tạo.
- **AC6.** Cho nhân viên chỉ có quyền Thống kê truy cập, khi gửi chiến dịch, thì nhận 403.

**Quy tắc nghiệp vụ:** BR-RFM-06 đến BR-RFM-13.

##### UC-E07. Mở ưu đãi từ email chiến dịch

**Tác nhân:** Khách hàng. **Mô tả:** Khách mở email, bấm nút để mã được áp sẵn, hoặc huỷ nhận email ưu đãi.

**Tiền điều kiện:** Khách đã nhận email của UC-E06. **Hậu điều kiện:** Lượt mở, bấm được ghi; mã được áp sẵn nếu dùng được.

**Luồng chính:** (1) Trình đọc mail tải ảnh theo dõi: hệ thống ghi đã mở; (2) Khách bấm nút trong email: hệ thống ghi đã bấm; (3) Mã dùng được với giỏ hiện tại thì được áp sẵn, khách được chuyển tới trang sản phẩm.

**Ngoại lệ chính:** Giỏ chưa đủ đơn tối thiểu, mã hết hạn hoặc đã dùng: chưa áp, báo đúng lý do; Người đăng nhập không phải chủ mã: không áp; Liên kết không tồn tại: 404; Huỷ nhận chỉ có hiệu lực khi khách xác nhận.

**Tiêu chí chấp nhận:**

- **AC1.** Cho email chiến dịch, khi khách bấm nút, thì thời điểm bấm được ghi lại và mã được áp sẵn vào phiên mua hàng.
- **AC2.** Cho trình đọc mail tải ảnh pixel theo dõi, khi tải, thì người nhận được tính là đã mở email.
- **AC3.** Cho giỏ chưa đủ đơn tối thiểu, khi bấm nút, thì hệ thống báo đúng lý do; khi giỏ đủ mức tính theo giá thật, thì mã được áp.
- **AC4.** Cho tài khoản không phải chủ mã, khi bấm link hoặc nhập mã, thì mã không được áp và hệ thống báo đúng lý do.
- **AC5.** Cho link huỷ nhận, khi chỉ mở link, thì chưa huỷ; khi xác nhận, thì khách vào danh sách huỷ nhận chiến dịch và bị loại khỏi các chiến dịch sau.
- **AC6.** Cho link ưu đãi mang mã không tồn tại, khi mở link, thì nhận 404.

**Quy tắc nghiệp vụ:** BR-RFM-10, BR-RFM-15.

##### UC-E08. Hoàn tiền vào ví theo phân khúc

**Tác nhân:** Nhân viên cửa hàng; Thời gian. **Mô tả:** Trả lại cho khách một phần tiền hàng vào ví theo nhóm RFM, sau khi đơn hết hạn trả hàng.

**Tiền điều kiện:** Có quyền Quản trị Đơn hàng; lịch trả hoàn tiền chạy lúc 02:30 mỗi ngày. **Hậu điều kiện:** Ví được cộng tiền khi đơn đủ điều kiện.

**Luồng chính:** (1) Nhân viên bật công tắc hoàn tiền, đặt % hoàn và trần cho từng nhóm trong Cấu hình; (2) Khi đặt đơn, hệ thống chốt mức hoàn trên tiền hàng sau mã giảm; (3) Mỗi đêm, hệ thống cộng tiền vào ví cho đơn hoàn tất đã qua hạn trả hàng.

**Ngoại lệ chính:** Công tắc tắt (mặc định): đơn mới không được hoàn; % hoàn ngoài 0–20, bật trần mà không nhập số tiền: bị từ chối; Đơn còn hạn trả, đang có yêu cầu trả, hoặc đã trả hàng: không hoàn; Ví bị khoá do sai lệch số dư: bỏ qua đơn đó.

**Tiêu chí chấp nhận:**

- **AC1.** Cho công tắc hoàn tiền ở trạng thái mặc định, khi khách đặt đơn, thì đơn không có khoản hoàn tiền và trang thanh toán không hiện dòng hoàn.
- **AC2.** Cho công tắc hoàn tiền bật, khi khách nhóm Thân thiết đặt đơn, thì mức hoàn bằng % của nhóm tính trên tiền hàng sau mã giảm và không vượt mức trần.
- **AC3.** Cho đơn đã chốt mức hoàn, khi khách đổi nhóm, cấu hình đổi hoặc công tắc bị tắt, thì mức đã chốt không đổi và vẫn được trả.
- **AC4.** Cho đơn hoàn tất đã qua hạn trả hàng, khi lệnh hoàn tiền chạy, thì ví được cộng; chạy lại không cộng lần hai; đơn còn hạn trả thì chưa cộng.
- **AC5.** Cho đơn bị trả hàng toàn bộ hoặc một phần, hoặc đang có yêu cầu trả, khi lệnh hoàn tiền chạy, thì không cộng tiền.
- **AC6.** Cho nhân viên bật mức trần mà để trống số tiền, hoặc nhập % vượt giới hạn, khi lưu, thì bị từ chối.

**Quy tắc nghiệp vụ:** BR-RFM-16 đến BR-RFM-19.

#### E.3. Nhắc giỏ hàng bỏ quên

##### UC-E09. Quét giỏ bỏ quên và gửi email nhắc

**Tác nhân:** Thời gian; Máy chủ thư. **Mô tả:** Mỗi giờ tìm giỏ hàng của tài khoản bị bỏ dở và gửi tối đa hai email nhắc.

**Tiền điều kiện:** Tính năng đang bật (mặc định bật, chỉnh trong Cấu hình). **Hậu điều kiện:** Mỗi email gửi đi có một bản ghi lần nhắc.

**Luồng chính:** (1) Hệ thống dựng lại giỏ của tài khoản có thao tác giỏ trong 7 ngày gần nhất, tính sau lần đặt hàng cuối; (2) Bỏ giỏ rỗng, giỏ đã đặt hàng, khách đã huỷ nhận; (3) Gửi lần 1 khi giỏ im từ 4 giờ; lần 2 khi giỏ im từ 24 giờ và đủ khoảng cách sau lần 1; (4) Email không kèm mã giảm giá.

**Ngoại lệ chính:** Tính năng tắt: không gửi; tắt lần 2: chỉ gửi lần 1; Khách vãng lai, giỏ quá 7 ngày, hoặc hết hàng toàn bộ: không nhắc; Đã nhắc đủ hai lần hoặc đã được tặng mã (UC-E11): dừng nhắc.

**Tiêu chí chấp nhận:**

- **AC1.** Cho giỏ không thay đổi quá số giờ quy định cho lần 1, khi lệnh quét chạy, thì gửi lần nhắc đầu; khi chưa đủ giờ, thì chưa gửi.
- **AC2.** Cho khách đã đặt hàng, kể cả đơn không được ghi trong nhật ký hành vi, hoặc đã bỏ hết sản phẩm khỏi giỏ, khi lệnh quét chạy, thì không nhắc.
- **AC3.** Cho khách vãng lai, giỏ quá số ngày tối đa hoặc giỏ hết hàng toàn bộ, khi lệnh quét chạy, thì không gửi.
- **AC4.** Cho lần 1 vừa gửi, khi lệnh quét chạy lại sớm, thì lần 2 chưa gửi; lần 2 không kèm mã giảm giá.
- **AC5.** Cho giỏ đã nhận hai lần nhắc, khi lệnh quét chạy tiếp, thì không gửi lần thứ ba; khi cấu hình tắt lần 2 hoặc tắt cả tính năng, thì không gửi tương ứng.
- **AC6.** Cho giỏ có 2 đôi size 42, khi tạo email nhắc, thì email có tên sản phẩm, "Size 42", số tiền 2.000.000, link khôi phục giỏ, link huỷ nhận và không có dòng tặng mã giảm giá.
- **AC7.** Cho tài khoản mẫu có giỏ treo, khi lệnh quét chạy, thì lần nhắc vẫn được ghi nhận nhưng không có email nào được xếp hàng gửi.

**Quy tắc nghiệp vụ:** BR-NG-01 đến BR-NG-07, BR-NG-10, BR-RFM-13.

##### UC-E10. Khôi phục giỏ hàng từ email nhắc

**Tác nhân:** Khách hàng. **Mô tả:** Khách bấm một nút trong email để giỏ hàng được đặt lại, kèm mã nếu email có mã.

**Tiền điều kiện:** Khách có email nhắc (UC-E09) hoặc email tặng mã (UC-E11). **Hậu điều kiện:** Giỏ chứa các dòng còn bán được.

**Luồng chính:** (1) Khách bấm nút trong email; hệ thống ghi đã bấm; (2) Hệ thống gộp các dòng còn bán được của email vào giỏ hiện có; (3) Email mang mã dùng được thì mã được áp; (4) Khách tới giỏ với thông báo "Giỏ hàng của bạn đã được khôi phục.".

**Ngoại lệ chính:** Dòng đã có trong giỏ: giữ số lượng lớn hơn, không cộng; Không còn dòng nào bán được: báo hết hàng hoặc ngừng bán; Liên kết sai: 404; Huỷ nhận cần xác nhận, sau đó khách không nhận nhắc giỏ, tặng mã hay chiến dịch.

**Tiêu chí chấp nhận:**

- **AC1.** Cho email nhắc, khi khách bấm nút, thì giỏ trong phiên có đúng các dòng của email và thời điểm bấm được ghi lại.
- **AC2.** Cho giỏ hiện tại đã có một dòng trùng, khi khôi phục, thì dòng đó không bị nhân đôi.
- **AC3.** Cho ảnh pixel được tải nhiều lần, khi ghi nhận, thì thời điểm mở chỉ được ghi ở lần đầu.
- **AC4.** Cho link mang mã không tồn tại, khi mở link khôi phục giỏ hoặc gửi xác nhận huỷ nhận, thì nhận 404.
- **AC5.** Cho link huỷ nhận, khi chỉ mở, thì chưa huỷ; khi xác nhận, thì khách không còn được nhắc; trang xác nhận và trang đã huỷ đều nói email ưu đãi cũng dừng.
- **AC6.** Cho email tặng mã, khi khách bấm nút, thì mã được áp sẵn vào giỏ.

**Quy tắc nghiệp vụ:** BR-NG-07, BR-NG-08, BR-NG-09.

##### UC-E11. Tặng mã giảm giá cho giỏ đang treo

**Tác nhân:** Nhân viên cửa hàng; Máy chủ thư. **Mô tả:** Xem giỏ đang bỏ dở và tặng mã cho riêng một giỏ.

**Tiền điều kiện:** Có quyền Quản trị Đơn hàng để xem; thêm Quản trị Mã giảm giá để tặng. **Hậu điều kiện:** Có mã `GIOHANG` + 6 ký tự dùng 1 lần; nhắc tự động của giỏ dừng.

**Luồng chính:** (1) Trang giỏ hàng treo liệt kê giỏ, giá trị cao trước, kèm số lần đã nhắc; (2) Hệ thống đánh dấu giỏ "đề xuất tặng mã", gợi ý % giảm theo nhóm RFM, đơn tối thiểu bằng 90% giá trị giỏ; (3) Nhân viên chỉnh điều kiện mã, bấm tặng; (4) Hệ thống tạo mã và gửi email ngay.

**Ngoại lệ chính:** Giỏ đã đặt hàng, đã được tặng, hoặc hết hàng: từ chối, nêu lý do; Khách đã huỷ nhận email nhắc giỏ hoặc email ưu đãi: từ chối; % giảm hoặc số ngày hiệu lực ngoài 1–30: báo lỗi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhiều giỏ đang treo, khi mở trang, thì giỏ được liệt kê theo giá trị giảm dần.
- **AC2.** Cho giỏ đã nhận đủ lần nhắc, khách có mở email và giá trị đủ mức, khi xem trang, thì giỏ được đề xuất; thiếu một điều kiện hoặc khách vừa được tặng mã gần đây thì không.
- **AC3.** Cho khách thuộc một nhóm RFM, khi xem trang, thì % gợi ý theo cấu hình của nhóm và đơn tối thiểu gợi ý bằng 90% giá trị giỏ.
- **AC4.** Cho nhân viên tặng mã, khi lưu, thì mã mang đúng điều kiện đã đặt cho giỏ đó và các lần nhắc tự động dừng.
- **AC5.** Cho giỏ đã được tặng, khách đã huỷ nhận hoặc giỏ đã đặt hàng, khi tặng mã, thì bị từ chối với lý do tương ứng.
- **AC6.** Cho nhân viên chỉ có quyền Quản trị Đơn hàng, khi tặng mã, thì nhận 403; khi % giảm ngoài giới hạn, thì bị từ chối.
- **AC7.** Cho khách đã huỷ nhận email ưu đãi, khi xem trang, thì giỏ không được đề xuất; khi tặng mã, thì bị từ chối với "Khách đã huỷ nhận email ưu đãi." và không tạo mã, không gửi mail.

**Quy tắc nghiệp vụ:** BR-NG-06, BR-NG-11, BR-NG-12, BR-NG-13.

##### UC-E12. Xem thống kê khôi phục giỏ hàng

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem mỗi bước nhắc (lần 1, lần 2, tặng mã) được gửi, mở, bấm bao nhiêu và mang lại bao nhiêu đơn, doanh thu.

**Tiền điều kiện:** Có quyền Thống kê truy cập; khối này nằm trên trang phân tích hành vi (UC-E03). **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Nhân viên chọn khoảng thời gian; (2) Hệ thống đếm theo bước: đã gửi, đã mở, đã bấm và các tỷ lệ; (3) Đơn khôi phục là lần mua trong 7 ngày sau lần bấm, chỉ tính sản phẩm có trong giỏ được nhắc.

**Ngoại lệ chính:** Mua trước lần bấm hoặc mua sản phẩm ngoài giỏ: không tính; Lượt mở chỉ đếm khi trình đọc mail tải ảnh, nên là số tối thiểu.

**Tiêu chí chấp nhận:**

- **AC1.** Cho khách bấm email lần 1 rồi mua sản phẩm trong giỏ cùng một sản phẩm khác, khi xem thống kê, thì lần 1 có 1 đơn và giá trị chỉ gồm sản phẩm trong giỏ; đơn mua trước lần bấm không tính.
- **AC2.** Cho email lần 2 đã gửi nhưng chưa được bấm, khi xem thống kê, thì lần 2 có 0 đơn.
- **AC3.** Cho ảnh pixel được tải nhiều lần, khi đếm lượt mở, thì mỗi email tính một lần.

**Quy tắc nghiệp vụ:** BR-NG-14, BR-PT-16.

#### E.4. Quản trị chung

##### UC-E13. Đăng nhập trang quản trị

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Đăng nhập quản trị; sai nhiều lần thì bị khoá tạm.

**Tiền điều kiện:** Có tài khoản nhân viên đang hoạt động. **Hậu điều kiện:** Phiên đăng nhập được tạo.

**Luồng chính:** (1) Nhân viên nhập email hoặc tên đăng nhập và mật khẩu; (2) Đúng và không bị khoá thì vào dashboard.

**Ngoại lệ chính:** Sai mật khẩu: báo "Bạn còn N lần thử."; lần sai thứ 6 khoá 5 phút; Đang khoá: bị từ chối dù đúng mật khẩu; Tài khoản khách hoặc bị vô hiệu: không vào được.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhân viên đã sai 3 lần, khi đăng nhập đúng bằng email hoặc tên đăng nhập, thì vào dashboard và bộ đếm về 0.
- **AC2.** Cho tài khoản chưa sai lần nào, khi nhập sai, thì hệ thống báo "Bạn còn 5 lần thử." và bộ đếm là 1.
- **AC3.** Cho bộ đếm đã là 5, khi nhập sai lần nữa, thì tài khoản bị khoá 5 phút.
- **AC4.** Cho tài khoản còn khoá 3 phút, khi nhập đúng mật khẩu, thì vẫn bị từ chối, không được đăng nhập và thông báo ghi thời gian còn lại.
- **AC5.** Cho khoá đã hết hạn, khi nhập sai, thì khoá được gỡ và bộ đếm về 0.
- **AC6.** Cho tài khoản khách hàng hoặc nhân viên bị vô hiệu, khi vào trang quản trị, thì bị chuyển về trang đăng nhập quản trị.

**Quy tắc nghiệp vụ:** BR-QT-01, BR-QT-02, BR-QT-03.

##### UC-E14. Quản lý sản phẩm và hình ảnh

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Thêm, sửa, ẩn hiện, xoá sản phẩm và ảnh sản phẩm.

**Tiền điều kiện:** Có quyền Quản trị Sản phẩm. **Hậu điều kiện:** Sản phẩm, ảnh được cập nhật.

**Luồng chính:** (1) Nhân viên thêm hoặc sửa sản phẩm; sản phẩm mới mặc định ẩn; (2) Ẩn sản phẩm thì ẩn cả bình luận; (3) Tải nhiều ảnh một lần.

**Ngoại lệ chính:** Trùng mã, giá bán không lớn hơn giá vốn, cân nặng ngoài 1–50.000 gram: báo lỗi; Xoá sản phẩm còn hàng hoặc đã bán: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho form thêm hợp lệ, khi lưu, thì sản phẩm được lưu đúng các trường kể cả cân nặng, mặc định ở trạng thái ẩn và giữ giá giảm.
- **AC2.** Cho giá bán thấp hơn giá vốn, mã trùng, hoặc sửa cùng lúc tên và mã mà mã bị trùng, khi lưu, thì bị chặn.
- **AC3.** Cho cân nặng bị thiếu, bằng 0, không nguyên hoặc vượt 50.000, khi lưu, thì bị chặn.
- **AC4.** Cho sản phẩm có bình luận, khi ẩn sản phẩm, thì bình luận của nó cũng bị ẩn.
- **AC5.** Cho sản phẩm còn hàng hoặc đã bán, khi xoá, thì bị từ chối; sản phẩm hết hàng và chưa bán thì vào thùng rác cùng bình luận.
- **AC6.** Cho nhiều ảnh hợp lệ, khi tải lên, thì ảnh vào thư viện của sản phẩm; file sai định dạng bị từ chối với thông báo tiếng Việt.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-07, BR-QT-08.

##### UC-E15. Quản lý danh mục sản phẩm và màu sắc

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý cây danh mục sản phẩm và màu của biến thể.

**Tiền điều kiện:** Có quyền Quản trị Sản phẩm. **Hậu điều kiện:** Danh mục hoặc màu được cập nhật.

**Luồng chính:** (1) Nhân viên thêm hoặc sửa danh mục; (2) Ẩn danh mục cha thì ẩn cả danh mục con; (3) Thêm, sửa, xoá màu.

**Ngoại lệ chính:** Trùng tên hoặc thứ tự: báo lỗi; Xoá danh mục còn con hoặc còn sản phẩm: bị từ chối; Đổi màu thành tên màu khác: bị chặn.

**Tiêu chí chấp nhận:**

- **AC1.** Cho form danh mục hợp lệ, khi thêm, thì tên được viết hoa chữ đầu và danh mục không có cha nếu không chọn.
- **AC2.** Cho tên trùng sau khi viết hoa, thứ tự trùng, hoặc thứ tự là số âm, chữ hay số thập phân, khi lưu, thì bị từ chối.
- **AC3.** Cho danh mục cha có danh mục con, khi ẩn danh mục cha, thì các danh mục con cũng bị ẩn.
- **AC4.** Cho danh mục còn danh mục con hoặc còn sản phẩm, khi xoá, thì bị từ chối; danh mục rỗng thì vào thùng rác.
- **AC5.** Cho một màu đang sửa, khi lưu mà giữ tên cũ, thì lưu được; khi đổi sang tên của màu khác, thì bị chặn; tên tiếng Việt được chuẩn hoá trước khi kiểm tra trùng.
- **AC6.** Cho màu tồn tại, khi xoá, thì màu bị xoá; khi màu không tồn tại, thì hệ thống báo lỗi.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-12, BR-QT-13, BR-QT-23.

##### UC-E16. Nhập hàng vào kho và thêm biến thể

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Nhập hàng cho nhiều màu, size, kèm giá riêng theo màu.

**Tiền điều kiện:** Có quyền Quản trị Sản phẩm (Kho). **Hậu điều kiện:** Tồn kho được cộng thêm.

**Luồng chính:** (1) Nhân viên chọn sản phẩm, màu, size, số lượng và giá từng màu; (2) Hệ thống cộng tồn mà không ghi đè lượt bán cùng lúc; mọi size cùng màu nhận cùng giá.

**Ngoại lệ chính:** Số lượng không nguyên, không dương hoặc trên 999.999, giá bán không lớn hơn giá vốn: bị chặn; Thêm biến thể đã có: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho biến thể đã có tồn, khi nhập hợp lệ, thì tồn được cộng thêm; số lượng không dương hoặc thiếu ngày nhập thì bị chặn.
- **AC2.** Cho phiếu nhập có giá riêng theo màu, khi lưu, thì mọi size của màu đó nhận cùng giá; lần nhập sau để trống ô giá không làm mất giá riêng.
- **AC3.** Cho giá vốn cao hơn giá bán của bất kỳ size nào cùng màu, khi nhập kho, thì bị từ chối, bất kể size nào được lưu trước.
- **AC4.** Cho sản phẩm không có màu và size, khi nhập kho nhiều lần, thì vẫn chỉ có một dòng tồn kho không màu không size.
- **AC5.** Cho size và màu chưa có, khi thêm biến thể kèm giá riêng, thì dòng mới được tạo với giá đó.
- **AC6.** Cho biến thể đã có, hoặc dòng không size không màu thứ hai, khi thêm, thì bị từ chối, kể cả khi dòng đó vừa được một lần nhập kho tạo ra xen giữa.
- **AC7.** Cho số lượng 1.5, 1e3, chữ, hoặc lớn hơn 999.999, khi nhập kho, thì bị chặn và tồn không đổi; số lượng 999.999 thì được nhận.
- **AC8.** Cho sản phẩm không tồn tại hoặc đã xoá, màu hay size không tồn tại, hoặc dữ liệu màu gửi sai cấu trúc, khi nhập kho, thì bị chặn bằng thông báo lỗi nhập liệu, không lỗi 500.
- **AC9.** Cho tồn 10 và một đơn trừ 3 xảy ra xen giữa lúc nhập 5, khi nhập kho xong, thì tồn là 12.

**Quy tắc nghiệp vụ:** BR-QT-09, BR-QT-11, BR-QT-27.

##### UC-E17. Điều chỉnh tồn kho và giá biến thể

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Tăng giảm tồn, sửa hoặc gỡ giá riêng của biến thể.

**Tiền điều kiện:** Có quyền Quản trị Sản phẩm (Kho). **Hậu điều kiện:** Tồn hoặc giá của biến thể thay đổi.

**Luồng chính:** (1) Nhập thêm (bắt buộc ngày) hoặc giảm bớt tồn; giá không đổi; (2) Sửa giá; ô trống thì theo giá sản phẩm.

**Ngoại lệ chính:** Sản phẩm chưa có hàng: chuyển sang form nhập kho; Giảm nhiều hơn tồn: báo lỗi; Tồn vừa đổi do đơn cùng lúc: báo "Tồn kho vừa thay đổi, hãy thử lại!".

**Tiêu chí chấp nhận:**

- **AC1.** Cho dòng có tồn, khi nhập thêm, thì tồn tăng và ngày nhập được cập nhật; thiếu ngày nhập thì bị chặn.
- **AC2.** Cho dòng còn 5 đôi, khi giảm 5, thì tồn về 0; khi giảm 6, thì bị chặn; tồn không bao giờ âm.
- **AC3.** Cho điều chỉnh tồn, khi lưu, thì giá của dòng không đổi; lỗi chỉ hiện ở dòng bị lỗi.
- **AC4.** Cho dòng có giá riêng, khi sửa giá, thì giá mới được lưu; khi để trống ô giá, thì giá riêng bị gỡ.
- **AC5.** Cho bộ lọc size, màu, loại giá, tồn kho, khi lọc, thì chỉ hiện dòng khớp, các cột bảng giữ nguyên và phân trang giữ bộ lọc.
- **AC6.** Cho sản phẩm chưa có hàng, khi mở trang kho, thì bị chuyển sang form nhập hàng.

**Quy tắc nghiệp vụ:** BR-QT-09, BR-QT-10.

##### UC-E18. Quản lý bình luận, đánh giá

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem, tìm, ẩn hiện, xoá bình luận và đánh giá sao của khách.

**Tiền điều kiện:** Có quyền Quản trị Sản phẩm (Bình luận). **Hậu điều kiện:** Bình luận được ẩn, hiện hoặc vào thùng rác.

**Luồng chính:** (1) Nhân viên xem bình luận mới nhất trước, tìm theo nội dung; (2) Bật tắt hiển thị; bình luận ẩn không tính vào điểm sao trung bình; (3) Xoá bình luận: chuyển vào thùng rác.

**Ngoại lệ chính:** Thiếu quyền: 403; Bình luận không tồn tại: 404.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhân viên không có quyền quản lý bình luận, khi mở danh sách, thì nhận 403.
- **AC2.** Cho nhiều bình luận, khi mở danh sách, thì bình luận mới nhất đứng trước, có người viết và sản phẩm, và tìm được theo nội dung.
- **AC3.** Cho một bình luận, khi bật tắt hiển thị, thì thao tác báo thành công; bình luận bị ẩn không tính vào điểm trung bình.
- **AC4.** Cho bình luận không tồn tại, khi xoá, thì nhận 404.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-08, BR-QT-18.

##### UC-E19. Quản lý mã giảm giá

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Tạo, sửa, xoá mã giảm giá dùng chung.

**Tiền điều kiện:** Có quyền Quản trị Mã giảm giá. **Hậu điều kiện:** Danh sách mã thay đổi theo thao tác.

**Luồng chính:** (1) Nhân viên xem danh sách; mã còn hạn dùng nhiều nhất được đánh dấu; (2) Thêm hoặc sửa: tên, mã, số lượng, thời hạn, loại giảm (% hoặc tiền), giá trị, đơn tối thiểu, giảm tối đa.

**Ngoại lệ chính:** Trùng tên hoặc mã, ngày bắt đầu trước hôm nay: báo lỗi; Xoá mã đã dùng trong đơn: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho form hợp lệ, khi thêm, thì mã giảm giá được lưu đúng các trường.
- **AC2.** Cho form thiếu trường, sai định dạng, trùng tên hoặc trùng mã, khi thêm, thì bị từ chối với thông báo tiếng Việt.
- **AC3.** Cho mã đang sửa giữ tên và mã cũ, khi lưu, thì thành công; khi trùng mã khác hoặc ngày không hợp lệ, thì bị từ chối.
- **AC4.** Cho số lượng hoặc giá trị là số thập phân, khi thêm hoặc sửa, thì bị từ chối.
- **AC5.** Cho mã đã dùng trong đơn, khi xoá, thì bị từ chối; mã chưa dùng thì vào thùng rác.
- **AC6.** Cho danh sách mã giảm giá, khi mở, thì mã còn hạn được dùng nhiều nhất được đánh dấu.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-14, BR-QT-18.

##### UC-E20. Gửi mã giảm giá cho khách

**Tác nhân:** Nhân viên cửa hàng; Máy chủ thư. **Mô tả:** Gửi một mã dùng chung qua email cho một nhóm khách chia theo số đơn.

**Tiền điều kiện:** Có quyền Quản trị Mã giảm giá. **Hậu điều kiện:** Khách nhận email chứa mã.

**Luồng chính:** (1) Nhân viên chọn mã và nhóm: mọi khách, khách có 1 đơn, 2–5 đơn, hoặc từ 6 đơn; (2) Hệ thống gửi email và báo "Gửi mã giảm thành công!".

**Ngoại lệ chính:** Khách đã huỷ nhận email ưu đãi và tài khoản mẫu: không nhận; Nhóm không hợp lệ: không gửi.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhóm (1), khi gửi, thì mọi khách đang kích hoạt nhận mail, kể cả khách chưa mua.
- **AC2.** Cho nhóm (2), khi gửi, thì chỉ khách có đúng 1 đơn nhận mail.
- **AC3.** Cho nhóm (3), khi gửi, thì chỉ khách có 2–5 đơn nhận mail.
- **AC4.** Cho nhóm (4), khi gửi, thì chỉ khách có từ 6 đơn nhận mail.
- **AC5.** Cho nhóm (1) có thêm một khách đã huỷ nhận email ưu đãi và một tài khoản mẫu, khi gửi, thì hai tài khoản này không nhận mail.

**Quy tắc nghiệp vụ:** BR-QT-15.

##### UC-E21. Quản lý tài khoản khách hàng

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Tìm, lọc theo phân khúc, xem đơn và khoá hoặc mở tài khoản khách.

**Tiền điều kiện:** Có quyền Quản trị Tài khoản (Khách hàng). **Hậu điều kiện:** Trạng thái tài khoản khách có thể đổi.

**Luồng chính:** (1) Nhân viên tìm khách theo tên hoặc email, lọc theo nhóm RFM hoặc "chưa mua"; (2) Mở chi tiết khách: thông tin và các đơn đã mua; (3) Kích hoạt hoặc vô hiệu tài khoản.

**Ngoại lệ chính:** Tài khoản không tồn tại hoặc là nhân viên: báo "Không tồn tại tài khoản".

**Tiêu chí chấp nhận:**

- **AC1.** Cho danh sách khách, khi mở, thì chỉ có tài khoản khách hàng; tìm kiếm không trả về tài khoản quản trị.
- **AC2.** Cho từ khoá là một phần email hoặc tên kèm bộ lọc phân khúc, khi tìm, thì cả hai điều kiện được áp dụng cùng lúc.
- **AC3.** Cho bộ lọc "chưa mua" hoặc một nhóm RFM, khi lọc, thì chỉ hiện khách tương ứng.
- **AC4.** Cho khách đang kích hoạt, khi vô hiệu rồi kích hoạt lại, thì trạng thái tài khoản đổi tương ứng.
- **AC5.** Cho nhân viên chỉ có quyền quản lý khách hàng, khi mở hoặc khoá tài khoản quản trị qua màn khách hàng, thì hệ thống xử lý như tài khoản không tồn tại.
- **AC6.** Cho mã khách sai hoặc không tồn tại, khi mở chi tiết, thì quay về danh sách.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-06.

##### UC-E22. Quản lý nhân viên và phân quyền

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý tài khoản nhân viên, vai trò và quyền.

**Tiền điều kiện:** Có quyền Quản trị Tài khoản (Quản trị viên). **Hậu điều kiện:** Phân quyền được cập nhật.

**Luồng chính:** (1) Thêm hoặc sửa tài khoản nhân viên; (2) Cấp một vai trò có sẵn; vai trò mới thay vai trò cũ; (3) Gán quyền cho vai trò từ 17 quyền có sẵn.

**Ngoại lệ chính:** Username hoặc email trùng: báo lỗi; Chưa có vai trò hoặc không chọn quyền: bị từ chối; Sửa thông tin người khác: 403.

**Tiêu chí chấp nhận:**

- **AC1.** Cho form thêm hợp lệ, khi lưu, thì tài khoản quản trị được tạo và đăng nhập được trang quản trị.
- **AC2.** Cho form thêm hoặc sửa sai dữ liệu, kể cả email có tên miền không có dấu chấm, khi lưu, thì bị từ chối với thông báo tiếng Việt; email không phải Gmail vẫn dùng được khi thêm, sửa tài khoản và sửa thông tin cá nhân.
- **AC3.** Cho nhân viên đã có vai trò, khi cấp vai trò khác, thì vai trò cũ bị thay; không chọn hoặc chọn vai trò không tồn tại thì bị từ chối.
- **AC4.** Cho nhân viên có vai trò, khi lưu các quyền đã chọn, thì vai trò đó có đúng các quyền; nhân viên chưa có vai trò hoặc không chọn quyền nào thì bị từ chối.
- **AC5.** Cho nhân viên không có quyền quản trị viên, khi mở trang sửa tài khoản, cấp vai trò hoặc phân quyền, thì nhận 403.
- **AC6.** Cho nhân viên đã đăng nhập, khi mở thông tin của người khác, thì nhận 403; khi đổi mật khẩu mà nhập sai mật khẩu hiện tại, thì bị từ chối.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-04, BR-QT-05.

##### UC-E23. Quản lý bài viết, danh mục bài viết, thẻ

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý bài viết blog, danh mục bài viết và thẻ gắn với bài.

**Tiền điều kiện:** Có quyền Quản trị Bài viết. **Hậu điều kiện:** Bài viết, danh mục, thẻ thay đổi theo thao tác.

**Luồng chính:** (1) Nhân viên thêm hoặc sửa bài kèm thẻ; hệ thống ghi người đăng; (2) Danh mục và thẻ quản lý theo cùng cách.

**Ngoại lệ chính:** Tiêu đề dưới 10 ký tự hay trùng, ngày đăng trong quá khứ: báo lỗi; Xoá danh mục còn bài viết: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho form bài viết hợp lệ, khi thêm, thì bài được lưu cùng người đăng.
- **AC2.** Cho tiêu đề quá ngắn, ngày trong quá khứ, file không hợp lệ, hoặc tiêu đề và đường dẫn trùng, khi thêm, thì bị từ chối.
- **AC3.** Cho bài có thẻ, khi sửa nội dung và đổi thẻ, thì nội dung mới được lưu và thẻ của bài được cập nhật theo.
- **AC4.** Cho danh mục bài viết còn bài viết, khi xoá, thì bị từ chối.
- **AC5.** Cho form thẻ hợp lệ, khi thêm, thì thẻ được lưu; khi dữ liệu sai, thì báo lỗi tiếng Việt.
- **AC6.** Cho nhân viên không có quyền quản lý bài viết, khi mở danh sách, thì nhận 403.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-18.

##### UC-E24. Quản lý menu, slide và danh mục slide

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý menu storefront và slide quảng cáo.

**Tiền điều kiện:** Có quyền Quản trị Menu hoặc Quản trị Slide. **Hậu điều kiện:** Menu, slide được cập nhật.

**Luồng chính:** (1) Thêm menu; vị trí trống thì đứng cuối; (2) Kéo thả để đổi vị trí menu; (3) Thêm slide có thời hạn.

**Ngoại lệ chính:** Đặt menu làm con của chính nó: bị từ chối; Xoá menu cha còn con: báo "Không thể xóa menu cha!"; Xoá danh mục slide còn slide: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho menu con hợp lệ không nhập vị trí, khi thêm, thì vị trí tự điền là cuối.
- **AC2.** Cho menu chọn chính nó hoặc menu con của nó làm menu cha, khi lưu, thì bị từ chối.
- **AC3.** Cho thứ tự mới sau khi kéo thả, khi gửi lên, thì vị trí các menu được cập nhật.
- **AC4.** Cho menu cha còn menu con, khi xoá, thì bị từ chối.
- **AC5.** Cho slide hợp lệ, khi thêm, thì slide và ngày tạo được lưu; tiêu đề ngắn, trùng hoặc ngày trong quá khứ thì bị từ chối.
- **AC6.** Cho danh mục slide còn slide, khi xoá, thì bị từ chối.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-18, BR-QT-21, BR-QT-22.

##### UC-E25. Quản lý trang chính sách và giới thiệu

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý các trang chính sách và trang giới thiệu trong một danh sách.

**Tiền điều kiện:** Có quyền Quản trị Chính sách & FAQ. **Hậu điều kiện:** Storefront hiện nội dung mới ngay.

**Luồng chính:** (1) Nhân viên xem danh sách, trang giới thiệu đứng đầu; (2) Thêm hoặc sửa chính sách; đường dẫn tự thêm đuôi `.html`; (3) Bật tắt hiển thị chính sách.

**Ngoại lệ chính:** Thiếu tên hoặc trùng tên: bị từ chối; Trang giới thiệu chỉ sửa được, không ẩn, không xoá.

**Tiêu chí chấp nhận:**

- **AC1.** Cho chính sách mới có đường dẫn chưa có đuôi, khi lưu, thì đường dẫn được thêm đuôi .html và tác giả được ghi lại.
- **AC2.** Cho tên trống hoặc trùng, khi thêm, thì bị từ chối.
- **AC3.** Cho trang giới thiệu, khi sửa, thì lưu được; trang này không ẩn và không xoá được.
- **AC4.** Cho chính sách được sửa, ẩn hoặc xoá, khi lưu, thì bộ nhớ đệm của trang khách được xoá và khách thấy nội dung mới.
- **AC5.** Cho nhân viên không có quyền, khi mở danh sách hoặc bật tắt chính sách, thì bị từ chối.
- **AC6.** Cho danh sách trang, khi mở, thì trang giới thiệu đứng đầu và lọc được theo loại.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-17, BR-QT-18.

##### UC-E26. Quản lý câu hỏi thường gặp

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Quản lý nhóm câu hỏi và câu hỏi của trang FAQ, sắp xếp bằng kéo thả.

**Tiền điều kiện:** Có quyền Quản trị Chính sách & FAQ. **Hậu điều kiện:** Storefront hiện nội dung mới.

**Luồng chính:** (1) Nhân viên thêm nhóm, kéo thả để đổi thứ tự nhóm; (2) Thêm câu hỏi vào nhóm; câu mới đứng cuối nhóm; (3) Lọc đúng một nhóm thì kéo thả được câu hỏi.

**Ngoại lệ chính:** Tên nhóm trùng: bị từ chối; Danh sách đã cũ: không lưu; Xoá nhóm còn câu hỏi: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhóm câu hỏi mới, khi thêm, thì nhóm đứng cuối; tên trùng bị từ chối nhưng sửa mà giữ tên cũ thì được.
- **AC2.** Cho câu hỏi mới, khi thêm, thì câu hỏi đứng cuối nhóm và ghi người tạo; khi đổi nhóm, thì câu hỏi xuống cuối nhóm mới và ghi người sửa.
- **AC3.** Cho thứ tự kéo thả hợp lệ, khi lưu, thì thứ tự mới được ghi và bộ nhớ đệm của trang khách được xoá; khi danh sách đã cũ, thì không lưu.
- **AC4.** Cho kéo thả câu hỏi, khi lưu, thì chỉ các câu trong một nhóm được sắp lại; kéo thả chỉ bật khi đang lọc đúng một nhóm.
- **AC5.** Cho nhóm còn câu hỏi, khi xoá, thì bị từ chối; nhóm rỗng thì xoá được.
- **AC6.** Cho nhân viên không có quyền, khi mở màn hình hoặc kéo thả, thì bị từ chối.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-16.

##### UC-E27. Xem và xử lý liên hệ của khách

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem tin khách gửi qua form liên hệ và đánh dấu tiến độ xử lý.

**Tiền điều kiện:** Có quyền Khách hàng liên hệ. **Hậu điều kiện:** Trạng thái tin thay đổi.

**Luồng chính:** (1) Nhân viên xem liên hệ, 10 tin mỗi trang, mới nhất trước; (2) Đổi trạng thái: Chưa xử lý, Đang xử lý, Đã xử lý.

**Ngoại lệ chính:** Dữ liệu liên hệ sai: báo lỗi; Tin không tồn tại hoặc đã xoá: báo "Không có liên hệ".

**Tiêu chí chấp nhận:**

- **AC1.** Cho 11 tin liên hệ, khi mở danh sách, thì tin mới nhất đứng đầu và mỗi trang có 10 tin.
- **AC2.** Cho một tin liên hệ, khi đổi trạng thái, thì trạng thái chuyển được sang Đã xử lý, Đang xử lý rồi về Chưa xử lý.
- **AC3.** Cho nhân viên thêm liên hệ hợp lệ, khi lưu, thì tin được lưu và mail được gửi; khi dữ liệu sai, thì báo lỗi tiếng Việt.
- **AC4.** Cho nhân viên không có quyền quản lý liên hệ, khi thao tác bất kỳ, thì bị chặn.
- **AC5.** Cho liên hệ không tồn tại hoặc đã vào thùng rác, khi bấm bất kỳ nút trạng thái nào, thì nhận "Không có liên hệ", không lỗi 500.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-18, BR-QT-24.

##### UC-E28. Cấu hình cửa hàng

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Sửa các giá trị vận hành không cần triển khai lại, chia theo tab.

**Tiền điều kiện:** Có quyền Quản trị Đơn hàng hoặc Quản trị Thông tin. **Hậu điều kiện:** Giá trị mới có hiệu lực ngay.

**Luồng chính:** (1) Nhân viên chỉ thấy tab mình được sửa; (2) Gồm thông tin cửa hàng, trợ lý AI, đăng nhập, đơn hàng (hạn trả hàng 7 ngày, giữ hàng 30 phút), nhắc giỏ, phân khúc.

**Ngoại lệ chính:** Giá trị ngoài giới hạn: báo lỗi, giữ giá trị cũ; Thiếu quyền của tab: 403.

**Tiêu chí chấp nhận:**

- **AC1.** Cho nhân viên đổi thời gian giữ hàng, khi lưu, thì đơn mới theo giá trị mới; giá trị ngoài 5–1440 bị từ chối.
- **AC2.** Cho thông tin cửa hàng hợp lệ, khi lưu, thì trang khách, email và hoá đơn in đổi theo; dữ liệu sai, kể cả email có tên miền không có dấu chấm, bị từ chối.
- **AC3.** Cho nhân viên chỉ có quyền thông tin, khi mở trang cấu hình, thì chỉ thấy tab của mình; nhân viên chỉ có quyền đơn hàng không sửa được thông tin cửa hàng.
- **AC4.** Cho nhân viên lưu cấu hình nhắc giỏ hàng, khi lưu, thì các giá trị mới được ghi.
- **AC5.** Cho nhân viên lưu số ngày tự hoàn tất và số ngày trả hàng, khi lưu, thì giá trị mới được ghi; giá trị không hợp lệ bị từ chối.
- **AC6.** Cho nhân viên chọn model AI ngoài danh sách hoặc số giờ ngoài 1–168, khi lưu, thì bị từ chối và giữ giá trị cũ.
- **AC7.** Cho tab Đăng nhập có hai công tắc đang bật, khi tắt Google rồi lưu, thì giá trị được ghi và trang quay về tab này; công tắc bật mà thiếu khoá cấu hình thì có cảnh báo; giá trị sai bị từ chối; nhân viên chỉ có quyền đơn hàng nhận 403.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-19.

##### UC-E29. Xem dashboard và thống kê doanh thu

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem số liệu tổng quan, doanh thu, lợi nhuận và sản phẩm bán chạy.

**Tiền điều kiện:** Doanh thu cần quyền Thống kê doanh thu. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Dashboard hiện đơn mới, đơn hôm nay, doanh thu 7 ngày; (2) Chuông thông báo đơn mới tự cập nhật (UC-B24); (3) Trang doanh thu tổng theo ngày, tuần, tháng, năm; (4) Thống kê sản phẩm bán chạy và sắp hết.

**Ngoại lệ chính:** Khoảng ngày không có dữ liệu: báo không tìm thấy; Thiếu quyền: 403.

**Tiêu chí chấp nhận:**

- **AC1.** Cho đơn COD chưa thanh toán và đơn qua cổng chưa trả tiền, khi đếm đơn, thì đơn COD được tính, còn đơn qua cổng chỉ tính khi đã trả.
- **AC2.** Cho đơn đã chuyển khỏi trạng thái Chờ xác nhận, khi đếm đơn mới, thì đơn đó không còn được tính; đơn hôm nay được đếm riêng; đơn trong tháng được phân loại đúng trạng thái.
- **AC3.** Cho đơn mới phát sinh, khi chuông thông báo hỏi số liệu, thì nhận số đơn mới và mốc thời gian mới nhất.
- **AC4.** Cho các mốc lọc, khi lọc doanh thu, thì nhận doanh số và lợi nhuận từng ngày; khoảng ngày không có đơn thì báo không có dữ liệu.
- **AC5.** Cho đơn hoàn tất, khi ghi doanh thu, thì dùng giá đã bán của dòng đơn chứ không phải giá hiện tại; trang doanh thu tổng hợp đúng theo ngày, tuần, tháng, năm và cần quyền.
- **AC6.** Cho đơn hoàn tất tháng này và biến thể sắp hết, khi mở thống kê sản phẩm, thì thấy hàng bán chạy và hàng sắp hết.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-20, BR-QT-25, BR-QT-26.

##### UC-E30. Xem thống kê truy cập

**Tác nhân:** Nhân viên cửa hàng; Google Analytics (GA4). **Mô tả:** Xem lượt truy cập và khách đăng ký mới.

**Tiền điều kiện:** Có quyền Thống kê truy cập. **Hậu điều kiện:** Không đổi dữ liệu.

**Luồng chính:** (1) Hệ thống lấy từ GA lượt truy cập 7 ngày, trình duyệt, hệ điều hành, 15 nguồn hàng đầu; (2) Hệ thống đếm khách đăng ký mới mỗi ngày; (3) Nhân viên lọc theo mốc thời gian.

**Ngoại lệ chính:** GA lỗi hoặc thiếu khoá: trang vẫn mở, báo thiếu số liệu; Mốc lọc không hợp lệ: bị từ chối.

**Tiêu chí chấp nhận:**

- **AC1.** Cho thiếu file khoá Google, khi mở dashboard hoặc trang thống kê truy cập, thì trang vẫn mở và báo thiếu số liệu.
- **AC2.** Cho Google Analytics lỗi ở lần gọi đầu, khi tải trang, thì không gọi thêm trong cùng lượt tải; lọc lượt truy cập trả biểu đồ rỗng.
- **AC3.** Cho Google Analytics trả số liệu, khi mở dashboard, thì lượt truy cập hiện theo ngày tăng dần và không có cảnh báo.
- **AC4.** Cho nhân viên có quyền, khi mở trang thống kê truy cập, thì thấy trình duyệt, hệ điều hành, nguồn giới thiệu; khi thiếu quyền, thì nhận 403.
- **AC5.** Cho khách đăng ký trong 7 ngày, khi xem dashboard, thì số khách mới được đếm theo ngày; mốc lọc không hợp lệ bị từ chối.
- **AC6.** Cho khách chưa đăng nhập, khi mở dashboard, thì không có lời gọi Google Analytics nào.

**Quy tắc nghiệp vụ:** BR-QT-26.

##### UC-E31. Xuất báo cáo Excel

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Tải file Excel doanh thu, đơn hàng, mã giảm giá, tài khoản.

**Tiền điều kiện:** Có quyền của khu vực tương ứng. **Hậu điều kiện:** Nhân viên nhận file; dữ liệu không đổi.

**Luồng chính:** (1) Nhân viên bấm nút xuất ở màn tương ứng; (2) File doanh thu theo 6 mốc, cuối bảng có dòng tổng; (3) File đơn hàng có 6 sheet theo khoảng thời gian.

**Ngoại lệ chính:** Thiếu quyền: 403.

**Tiêu chí chấp nhận:**

- **AC1.** Cho dữ liệu doanh thu, khi xuất Excel, thì file có dòng tổng ở cuối bảng; mỗi mốc thời gian đều xuất được.
- **AC2.** Cho đơn hàng, khi xuất Excel, thì file có đủ 6 sheet theo khoảng thời gian.
- **AC3.** Cho mã giảm giá và tài khoản, khi xuất Excel, thì nhận file đúng nội dung.
- **AC4.** Cho nhân viên không có quyền Thống kê doanh thu, khi xuất doanh thu, thì nhận 403.

**Quy tắc nghiệp vụ:** BR-QT-03, BR-QT-20.

##### UC-E32. Quản lý thùng rác

**Tác nhân:** Nhân viên cửa hàng. **Mô tả:** Xem bản ghi đã xoá mềm, khôi phục hoặc xoá vĩnh viễn một hay tất cả.

**Tiền điều kiện:** Có quyền của khu vực. **Hậu điều kiện:** Bản ghi được khôi phục hoặc xoá hẳn.

**Luồng chính:** (1) Nhân viên mở thùng rác của khu vực; (2) Khôi phục một hoặc tất cả; (3) Xoá vĩnh viễn sau khi xác nhận.

**Ngoại lệ chính:** Bản ghi không trong thùng rác: 404; Bản ghi còn được tham chiếu hoặc mã đã dùng: từ chối xoá vĩnh viễn; "Xoá tất cả" báo số bản ghi được giữ lại.

**Tiêu chí chấp nhận:**

- **AC1.** Cho thao tác thùng rác gọi qua một link thường, khi mở link, thì không được chấp nhận; trang thùng rác gửi thao tác qua form có mã chống giả mạo.
- **AC2.** Cho bản ghi chưa nằm trong thùng rác, khi xoá vĩnh viễn, thì không có tác dụng.
- **AC3.** Cho sản phẩm trong thùng rác, khi khôi phục hoặc xoá vĩnh viễn một hay tất cả, thì đúng bản ghi được xử lý; bản ghi không có trong thùng rác thì nhận 404.
- **AC4.** Cho danh mục còn danh mục con hoặc sản phẩm trong thùng rác, khi xoá vĩnh viễn, thì bị chặn; tương tự với menu cha, danh mục bài viết, danh mục slide.
- **AC5.** Cho mã giảm giá đã dùng trong đơn nằm trong thùng rác, khi xoá vĩnh viễn, thì bị từ chối.
- **AC6.** Cho toàn bộ màn hình quản trị, khi quét mã nguồn, thì không màn hình nào dùng hộp thoại xác nhận hay cảnh báo mặc định của trình duyệt.

**Quy tắc nghiệp vụ:** BR-QT-18.

##### UC-E33. Chạy lệnh vận hành và bảo trì dữ liệu

**Tác nhân:** Nhân viên kỹ thuật; Thời gian. **Mô tả:** Các lệnh giữ website vận hành và lệnh nạp, xoá dữ liệu mẫu, đơn thử nghiệm trên máy phát triển.

**Tiền điều kiện:** Bộ lập lịch đang chạy. **Hậu điều kiện:** Tuỳ lệnh.

**Luồng chính:** (1) 00:00 hằng ngày tạo sitemap mới; 16:00 xoá bộ nhớ đệm; (2) Lệnh nạp, xoá dữ liệu mẫu giữ nguyên dữ liệu thật; (3) Lệnh xoá đơn thử nghiệm tua ví về trước các đơn.

**Ngoại lệ chính:** Chạy ngoài môi trường phát triển: từ chối; Xoá dữ liệu mẫu cần xác nhận.

**Tiêu chí chấp nhận:**

- **AC1.** Cho địa chỉ trang là https://shop.example.test, khi chạy lệnh tạo sitemap, thì lệnh quét từ địa chỉ đó, ghi sitemap vào thư mục công khai và mỗi URL có tần suất cập nhật hằng tuần.
- **AC2.** Cho bộ lập lịch đang chạy, khi tới 16:00, thì bộ nhớ đệm của ứng dụng được xoá. *(kiểm chứng bằng tay)*
- **AC3.** Cho môi trường phát triển, khi nạp dữ liệu mẫu hai lần, thì dữ liệu mẫu nằm cùng bảng với dữ liệu thật nhưng gắn với tài khoản mẫu riêng, lần nạp sau thay lần trước, và khách mẫu không nhận email nhắc.
- **AC4.** Cho dữ liệu mẫu và một sự kiện thật, khi chạy lệnh xoá dữ liệu mẫu, thì chỉ còn sự kiện thật, số liệu tổng hợp được tính lại và tài khoản mẫu có đơn thật được giữ; lệnh hỏi xác nhận nếu không chạy dạng ép buộc và từ chối ngoài môi trường phát triển.
- **AC5.** Cho ví có khoản nạp 5.000.000 đ và các đơn trả bằng ví, khi chạy lệnh đặt lại cửa hàng, thì đơn hàng và dữ liệu liên quan bị xoá; ví về 5.000.000 đ, chỉ còn các khoản nạp, rút; sản phẩm, người dùng giữ nguyên; tuỳ chọn giữ ví thì ví không đổi; ngoài môi trường phát triển thì lệnh từ chối.
- **AC6.** Cho cơ sở dữ liệu cũ còn lưu trang nội dung chung với câu hỏi thường gặp, khi chạy lệnh chuyển trang, thì trang được tách sang nơi lưu riêng, giữ mã và trạng thái xoá tạm, quyền trang giới thiệu gộp vào quyền chính sách; chạy lại thì không làm gì.

**Quy tắc nghiệp vụ:** BR-QT-28, BR-VI-10.

## 4. Quy tắc nghiệp vụ

Mã quy tắc gồm miền nghiệp vụ và số thứ tự trong miền:

| Mã | Miền nghiệp vụ |
|---|---|
| BR-SP | Sản phẩm, giỏ hàng, mã giảm giá, đánh giá, nội dung |
| BR-TK | Tài khoản, đăng nhập, bảo mật |
| BR-DH | Đơn hàng, tồn kho, chuyển trạng thái đơn |
| BR-TT | Thanh toán |
| BR-GH | Giao hàng GHN |
| BR-TH | Trả hàng, hoàn tiền |
| BR-VI | Ví SPay |
| BR-AI | Trợ lý AI |
| BR-PT | Log hành vi, phân tích, hiệu quả gợi ý |
| BR-RFM | Phân khúc khách hàng, chiến dịch |
| BR-NG | Nhắc giỏ hàng bỏ quên |
| BR-QT | Quản trị chung, phân quyền, kho |

### 4.1. Mua sắm và tài khoản khách hàng (BR-SP, BR-TK)

Ghi chú: BR-SP gom cả quy tắc của nội dung storefront và form liên hệ (BR-SP-23 đến BR-SP-26), vì phần này không có tiền tố riêng.

| Mã | Quy tắc |
|---|---|
| BR-SP-01 | Khách chỉ thấy, tìm và thêm vào giỏ sản phẩm đang hiện có ngày mở bán không sau hôm nay, ở mọi danh sách, bộ lọc, gợi ý và trang chi tiết. |
| BR-SP-02 | Danh sách sản phẩm, kể cả kết quả tìm kiếm, phân trang 9 sản phẩm; blog phân trang 8 bài. |
| BR-SP-03 | Danh sách sản phẩm nhận sáu kiểu sắp xếp: giá giảm dần, giá tăng dần, mới nhất, cũ nhất, A–Z, Z–A; giá trị khác giữ thứ tự tự nhiên. |
| BR-SP-04 | Sản phẩm thuộc nhóm sale khi có biến thể có giá giảm, hoặc chính sản phẩm có giá giảm và còn biến thể theo giá sản phẩm (hoặc không có biến thể). |
| BR-SP-05 | Biến thể tự đặt giá thì bán theo giá của nó, không thì kế thừa giá sản phẩm; giá giảm 0 là không giảm; giá trong giỏ và đơn luôn lấy từ CSDL. |
| BR-SP-06 | Tem tồn kho: "Hết hàng" khi tồn 0, "Chỉ còn NN" khi 1–5, "Còn hàng" khi nhiều hơn; hết hàng thì khoá nút mua; ô số lượng tối đa min(tồn, 20). |
| BR-SP-07 | Size EU gợi ý là size nhỏ nhất có cốt giày dài hơn bàn chân 15 mm; shop dùng size 35 đến 49. |
| BR-SP-08 | Size khách lưu phải là số nguyên 35–49, luôn ghi vào phiên và ghi thêm vào tài khoản khi đã đăng nhập. |
| BR-SP-09 | Size chọn sẵn lấy lần lượt từ: size đã đo hoặc tự chọn, size đôi mua gần nhất chưa huỷ hay trả, size lần thêm giỏ hoặc mua gần nhất; chỉ tính 35–49. |
| BR-SP-10 | Ảnh bàn chân chỉ xử lý trên trình duyệt, máy chủ chỉ nhận size; kết quả bị từ chối khi không thấy rõ tờ A4 hay bàn chân, hoặc chiều dài ngoài 180–330 mm. |
| BR-SP-11 | Khối "Sản phẩm bạn đã xem" hiện tối đa 5 sản phẩm đang bán xem gần nhất, bỏ sản phẩm đang xem, gộp lịch sử theo trình duyệt (khi khách đồng ý) và tài khoản. |
| BR-SP-12 | Gợi ý tương tự chấm điểm: cùng danh mục 3, giá lệch không quá 25% là 2, còn màu quan tâm 1, còn size của khách 1; lấy 5 sản phẩm từ 3 điểm. |
| BR-SP-13 | Màu khách quan tâm là tối đa 3 màu được chọn, thêm giỏ hoặc mua nhiều nhất trong 90 ngày; không có thì dùng màu của sản phẩm đang xem. |
| BR-SP-14 | Giỏ hàng lưu trong phiên; dòng cùng sản phẩm, màu, size và giá được cộng dồn số lượng thay vì thêm dòng mới. |
| BR-SP-15 | Mỗi lần thêm giỏ từ 1 đến 20 sản phẩm; biến thể phải còn tồn, và số lượng thêm cộng số đã có trong giỏ không vượt tồn. |
| BR-SP-16 | Mỗi lần mở giỏ, hệ thống bỏ dòng có sản phẩm không còn, đang ẩn hoặc hết hàng, và cắt số lượng về tồn hiện có. |
| BR-SP-17 | Mã giảm giá áp được khi còn lượt, còn hạn, không riêng của tài khoản khác, tiền hàng đạt mức tối thiểu, mã giảm tiền nhỏ hơn tiền hàng; mã dài 3–50 ký tự, có chữ hoa. |
| BR-SP-18 | Mã giảm số tiền cố định hoặc theo phần trăm tiền hàng (không tính phí ship, có trần nếu đặt); mức giảm không bao giờ vượt tiền hàng. |
| BR-SP-19 | Mã đã áp tự bị gỡ, kèm lý do, khi lần mở giỏ hoặc trang thanh toán sau đó thấy giỏ không còn đủ điều kiện của BR-SP-17. |
| BR-SP-20 | Chỉ khách đã đăng nhập mới thêm, bỏ yêu thích; bấm tim lần hai là bỏ; danh sách và số đếm chỉ tính sản phẩm đang hiện của chính khách. |
| BR-SP-21 | Chỉ khách có đơn hoàn tất chứa sản phẩm mới đánh giá được; nội dung từ 5 ký tự, 1–5 sao; đánh giá hiện ngay, không giới hạn số lần. |
| BR-SP-22 | Điểm trung bình chỉ tính đánh giá đang hiện có số sao; số lượt tính mọi đánh giá đang hiện; sao làm tròn tới nửa sao gần nhất. |
| BR-SP-23 | Bài viết chỉ hiện khi đang bật và ngày đăng không sau hôm nay; mỗi lần mở chi tiết bài làm lượt xem tăng 1. |
| BR-SP-24 | Trang chính sách chỉ hiện khi đang bật; trang chính sách trả hàng in số ngày được trả và số ngày tự hoàn tất (mặc định 7, chỉnh trong 1–30). |
| BR-SP-25 | Trang FAQ chỉ hiện nhóm đang hiện có ít nhất một câu hỏi đang hiện, xếp theo thứ tự nhóm rồi thứ tự câu hỏi. |
| BR-SP-26 | Form liên hệ yêu cầu họ tên 5–30 ký tự, email hợp lệ, số điện thoại 10 chữ số bắt đầu bằng 0, tiêu đề tối đa 255 ký tự và nội dung; gửi xong có thư xác nhận. |
| BR-SP-27 | Bộ lọc kết hợp VÀ giữa các nhóm, HOẶC trong nhóm thương hiệu: từ khoá (tối đa 6 chữ), thương hiệu, size còn hàng, khoảng giá, đang giảm, hot, hàng mới 30 ngày; link giữ bộ lọc. |
| BR-SP-28 | Số đếm mỗi lựa chọn lọc tính trên các bộ lọc khác, lựa chọn đếm 0 bị khoá; thanh trượt giá bước 50.000 đ, đầu phải là giá cao nhất làm tròn lên bội 500.000 đ. |
| BR-SP-29 | Gợi ý tìm kiếm chạy từ 2 ký tự, trả 4 sản phẩm xem nhiều nhất, tối đa 60 yêu cầu/phút; từ khoá hay tìm là 6 từ có kết quả được nhiều khách tìm nhất trong 30 ngày. |
| BR-TK-01 | Mọi ô email phải đúng định dạng (không dấu cách, tên miền có dấu chấm), nhận mọi nhà cung cấp; email đăng ký hoặc email mới phải chưa thuộc tài khoản nào. |
| BR-TK-02 | Mật khẩu tối thiểu 8 ký tự, có chữ hoa, chữ thường, số và ký tự đặc biệt, nhập lại phải khớp; luật áp dụng cả khi đăng nhập bằng form. |
| BR-TK-03 | Họ tên tài khoản dài 5–30 ký tự; khi đăng ký được bỏ thẻ HTML và khoảng trắng hai đầu. |
| BR-TK-04 | Đăng nhập sai quá số lần cấu hình (mặc định 3) thì bắt buộc qua reCAPTCHA; đăng nhập đúng xoá bộ đếm. |
| BR-TK-05 | "Ghi nhớ" dùng cơ chế ghi nhớ đăng nhập sẵn có; hệ thống chỉ lưu email trong cookie 1440 phút để điền sẵn, không bao giờ lưu mật khẩu. |
| BR-TK-06 | Link xác nhận email được ký số, hết hạn sau 7 ngày; chưa xác nhận email vẫn đăng nhập và mua hàng được. |
| BR-TK-07 | Link đặt lại hoặc đổi mật khẩu hết hạn sau 60 phút; yêu cầu mới làm link cũ mất hiệu lực; đặt mật khẩu mới thì huỷ phiên ghi nhớ cũ. |
| BR-TK-08 | Quên mật khẩu và gửi thư đổi mật khẩu giới hạn 3 lần/phút; gửi lại thư xác nhận email giới hạn 6 lần/phút. |
| BR-TK-09 | Đăng nhập Google, Facebook bị từ chối khi email thuộc tài khoản chưa liên kết, đã gắn id khác, hoặc hồ sơ thiếu email; lần đầu tạo tài khoản mật khẩu ngẫu nhiên 40 ký tự. |
| BR-TK-10 | Hồ sơ yêu cầu số điện thoại 10–11 số bắt đầu bằng 0, ảnh đại diện jpeg, png, jpg tối đa 2 MB; mọi thao tác chỉ ghi vào tài khoản đang đăng nhập. |
| BR-TK-11 | Đổi email thì email trở về trạng thái chưa xác nhận. |
| BR-TK-12 | Địa chỉ giao hàng yêu cầu họ tên tối đa 30 ký tự, số điện thoại 10–11 chữ số, email hợp lệ (BR-TK-01), địa chỉ đủ tỉnh, quận, phường. |
| BR-TK-13 | Địa chỉ mới tự thành mặc định khi khách chưa có mặc định; đặt một địa chỉ làm mặc định thì mọi địa chỉ khác của khách mất cờ. |
| BR-TK-14 | Phí lưu cùng địa chỉ là phí GHN tham khảo cho kiện 1200 g (GHN lỗi thì lưu 0); phí thật được báo giá lại khi thanh toán. |
| BR-TK-15 | Khách chỉ sửa, xoá, chọn được địa chỉ của mình; địa chỉ không hợp lệ hoặc của người khác coi như không tồn tại. |
| BR-TK-16 | Trang tài khoản, đổi mật khẩu, địa chỉ giao hàng yêu cầu đăng nhập và không lấy từ cache. |
| BR-TK-17 | Đăng nhập Google, Facebook bật tắt riêng (mặc định bật); nhà cung cấp tắt thì ẩn nút, từ chối cả lúc chuyển đi lẫn callback; tài khoản liên kết vẫn đăng nhập bằng mật khẩu. |
| BR-TK-18 | Không có sự đồng ý thì không ghi hành vi; sự đồng ý gắn với phiên bản nội dung thông báo, đổi nội dung thì mọi khách được hỏi lại; cookie đồng ý sống 1 năm. |
| BR-TK-19 | Mỗi lần khách chọn ghi một dòng bằng chứng mới, không ghi đè: lựa chọn, phiên bản, tài khoản, IP, trình duyệt, thời điểm; giới hạn 20 lần/phút. |

### 4.2. Đơn hàng, thanh toán, giao hàng, trả hàng (BR-DH, BR-TT, BR-GH, BR-TH)

#### Đơn hàng, tồn kho (BR-DH)

| Mã | Quy tắc |
|---|---|
| BR-DH-01 | Chỉ khách đã đăng nhập, giỏ không rỗng, có địa chỉ mặc định mới đặt hàng; thanh toán bằng COD, VNPay, MoMo hoặc SPay; ghi chú tối đa 1000 ký tự. |
| BR-DH-02 | Mọi số tiền của đơn tính lại từ CSDL lúc đặt: tổng = tiền hàng − giảm giá + phí ship GHN; giá, phí, tổng, mã đơn gửi từ trình duyệt bị bỏ qua. |
| BR-DH-03 | Mã đơn do máy chủ sinh: ngày (ddmmyyyy) + 4 chữ số ngẫu nhiên, thử tối đa 20 lần; trùng cả 20 lần thì thay bằng 6 ký tự lấy từ thời điểm hiện tại. |
| BR-DH-04 | Ghi đơn, chi tiết, trừ kho, trừ lượt mã, ghi hoàn ưu đãi và trừ ví (nếu chọn) nằm trong một transaction; một bước lỗi thì không gì được ghi. |
| BR-DH-05 | Kho chỉ bị trừ khi tồn đủ, kiểm ngay trong câu cập nhật, nên tồn không âm khi hai đơn tranh đôi cuối. |
| BR-DH-06 | Mã giảm giá được kiểm lại lúc đặt theo BR-SP-17 và tính theo BR-SP-18; không đạt thì đơn vẫn tạo nhưng không giảm; lượt mã chỉ bị trừ khi còn lượt. |
| BR-DH-07 | Thông tin người nhận, giá bán và giá vốn từng dòng được chép vào đơn; sửa địa chỉ hay đổi giá sản phẩm sau đó không ảnh hưởng đơn. |
| BR-DH-08 | Mọi lần đổi trạng thái đơn ghi nhật ký: trạng thái cũ, mới, người làm (khách, nhân viên, hệ thống, GHN) và ghi chú; chuyển sang chính trạng thái hiện tại thì không ghi. |
| BR-DH-09 | `new` → `confirmed` chỉ khi nhân viên xác nhận đơn đang `new`; xác nhận không ghi thời điểm thanh toán. |
| BR-DH-10 | `new` → `cancelled` khi khách huỷ, nhân viên huỷ, hoặc hệ thống huỷ đơn quá hạn thanh toán. |
| BR-DH-11 | `confirmed` hoặc `ready_to_ship` → `cancel_requested` khi khách xin huỷ; từ `delivering` trở đi khách không xin huỷ được. |
| BR-DH-12 | `cancel_requested` → `cancelled` khi nhân viên duyệt, về `ready_to_ship` hoặc `confirmed` khi từ chối; GHN lấy hàng trước khi nhân viên quyết thì đơn theo trạng thái GHN, kèm lý do không thể huỷ. |
| BR-DH-13 | Từ chối yêu cầu huỷ phải có lý do, tối đa 255 ký tự. |
| BR-DH-14 | Duyệt huỷ đơn có vận đơn thì vận đơn GHN phải huỷ được trước; GHN từ chối thì đơn giữ `cancel_requested`. |
| BR-DH-15 | Nhân viên huỷ đơn `confirmed` hoặc `ready_to_ship` phải ghi lý do tối đa 255 ký tự, và vận đơn GHN nếu có phải huỷ được trước. |
| BR-DH-16 | `confirmed` → `ready_to_ship` khi tạo vận đơn hoặc GHN báo chờ lấy hàng; ngược lại khi huỷ vận đơn từ trang quản trị hoặc GHN báo huỷ. |
| BR-DH-17 | `confirmed` hoặc `ready_to_ship` → `delivering` khi GHN báo đã lấy hàng hoặc đang vận chuyển; `delivering` → `confirmed` khi GHN báo huỷ. |
| BR-DH-18 | Đơn không dùng GHN: `confirmed` → `delivering` khi nhân viên bàn giao thủ công, quay về `confirmed` khi huỷ bàn giao. |
| BR-DH-19 | Đơn → `delivered` khi GHN báo đã giao hoặc nhân viên báo giao xong đơn tự giao; → `completed` khi khách xác nhận hoặc hệ thống tự hoàn tất. |
| BR-DH-20 | Webhook GHN chỉ đổi đơn đang `confirmed`, `ready_to_ship`, `delivering`, `delivered`, `returning` (và `cancel_requested` theo BR-DH-12); đơn ở trạng thái khác không bị kéo đi. |
| BR-DH-21 | Huỷ đơn và hàng hoàn về trả toàn bộ kho và một lượt mã; thất lạc chỉ trả lượt mã; trả hàng sau hoàn tất chỉ cộng kho phần trả; huỷ không chạy lại trên đơn đã huỷ. |
| BR-DH-22 | Đơn đã giao tự hoàn tất sau số ngày cấu hình (mặc định 7, 1–30) tính từ lúc giao; số ngày đọc lại mỗi lần chạy nên áp cho cả đơn đang chờ. |
| BR-DH-23 | Danh sách đơn quản trị, số đơn mới và chuông thông báo chỉ tính đơn thật: COD, hoặc VNPay, MoMo, SPay đã thanh toán. |
| BR-DH-24 | Doanh thu ghi một lần khi đơn hoàn tất, vào ngày đặt đơn, theo giá lúc bán; doanh số và lợi nhuận đều đã trừ giảm giá và không âm. |
| BR-DH-25 | Khách chỉ xem, in, huỷ, thanh toán, xác nhận, trả hàng đơn của mình; đơn của người khác coi như không tồn tại. |
| BR-DH-26 | Mọi chức năng quản trị đơn, vận đơn, trả hàng cần quyền Quản trị Đơn hàng; link chi tiết và in đơn dùng mã đơn đã mã hoá. |
| BR-DH-27 | Hoá đơn của khách và đơn in của nhân viên là PDF dựng từ hai mẫu riêng; khách chỉ in được đơn của mình. |
| BR-DH-28 | Chuông thông báo cập nhật ngay khi đơn hoặc liên hệ thay đổi; không có kênh realtime thì hỏi lại mỗi 15 giây, ngừng sau 10 phút không thao tác; trạng thái đã đọc lưu trên trình duyệt. |

#### Thanh toán (BR-TT)

| Mã | Quy tắc |
|---|---|
| BR-TT-01 | Đơn VNPay, MoMo giữ hàng tới hạn = lúc đặt + thời gian giữ hàng (mặc định 30 phút, 5–1440); đổi cấu hình chỉ áp cho đơn sau; COD, SPay không có hạn. |
| BR-TT-02 | Chỉ mở cổng cho đơn VNPay, MoMo chưa trả, đang `new`, còn hạn; mỗi lần mở tạo một lượt thử mới với số tiền bằng tổng đơn; cổng lỗi thì đơn giữ nguyên. |
| BR-TT-03 | Link VNPay hết hạn đúng hạn thanh toán của đơn, theo giờ Việt Nam. |
| BR-TT-04 | Mọi callback chỉ được xử lý sau khi xác minh chữ ký: VNPay HMAC-SHA512, MoMo HMAC-SHA256. |
| BR-TT-05 | Số tiền callback báo phải bằng số tiền của lượt thử, lệch thì từ chối và đơn không đổi; callback không có số tiền thì bỏ qua bước này. |
| BR-TT-06 | VNPay mã 00 là đã trả, 24 là khách huỷ; MoMo 0 là đã trả, 1006 khách huỷ, 9000 chờ xử lý; mã khác là thất bại. |
| BR-TT-07 | Khách huỷ hoặc thanh toán thất bại không huỷ đơn: lượt thử thành thất bại, đơn giữ `new` và giữ hàng tới hết hạn. |
| BR-TT-08 | Một lượt thử chỉ ghi đã trả một lần; callback lặp lại không ghi đè thời điểm trả và chỉ gửi một email xác nhận. |
| BR-TT-09 | Tiền về khi đơn đã trả cách khác, đã huỷ hoặc đã giao cho bên vận chuyển thu tiền tại cửa được hoàn ngay toàn bộ vào ví SPay; đơn không được mở lại. |
| BR-TT-10 | Khi tiền về, đơn ghi lại phương thức theo cổng đã nhận tiền cùng trạng thái và thời điểm trả, để đơn đã đổi sang COD không bị thu lần nữa. |
| BR-TT-11 | Khách chỉ đổi phương thức khi đơn chưa trả, đang `new` và (nếu đang là cổng) còn hạn; đơn đã xác nhận thì không đổi được. |
| BR-TT-12 | Đổi giữa hai cổng giữ hạn cũ; đổi từ COD sang cổng bắt đầu hạn mới; đổi sang COD hoặc SPay thì bỏ hạn. |
| BR-TT-13 | Trả bằng SPay trừ ví đúng tổng đơn ngay khi đặt hoặc đổi, cùng transaction với đơn; số dư không đủ thì không tạo đơn hay đổi gì. |
| BR-TT-14 | Đơn COD được ghi đã thu tiền khi GHN báo đã giao (theo giờ GHN) hoặc nhân viên báo giao xong đơn tự giao; đơn đã trả trước đó giữ thời điểm cũ. |
| BR-TT-15 | Mỗi phút hệ thống huỷ đơn VNPay, MoMo chưa trả, đang `new`, đã quá hạn, ghi chú "Quá hạn thanh toán", và đóng các lượt thử treo; tiền về muộn vẫn xử lý theo BR-TT-09. |
| BR-TT-16 | Mỗi khoản hoàn vào ví (theo đơn, theo lượt thử, theo yêu cầu trả) chỉ ghi một lần; số tiền ≤ 0 thì không ghi. |
| BR-TT-17 | Khách hoặc nhân viên huỷ đơn đã trả thì tổng đơn được hoàn ngay vào SPay; hệ thống tự huỷ không bao giờ huỷ đơn đã trả. |
| BR-TT-18 | IPN được miễn CSRF, trả mã 0 khi nhận, HTTP 400 khi từ chối, HTTP 503 khi ví của lần nạp đang bị khoá; mọi callback được ghi log, không ghi chữ ký. |
| BR-TT-19 | Email xác nhận gửi tới email của đơn (trống thì email tài khoản): khi đặt bằng COD hoặc SPay, khi tiền về với VNPay, MoMo, khi đổi sang COD hoặc SPay. |

#### Giao hàng GHN (BR-GH)

| Mã | Quy tắc |
|---|---|
| BR-GH-01 | Phí ship do GHN báo theo quận, phường; cân nặng là tổng cân nặng hàng, tối thiểu 100 g; hộp mặc định 32 × 22 × 13 cm; khai giá bằng tiền hàng; dịch vụ hàng nhẹ. |
| BR-GH-02 | Không có phí dự phòng: địa chỉ thiếu mã quận, phường hoặc GHN lỗi thì không báo giá và không đặt được đơn. |
| BR-GH-03 | Phí và ngày giao dự kiến trên đơn là số GHN báo lúc đặt; báo giá chỉ cho khách đã đăng nhập; địa giới cache 7 ngày, dịch vụ theo quận cache 12 giờ. |
| BR-GH-04 | Chỉ tạo vận đơn cho đơn `confirmed`, chưa có mã vận đơn, không bàn giao thủ công, đủ mã quận, phường và có hàng; tính năng tạo vận đơn phải bật. |
| BR-GH-05 | Vận đơn mang mã đơn; thu hộ bằng tổng đơn nếu chưa trả, 0 nếu đã trả; bảo hiểm bằng tiền hàng trước giảm; shop trả cước; không cho xem hàng. |
| BR-GH-06 | Huỷ vận đơn gọi GHN và kiểm từng kiện; thành công thì gỡ mã, xoá ngày dự kiến, đơn về `confirmed`; việc chặn huỷ sau khi lấy hàng dựa vào GHN từ chối. |
| BR-GH-07 | Mã vận đơn nhập tay chỉ gắn cho đơn `confirmed` không bàn giao thủ công, tối đa 50 ký tự, không trùng; để trống là gỡ mã. |
| BR-GH-08 | Giao qua GHN và shop tự giao loại trừ nhau: đơn có vận đơn GHN không bàn giao thủ công được, đơn đã bàn giao thủ công không gắn vận đơn GHN được. |
| BR-GH-09 | Webhook GHN xác thực bằng token trên URL; token cấu hình rỗng hoặc sai thì trả 404. |
| BR-GH-10 | Webhook trả 200 cả khi callback không khớp đơn nào hoặc thiếu trạng thái; chỉ trả 500 khi xử lý lỗi. |
| BR-GH-11 | Callback được khớp với vận đơn trả hàng trước, rồi với đơn theo mã vận đơn, rồi theo mã đơn; khớp theo mã đơn mà đơn chưa có mã vận đơn thì gắn mã vào. |
| BR-GH-12 | Sự kiện vận chuyển lưu không trùng, mã lạ vẫn lưu; chỉ sự kiện mới nhất của vận đơn đang gắn với đơn mới đổi đơn, còn lại chỉ vào lịch sử. |
| BR-GH-13 | Trạng thái GHN quy về trạng thái đơn: chờ lấy → `ready_to_ship`; đã lấy, vận chuyển, đang giao → `delivering`; đã giao → `delivered`; hoàn hàng → `returning`; huỷ → `confirmed`; giao lỗi, thất lạc, mã lạ không đổi. |
| BR-GH-14 | GHN báo đã giao thì đánh dấu đã giao, thời điểm giao chỉ ghi lần đầu; GHN báo huỷ thì gỡ mã vận đơn, xoá ngày dự kiến. |
| BR-GH-15 | Trang chi tiết đơn đang mở được báo ngay khi có sự kiện GHN, tạo hoặc huỷ vận đơn; không có realtime thì hỏi lại mỗi 15 giây, ngừng sau 10 phút không thao tác. |
| BR-GH-16 | Khách chỉ thấy hành trình của vận đơn hiện tại; nhân viên thấy thêm các vận đơn đã huỷ; vận đơn trả hàng có khung riêng. |
| BR-GH-17 | GHN báo đã hoàn hàng cho đơn đang `returning`: trả toàn bộ kho và lượt mã, hoàn tổng đơn vào SPay nếu đã trả, đơn `returned`, doanh thu không đổi; báo lại không có tác dụng. |
| BR-GH-18 | GHN báo thất lạc đơn đang `ready_to_ship`, `delivering` hoặc `returning`: trả lượt mã, không trả kho, hoàn tổng đơn vào SPay nếu đã trả, đơn `cancelled`; báo lại không có tác dụng. |
| BR-GH-19 | Lỗi kết nối hoặc chờ GHN quá 8 giây được báo "Không kết nối được GHN, vui lòng thử lại sau." thay vì trang lỗi, và được ghi log. |
| BR-GH-20 | Trang giả lập GHN chỉ có khi bật giả lập và không ở môi trường production, ngoài ra trả 404; sự kiện giả lập đi qua đúng luồng của webhook. |

#### Trả hàng, hoàn tiền (BR-TH)

| Mã | Quy tắc |
|---|---|
| BR-TH-01 | Chỉ đơn `completed` còn trong hạn mới gửi được yêu cầu trả; hạn = lúc hoàn tất + số ngày trả hàng (mặc định 7, 1–30), áp cho mọi đơn. |
| BR-TH-02 | Mỗi đơn có tối đa một yêu cầu trả đang mở; khi một yêu cầu đã được duyệt thì đơn hết quyền trả; yêu cầu bị từ chối hay khách huỷ không tính. |
| BR-TH-03 | Yêu cầu nêu từng dòng và số lượng; dòng phải thuộc đơn, số lượng không vượt phần còn trả được, ít nhất một đơn vị. |
| BR-TH-04 | Lý do là sai size, lỗi sản phẩm, giao nhầm, không giống mô tả hoặc khác (bắt buộc mô tả); mô tả tối đa 1000 ký tự; tối đa 3 ảnh, mỗi ảnh tối đa 5 MB. |
| BR-TH-05 | Yêu cầu đi theo đã gửi → đã duyệt → đã nhận hàng → đã hoàn tiền, hoặc bị từ chối, bị huỷ; mỗi bước khoá đơn nên bấm hai lần không xử lý hai lần. |
| BR-TH-06 | Khách chỉ huỷ được yêu cầu đang chờ duyệt. |
| BR-TH-07 | Từ chối yêu cầu phải có lý do tối đa 500 ký tự; đơn giữ `completed`, doanh thu giữ nguyên. |
| BR-TH-08 | Duyệt yêu cầu chuyển đơn từ `completed` sang `returning`. |
| BR-TH-09 | Nhận hàng trả cộng kho đúng số lượng, không trả lượt mã, đánh dấu cần hoàn nếu đơn đã trả; đơn thành `returned` khi trả hết, ngược lại `partially_returned`. |
| BR-TH-10 | Số tiền hoàn tối đa = tiền hàng trả − phần mã giảm phân bổ + phí ship (chỉ khi trả hết) − phí vận đơn trả (chỉ khi lý do sai size); không âm. |
| BR-TH-11 | Số tiền hoàn do nhân viên nhập, là số nguyên từ 0 tới mức tối đa ở BR-TH-10, và được cộng vào ví SPay của khách. |
| BR-TH-12 | Hoàn tiền trả toàn bộ rút đơn khỏi doanh thu; trả một phần chỉ trừ doanh số và lợi nhuận của phần trả, đã trừ phần mã giảm phân bổ. |
| BR-TH-13 | Vận đơn trả chỉ tạo cho yêu cầu đã duyệt chưa có mã: lấy tại địa chỉ khách, giao về shop, không thu hộ, người nhận trả cước, chỉ tính các mục trả. |
| BR-TH-14 | Huỷ vận đơn trả gọi GHN rồi gỡ mã, xoá phí; thao tác gỡ mã chỉ dọn phía shop, không gọi GHN. |
| BR-TH-15 | Mã vận đơn trả nhập tay bắt buộc, chỉ chữ và số, tối đa 50 ký tự, chưa dùng ở đâu; phí 0–1.000.000 đ, không bắt buộc; chỉ gắn cho yêu cầu đã duyệt chưa có mã. |
| BR-TH-16 | Callback vận đơn trả chỉ cập nhật trạng thái vận đơn trả (sự kiện cũ không ghi đè), không đổi trạng thái đơn; báo huỷ thì gỡ mã khỏi yêu cầu. |

### 4.3. Ví SPay (BR-VI)

| Mã | Quy tắc |
|---|---|
| BR-VI-01 | Mỗi tài khoản có đúng một ví, tạo lần đầu khi hệ thống đọc tới, với số dư 0. |
| BR-VI-02 | Số dư và số tiền giao dịch là số nguyên đồng không âm; giao dịch phải lớn hơn 0, nếu không bị từ chối. |
| BR-VI-03 | Chỉ dịch vụ ví được ghi số dư; mỗi lần ghi tạo đúng một dòng sổ cái và cập nhật số dư trong cùng transaction. |
| BR-VI-04 | Mọi biến động số dư khoá dòng ví trước khi kiểm và ghi, nên hai yêu cầu đồng thời được xếp hàng trên số dư mới nhất. |
| BR-VI-05 | Không được trừ quá số dư; thiếu tiền thì báo lỗi kèm số cần và số hiện có, không ghi gì. |
| BR-VI-06 | Sổ cái chỉ thêm dòng, không sửa, không xoá; sai sót sửa bằng dòng ngược chiều; mỗi dòng lưu số dư ngay sau giao dịch. |
| BR-VI-07 | Số dư và sổ cái được ký HMAC-SHA256 bằng khoá bí mật đọc từ môi trường, không lưu trong CSDL; đổi khoá làm mọi chữ ký cũ mất hiệu lực. |
| BR-VI-08 | Chữ ký số dư gồm cả số phiên bản tăng sau mỗi giao dịch, nên chép lại bộ số dư và chữ ký cũ không qua được kiểm tra. |
| BR-VI-09 | Chữ ký mỗi dòng sổ cái nối với chữ ký dòng trước cùng ví, nên sửa, xoá hay chèn một dòng làm gãy chuỗi từ đó trở đi. |
| BR-VI-10 | Ví sai chữ ký hoặc số dư lệch sổ cái bị khoá: mọi lần đọc, ghi bị chặn, ghi log nghiêm trọng, khách thấy "Ví đang tạm khoá để đối soát. Vui lòng liên hệ cửa hàng." |
| BR-VI-11 | Ví hoặc dòng sổ cái chưa có chữ ký được coi là khớp khi đọc và được ký ở lần đọc kế tiếp; chỉ lệnh đối soát báo các trường hợp này. |
| BR-VI-12 | Mỗi nguồn hoàn tiền (đơn, lượt thanh toán, yêu cầu trả) chỉ được ghi vào ví một lần, dưới khoá dòng của nguồn đó. |
| BR-VI-13 | Mỗi lần nạp từ 10.000 đ đến 50.000.000 đ, qua MoMo hoặc VNPay. |
| BR-VI-14 | Mã nạp dạng NAP + ngày + 4 chữ số, duy nhất; mã đơn chỉ gồm chữ số nên callback có tiền tố NAP luôn được xử lý như nạp tiền. |
| BR-VI-15 | Ví chỉ được cộng tiền nạp khi callback đúng chữ ký, báo đã trả, đúng số tiền và yêu cầu chưa được cộng; yêu cầu bị khoá dòng nên chỉ cộng một lần. |
| BR-VI-16 | Callback huỷ hoặc thất bại chỉ chuyển yêu cầu nạp đang chờ sang thất bại; callback chờ xử lý không làm gì. |
| BR-VI-17 | Mỗi lần rút tối thiểu 50.000 đ và không quá số dư; số tài khoản chỉ gồm chữ số, tối đa 50 ký tự; tên ngân hàng, chủ tài khoản tối đa 100 ký tự. |
| BR-VI-18 | Tiền rút bị trừ khỏi ví ngay khi khách gửi yêu cầu, để không thể dùng trả đơn trong lúc chờ chuyển khoản. |
| BR-VI-19 | Mỗi yêu cầu rút chỉ được quyết một lần, từ chờ xử lý sang đã chuyển hoặc từ chối; lần sau báo "Yêu cầu này đã được xử lý trước đó." |
| BR-VI-20 | Từ chối rút phải có lý do tối đa 255 ký tự và cộng lại đúng số tiền; đánh dấu đã chuyển không đổi số dư; chuyển khoản làm ngoài hệ thống. |
| BR-VI-21 | Chỉ quản trị viên có quyền Quản trị Đơn hàng được xem ví khách và duyệt, từ chối yêu cầu rút. |
| BR-VI-22 | Đối soát ví tự chạy 03:00 mỗi ngày, không chạy chồng; báo lỗi khi có sai lệch, luôn in mốc chuỗi mới nhất để lưu ra ngoài và ghi log kết quả. |
| BR-VI-23 | Múi giờ phiên CSDL được cố định vì thời điểm giao dịch nằm trong chữ ký; đổi múi giờ máy chủ không làm đổi dữ liệu đọc ra. |
| BR-VI-24 | Mỗi giao dịch ví chỉ được ghi log sau khi transaction commit; giao dịch bị rollback không để lại log. |
| BR-VI-25 | Khoản hoàn hoặc hoàn ưu đãi có số tiền ≤ 0 bị bỏ qua, không ghi sổ. |
| BR-VI-26 | Link nạp hết hạn sau thời gian giữ hàng trong Cấu hình; mỗi giờ yêu cầu nạp chờ quá hạn chuyển hết hạn; không tạo được link thì yêu cầu chuyển thất bại. |
| BR-VI-27 | IPN gặp ví bị khoá do sai chữ ký trả HTTP 503 để cổng gửi lại sau, không trả trang chuyển hướng. |

### 4.4. Trợ lý AI chăm sóc khách hàng (BR-AI)

| Mã | Quy tắc |
|---|---|
| BR-AI-01 | Cuộc chat được tìm theo tài khoản khi đã đăng nhập, theo cookie 30 ngày khi chưa; id không lấy từ request nên không ai đọc được chat người khác; crawler bị chặn. |
| BR-AI-02 | Kênh realtime của một cuộc chat chỉ cấp quyền nghe cho đúng người sở hữu cuộc chat theo BR-AI-01, kể cả khách vãng lai. |
| BR-AI-03 | Kênh hộp thư và toàn bộ trang quản trị trợ lý AI chỉ dành cho tài khoản có quyền Khách hàng liên hệ. |
| BR-AI-04 | Tín hiệu realtime chỉ mang id cuộc chat, nội dung luôn tải lại qua kiểm tra quyền; máy chủ socket lỗi không làm hỏng thao tác; không có socket thì hỏi lại mỗi 15 giây. |
| BR-AI-05 | Khi khách đăng nhập, chat vãng lai được gắn vào tài khoản; nếu cả hai cuộc chưa đóng thì tin được gộp vào cuộc của tài khoản, lấy trạng thái tiến xa hơn. |
| BR-AI-06 | Trợ lý chỉ tra đơn cho khách đã đăng nhập và chỉ trong đơn của họ; không có mã đơn thì xét 20 đơn gần nhất, hiện tối đa 5 dòng sản phẩm. |
| BR-AI-07 | Khi chat đang chờ hoặc đã có nhân viên trả lời, bot im lặng và tin mới đưa chat về chờ nhân viên; bot bỏ câu trả lời nếu nhân viên đã giữ chat. |
| BR-AI-08 | Chống bịa: Claude chỉ nhận kiến thức đã tra sẵn và dữ kiện của khách, không đoán, báo không trả lời được khi thiếu dữ liệu; câu trả lời cắt còn 900 ký tự. |
| BR-AI-09 | Claude không có công cụ, không hành động; nút, thẻ đơn và chuyển trạng thái do hệ thống tạo; cấm hứa huỷ đơn, hoàn tiền, đổi giá, tặng mã; bỏ qua lệnh đổi vai. |
| BR-AI-10 | Số điện thoại và email khách gõ được che trước khi gửi Claude, mã đơn và giá giữ nguyên; khi gom nhóm, câu hỏi của khách khác bị che thêm mọi dãy số từ 9 ký tự. |
| BR-AI-11 | Câu hỏi phân loại theo thứ tự: gặp nhân viên, đơn hàng, đổi trả hoặc bảng size (tính là chính sách), chọn size, sản phẩm, còn lại là chính sách; số điện thoại không bị hiểu là mã đơn. |
| BR-AI-12 | Một số câu trả lời dựng sẵn không gọi Claude (khách vãng lai hỏi đơn, không tìm thấy đơn, thiếu sản phẩm hoặc size); Claude chỉ được gọi khi có dữ kiện hoặc câu hỏi về sản phẩm, chính sách. |
| BR-AI-13 | Gọi Claude giới hạn 20 giây (kết nối 5 giây), câu trả lời cho khách thử lại tối đa 1 lần; job trả lời chạy 1 lần, tối đa 75 giây; khung chat ngừng chờ sau 80 giây. |
| BR-AI-14 | Thiếu khoá API hoặc Claude lỗi thì bot báo bận kèm nút gặp nhân viên, hoặc trả câu dựng từ dữ liệu với câu hỏi đơn, size; câu hỏi không bị ghi vào "Chưa trả lời được". |
| BR-AI-15 | Size gợi ý lấy theo thứ tự: size đã đo, size đã mua và giữ, size chọn lần trước; size gõ trong câu là số 35–49 không kèm đơn vị khác; chỉ tính biến thể còn hàng. |
| BR-AI-16 | Chuyển nhân viên chỉ đi từ trạng thái bot hoặc đã trả lời, kiểm ngay khi cập nhật, nên bấm hai lần cũng chỉ chuyển một lần. |
| BR-AI-17 | Giờ làm việc 8:00–21:00; khách đăng nhập được nhắc email đã che, ngoài giờ thì câu trả lời gửi về email; khách vãng lai được dặn giữ trang hoặc để lại số điện thoại. |
| BR-AI-18 | Claude đề nghị chuyển nhân viên khi khách phàn nàn, bực bội, muốn huỷ đơn, đòi hoàn tiền hoặc muốn gặp người; hệ thống chỉ chuyển khi Claude đã trả lời được, lưu câu trả lời rồi mới chuyển. |
| BR-AI-19 | Câu hỏi vào "Chưa trả lời được" khi Claude thiếu dữ liệu cho câu hỏi sản phẩm, chính sách, hoặc khách đòi gặp nhân viên ngay sau câu trả lời của Claude; mỗi tin ghi một lần. |
| BR-AI-20 | Nhân viên trả lời được mọi cuộc chat chưa đóng, đưa chat sang đã trả lời; chat đã đóng không mở lại; câu trả lời tối đa 2000 ký tự. |
| BR-AI-21 | Câu trả lời của nhân viên được gửi email khi khách đăng nhập có email và vắng khung chat quá 2 phút, hoặc là câu đầu sau lần chuyển ngoài giờ; khung chat báo hiện diện ít nhất mỗi 60 giây. |
| BR-AI-22 | Đóng chat áp dụng cho mọi trạng thái chưa đóng và chỉ một lần; câu hỏi sau tạo cuộc chat mới; khung chat vẫn hiện cuộc mới nhất kể cả đã đóng. |
| BR-AI-23 | Chat đã trả lời im quá N giờ thì tự đóng (mặc định 24, 1–168); lệnh chạy mỗi giờ nên có thể đóng trễ khoảng một giờ. |
| BR-AI-24 | Câu hỏi mới vào nhóm riêng, rồi Claude so với tối đa 40 nhóm đang mở mới nhất để gộp; trả lời hoặc bỏ qua áp cho cả nhóm. |
| BR-AI-25 | Viết, sửa, xoá, đăng câu trả lời mẫu cần thêm quyền Quản trị Chính sách & FAQ vì nội dung dùng cho mọi khách; bỏ qua nhóm chỉ cần quyền Khách hàng liên hệ. |
| BR-AI-26 | Câu trả lời mẫu có phạm vi toàn shop, danh mục hoặc sản phẩm, chỉ gửi Claude khi câu hỏi đúng phạm vi; không lưu trùng; hai nhân viên trả lời cùng lúc chỉ lưu một câu. |
| BR-AI-27 | Mỗi tin của nhân viên chỉ lưu thành câu trả lời mẫu một lần, và chỉ đóng nhóm của câu hỏi mới nhất trước tin đó. |
| BR-AI-28 | Xoá câu trả lời mẫu thì các câu hỏi nó đã trả lời quay lại chưa xử lý. |
| BR-AI-29 | Chỉ câu trả lời mẫu phạm vi toàn shop được đăng lên FAQ, vào nhóm đang hiện; khi đăng, câu mẫu bị xoá để Claude không nhận trùng nội dung. |
| BR-AI-30 | Câu hỏi tối đa 500 ký tự; gửi tin tối đa 20 lần/phút, chuyển nhân viên 10 lần/phút, xin quyền kênh 30 lần/phút; trang trợ lý không lấy từ cache. |
| BR-AI-31 | Trợ lý chạy một trong ba model Claude Haiku, Sonnet, Opus 5.5 (mặc định Haiku), chọn trong Cấu hình với quyền Quản trị Thông tin; giá trị lạ được thay bằng mặc định. |
| BR-AI-32 | Bộ đánh giá gọi Claude thật với cùng luật và prompt, không lưu dữ liệu, chỉ đạt khi mọi câu đạt; bộ test tự động không bao giờ gọi API trả phí. |
| BR-AI-33 | Mỗi câu trả lời có gọi Claude lưu vết model, dữ kiện gửi, kiến thức, thời gian, số token hoặc lỗi; khung chat của khách không bao giờ nhận vết này. |

### 4.5. Quản trị và quản lý thông minh (BR-PT, BR-RFM, BR-NG, BR-QT)

#### Log hành vi, BI, hiệu quả gợi ý

| Mã | Quy tắc |
|---|---|
| BR-PT-01 | Chỉ trình duyệt đã đồng ý thu thập theo phiên bản hiện tại (UC-A23) mới được cấp mã định danh 365 ngày và ghi sự kiện; chưa đồng ý hoặc là bot thì không cấp, không ghi. |
| BR-PT-02 | Request vào khu quản trị và trình quản lý file không được định danh, không ghi sự kiện. |
| BR-PT-03 | Lượt xem trang chỉ ghi cho request GET thường, không AJAX, thành công và trả về HTML. |
| BR-PT-04 | Trình duyệt chỉ được báo hai loại sự kiện chọn biến thể và chạm hết hàng, tối đa 120 lần/phút; các loại khác ghi ở máy chủ. |
| BR-PT-05 | Sự kiện mua ghi một dòng mỗi dòng đơn, một lần mỗi đơn: COD và ví ghi lúc đặt hoặc lúc đổi phương thức, đơn qua cổng ghi khi tiền về. |
| BR-PT-06 | Ghi sự kiện lỗi không làm hỏng thao tác của khách: lỗi được báo cáo và request vẫn tiếp tục. |
| BR-PT-07 | Khi đăng nhập, sự kiện chưa gắn tài khoản của cùng trình duyệt được gán cho tài khoản vừa đăng nhập. |
| BR-PT-08 | Tìm kiếm và lọc chỉ ghi ở trang 1; tìm kiếm không ra kết quả vẫn ghi với số kết quả 0; gợi ý tìm kiếm không ghi. |
| BR-PT-09 | Tổng hợp chạy 01:00 mỗi ngày cho ngày hôm qua, xoá và ghi lại trong một transaction nên chạy lại không cộng trùng. |
| BR-PT-10 | Từ khoá được gom sau khi bỏ khoảng trắng hai đầu, chuyển chữ thường, cắt 191 ký tự; từ khoá rỗng bị bỏ. |
| BR-PT-11 | Trang phân tích chỉ đọc số liệu tổng hợp ngày, cho khoảng 7, 30 hoặc 90 ngày (mặc định 30) kết thúc ở hôm qua. |
| BR-PT-12 | Phễu có 6 bước từ xem trang tới mua, đếm theo phiên; bước rơi nhiều nhất chọn theo số phiên mất, không theo phần trăm. |
| BR-PT-13 | "Xem nhiều ít mua" xét sản phẩm có từ 10 lượt xem, sắp theo tỷ lệ mua trên xem tăng dần, tối đa 20 dòng, hiện 5; từ khoá không ra kết quả tối đa 20 dòng, biểu đồ 8. |
| BR-PT-14 | Đề xuất nhập hàng theo cặp size màu: "Chưa có biến thể", "Nhập ngay" khi hết tồn mà khách chạm hết hàng, "Sắp thiếu" khi tồn không vượt số bán trong kỳ. |
| BR-PT-15 | Lượt bấm gợi ý tính một lần mỗi phiên, sản phẩm, khối; thêm giỏ hay mua chỉ tính cho gợi ý khi xảy ra sau lần bấm, cùng phiên, cùng ngày. |
| BR-PT-16 | Trang phân tích hành vi và trang phân khúc cần quyền Thống kê truy cập. |

#### Phân khúc RFM và chiến dịch

| Mã | Quy tắc |
|---|---|
| BR-RFM-01 | Chỉ đơn hoàn tất được tính: R là ngày hoàn tất gần nhất, F là số đơn, M là tổng tiền đơn trừ phí ship. |
| BR-RFM-02 | Điểm mỗi chỉ số từ 1 đến 3 theo thứ hạng phần trăm; số liệu bằng nhau cùng điểm, số thấp nhất luôn điểm thấp nhất. |
| BR-RFM-03 | Khi có ít hơn 9 khách được chấm, mọi khách nhận điểm 2 cho cả R, F, M. |
| BR-RFM-04 | R3 F3 M3 là Thân thiết; R3 F1 là Tiềm năng; R1 F3 M3 là Sắp rời bỏ; R1 F1 M1 là Đã rời bỏ; còn lại là Khách thường. |
| BR-RFM-05 | Chấm điểm chạy 02:00 mỗi đêm, thay toàn bộ bảng phân khúc trong một transaction. |
| BR-RFM-06 | Tên nhóm là thông tin nội bộ: khách không thấy nhóm của mình và email mẫu không nhắc tên nhóm. |
| BR-RFM-07 | Một khách không nhận hai chiến dịch trong 7 ngày. |
| BR-RFM-08 | Người nhận phải có email, đang thuộc nhóm, chưa huỷ nhận email chiến dịch và email nhắc giỏ; lựa chọn trên form chỉ thu hẹp danh sách, không thêm được ai. |
| BR-RFM-09 | Khách Đã rời bỏ đã nhận một chiến dịch cho nhóm này thì không nhận chiến dịch nào của nhóm này nữa. |
| BR-RFM-10 | Mỗi người nhận có mã riêng UUDAI + 6 ký tự in hoa, dùng 1 lần, giảm theo %, chỉ người đó dùng được. |
| BR-RFM-11 | Chiến dịch: giảm 1–30%, hiệu lực 1–30 ngày, đơn tối thiểu 0–100.000.000 đ, giảm tối đa 1.000–10.000.000 đ, chọn ít nhất 1 khách; mặc định 1.000.000 đ, 200.000 đ, 7 ngày. |
| BR-RFM-12 | Hai lần gửi cùng lúc không tạo hai mã cho một khách vì mỗi khách được khoá và kiểm lại; chiến dịch không gửi được cho ai thì bị xoá. |
| BR-RFM-13 | Tài khoản mẫu không được gửi mail thật nhưng vẫn ghi nhận; email gửi mã hàng loạt bỏ khách đã huỷ nhận email ưu đãi. |
| BR-RFM-14 | Đơn tính cho chiến dịch khi dùng mã chiến dịch và không bị huỷ hay trả; doanh thu không gồm phí ship; trang hiện 10 chiến dịch gần nhất. |
| BR-RFM-15 | Lượt mở ghi khi ảnh theo dõi được tải; bấm link ghi lượt bấm và cả lượt mở nếu chưa có; huỷ nhận chỉ có hiệu lực khi khách gửi form xác nhận. |
| BR-RFM-16 | Hoàn tiền theo phân khúc mặc định tắt; tắt công tắc vẫn giữ các mức % để bật lại sau. |
| BR-RFM-17 | Mức hoàn = tiền hàng sau mã giảm × % của nhóm, có trần, chốt lúc đặt; mặc định Thân thiết 5% trần 100.000 đ, Tiềm năng 2% trần 50.000 đ, nhóm khác 0%. |
| BR-RFM-18 | Tiền hoàn chỉ cộng vào ví lúc 02:30 cho đơn hoàn tất quá số ngày trả hàng (mặc định 7), hết quyền trả và không có yêu cầu trả; mỗi đơn một lần. |
| BR-RFM-19 | Khách được báo nhận tiền hoàn sau số ngày trả hàng cộng 1 ngày, không được báo lý do nội bộ. |

#### Nhắc giỏ hàng bỏ quên

| Mã | Quy tắc |
|---|---|
| BR-NG-01 | Chỉ tài khoản có email được nhắc; giỏ được dựng lại từ các lần thêm, bỏ giỏ sau đơn cuối của tài khoản. |
| BR-NG-02 | Giỏ hết bị coi là bỏ quên khi tài khoản có đơn tạo sau lần chạm giỏ cuối. |
| BR-NG-03 | Chỉ xét giỏ có hoạt động trong số ngày tối đa (mặc định 7, 1–30). |
| BR-NG-04 | Lần 1 gửi khi giỏ im 4 giờ (1–72), lần 2 khi im 24 giờ (2–168, lớn hơn lần 1) và cách lần 1 đủ khoảng chênh; tối đa 2 lần tự động. |
| BR-NG-05 | Email nhắc tự động không bao giờ kèm mã giảm giá. |
| BR-NG-06 | Giỏ đã được tặng mã thủ công thì không nhận nhắc tự động nữa. |
| BR-NG-07 | Sản phẩm ẩn, đã xoá, hết hàng bị bỏ khỏi email và giỏ khôi phục, số lượng cắt về tồn; không còn dòng bán được thì không gửi. |
| BR-NG-08 | Khôi phục gộp vào giỏ đang có, dòng trùng giữ số lượng lớn hơn; mã trong email được áp nếu còn dùng được. |
| BR-NG-09 | Mỗi email có token 40 ký tự thay đăng nhập, token sai trả 404; huỷ nhận nhắc giỏ dừng mọi nhắc, tặng mã và chiến dịch, còn huỷ nhận ưu đãi chỉ chặn tặng mã. |
| BR-NG-10 | Nhắc giỏ chạy mỗi giờ; tắt tính năng (mặc định bật) thì không gửi gì. |
| BR-NG-11 | Giỏ được đề xuất tặng mã khi khách chưa huỷ nhận, giỏ chưa được tặng, từ 1.000.000 đ, đã nhận đủ lần nhắc, đã mở email, lần tặng trước cách hơn 90 ngày. |
| BR-NG-12 | Đơn tối thiểu gợi ý bằng 90% giá trị giỏ, làm tròn xuống bội 100.000 đ; % gợi ý theo nhóm RFM của khách. |
| BR-NG-13 | Tặng mã kiểm lại điều kiện rồi tạo mã GIOHANG + 6 ký tự, dùng 1 lần, giảm 1–30%, hiệu lực 1–30 ngày (mặc định 5%, 3 ngày); cần quyền Quản trị Đơn hàng và Quản trị Mã giảm giá. |
| BR-NG-14 | Đơn tính là khôi phục khi trong 7 ngày sau lần bấm email khách mua sản phẩm trong giỏ được nhắc; lượt mở chỉ đếm khi trình đọc mail tải ảnh. |

#### Quản trị chung, phân quyền, kho

| Mã | Quy tắc |
|---|---|
| BR-QT-01 | Đăng nhập quản trị bằng email hoặc tên đăng nhập; chỉ tài khoản nhân viên đang hoạt động và không bị khoá mới vào được. |
| BR-QT-02 | Sai mật khẩu lần 1–5 báo số lần còn lại; lần thứ 6 khoá 5 phút, trong lúc khoá mật khẩu đúng cũng bị từ chối; đăng nhập đúng xoá bộ đếm. |
| BR-QT-03 | Hệ thống có 17 quyền: 16 quyền chặn một khu quản trị (thiếu quyền trả 403), quyền Thanh toán chỉ hiện link sandbox; có 3 vai trò, Quản trị viên có mọi quyền. |
| BR-QT-04 | Mỗi nhân viên giữ một vai trò; quyền gán cho vai trò (ảnh hưởng mọi người cùng vai trò), không gán trực tiếp; chưa có vai trò thì không phân quyền được. |
| BR-QT-05 | Nhân viên: họ tên 3–50 ký tự, username 5–50 ký tự và email duy nhất, mật khẩu 8–30 ký tự đủ chữ thường, hoa, số, ký tự đặc biệt; tên quyền duy nhất, từ 3 ký tự. |
| BR-QT-06 | Màn khách hàng chỉ thao tác tài khoản khách, tài khoản nhân viên coi như không tồn tại; trang thông tin cá nhân chỉ mở cho chính chủ. |
| BR-QT-07 | Sản phẩm: tên, slug, mã duy nhất; giá vốn ≥ 1, giá bán > giá vốn, 0 ≤ giá giảm < giá bán, tối đa 9.999.999.999; cân nặng 1–50.000 g; ảnh bắt buộc; mặc định ẩn. |
| BR-QT-08 | Không xoá sản phẩm còn tồn kho hoặc đã có trong đơn; ẩn hay xoá sản phẩm thì ẩn hay xoá theo bình luận của nó. |
| BR-QT-09 | Giá biến thể đặt theo màu, mọi size cùng giá; ô trống khi nhập hàng giữ giá cũ, ở màn kho thì theo giá sản phẩm; luôn giữ giá bán > giá vốn, giá giảm < giá bán. |
| BR-QT-10 | Điều chỉnh tồn: số nguyên 1–999.999; giảm không vượt tồn nên tồn không âm; nhập thêm bắt buộc ngày nhập; điều chỉnh không đổi giá. |
| BR-QT-11 | Không thêm biến thể trùng cặp size màu đã có, kể cả dòng không size không màu; điều kiện được kiểm lại dưới khoá sản phẩm. |
| BR-QT-12 | Danh mục: tên viết hoa chữ đầu rồi kiểm trùng; thứ tự nguyên ≥ 0, duy nhất; ẩn cha thì ẩn con; không xoá danh mục còn con hoặc sản phẩm. |
| BR-QT-13 | Màu: tên tiếng Anh và tiếng Việt đều duy nhất, tối đa 50 ký tự; tên tiếng Việt được viết hoa chữ đầu mỗi từ trước khi kiểm. |
| BR-QT-14 | Mã giảm giá: tên, mã 3–50 ký tự, duy nhất, mã có chữ hoa; kết thúc sau bắt đầu; số lượng 0–100.000.000; đơn tối thiểu 0–1 tỷ đ, giảm tối đa 1.000 đ–1 tỷ đ; mã đã dùng không xoá được. |
| BR-QT-15 | Gửi mã chung chỉ tới khách đang hoạt động, theo 4 nhóm số đơn: mọi khách, 1 đơn, 2–5 đơn, từ 6 đơn. |
| BR-QT-16 | Thứ tự kéo thả FAQ chỉ lưu khi danh sách gửi lên khớp danh sách hiện có, sai thì trả 409; kéo thả câu hỏi chỉ bật khi lọc đúng một nhóm, không tìm, không sắp. |
| BR-QT-17 | Đường dẫn chính sách tự thêm đuôi `.html`, chính sách mới mặc định ẩn; trang giới thiệu luôn hiện, không ẩn, không xoá được. |
| BR-QT-18 | Xoá trong quản trị là xoá mềm vào thùng rác (trừ FAQ, nhóm FAQ, màu, dòng kho); bản ghi còn được tham chiếu không xoá vĩnh viễn được, "xoá tất cả" giữ lại và báo số lượng. |
| BR-QT-19 | Cấu hình: ngày tự hoàn tất và ngày trả hàng mặc định 7 (1–30), giữ hàng 30 phút (5–1.440); số điện thoại cửa hàng 8–11 số; giá trị đọc ra luôn bị kẹp vào giới hạn. |
| BR-QT-20 | Doanh thu đơn ghi vào ngày đặt khi hoàn tất: doanh số = tiền hàng − mã giảm, lợi nhuận theo giá vốn lúc bán, không âm; trả hàng trừ lại; chỉ ghi một lần. |
| BR-QT-21 | Menu không được làm con của chính nó hay menu con của nó; menu cha phải tồn tại; vị trí trống thì đứng cuối; không xoá menu cha còn con. |
| BR-QT-22 | Slide: tiêu đề 3–100 ký tự, duy nhất; thứ tự duy nhất; ngày không trước hôm nay khi thêm, kết thúc sau bắt đầu khi sửa; không xoá danh mục slide còn slide. |
| BR-QT-23 | Màu thuộc quyền Quản trị Sản phẩm (Kho), còn danh mục sản phẩm thuộc quyền Quản trị Sản phẩm. |
| BR-QT-24 | Liên hệ có ba trạng thái: Chưa xử lý, Đang xử lý, Đã xử lý. |
| BR-QT-25 | Đơn tính là bán thật: COD tính ngay khi đặt; MoMo, VNPay, SPay chỉ tính khi đã thanh toán. |
| BR-QT-26 | Khách online là số trình duyệt khác nhau có sự kiện trong 10 phút gần nhất (chỉ khách đã đồng ý); GA lỗi thì trả rỗng và đánh dấu thiếu số liệu. |
| BR-QT-27 | Nhập kho theo lô: số lượng 1–999.999; sản phẩm, màu, size phải tồn tại; cả lô ghi trong một transaction dưới khoá sản phẩm. |
| BR-QT-28 | Nạp, xoá dữ liệu mẫu và xoá dữ liệu đơn chỉ chạy ở môi trường local, ký lại sổ cái ví để ví không bị khoá; sitemap tạo lại 00:00, cache xoá 16:00 mỗi ngày. |

## 5. Yêu cầu phi chức năng

Mỗi yêu cầu có ràng buộc định lượng và cách kiểm chứng.

| # | Yêu cầu | Ràng buộc định lượng | Cách kiểm chứng |
|---|---|---|---|
| NFR1 | Thời gian trả lời của trợ lý AI | ≤ 5 giây cho 95% câu hỏi | Từ lúc lưu câu hỏi tới lúc lưu câu trả lời, gồm chờ hàng đợi và gọi Claude (M9) |
| NFR2 | Số truy vấn cơ sở dữ liệu của trang danh sách sản phẩm | ≤ 15 truy vấn, không tăng theo số sản phẩm | Test tự động đếm truy vấn |
| NFR3 | Thời gian phản hồi trang danh sách và chi tiết sản phẩm khi nhiều người dùng đồng thời | p95 ≤ 2 giây với 50 người dùng đồng thời trên staging | Kiểm thử tải bằng k6 (50 người dùng ảo trong 30 giây) |
| NFR4 | Độ chính xác đo cỡ chân từ ảnh | Sai số ≤ 5 mm | So với đo bằng thước (M11) |
| NFR5 | Bảo mật | 100% truy cập trái quyền bị chặn; 0 khoá bí mật trong mã nguồn; link đặt lại mật khẩu hết hạn sau 60 phút và chỉ dùng một lần | Test phân quyền (M7), gitleaks (M6), test đặt lại mật khẩu |

# PHẦN II. THIẾT KẾ (SDD)

## 6. Kiến trúc và lựa chọn công nghệ

### 6.1. Kiến trúc tổng thể

Hệ thống là **một ứng dụng Laravel 12** (monolith) phục vụ cả trang bán hàng lẫn trang quản trị, giao diện dựng bằng Blade. Mã nguồn chia theo tầng:

| Tầng | Trách nhiệm |
|---|---|
| Web | Nhận request, kiểm tra dữ liệu vào và quyền, gọi tầng nghiệp vụ, trả về trang hoặc JSON. Controller không chứa nghiệp vụ |
| Nghiệp vụ | Mỗi Action là một thao tác nghiệp vụ trọn vẹn (đặt hàng, huỷ đơn, xác nhận thanh toán…), ghi nhiều bảng thì chạy trong một transaction. Service gom logic theo miền: thanh toán, giao hàng, ví, trợ lý AI, phân tích |
| Dữ liệu | Model Eloquent có khai báo quan hệ, trạng thái dạng enum, migration |
| Nền | Lệnh chạy theo lịch, job trong hàng đợi, sự kiện realtime, email |

Các tác vụ chậm hoặc phụ thuộc dịch vụ ngoài không chạy trong request của khách: câu trả lời của trợ lý AI chạy trong job hàng đợi, email đi qua hàng đợi Redis, các việc định kỳ chạy bằng bộ lập lịch.

### 6.2. Lựa chọn công nghệ và các phương án đã cân nhắc

| Vấn đề | Phương án chọn | Phương án đã cân nhắc | Lý do chọn |
|---|---|---|---|
| Kiến trúc ứng dụng | Một ứng dụng Laravel, Blade | Tách SPA và API; microservice | Kế thừa mã nguồn có sẵn, nhóm nhỏ, một lần triển khai, một bộ test. Tách SPA phải viết lại giao diện mà không thêm giá trị cho đề tài |
| Trợ lý AI | Claude API; Laravel tự tra dữ liệu, Claude chỉ diễn đạt | Mô hình chạy cục bộ (Ollama kèm RAG) | Máy chủ 2 GB RAM, không GPU, không chạy nổi mô hình cục bộ. Tra dữ liệu, kiểm quyền vẫn do hệ thống làm nên Claude không thấy dữ liệu của khách khác. Đổi ở tuần 10, GVHD đồng ý |
| Cập nhật thời gian thực | Laravel Reverb tự chạy | Pusher; Server-Sent Events; chỉ polling | Không phụ thuộc dịch vụ ngoài, không phát sinh phí; SSE chiếm worker PHP. Polling giữ làm dự phòng |
| Gợi ý sản phẩm | Lọc theo nội dung, có ghi lý do | Lọc cộng tác | Số đơn chưa đủ cho lọc cộng tác; lọc theo nội dung chỉ cần dữ liệu sản phẩm và giải thích được cho khách |
| Đo cỡ chân | OpenCV.js trên trình duyệt, đo trên tờ A4 | Xử lý ảnh trên máy chủ; mô hình học máy | Ảnh không rời máy khách, không tốn tài nguyên máy chủ, không cần dữ liệu huấn luyện |
| Phân khúc khách hàng | RFM chấm lại mỗi đêm, 5 nhóm | Hạng thành viên theo tổng chi tiêu | RFM có độ gần nên tách được nhóm sắp rời bỏ để gửi ưu đãi đúng lúc |
| Ưu đãi theo nhóm | Mã riêng từng khách, dùng một lần; hoàn tiền vào ví có công tắc, mặc định tắt | Tự động hoàn tiền mọi đơn | Mã chỉ tốn tiền khi khách thật sự quay lại; hoàn tiền tự động dễ lỗ |
| Vận chuyển | GHN Open API, gọi trực tiếp | GHTK, Viettel Post; SDK bên thứ ba | GHN có sandbox miễn phí, API đủ cả luồng (báo phí, vận đơn, webhook) |
| Ghi log hành vi | Bảng sự kiện tự ghi, tổng hợp hằng đêm | Chỉ dùng Google Analytics | GA không gắn được sự kiện với đơn hàng, tồn kho và từng cặp size–màu |
| Ví điện tử | Sổ cái giao dịch, số dư có chữ ký HMAC, đối soát mỗi đêm | Chỉ lưu một cột số dư | Số dư sửa tay trong database bị phát hiện; mỗi đồng vào ra có dòng sổ cái |
| Cache, phiên, hàng đợi | Redis | Bảng database của Laravel | Một dịch vụ cho bốn việc, không thêm tải ghi lên MySQL |
| Nơi triển khai | AWS Lightsail, 2 GB RAM, Singapore | Oracle Cloud miễn phí; hosting cPanel | Oracle hết tài nguyên ở Singapore; cPanel không chạy được tiến trình nền lâu dài |
| Triển khai | GitHub Actions: kiểm tra, test, rồi SSH chạy script triển khai | Triển khai tay; Envoyer, Deployer | Mỗi lần đưa lên đều đã qua test; bảo trì khoảng 15 giây là chấp nhận được ở staging |

### 6.3. Nhật ký thay đổi thiết kế

Tuần đánh số theo báo cáo tiến độ, tuần 1 bắt đầu 07/09/2026.

| Tuần | Thay đổi | Lý do |
|---|---|---|
| 1 | Giá bán, giá khuyến mãi, giá vốn đặt riêng cho từng biến thể màu–size; giá vốn lưu vào đơn lúc đặt | Mỗi biến thể có giá nhập khác nhau; lợi nhuận đơn cũ không đổi khi giá đổi |
| 5 | Thêm Pint, Larastan, gitleaks và CI; chuyển file khoá ra khỏi thư mục công khai; đưa mã qua pull request | Không để khoá bí mật trong mã nguồn và trong thư mục tải được qua web; mã được kiểm trước khi gộp |
| 6 | Thay bảng lượt truy cập theo IP bằng bảng sự kiện hành vi | Bảng cũ mất lịch sử, không phân tích được phễu và nhu cầu theo biến thể |
| 9 | Bỏ một số ưu đãi cho nhóm Thân thiết; hoàn tiền theo nhóm có công tắc, mặc định tắt | Thu hẹp phạm vi; tránh lỗ |
| 9 | Tách bảng FAQ cũ thành trang chính sách và bộ FAQ thật | Bảng cũ chứa trang chính sách; trợ lý AI cần hỏi–đáp thật |
| 10 | Đổi trợ lý AI từ Ollama sang Claude API | Xem mục 6.2 |
| 11 | Cập nhật cuộc chat theo thời gian thực bằng Reverb, polling làm dự phòng | Tin nhắn hiện ngay |
| 12 | Triển khai lên AWS Lightsail, bước deploy tự động trong pipeline | Có staging công khai, mỗi lần merge được triển khai sau khi test đạt |
| 13 | Thêm test đơn vị, kiểm thử đầu cuối Playwright, kiểm thử tải k6 | Kiểm chứng NFR3 và luồng chính trên trình duyệt thật |
| 14 | Hỏi khách trước khi ghi log hành vi; trợ lý giữ cuộc chat khách vãng lai bằng cookie riêng | Dữ liệu cá nhân chỉ thu khi khách đồng ý; khách không đồng ý vẫn dùng được trợ lý |
| 14 | Gộp tìm kiếm vào trang danh sách, thêm bộ lọc size, nhiều thương hiệu, khoảng giá, công tắc và gợi ý khi gõ | Một trang, một bộ lọc cho cả tìm và lọc |
| 14 | Công tắc bật tắt đăng nhập Google, Facebook; nhận mọi email hợp lệ | Tắt được nhà cung cấp lỗi mà không sửa mã |
| 14 | Script triển khai chỉ đưa đầu nhánh `main` lên máy chủ | Hai PR merge sát nhau không đưa bản cũ lên máy chủ |

## 7. Sơ đồ thành phần

![Hình 14: Sơ đồ thành phần](so-do/H14-So-do-thanh-phan.png)

*Hình 14: Sơ đồ thành phần*

Phía trình duyệt có bốn thành phần JavaScript: khung chat trợ lý và công cụ đo cỡ chân ở storefront, hộp thư trợ lý và kênh thông báo trực tiếp ở trang quản trị. Trong ứng dụng, ba thành phần «web» (storefront, trang quản trị, webhook và IPN) chỉ nhận request rồi gọi vào khối nghiệp vụ. Khối nghiệp vụ chia thành các «module» theo miền; mỗi dịch vụ ngoài chỉ được một module gọi tới, nên khi test các lớp gọi ra ngoài được thay bằng bản giả. Các thành phần «nền» chạy ngoài request của khách: bộ lập lịch gọi vào nghiệp vụ, còn email, hàng đợi và sự kiện thời gian thực do nghiệp vụ phát ra; sự kiện đi qua Reverb tới trình duyệt bằng WebSocket.

## 8. Thiết kế dữ liệu

### 8.1. Sơ đồ thực thể – liên kết (ERD)

![Hình 15: Sơ đồ ERD](so-do/H15-So-do-ERD.png)

*Hình 15: Sơ đồ thực thể – liên kết*

Nét liền là khoá ngoại có ràng buộc trong database, nét đứt là liên kết logic không có khoá ngoại. Sơ đồ không vẽ các cột thời gian tạo, sửa, xoá mềm và bốn bảng hạ tầng của Laravel (migrations, jobs, failed_jobs, personal_access_tokens); các cột này có trong từ điển dữ liệu.

### 8.2. Từ điển dữ liệu

Từ điển dữ liệu mức cột nằm trong file kèm theo Tu-dien-du-lieu.xlsx. Sheet Từ điển cột ghi kiểu, cho phép NULL, mặc định, khoá, bảng tham chiếu và ý nghĩa của từng cột; sheet Chỉ mục liệt kê các chỉ mục. Dữ liệu lấy từ database dựng bằng toàn bộ migration nên khớp mã nguồn. Các bảng chia theo nhóm:

| Nhóm | Bảng |
|---|---|
| Tài khoản và phân quyền | `users`, `delivery_info`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` |
| Sản phẩm và kho | `products`, `products_quantity`, `category`, `color`, `size`, `image`, `comments`, `like` |
| Đơn hàng và giao hàng | `order`, `order_details`, `order_status_logs`, `shipment_events`, `statistical` |
| Trả hàng | `order_returns`, `order_return_items` |
| Thanh toán và ví | `payment_attempts`, `wallets`, `wallet_transactions`, `wallet_topups`, `wallet_withdrawals` |
| Khuyến mãi và chiến dịch | `coupon`, `customer_segments`, `campaigns`, `campaign_recipients`, `campaign_opt_outs`, `cart_reminders`, `cart_reminder_opt_outs`, `order_cashbacks` |
| Nội dung | `news`, `cate_news`, `tags`, `news_by_tags`, `pages`, `faq_groups`, `faqs`, `menu`, `promotion`, `cate_slide`, `contact`, `contact_forms` |
| Trợ lý AI | `assistant_conversations`, `assistant_messages`, `assistant_knowledge`, `assistant_unanswered` |
| Phân tích hành vi | `user_events`, `data_consents`, `event_daily_runs`, `event_daily_totals`, `event_daily_variants`, `recommendation_daily`, `search_daily` |
| Hệ thống | `settings`, `migrations`, `jobs`, `failed_jobs`, `password_reset_tokens`, `personal_access_tokens` |

## 9. Sơ đồ tuần tự

Mỗi nhóm chức năng có ít nhất một sơ đồ tuần tự cho luồng có nhiều bên tham gia nhất hoặc có hệ thống ngoài gọi ngược vào.

### 9.1. Đăng nhập bằng Google hoặc Facebook

![Hình 16: Sơ đồ tuần tự đăng nhập mạng xã hội](so-do/H16-Tuan-tu-dang-nhap-mxh.png)

*Hình 16: Sơ đồ tuần tự đăng nhập bằng Google hoặc Facebook*

Email đã đăng ký bằng cách khác thì bị từ chối, không tự liên kết. Đăng nhập xong, hệ thống tạo phiên mới, gắn lịch sử duyệt (nếu khách đã đồng ý) và cuộc chat trợ lý của khách vãng lai vào tài khoản; giỏ hàng được giữ. Ứng với UC-A17, UC-A18.

### 9.2. Thanh toán đơn hàng qua VNPay hoặc MoMo

![Hình 17: Sơ đồ tuần tự thanh toán](so-do/H17-Tuan-tu-thanh-toan.png)

*Hình 17: Sơ đồ tuần tự thanh toán đơn hàng qua VNPay hoặc MoMo*

- Đơn được tạo và trừ kho trước khi khách sang cổng; mỗi lần mở cổng là một lượt thanh toán riêng.
- Kết quả về theo hai đường (trình duyệt quay về và IPN từ máy chủ cổng) nhưng xử lý chung một chỗ, nên khách đóng tab vẫn được ghi đã trả và một giao dịch báo hai lần chỉ ghi một lần. Chữ ký và số tiền được kiểm trước khi xử lý.
- Tiền về cho đơn không còn nhận tiền (đã trả cách khác, đã huỷ, đã giao COD) được hoàn ngay vào ví SPay.
- Đơn chưa trả chỉ tự huỷ khi hết hạn thanh toán, do lệnh chạy mỗi phút.

Ứng với UC-B01 đến UC-B03, UC-B05.

### 9.3. Tạo vận đơn và nhận trạng thái từ GHN

![Hình 18: Sơ đồ tuần tự GHN](so-do/H18-Tuan-tu-GHN.png)

*Hình 18: Sơ đồ tuần tự tạo vận đơn và nhận trạng thái qua webhook GHN*

Webhook so token, sai thì trả 404 và không ghi gì; lỗi khi xử lý trả 500 để GHN gửi lại. Mỗi sự kiện lưu một lần; chỉ vận đơn đang gắn với đơn mới đổi được trạng thái đơn, sự kiện cũ hơn chỉ giữ làm lịch sử. GHN lỗi khi tạo, huỷ vận đơn thì nhân viên được báo và đơn không đổi. Ứng với UC-B11, UC-B13, UC-B17, UC-B21.

### 9.4. Nạp tiền vào ví SPay

![Hình 19: Sơ đồ tuần tự nạp ví](so-do/H19-Tuan-tu-nap-vi.png)

*Hình 19: Sơ đồ tuần tự nạp tiền vào ví SPay qua cổng thanh toán*

Nạp tiền dùng chung cổng và đường nhận kết quả với thanh toán đơn. Cộng số dư, ghi sổ cái và ký lại số dư nằm trong một transaction; cổng báo lặp lại không cộng hai lần. Lần nạp lỗi hoặc bỏ dở chuyển "thất bại" hoặc "hết hạn", nhưng tiền về muộn vẫn được cộng. Ví đang bị khoá thì trả 503 để cổng gửi lại. Ứng với UC-C02.

### 9.5. Đối soát số dư ví hằng đêm

![Hình 20: Sơ đồ tuần tự đối soát ví](so-do/H20-Tuan-tu-doi-soat-vi.png)

*Hình 20: Sơ đồ tuần tự đối soát số dư ví hằng đêm*

Lệnh đối soát kiểm năm điều cho từng ví: chữ ký số dư, tổng sổ cái, số dư sau từng giao dịch, chuỗi chữ ký sổ cái, và việc mỗi dòng nạp tiền trỏ tới một lần nạp có thật. Lệnh chỉ đọc dữ liệu; kết quả ghi vào log. Ứng với UC-C05.

### 9.6. Một câu hỏi gửi tới trợ lý AI

![Hình 21: Sơ đồ tuần tự trợ lý AI](so-do/H21-Tuan-tu-tro-ly-AI.png)

*Hình 21: Sơ đồ tuần tự một câu hỏi tới trợ lý AI*

Request web chỉ lưu câu hỏi rồi đẩy job vào hàng đợi. Job phân loại câu hỏi, tra dữ liệu của đúng khách đang hỏi, rồi gửi cho Claude diễn đạt theo một JSON schema cố định. Tin nhắn mới được báo qua Reverb để khung chat tự tải lại; không có WebSocket thì khung chat tự hỏi lại định kỳ. Ứng với UC-D01 đến UC-D05.

### 9.7. Chấm điểm RFM và gửi chiến dịch ưu đãi

![Hình 22: Sơ đồ tuần tự chiến dịch ưu đãi](so-do/H22-Tuan-tu-chien-dich-uu-dai.png)

*Hình 22: Sơ đồ tuần tự chấm điểm RFM và gửi chiến dịch ưu đãi*

Điểm RFM chấm lại lúc 02:00 mỗi đêm. Nhân viên chọn nhóm, điều kiện ưu đãi và danh sách khách; mỗi khách nhận một mã riêng, một lượt. Hệ thống khoá dòng khách và kiểm lại điều kiện trước khi tạo mã, nên hai người bấm gửi cùng lúc không tạo hai mã. Email đi qua hàng đợi; lần mở và lần bấm được ghi để tính kết quả. Ứng với UC-E04 đến UC-E07.

### 9.8. Quét giỏ bỏ quên và gửi email nhắc

![Hình 23: Sơ đồ tuần tự nhắc giỏ hàng](so-do/H23-Tuan-tu-nhac-gio-hang.png)

*Hình 23: Sơ đồ tuần tự quét giỏ bỏ quên và gửi email nhắc*

Giỏ được dựng lại từ nhật ký hành vi vì giỏ chỉ nằm trong phiên. Mỗi giỏ nhận tối đa hai email tự động (mặc định sau 4 giờ và 24 giờ), không kèm mã; mã giảm giá chỉ do nhân viên tặng. Link trong email gộp sản phẩm còn bán vào giỏ hiện tại. Ứng với UC-E09 đến UC-E12.

## 10. Sơ đồ trạng thái

Mọi bảng có cột trạng thái đổi theo nghiệp vụ đều có sơ đồ. Trạng thái tài khoản khách (chỉ bật/tắt) và kết quả xử lý câu hỏi chưa trả lời được (một bước) được mô tả bằng lời ở UC-E21, UC-D09, UC-D10.

### 10.1. Trạng thái đơn hàng

![Hình 24: Sơ đồ trạng thái đơn hàng](so-do/H24-Trang-thai-don-hang.png)

*Hình 24: Sơ đồ trạng thái đơn hàng*

11 trạng thái. Mỗi mũi tên ứng với một quy tắc: BR-DH-09 đến BR-DH-20 (do khách, nhân viên, hệ thống), BR-GH-13, BR-GH-17, BR-GH-18 (do GHN báo về), BR-TH-08, BR-TH-09 (trả hàng). Trạng thái thanh toán và 22 trạng thái chi tiết của GHN nằm ở cột riêng.

### 10.2. Trạng thái lượt thanh toán

![Hình 25: Sơ đồ trạng thái lượt thanh toán](so-do/H25-Trang-thai-luot-thanh-toan.png)

*Hình 25: Sơ đồ trạng thái lượt thanh toán*

4 trạng thái. Lượt đang chờ chuyển sang thất bại khi không xin được link, khách huỷ ở cổng, khách đổi phương thức, đơn quá hạn hoặc hết thời gian giữ hàng. "Thất bại" không phải trạng thái cuối: tiền về muộn vẫn được ghi nhận hoặc hoàn vào SPay. Ứng với UC-B02 đến UC-B05.

### 10.3. Trạng thái yêu cầu trả hàng

![Hình 26: Sơ đồ trạng thái yêu cầu trả hàng](so-do/H26-Trang-thai-tra-hang.png)

*Hình 26: Sơ đồ trạng thái yêu cầu trả hàng*

6 trạng thái, tách khỏi trạng thái đơn. Bước duyệt và nhận hàng kéo đơn đi theo (Thành công → Đang hoàn về → Hoàn về kho hoặc Hoàn một phần); bước hoàn tiền không đổi trạng thái đơn. Ứng với UC-B18 đến UC-B21; sơ đồ hoạt động cùng quy trình ở Hình 9.

### 10.4. Trạng thái yêu cầu nạp tiền

![Hình 27: Sơ đồ trạng thái nạp ví](so-do/H27-Trang-thai-nap-vi.png)

*Hình 27: Sơ đồ trạng thái yêu cầu nạp tiền*

4 trạng thái. "Thất bại" và "hết hạn" không phải trạng thái cuối: tiền khách đã trả luôn được cộng vào ví. Ứng với UC-C02.

### 10.5. Trạng thái yêu cầu rút tiền

![Hình 28: Sơ đồ trạng thái rút ví](so-do/H28-Trang-thai-rut-vi.png)

*Hình 28: Sơ đồ trạng thái yêu cầu rút tiền*

3 trạng thái. Số dư bị trừ ngay khi khách gửi yêu cầu nên không rút một khoản hai lần; bị từ chối thì tiền được cộng trả lại. Ứng với UC-C03, UC-C04.

### 10.6. Trạng thái cuộc chat với trợ lý AI

![Hình 29: Sơ đồ trạng thái cuộc chat](so-do/H29-Trang-thai-cuoc-chat-AI.png)

*Hình 29: Sơ đồ trạng thái cuộc chat với trợ lý AI*

4 trạng thái: bot đang trả lời, chờ nhân viên, nhân viên đã trả lời, đã đóng. Chỉ cuộc chat nhân viên đã trả lời mới tự đóng (lệnh chạy mỗi giờ); cuộc chat đang chờ nhân viên không bao giờ tự đóng.

### 10.7. Trạng thái liên hệ của khách

![Hình 30: Sơ đồ trạng thái liên hệ](so-do/H30-Trang-thai-lien-he.png)

*Hình 30: Sơ đồ trạng thái liên hệ của khách*

3 trạng thái chuyển qua lại tự do. Xoá là xoá mềm, khôi phục thì về đúng trạng thái trước khi xoá. Ứng với UC-A15, UC-E27.

## 11. Sơ đồ triển khai

![Hình 31: Sơ đồ triển khai](so-do/H31-So-do-trien-khai.png)

*Hình 31: Sơ đồ triển khai môi trường staging*

Staging chạy trên một máy AWS Lightsail tại Singapore. MySQL, Redis và Reverb chỉ nghe nội bộ; từ Internet chỉ vào được qua Nginx (cổng 80, 443) và SSH (cổng 22). Mỗi lần push lên `main`, GitHub Actions kiểm tra mã, phân tích tĩnh, chạy test, quét khoá bí mật, rồi SSH vào máy chủ chạy script triển khai (chỉ khi commit là đầu nhánh `main`) và gọi lại trang chủ để kiểm tra. CI kiểm thử trên PHP 8.2, máy chủ chạy PHP 8.3. Job "Deploy to production" trong CI chính là môi trường staging công khai nói ở đây.

## 12. Đối chiếu sơ đồ với mã nguồn

Mỗi sơ đồ được đối chiếu với các lớp, file và cấu hình dưới đây. Kết quả "Khớp" nghĩa là mọi phần tử trên sơ đồ có trong mã nguồn và mọi phần tử tương ứng trong mã nguồn có trên sơ đồ, ở mức chi tiết của sơ đồ đó.

| Sơ đồ | Loại | Đối chiếu với | Kết quả |
|---|---|---|---|
| Hình 1. Ngữ cảnh | Context | `config/services.php`, các lớp gọi dịch vụ ngoài trong `app/Services` | Khớp |
| Hình 2–7. Use case theo nhóm | Use case | Đặc tả mục 3, `routes/web.php`, `app/Console/Kernel.php` | Khớp 102 use case và liên kết tác nhân |
| Hình 8, 9. Quy trình mua hàng, trả hàng | Activity | `PlaceOrderAction`, `OrderPayments`, `ConfirmPaymentAction`, `ShipmentTracker`, `AutoCompleteOrders`, `OrderReturns` | Khớp |
| Hình 10. Quy trình nạp, rút ví | Activity | `WalletController`, `WalletTopups`, `WalletWithdrawals`, `WalletAdminController` | Khớp |
| Hình 11. Quy trình chuyển nhân viên | Activity | `SupportAssistant`, `HandOffToStaffAction`, `ReplyToCustomerAction`, `ReceiveCustomerMessageAction`, `CloseConversationAction` | Khớp |
| Hình 12. Quy trình chiến dịch ưu đãi | Activity | `SegmentCalculator`, `SendCampaignAction`, `CampaignLinkController` | Khớp |
| Hình 13. Quy trình nhập kho | Activity | `ProductQuantityController`, `ProductQuantityRequest`, `ReceiveStockAction` | Khớp |
| Hình 14. Thành phần | Component | Thư mục `app/Http`, `app/Actions`, `app/Services`, `app/Console`, `app/Events`, `app/Mail`, các file JavaScript trong `public` | Khớp |
| Hình 15. ERD | ERD | Database dựng bằng toàn bộ migration | Khớp mọi bảng nghiệp vụ, cột và khoá ngoại |
| Hình 16. Tuần tự đăng nhập mạng xã hội | Sequence | `SocialLoginController`, `SignInWithProviderAction`, `ClaimVisitorEvents`, `ClaimAssistantConversations` | Khớp |
| Hình 17. Tuần tự thanh toán | Sequence | `CheckoutController`, `PaymentCallbackController`, `OrderPayments`, `ConfirmPaymentAction`, `VnPayGateway`, `MoMoGateway` | Khớp |
| Hình 18. Tuần tự GHN | Sequence | `OrderAdminController`, `ShippingService`, `GhnCarrier`, `ShippingWebhookController`, `ShipmentTracker`, `ReceiveReturnedParcelAction`, `LoseParcelAction` | Khớp |
| Hình 19. Tuần tự nạp ví | Sequence | `WalletController`, `WalletTopups`, `WalletService`, `PaymentCallbackController` | Khớp |
| Hình 20. Tuần tự đối soát ví | Sequence | `CheckWallets`, `WalletSignature` | Khớp |
| Hình 21. Tuần tự trợ lý AI | Sequence | `AssistantController`, `ReceiveCustomerMessageAction`, `AnswerCustomerQuestion`, `SupportAssistant`, `KnowledgeBase`, `UnansweredLog` | Khớp |
| Hình 22. Tuần tự chiến dịch ưu đãi | Sequence | `RecalculateCustomerSegments`, `SegmentCalculator`, `CampaignController`, `SendCampaignAction`, `CampaignLinkController` | Khớp |
| Hình 23. Tuần tự nhắc giỏ hàng | Sequence | `RemindAbandonedCarts`, `AbandonedCarts`, `CartReminderSender`, `CartReminderController`, `CartRestorer`, `OfferCartCouponAction` | Khớp |
| Hình 24. Trạng thái đơn hàng | State | `OrderStatus`, `OrderModel`, `ShipmentTracker`, `OrderAdminController`, `LoseParcelAction`, `OrderReturns` | Khớp |
| Hình 25. Trạng thái lượt thanh toán | State | `PaymentAttemptModel`, `OrderPayments`, `ConfirmPaymentAction` | Khớp |
| Hình 26. Trạng thái yêu cầu trả hàng | State | `OrderReturnModel`, `OrderReturns`, `ReturnAdminController` | Khớp |
| Hình 27, 28. Trạng thái nạp, rút ví | State | `WalletTopupModel`, `WalletWithdrawalModel`, `WalletTopups`, `WalletWithdrawals` | Khớp |
| Hình 29. Trạng thái cuộc chat | State | `AssistantConversationModel` và các Action của trợ lý | Khớp |
| Hình 30. Trạng thái liên hệ | State | `ContactFormModel`, `ContactFormController` | Khớp |
| Hình 31. Triển khai | Deployment | Máy chủ staging, `.github/workflows/ci.yml`, `scripts/deploy.sh`, `config/broadcasting.php` | Khớp |

# Báo cáo kiểm thử thủ công: cá nhân hoá gợi ý sản phẩm

Ngày kiểm thử: **[Bổ sung sau]**

## 1. Làm rõ phương pháp kiểm thử và cơ chế hệ thống

Đối với quy trình cá nhân hóa theo khách hàng, việc chuẩn bị 5 tài khoản người dùng với hành vi tương tác và mua sắm khác nhau được kiểm thử bằng cách lên kịch bản và kiểm thử thủ công trực tiếp trên giao diện, kết hợp đối chiếu dữ liệu đầu ra.

Trên hệ thống Sneaker Square, trang chi tiết sản phẩm tải hai khối cá nhân hóa gồm Gợi ý tương tự và Đã xem gần đây. Khối Gợi ý tương tự chấm điểm dựa trên bốn yếu tố: cùng danh mục được cộng 3 điểm, cùng khoảng giá trong biên 25% được cộng 2 điểm, tối đa 3 màu sắc khách hàng quan tâm trong 90 ngày gần nhất và size giày của khách lấy từ lịch sử đơn hàng hoặc kết quả đo cỡ chân. Sản phẩm đạt từ 3 điểm trở lên mới được hiển thị, tối đa 5 sản phẩm kèm tối đa 2 nhãn lý do gợi ý trên mỗi thẻ.

## 2. Kế hoạch kiểm thử và chuẩn bị dữ liệu 5 User

Môi trường kiểm thử chạy trên máy chủ nội bộ kết nối cơ sở dữ liệu MySQL. Nhóm chuẩn bị 5 tài khoản khách hàng từ User A đến User E với các kịch bản hành vi như sau:

| Người dùng | Hành vi giả lập | Kết quả kỳ vọng |
|----|----|----|
| User A | Thường xuyên xem và mua giày size 40, màu đen | Ưu tiên gợi ý sản phẩm cùng danh mục hoặc giá, còn size 40 và màu đen |
| User B | Thường xuyên xem và mua giày size 38, màu trắng | Ưu tiên gợi ý sản phẩm còn size 38 và màu trắng |
| User C | Trước đây mua size 40 màu đen, gần đây chuyển sang xem size 41 màu xanh | Gợi ý dần cập nhật theo size 41 và màu xanh gần nhất |
| User D | Chưa có lịch sử tương tác hay đo cỡ chân | Gợi ý theo danh mục và khoảng giá phổ biến, không có khối Đã xem gần đây |
| User E | Quan tâm nhiều danh mục, nhiều màu sắc và kích cỡ khác nhau | Gợi ý đa dạng và hiển thị đầy đủ cả khối Đã xem gần đây |

## 3. Kịch bản và Bộ Test Case

| Mã TC | Người dùng | Các bước thực hiện | Kết quả mong đợi | Kết quả thực tế | Đánh giá |
|----|----|----|----|----|----|
| TC-CNH-01 | User A | Đăng nhập User A, xem và mua giày size 40 màu đen, mở trang chi tiết một sản phẩm khác để xem khối Gợi ý tương tự. | Hiển thị tối đa 5 sản phẩm phù hợp, ưu tiên sản phẩm còn size 40 và màu đen kèm nhãn lý do. | Hệ thống hiển thị đúng nhóm sản phẩm ưu tiên size 40, màu đen. | Đạt |
| TC-CNH-02 | User B | Đăng nhập User B, xem và mua giày size 38 màu trắng, mở trang chi tiết sản phẩm kiểm tra khối Gợi ý tương tự. | Hiển thị tối đa 5 sản phẩm ưu tiên còn size 38 và màu trắng. | Hiển thị đúng các mẫu phù hợp size 38, màu trắng. | Đạt |
| TC-CNH-03 | User C | Đăng nhập User C, xem liên tiếp các sản phẩm size 41 màu xanh, sau đó mở trang chi tiết sản phẩm kiểm tra lại. | Gợi ý dần chuyển sang ưu tiên màu xanh và size 41; khối Đã xem gần đây hiển thị các mẫu vừa xem. | Cả hai khối Gợi ý tương tự và Đã xem gần đây cập nhật đúng. | Đạt |
| TC-CNH-04 | User D | Đăng nhập User D chưa có lịch sử xem hay mua, mở trang chi tiết một sản phẩm bất kỳ. | Khối Gợi ý tương tự vẫn hoạt động dựa trên danh mục và khoảng giá 25% | Hiển thị gợi ý theo danh mục và giá mặc định | Đạt |
| TC-CNH-05 | User E | Đăng nhập User E, tương tác nhiều danh mục, màu sắc và size khác nhau, kiểm tra lại trang chi tiết sản phẩm. | Hiển thị gợi ý đa dạng tối đa 5 sản phẩm, mỗi thẻ tối đa 2 nhãn lý do. | Gợi ý đa dạng, giao diện thẻ đều và đúng giới hạn nhãn. | Đạt |

## 4. Minh chứng kết quả kiểm thử thủ công

<img src="hinh/ca-nhan-hoa-1.png" width="576" />

<img src="hinh/ca-nhan-hoa-2.png" width="576" />

User A mua sản phẩm màu đen ưu tiên gợi ý theo danh mục (danh mục 3 điểm size, màu 2 điểm)

<img src="hinh/ca-nhan-hoa-3.png" width="576" />

<img src="hinh/ca-nhan-hoa-4.png" width="576" />

User B mua sản phẩm màu trắng ưu tiên gợi ý theo danh mục (danh mục 3 điểm size, màu 2 điểm)

<img src="hinh/ca-nhan-hoa-5.png" width="576" />

<img src="hinh/ca-nhan-hoa-6.png" width="576" />

User C chỉ xem sản phẩm màu xanh gợi ý sản phẩm màu xanh và ưu tiên theo danh mục và sẽ hiện sản phẩm có màu xanh

<img src="hinh/ca-nhan-hoa-7.png" width="474" />

**[Bổ sung sau: chú thích ảnh của User D (TC-CNH-04)]**

<img src="hinh/ca-nhan-hoa-8.png" width="410" />

<img src="hinh/ca-nhan-hoa-9.png" width="576" />

User E đăng nhập xem đa dạng danh mục gợi ý hiện sản phẩm theo danh mục có nhiều màu sắc và size với user đã xem

## 5. Kết luận kiểm tra

Qua kiểm thử thủ công trên 5 tài khoản người dùng với các kịch bản khác nhau, quy trình ghi nhận hành vi và gợi ý sản phẩm cá nhân hóa của Sneaker Square hoạt động chính xác theo đúng thiết kế, phản ánh đúng danh mục, khoảng giá, màu sắc quan tâm và size giày của từng khách hàng.

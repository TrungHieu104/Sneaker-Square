# Báo cáo kiểm thử thủ công: đo bàn chân và gợi ý size

Môi trường: máy cục bộ (MAMP), trình duyệt Chrome — Ngày kiểm thử: 17/12/2026

Kết quả: 10/10 kịch bản đạt (100%).

## 1. Kịch bản kiểm thử

| Mã TC | Kịch bản | Cách thực hiện | Kết quả mong đợi | Kết quả thực tế | Đánh giá |
|----|----|----|----|----|----|
| TC-DC-01 | Đo chân chuẩn trên giấy A4 | 1\. Vào trang Đo cỡ chân. 2. Tải ảnh bàn chân đặt trên tờ A4 trắng, đủ sáng, thấy rõ 4 góc giấy. 3. Bấm nút đo. | Hệ thống nhận diện tờ A4, đo ra chiều dài (mm) và gợi ý đúng size EU. | Đo ra chiều dài hợp lý và gợi ý đúng size. | Đạt |
| TC-DC-02 | Đo chân khi đặt giấy hơi nghiêng góc | Tải ảnh bàn chân trên giấy A4 chụp hơi nghiêng góc nhưng vẫn thấy đủ 4 góc tờ giấy. | Hệ thống tự căn chỉnh góc nghiêng tờ A4 và đo được chiều dài. | Vẫn nhận diện được tờ A4 và trả về size. | Đạt |
| TC-DC-03 | Ảnh không có tờ giấy A4 | Tải ảnh bàn chân chụp trực tiếp trên nền gạch/sàn nhà, không có tờ giấy A4. | Báo lỗi không tìm thấy tờ giấy A4 và hướng dẫn chụp lại. | Hiện thông báo lỗi rõ ràng. | Đạt |
| TC-DC-04 | Ảnh bị cắt mất góc giấy A4 | Tải ảnh có tờ giấy A4 nhưng bị mất 1–2 góc giấy ra ngoài khung hình. | Hệ thống từ chối đo và yêu cầu chụp đủ 4 góc tờ giấy A4. | Báo lỗi không đủ 4 góc giấy. | Đạt |
| TC-DC-05 | Ảnh quá mờ hoặc thiếu bàn chân | Tải ảnh tờ giấy A4 trống hoặc ảnh bị mờ nhòe không nhìn rõ bàn chân. | Báo không nhận diện được bàn chân, không trả về size bừa. | Hiện thông báo chụp lại rõ nét hơn. | Đạt |
| TC-DC-06 | Tải file không phải định dạng ảnh | Chọn file .pdf hoặc .txt để tải lên ô chọn ảnh. | Hệ thống chặn hoặc báo lỗi chỉ hỗ trợ định dạng ảnh (jpg, png...), không lỗi trang. | Báo lỗi định dạng hợp lệ. | Đạt |
| TC-DC-07 | Xem bảng quy đổi size chuẩn | Mở trang Bảng quy đổi size, kiểm tra các cột Size EU, Chiều dài bàn chân (mm), Size Nhật/Hàn. | Hiển thị đầy đủ các mức size từ nhỏ đến lớn, rõ ràng, không vỡ bảng trên mobile/desktop. | Bảng hiển thị đầy đủ và đúng. | Đạt |
| TC-DC-08 | Lưu size sau khi đo (đã đăng nhập) | Đăng nhập tài khoản khách, thực hiện đo xong (TC-DC-01) rồi bấm lưu size vào hồ sơ. | Lưu thành công, tải lại trang hồ sơ vẫn thấy size vừa lưu. | Size được lưu đúng vào tài khoản. | Đạt |
| TC-DC-09 | Gợi ý size trên trang chi tiết sản phẩm | Sau khi lưu size ở TC-DC-08, mở trang chi tiết một đôi giày có bán size đó. | Trên danh sách chọn size, size khớp với khách được đánh dấu gợi ý. | Hiện đúng nhãn gợi ý size của khách. | Đạt |
| TC-DC-10 | Đo size khi chưa đăng nhập | Mở trình duyệt ẩn danh (chưa đăng nhập), vào đo size bằng ảnh A4. | Vẫn đo và xem được size gợi ý bình thường; nếu muốn lưu vào tài khoản thì nhắc đăng nhập. | Đo được bình thường, không bắt buộc đăng nhập mới cho đo. | Đạt |

## 2. Ảnh minh chứng

<img src="hinh/do-size-1.png" width="466" />

*Hình 1 (TC-DC-01): Kết quả đo bàn chân trên giấy A4 và size gợi ý.*

<img src="hinh/do-size-2.png" width="458" /> <img src="hinh/do-size-3.png" width="461" />

*Hình 2: Thông báo lỗi khi bàn chân hoặc bóng đổ chạm cả hai đầu tờ giấy.*

<img src="hinh/do-size-4.png" width="447" />

*Hình 3 (TC-DC-03 / TC-DC-04): Thông báo lỗi khi không tìm thấy đủ 4 góc tờ giấy A4.*

<img src="hinh/do-size-5.png" width="452" />

*Hình 4 (TC-DC-05): Thông báo lỗi khi không thấy bàn chân trên tờ giấy.*

**[Bổ sung sau: ảnh Bảng quy đổi size (TC-DC-07) và nhãn gợi ý size trên trang chi tiết sản phẩm (TC-DC-09)]**

## 3. Kết luận

Chức năng đo bàn chân, bảng quy đổi và gợi ý size hoạt động ổn định trên cả 10 kịch bản đã kiểm tra.

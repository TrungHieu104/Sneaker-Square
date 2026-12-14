# Báo cáo quét secret

**Đề tài:** Xây dựng website thương mại điện tử bán giày thể thao tích hợp AI gợi ý sản phẩm và quản lý thông minh

Báo cáo trình bày kết quả quét khoá bí mật (secret) trong repository Sneaker Square ngày 13/12/2026, trên commit 3981216 của nhánh `main`, đối chiếu với tiêu chí TC2.4 của rubric và metric M6 trong bản cam kết.

## 1. Kết quả

| # | Metric | Công cụ | Cam kết | Mức 5 của rubric | Kết quả ngày 13/12/2026 |
|---|---|---|---|---|---|
| M6 | Secret trong mã nguồn hiện tại | gitleaks 8.30.1 | 0 | 0 | 0 |
| M6 | Secret trong toàn bộ lịch sử Git | gitleaks 8.30.1 | 0 | 0 | 0 secret còn hiệu lực; 2 secret cũ đã thu hồi |

| Lần quét | Phạm vi | Phát hiện |
|---|---|---|
| Mã nguồn hiện tại | Toàn bộ tệp đang được Git theo dõi ở commit 3981216 (43 MB) | 0 |
| Lịch sử Git | 232 commit trên mọi nhánh (70 MB nội dung thay đổi), áp dụng .gitleaksignore | 0 |
| Lịch sử Git, bỏ .gitleaksignore | Như trên | 4 phát hiện, là 2 secret cũ, mỗi secret xuất hiện ở 2 commit |

Lệnh quét mã nguồn hiện tại chạy trên bản xuất `git archive HEAD`, nên tệp .env và các tệp không được Git theo dõi không nằm trong phạm vi quét.

## 2. Secret cũ đã thu hồi

| Secret | Vị trí trong lịch sử | Thu hồi | Ghi nhận |
|---|---|---|---|
| Khoá service account Google, private_key_id bắt đầu bằng 379b57 | public/sneaker-square-…json, 2 commit ngày 25/06/2026 | 05/10/2026 | .gitleaksignore |
| Token API GHN, bắt đầu bằng 54ac66 | app/Http/Controllers/Frontend/ProductController.php, 2 commit ngày 03/06/2026 | 05/10/2026 | .gitleaksignore |

Hai secret đã bị vô hiệu hoá phía nhà cung cấp nên bản còn lại trong lịch sử không dùng được. Lịch sử không được viết lại vì repository dùng chung cho cả nhóm. Mỗi dòng trong [.gitleaksignore](https://github.com/TrungHieu104/Sneaker-Square/blob/main/.gitleaksignore) ghi rõ secret nào và ngày thu hồi.

## 3. Quét tự động trên CI

Job "Secret scan (gitleaks)" trong [workflow CI](https://github.com/TrungHieu104/Sneaker-Square/actions/workflows/ci.yml) quét các commit mới của mỗi lần push và mỗi pull request. Job deploy chỉ chạy khi job này đạt. Lần chạy gần nhất trên `main`: [run 49067308498, job Secret scan](https://github.com/TrungHieu104/Sneaker-Square/actions/runs/49067308498/job/150932546827).

## 4. Tách cấu hình khỏi mã nguồn

- Khoá, token và mật khẩu chỉ nằm trong tệp .env. Tệp .env, .env.backup, .env.production nằm trong .gitignore.
- Tệp [.env.example](https://github.com/TrungHieu104/Sneaker-Square/blob/main/.env.example) liệt kê 96 biến; biến bí mật để trống kèm một dòng giải thích.
- Tệp khoá (JSON, PEM) đặt trong storage, thư mục này bị Git bỏ qua và không truy cập được qua web. Test `SecretFilesTest` chặn việc đặt tệp khoá vào thư mục public.
- Secret dùng trên CI (khoá SSH triển khai, địa chỉ máy chủ) lưu trong GitHub Actions secrets, không nằm trong tệp workflow.

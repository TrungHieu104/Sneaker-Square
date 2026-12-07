@use('App\Services\DataConsent')
@use('App\Http\Requests\Frontend\DataConsentRequest')
{{-- Rendered hidden for everyone, so a cached page fits every visitor; the script shows it until the visitor chooses. --}}
<link rel="stylesheet" href="{{ asset_v('frontend/css/consent.css') }}">
<section class="cs" id="data-consent" role="region" aria-labelledby="cs-title"
    data-cookie="{{ DataConsent::COOKIE }}" data-version="{{ DataConsent::VERSION }}" hidden>
    <form action="{{ route('consent.store') }}" method="POST">
        @csrf
        <h2 id="cs-title"><i class="bx bx-shield-quarter" aria-hidden="true"></i>Sneaker Square thu thập thông tin truy cập</h2>
        <p>
            Với sự đồng ý của bạn, chúng tôi ghi lại trang bạn xem, từ khoá tìm kiếm và sản phẩm bạn quan tâm để gợi ý
            sản phẩm, size hợp với bạn và cải thiện cửa hàng. Bạn đổi lựa chọn được bất cứ lúc nào ở chân trang. Xem
            <a href="{{ route('policy.detail', 'chinh-sach-bao-mat') }}">Chính sách bảo mật</a>.
        </p>

        <div class="cs-prefs" id="cs-prefs" data-consent-prefs hidden>
            <div class="cs-row">
                <div>
                    <b>Cần thiết để cửa hàng hoạt động</b>
                    <span>Giữ đăng nhập, giỏ hàng và bảo vệ biểu mẫu khỏi giả mạo. Không dùng để theo dõi bạn.</span>
                </div>
                <span class="cs-always">Luôn bật</span>
            </div>
            <label class="cs-row" for="cs-analytics">
                <div>
                    <b>Gợi ý sản phẩm và thống kê</b>
                    <span>
                        Ghi trang bạn xem, từ khoá tìm kiếm, sản phẩm thêm vào giỏ, loại thiết bị và địa chỉ IP. Dùng để gợi ý
                        sản phẩm, size hợp với bạn và thống kê cải thiện cửa hàng. Cookie nhận diện giữ 1 năm.
                    </span>
                </div>
                <input class="cs-switch" type="checkbox" role="switch" id="cs-analytics" name="analytics" value="1">
            </label>
        </div>

        <div class="cs-actions" data-consent-first>
            <button type="submit" class="cs-btn cs-btn--line" name="choice" value="{{ DataConsentRequest::NECESSARY }}">Chỉ dùng cookie cần thiết</button>
            <button type="submit" class="cs-btn cs-btn--solid" name="choice" value="{{ DataConsentRequest::ALL }}">Đồng ý</button>
            <button type="button" class="cs-link" data-consent-more aria-expanded="false" aria-controls="cs-prefs">Tuỳ chọn</button>
        </div>
        <div class="cs-actions" data-consent-save hidden>
            <button type="submit" class="cs-btn cs-btn--line" name="choice" value="{{ DataConsentRequest::CUSTOM }}">Lưu lựa chọn</button>
            <button type="submit" class="cs-btn cs-btn--solid" name="choice" value="{{ DataConsentRequest::ALL }}">Đồng ý tất cả</button>
        </div>
    </form>
</section>
<script src="{{ asset_v('frontend/js/consent.js') }}" defer></script>

@extends('backend.index')

@section('title')
    Cấu hình hệ thống
@endsection

@section('content')
    @php
        use App\Services\Assistant\AssistantModel;
        use App\Services\ShopSettings;

        $quanLyDon = auth()->user()->can('Quản trị Đơn hàng');
        $quanLyThongTin = auth()->user()->can('Quản trị Thông tin');
        // The shop tab leads, unless the admin cannot edit it or has just
        // failed to save the order form, whose errors would be out of sight.
        $loiDonHang = $errors->hasAny(['auto_complete_days', 'return_days', 'payment_window_minutes']);
        $loiNhacGio = $errors->hasAny(array_keys(ShopSettings::CART_REMINDER));
        $loiPhanKhuc = collect($errors->keys())->contains(fn (string $truong) => str_starts_with($truong, 'offers.'));
        $moTabChung = $quanLyThongTin && ! ($quanLyDon && ($loiDonHang || $loiNhacGio || $loiPhanKhuc));
        $moTabNhacGio = $quanLyDon && $loiNhacGio;
        $moTabPhanKhuc = $quanLyDon && $loiPhanKhuc;
    @endphp

    <h4 class="fw-bold py-3 mb-3">Cấu hình hệ thống</h4>

    <ul class="nav nav-tabs" role="tablist">
        @if ($quanLyThongTin)
            <li class="nav-item">
                <button type="button" class="nav-link {{ $moTabChung ? 'active' : '' }}" data-bs-toggle="tab"
                    data-bs-target="#tab-chung" role="tab">
                    <i class="bx bx-store me-1"></i> Thông tin cửa hàng
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-tro-ly" role="tab">
                    <i class="bx bx-bot me-1"></i> Trợ lý AI
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-dang-nhap" role="tab">
                    <i class="bx bx-log-in me-1"></i> Đăng nhập
                </button>
            </li>
        @endif
        @if ($quanLyDon)
            <li class="nav-item">
                <button type="button" class="nav-link {{ $moTabChung || $moTabNhacGio || $moTabPhanKhuc ? '' : 'active' }}" data-bs-toggle="tab"
                    data-bs-target="#tab-don-hang" role="tab">
                    <i class="bx bx-printer me-1"></i> Đơn hàng
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link {{ $moTabNhacGio ? 'active' : '' }}" data-bs-toggle="tab"
                    data-bs-target="#tab-nhac-gio-hang" role="tab">
                    <i class="bx bx-cart me-1"></i> Nhắc giỏ hàng
                </button>
            </li>
            <li class="nav-item">
                <button type="button" class="nav-link {{ $moTabPhanKhuc ? 'active' : '' }}" data-bs-toggle="tab"
                    data-bs-target="#tab-phan-khuc" role="tab">
                    <i class="bx bx-group me-1"></i> Phân khúc khách hàng
                </button>
            </li>
        @endif
    </ul>

    <div class="tab-content p-0">
        @if ($quanLyThongTin)
            <div class="tab-pane fade {{ $moTabChung ? 'show active' : '' }}" id="tab-chung" role="tabpanel">
                <form action="{{ route('setting.update_general') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">Liên hệ</h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>
                            <div class="form-text mb-3 mt-0">
                                Hiện trên website, trong email gửi khách và trên hoá đơn in kèm đơn hàng.
                            </div>
                            <div class="row">
                                <div class="col-lg-12 mb-3">
                                    <label for="shop-address" class="form-label">Địa chỉ</label>
                                    <input type="text" class="form-control" id="shop-address" name="address"
                                        value="{{ old('address', $shopInfo['address']) }}" />
                                    @error('address')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="shop-phone" class="form-label">Số điện thoại</label>
                                    <input type="text" class="form-control" id="shop-phone" name="phone" inputmode="numeric"
                                        value="{{ old('phone', $shopInfo['phone']) }}" />
                                    @error('phone')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="shop-email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="shop-email" name="email"
                                        value="{{ old('email', $shopInfo['email']) }}" />
                                    @error('email')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>

                            <hr class="my-4">
                            <h5 class="fs-4 text-primary mb-1">Mã nhúng</h5>
                            <div class="form-text mb-3 mt-0">
                                Dán nguyên đoạn mã các dịch vụ cung cấp. Mã được chèn thẳng vào trang, nên chỉ dán mã
                                lấy từ chính Google Maps hoặc Facebook.
                            </div>
                            <div class="row">
                                <div class="col-lg-12 mb-3">
                                    <label for="shop-map" class="form-label">
                                        Bản đồ Google Maps
                                        <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Cách lấy mã" data-bs-toggle="tooltip"
                                            title="Google Maps → Chia sẻ → Nhúng bản đồ → Sao chép HTML. Hiện ở trang Liên hệ."></i>
                                    </label>
                                    <textarea class="form-control font-monospace small" id="shop-map" name="map_embed" rows="4">{{ old('map_embed', $shopInfo['map_embed']) }}</textarea>
                                    @error('map_embed')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-12 mb-3">
                                    <label for="shop-fanpage" class="form-label">Fanpage Facebook</label>
                                    <textarea class="form-control font-monospace small" id="shop-fanpage" name="fanpage_embed" rows="5">{{ old('fanpage_embed', $shopInfo['fanpage_embed']) }}</textarea>
                                    @error('fanpage_embed')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Hiện ở chân trang.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        @if ($quanLyThongTin)
            <div class="tab-pane fade" id="tab-tro-ly" role="tabpanel">
                <form action="{{ route('setting.update_assistant') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">Mô hình trả lời khách</h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>
                            @if ($assistantModel === ShopSettings::OLLAMA && ! $ollamaReady)
                                <div class="alert alert-warning">
                                    Chưa có OLLAMA_URL trong file .env nên trợ lý đang báo bận và mời khách gặp nhân viên.
                                </div>
                            @elseif ($assistantModel !== ShopSettings::OLLAMA && ! $claudeReady)
                                <div class="alert {{ $ollamaReady ? 'alert-info' : 'alert-warning' }}">
                                    @if ($ollamaReady)
                                        Chưa có ANTHROPIC_API_KEY trong file .env nên Ollama ({{ $ollamaModel }}) đang trả lời mọi câu hỏi.
                                    @else
                                        Chưa có ANTHROPIC_API_KEY trong file .env nên trợ lý đang báo bận và mời khách gặp nhân viên.
                                    @endif
                                </div>
                            @endif
                            <p class="mb-3 d-flex align-items-center gap-2" id="assistant-route">
                                <span class="fw-semibold">Đang trả lời khách:</span>
                                @switch($assistantRoute)
                                    @case(AssistantModel::VIA_ANTHROPIC)
                                        <span class="badge bg-label-success">Direct</span>
                                        <small class="text-muted">{{ $claudeModel }}</small>
                                    @break
                                    @case(AssistantModel::VIA_GATEWAY)
                                        <span class="badge bg-label-warning">Proxy</span>
                                        <small class="text-muted">{{ $claudeModel }} · {{ $gatewayHost }}</small>
                                    @break
                                    @case(AssistantModel::VIA_OLLAMA)
                                        <span class="badge bg-label-primary">Self-hosted</span>
                                        <small class="text-muted">{{ $ollamaModel }}</small>
                                    @break
                                    @default
                                        <span class="badge bg-label-secondary">Offline</span>
                                        <small class="text-muted">trợ lý đang báo bận</small>
                                @endswitch
                            </p>
                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="assistant-model" class="form-label">
                                        Model trả lời khách
                                        <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Chọn model nào" data-bs-toggle="tooltip"
                                            title="Model lớn hơn hiểu câu hỏi khó, viết tắt hay sai chính tả tốt hơn và trả lời tự nhiên hơn, đổi lại chậm hơn và tốn phí hơn. Khi chọn Claude mà Claude lỗi, Ollama trả lời thay nếu đã cấu hình OLLAMA_URL."></i>
                                    </label>
                                    <select class="form-select" id="assistant-model" name="assistant_model">
                                        @foreach (ShopSettings::ASSISTANT_MODELS as $model => $moTa)
                                            <option value="{{ $model }}" @selected(old('assistant_model', $assistantModel) === $model)>{{ $moTa }}</option>
                                        @endforeach
                                    </select>
                                    @error('assistant_model')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <small class="text-muted d-block mt-1">
                                        @if ($ollamaReady)
                                            Ollama: {{ $ollamaModel }}, dự phòng khi Claude lỗi.
                                        @else
                                            Chưa cấu hình Ollama (OLLAMA_URL) nên không có dự phòng khi Claude lỗi.
                                        @endif
                                    </small>
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="idle-close-hours" class="form-label">
                                        Tự đóng chat nhân viên đã trả lời sau (giờ)
                                        <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Cách tính" data-bs-toggle="tooltip"
                                            title="Tính từ tin nhắn cuối. Hết khoảng này mà khách không nhắn thêm, cuộc chat tự đóng và trợ lý trả lời khách trở lại. Chat đang chờ nhân viên không bị đóng."></i>
                                    </label>
                                    <input type="number" class="form-control" id="idle-close-hours" name="idle_close_hours"
                                        min="{{ ShopSettings::MIN_ASSISTANT_IDLE_HOURS }}" max="{{ ShopSettings::MAX_ASSISTANT_IDLE_HOURS }}"
                                        value="{{ old('idle_close_hours', $assistantIdleHours) }}" />
                                    @error('idle_close_hours')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        @if ($quanLyThongTin)
            <div class="tab-pane fade" id="tab-dang-nhap" role="tabpanel">
                <form action="{{ route('setting.update_social_login') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">Đăng nhập bằng mạng xã hội</h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>
                            @foreach (['google' => 'Google', 'facebook' => 'Facebook'] as $nhaCungCap => $ten)
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" role="switch" id="social-{{ $nhaCungCap }}" name="{{ $nhaCungCap }}" value="1"
                                        @checked($socialLogin[$nhaCungCap])>
                                    <label class="form-check-label" for="social-{{ $nhaCungCap }}">Cho phép đăng nhập bằng {{ $ten }}</label>
                                </div>
                                @if ($socialLogin[$nhaCungCap] && ! $socialLoginReady[$nhaCungCap])
                                    <div class="alert alert-warning">
                                        Chưa có {{ strtoupper($nhaCungCap) }}_CLIENT_ID hoặc {{ strtoupper($nhaCungCap) }}_CLIENT_SECRET trong file .env nên nút {{ $ten }} sẽ báo lỗi khi khách bấm.
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </form>
            </div>
        @endif

        @if ($quanLyDon)
            <div class="tab-pane fade {{ $moTabChung || $moTabNhacGio || $moTabPhanKhuc ? '' : 'show active' }}" id="tab-don-hang" role="tabpanel">
                <form action="{{ route('setting.update') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">Hoàn thành và trả hàng</h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="auto-complete-days" class="form-label">
                                        Tự động hoàn thành đơn sau (ngày)
                                        <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Cách tính" data-bs-toggle="tooltip"
                                            title="Tính từ lúc GHN báo giao hàng thành công. Nếu khách không bấm &quot;Đã nhận được hàng&quot; trong khoảng này, đơn tự chuyển sang Thành công. Áp dụng cả cho các đơn đang chờ."></i>
                                    </label>
                                    <input type="number" class="form-control" id="auto-complete-days" name="auto_complete_days"
                                        min="{{ ShopSettings::MIN_DAYS }}" max="{{ ShopSettings::MAX_DAYS }}"
                                        value="{{ old('auto_complete_days', $autoCompleteDays) }}" />
                                    @error('auto_complete_days')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="return-days" class="form-label">Cho phép yêu cầu trả hàng trong (ngày)</label>
                                    <input type="number" class="form-control" id="return-days" name="return_days"
                                        min="{{ ShopSettings::MIN_DAYS }}" max="{{ ShopSettings::MAX_DAYS }}"
                                        value="{{ old('return_days', $returnDays) }}" />
                                    @error('return_days')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">
                                        Tính từ lúc đơn chuyển sang Thành công. Quá hạn này khách không gửi được yêu cầu trả hàng.
                                    </div>
                                </div>
                            </div>

                            <hr class="my-4">
                            <h5 class="fs-4 text-primary mb-3">Thanh toán</h5>
                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="payment-window" class="form-label">
                                        Giữ hàng chờ thanh toán qua VNPay / MoMo (phút)
                                        <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Cách tính" data-bs-toggle="tooltip"
                                            title="Tính từ lúc khách đặt hàng. Hết thời gian mà chưa trả tiền thì đơn tự huỷ, hàng và mã giảm giá được trả lại. Chỉ áp dụng cho đơn đặt sau khi lưu; đơn đang chờ giữ hạn cũ."></i>
                                    </label>
                                    <input type="number" class="form-control" id="payment-window" name="payment_window_minutes"
                                        min="{{ ShopSettings::MIN_PAYMENT_WINDOW }}" max="{{ ShopSettings::MAX_PAYMENT_WINDOW }}"
                                        value="{{ old('payment_window_minutes', $paymentWindow) }}" />
                                    @error('payment_window_minutes')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @endif
        @if ($quanLyDon)
            @php
                $nhac = fn (string $field) => old($field, $cartReminder[$field]);
                $gioiHan = ShopSettings::CART_REMINDER_LIMITS;
            @endphp
            <div class="tab-pane fade {{ $moTabNhacGio ? 'show active' : '' }}" id="tab-nhac-gio-hang" role="tabpanel">
                <form action="{{ route('setting.update_cart_reminder') }}" method="post">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">
                                        Email nhắc giỏ hàng bỏ quên
                                        <i class="bx bx-help-circle text-muted fs-5 align-middle" tabindex="0" role="button" aria-label="Cách gửi" data-bs-toggle="tooltip"
                                            title="Chỉ gửi cho khách đã đăng nhập khi thêm vào giỏ. Mỗi giỏ được nhắc tự động tối đa hai lần, không kèm mã giảm giá, dừng ngay khi khách đặt hàng hoặc bấm huỷ nhận trong email. Hệ thống kiểm tra mỗi giờ một lần."></i>
                                    </h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>

                            <div class="form-check form-switch mb-4">
                                <input class="form-check-input" type="checkbox" role="switch" id="cr-enabled" name="enabled" value="1"
                                    @checked($nhac('enabled'))>
                                <label class="form-check-label" for="cr-enabled">Bật gửi email nhắc giỏ hàng</label>
                            </div>

                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-first" class="form-label">Lần nhắc đầu sau (giờ)</label>
                                    <input type="number" class="form-control" id="cr-first" name="first_hours"
                                        min="{{ $gioiHan['first_hours'][0] }}" max="{{ $gioiHan['first_hours'][1] }}"
                                        value="{{ $nhac('first_hours') }}" />
                                    @error('first_hours')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Tính từ lần cuối khách thêm hoặc bỏ sản phẩm trong giỏ.</div>
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-max-age" class="form-label">Bỏ qua giỏ đã để quá (ngày)</label>
                                    <input type="number" class="form-control" id="cr-max-age" name="max_age_days"
                                        min="{{ $gioiHan['max_age_days'][0] }}" max="{{ $gioiHan['max_age_days'][1] }}"
                                        value="{{ $nhac('max_age_days') }}" />
                                    @error('max_age_days')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Giỏ cũ hơn mức này không được nhắc, kể cả khi mới bật tính năng.</div>
                                </div>
                            </div>

                            <hr class="my-4">
                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" role="switch" id="cr-second" name="second_enabled" value="1"
                                    @checked($nhac('second_enabled'))>
                                <label class="form-check-label" for="cr-second">Gửi lần nhắc thứ hai</label>
                            </div>
                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-second-hours" class="form-label">Lần nhắc thứ hai sau (giờ)</label>
                                    <input type="number" class="form-control" id="cr-second-hours" name="second_hours"
                                        min="{{ $gioiHan['second_hours'][0] }}" max="{{ $gioiHan['second_hours'][1] }}"
                                        value="{{ $nhac('second_hours') }}" />
                                    @error('second_hours')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Cũng tính từ lần cuối khách đụng vào giỏ, phải lớn hơn lần nhắc đầu.</div>
                                </div>
                            </div>

                            <hr class="my-4">
                            <h6 class="mb-3">
                                Tặng mã giảm giá
                                <i class="bx bx-help-circle text-muted" tabindex="0" role="button" aria-label="Cách tặng mã" data-bs-toggle="tooltip"
                                    title="Mã chỉ được tặng khi admin bấm ở trang Giỏ hàng đang treo: mỗi lần tạo một mã riêng, dùng được một lần, được áp sẵn khi khách bấm nút trong email."></i>
                            </h6>
                            <div class="row">
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-percent" class="form-label">Mức giảm mặc định (%)</label>
                                    <input type="number" class="form-control" id="cr-percent" name="coupon_percent"
                                        min="{{ $gioiHan['coupon_percent'][0] }}" max="{{ $gioiHan['coupon_percent'][1] }}"
                                        value="{{ $nhac('coupon_percent') }}" />
                                    @error('coupon_percent')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-days" class="form-label">Mã có hiệu lực trong (ngày)</label>
                                    <input type="number" class="form-control" id="cr-days" name="coupon_days"
                                        min="{{ $gioiHan['coupon_days'][0] }}" max="{{ $gioiHan['coupon_days'][1] }}"
                                        value="{{ $nhac('coupon_days') }}" />
                                    @error('coupon_days')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-offer-min" class="form-label">Đề xuất tặng mã khi giỏ từ (đồng)</label>
                                    <input type="number" class="form-control" id="cr-offer-min" name="offer_min_value"
                                        min="{{ $gioiHan['offer_min_value'][0] }}" max="{{ $gioiHan['offer_min_value'][1] }}"
                                        value="{{ $nhac('offer_min_value') }}" />
                                    @error('offer_min_value')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Giỏ nhỏ hơn không đáng để giảm giá.</div>
                                </div>
                                <div class="col-lg-6 mb-3">
                                    <label for="cr-cooldown" class="form-label">Không đề xuất lại cho khách đã nhận mã trong (ngày)</label>
                                    <input type="number" class="form-control" id="cr-cooldown" name="offer_cooldown_days"
                                        min="{{ $gioiHan['offer_cooldown_days'][0] }}" max="{{ $gioiHan['offer_cooldown_days'][1] }}"
                                        value="{{ $nhac('offer_cooldown_days') }}" />
                                    @error('offer_cooldown_days')
                                        <small class="text-danger fst-italic">{{ $message }}</small>
                                    @enderror
                                    <div class="form-text">Để khách không quen việc bỏ giỏ là được tặng mã. Nhập 0 để bỏ giới hạn.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="tab-pane fade {{ $moTabPhanKhuc ? 'show active' : '' }}" id="tab-phan-khuc" role="tabpanel">
                <form action="{{ route('setting.update_segments') }}" method="post" id="form-phan-khuc">
                    @csrf
                    @method('PUT')
                    <div class="card mb-4">
                        <div class="card-body">
                            <div class="row">
                                <div class="col-lg-6 mb-3 d-flex align-items-center">
                                    <h5 class="fs-4 text-primary my-0">Ưu đãi theo phân khúc</h5>
                                </div>
                                <div class="col-lg-6 mb-3 d-flex justify-content-end gap-3">
                                    <button type="submit" class="btn btn-success px-5">Lưu</button>
                                </div>
                            </div>
                            <div class="border rounded px-3 py-2 mb-3 d-flex justify-content-between align-items-center gap-4">
                                <label class="fw-semibold mb-0" for="cashback-enabled">
                                    Hoàn tiền vào ví SPay
                                    <i class="bx bx-help-circle text-muted" data-bs-toggle="tooltip" title="Tắt thì đơn mới không được hoàn. Đơn đã đặt vẫn được trả theo mức đã chốt."></i>
                                </label>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="cashback-enabled" name="cashback_enabled" value="1" style="width: 2.75em; height: 1.5em;" @checked(old('cashback_enabled', $errors->any() ? null : $cashbackEnabled))>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Nhóm</th>
                                            <th style="width: 210px;">Mức giảm gợi ý <i class="bx bx-help-circle text-muted" data-bs-toggle="tooltip" title="Mức điền sẵn khi gửi ưu đãi hoặc tặng mã, vẫn đổi được từng lần."></i></th>
                                            <th style="width: 170px;">Hoàn vào ví <i class="bx bx-help-circle text-muted" data-bs-toggle="tooltip" title="Cộng vào ví khi đơn hết hạn trả hàng mà không có yêu cầu trả. Mức hoàn chốt lúc khách đặt đơn."></i></th>
                                            <th style="width: 340px;">Hoàn tối đa mỗi đơn</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach (\App\Enums\CustomerSegment::cases() as $nhom)
                                            @php
                                                $uuDai = $segmentOffers[$nhom->value];
                                                $ten = 'offers['.$nhom->value.']';
                                                $truong = 'offers.'.$nhom->value.'.';
                                                $coTran = old($truong.'cap_enabled', $errors->any() ? null : $uuDai['cap'] !== null);
                                            @endphp
                                            <tr class="js-uu-dai">
                                                <td><span class="badge {{ $nhom->badgeClass() }}" style="text-transform: none; font-size: .8125rem;">{{ $nhom->label() }}</span></td>
                                                <td>
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" class="form-control" name="{{ $ten }}[discount]" aria-label="Mức giảm gợi ý"
                                                            value="{{ old($truong.'discount', $uuDai['discount']) }}">
                                                        <span class="input-group-text">%</span>
                                                    </div>
                                                    @error($truong.'discount') <small class="text-danger fst-italic">{{ $message }}</small> @enderror
                                                </td>
                                                <td class="js-cot-hoan">
                                                    <div class="input-group input-group-sm">
                                                        <input type="number" class="form-control js-hoan" name="{{ $ten }}[cashback]" aria-label="Hoàn vào ví"
                                                            value="{{ old($truong.'cashback', $uuDai['cashback']) }}">
                                                        <span class="input-group-text">%</span>
                                                    </div>
                                                    @error($truong.'cashback') <small class="text-danger fst-italic">{{ $message }}</small> @enderror
                                                </td>
                                                <td class="js-cot-hoan">
                                                    <span class="text-muted small js-khong-hoan">Không hoàn</span>
                                                    <div class="d-flex align-items-center gap-3 js-tran">
                                                        <div class="form-check form-switch mb-0">
                                                            <input class="form-check-input js-co-tran" type="checkbox" id="tran-{{ $nhom->value }}" name="{{ $ten }}[cap_enabled]" value="1" @checked($coTran)>
                                                            <label class="form-check-label small text-nowrap" for="tran-{{ $nhom->value }}">Giới hạn</label>
                                                        </div>
                                                        <div class="input-group input-group-sm">
                                                            <input type="number" class="form-control js-muc-tran" name="{{ $ten }}[cap]" step="1000" aria-label="Hoàn tối đa mỗi đơn"
                                                                placeholder="Không giới hạn" value="{{ old($truong.'cap', $uuDai['cap']) }}">
                                                            <span class="input-group-text">đ</span>
                                                        </div>
                                                    </div>
                                                    @error($truong.'cap') <small class="text-danger fst-italic">{{ $message }}</small> @enderror
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        @endif
    </div>
@endsection

@push('script-backend')
    <script>
        // A group paid nothing back has no ceiling to set; a ceiling switched
        // off sends no amount.
        document.querySelectorAll('.js-uu-dai').forEach(function (hang) {
            const hoan = hang.querySelector('.js-hoan');
            const coTran = hang.querySelector('.js-co-tran');
            const mucTran = hang.querySelector('.js-muc-tran');

            function capNhat() {
                const coHoan = +hoan.value > 0;
                hang.querySelector('.js-khong-hoan').classList.toggle('d-none', coHoan);
                hang.querySelector('.js-tran').classList.toggle('d-none', !coHoan);
                hang.querySelector('.js-tran').classList.toggle('d-flex', coHoan);
                mucTran.disabled = !coTran.checked;
            }

            hoan.addEventListener('input', capNhat);
            coTran.addEventListener('change', capNhat);
            capNhat();
        });

        // Inert rather than disabled: a disabled field is not submitted, and the
        // percentages have to survive being switched off.
        (function () {
            const congTac = document.querySelector('#cashback-enabled');

            if (!congTac) return;

            function capNhatCongTac() {
                document.querySelectorAll('.js-cot-hoan').forEach(function (o) {
                    o.inert = !congTac.checked;
                    o.style.opacity = congTac.checked ? '' : '.45';
                });
            }

            congTac.addEventListener('change', capNhatCongTac);
            capNhatCongTac();
        })();

        // Each form comes back with its own tab in the address, so saving the
        // order rules does not land the admin on the shop tab that leads.
        if (location.hash && window.bootstrap) {
            const nut = document.querySelector('[data-bs-target="' + CSS.escape(location.hash) + '"]');
            if (nut) bootstrap.Tab.getOrCreateInstance(nut).show();
        }
    </script>
@endpush

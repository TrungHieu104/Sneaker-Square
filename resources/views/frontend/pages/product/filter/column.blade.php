@use('App\Services\ProductListingFilters')
@use('App\Services\ShoeSizeMemory')
@php
    $brandRoot = $getAllCate->firstWhere('cate_id', 1);
    $accessoryRoot = $getAllCate->firstWhere('cate_id', 6);
    $withProducts = fn (int $parentId) => $getAllCate->where('cate_parent_id', $parentId)->where('get_products_in_cate_count', '>', 0);
    $sizeSources = [
        ShoeSizeMemory::MEASURED => 'đã đo chân',
        ShoeSizeMemory::PURCHASED => 'theo đôi đã mua',
        ShoeSizeMemory::CARTED => 'theo lần chọn trước',
    ];
@endphp
<div class="offcanvas-md offcanvas-bottom pf-sheet" tabindex="-1" id="productFilter" aria-labelledby="productFilterTitle">
    <div class="offcanvas-header pf-sheet__top">
        <h5 class="offcanvas-title" id="productFilterTitle">Bộ lọc</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#productFilter" aria-label="Đóng"></button>
    </div>
    <div class="offcanvas-body pf-sheet__body">
        <div class="pf-card">
            <div class="pf-card__top d-none d-md-flex">
                <span class="pf-card__title"><i class="fas fa-sliders-h" aria-hidden="true"></i>Bộ lọc</span>
                @if ($activeFilters)
                    <a class="pf-card__clear" href="{{ route('product.page') }}">Xoá lọc</a>
                @endif
            </div>

            <details class="pf-sec" open>
                <summary class="pf-sec__head">Khoảng giá<i class="fas fa-chevron-up" aria-hidden="true"></i></summary>
                <div class="pf-chips">
                    @foreach (ProductListingFilters::PRICE_PRESETS as [$label, $from, $to])
                        <a class="pf-chip {{ $filters->isPrice($from, $to) ? 'is-active' : '' }}"
                            href="{{ $filters->priceUrl($from, $to) }}" data-filter-link>{{ $label }}</a>
                    @endforeach
                </div>
                <form method="GET" action="{{ route('product.page') }}" id="pf-price-form">
                    <div class="pf-slider" data-price-slider data-max="{{ $priceCeiling }}"
                        data-step="{{ ProductListingFilters::PRICE_STEP }}"></div>
                    <div class="pf-price__values">
                        <span data-price-from>{{ number_format($filters->minPrice ?? 0, 0, ',', '.') }} đ</span>
                        <span data-price-to>{{ number_format($filters->maxPrice ?? $priceCeiling, 0, ',', '.') }} đ</span>
                    </div>
                    <input type="hidden" name="min_price" value="{{ $filters->minPrice }}" data-price-input="min">
                    <input type="hidden" name="max_price" value="{{ $filters->maxPrice }}" data-price-input="max">
                    @foreach ($filters->fieldsBesidePrice() as [$name, $value])
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}" @if ($name === 'sort') data-filter-sort @endif>
                    @endforeach
                    @if (! $filters->sort)
                        <input type="hidden" name="sort" value="" data-filter-sort>
                    @endif
                    <button type="submit" class="pf-apply d-none d-md-block">Áp dụng khoảng giá</button>
                </form>
            </details>

            <details class="pf-sec" open>
                <summary class="pf-sec__head">Size<i class="fas fa-chevron-up" aria-hidden="true"></i></summary>
                <div class="pf-hint">
                    <i class="bx bx-ruler" aria-hidden="true"></i>
                    @if ($mySize['size'])
                        <span>Size của bạn: <b>{{ $mySize['size'] }}</b> ({{ $sizeSources[$mySize['source']] ?? '' }})</span>
                        <a href="{{ route('foot.measure') }}">Đo lại</a>
                    @else
                        <span>Chưa chắc size?</span>
                        <a href="{{ route('foot.measure') }}">Đo chân</a>
                    @endif
                </div>
                <div class="pf-sizes">
                    @foreach ($sizeCounts as $size => $count)
                        @php($on = $filters->size === $size)
                        @if ($count === 0 && ! $on)
                            <span class="pf-size is-out" aria-disabled="true" title="Hết hàng">{{ $size }}</span>
                        @else
                            <a class="pf-size {{ $on ? 'is-active' : '' }} {{ $mySize['size'] === $size ? 'is-mine' : '' }}"
                                href="{{ $filters->sizeUrl($size) }}" data-filter-link
                                aria-pressed="{{ $on ? 'true' : 'false' }}" title="{{ $count }} sản phẩm còn size {{ $size }}">{{ $size }}</a>
                        @endif
                    @endforeach
                </div>
            </details>

            @if ($brandRoot)
                <details class="pf-sec" open>
                    <summary class="pf-sec__head">{{ $brandRoot->cate_name }}<i class="fas fa-chevron-up" aria-hidden="true"></i></summary>
                    @include('frontend.pages.product.filter.categories', ['categories' => $withProducts(1)])
                </details>
            @endif

            <details class="pf-sec" open>
                <summary class="pf-sec__head">Tình trạng<i class="fas fa-chevron-up" aria-hidden="true"></i></summary>
                @foreach (ProductListingFilters::TOGGLES as $toggle => $label)
                    @php($on = $filters->hasToggle($toggle))
                    @if ($toggleCounts[$toggle] === 0 && ! $on)
                        <span class="pf-toggle is-off" aria-disabled="true">
                            {{ $label }}<span class="pf-toggle__end"><span class="pf-count">0</span><span class="pf-switch"></span></span>
                        </span>
                    @else
                        <a class="pf-toggle" href="{{ $filters->toggleUrl($toggle) }}" role="switch"
                            aria-checked="{{ $on ? 'true' : 'false' }}" data-filter-link>
                            {{ $label }}<span class="pf-toggle__end"><span class="pf-count">{{ $toggleCounts[$toggle] }}</span><span class="pf-switch {{ $on ? 'is-on' : '' }}"></span></span>
                        </a>
                    @endif
                @endforeach
            </details>

            @if ($accessoryRoot)
                <details class="pf-sec" open>
                    <summary class="pf-sec__head">{{ $accessoryRoot->cate_name }}<i class="fas fa-chevron-up" aria-hidden="true"></i></summary>
                    @include('frontend.pages.product.filter.categories', ['categories' => $withProducts(6)])
                </details>
            @endif
        </div>
    </div>
    <div class="pf-sheet__foot d-md-none">
        <a class="pf-ghost" href="{{ route('product.page') }}">Xoá lọc</a>
        <button type="submit" class="pf-cta" form="pf-price-form">Xem kết quả</button>
    </div>
</div>

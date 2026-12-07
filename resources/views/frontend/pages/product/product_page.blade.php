@extends('frontend.index')

@section('title')
    {{ $filters->title($getAllCate) }}
@endsection

@push('css-access')
    <link rel="stylesheet" href="{{ asset_v('frontend/css/product-filter.css') }}">
@endpush

@push('script-access')
    <script src="{{ asset_v('frontend/js/product-filter.js') }}"></script>
@endpush

@section('banner')
    <!-- Start banner Area -->
    <section class="banner-area organic-breadcrumb">
        <div class="container-fluid px-5">
            <div class="breadcrumb-banner d-flex flex-wrap align-items-center justify-content-end">
                <div class="col-first">
                    <h1>Sản phẩm</h1>
                    <nav class="d-flex align-items-center">
                        <a href="{{ route('home.page') }}">Trang chủ<span class="lnr lnr-arrow-right"></span></a>
                        <li class="breadcumb-link">Sản phẩm</li>
                    </nav>
                </div>
            </div>
        </div>
    </section>
    <!-- End banner Area -->
@endsection

@section('content')
    <!-- Start Product Area -->
    <div class="container-fluid px-5 my-5">
        <div class="row">
            <div class="col-xl-3 col-lg-4 col-md-5">
                @include('frontend.pages.product.filter.column')
            </div>
            <div class="col-xl-9 col-lg-8 col-md-7">
                <!-- Start Filter Bar -->
                <div class="container-fluid px-0">
                    <div class="filter-bar d-flex flex-wrap align-items-center justify-content-between justify-content-md-end gap-2" id="filter-bar">
                        <button type="button" class="pf-open d-md-none" data-bs-toggle="offcanvas" data-bs-target="#productFilter" aria-controls="productFilter">
                            <i class="fas fa-sliders-h" aria-hidden="true"></i>Bộ lọc
                            @if ($activeFilters)
                                <span class="pf-badge">{{ count($activeFilters) }}</span>
                            @endif
                        </button>
                        <div class="box">
                            <form name="sortProduct" id="sortProduct">
                                <input type="hidden" name="url" id="url" value="{{$url}}">
                                <select class="form-select getsort" name="sort" id="sort">
                                    <option value="">Sắp xếp theo</option>
                                    <option value="gia-giam"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "gia-giam")
                                            selected
                                        @endif
                                    >Giá giảm dần</option>
                                    <option value="gia-tang"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "gia-tang")
                                            selected
                                        @endif
                                    >Giá tăng dần</option>
                                    <option value="moi-nhat"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "moi-nhat")
                                            selected
                                        @endif
                                    >Mới nhất</option>
                                    <option value="cu-nhat"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "cu-nhat")
                                            selected
                                        @endif
                                    >Cũ nhất</option>
                                    <option value="a-z"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "a-z")
                                            selected
                                        @endif
                                    >A-Z</option>
                                    <option value="z-a"
                                        @if (isset($_GET['sort']) && $_GET['sort'] == "z-a")
                                            selected
                                        @endif
                                    >Z-A</option>
                                </select>
                            </form>
                        </div>
                    </div>
                </div>
                @if ($activeFilters)
                    <div class="pf-active">
                        <span class="pf-active__label">Đang lọc:</span>
                        @foreach ($activeFilters as $tag)
                            <a class="pf-tag" href="{{ $tag['remove'] }}" data-filter-link aria-label="Bỏ lọc {{ $tag['label'] }}">
                                {{ $tag['label'] }}<i class="fas fa-times" aria-hidden="true"></i>
                            </a>
                        @endforeach
                        <a class="pf-active__clear" href="{{ route('product.page') }}">Xoá tất cả</a>
                    </div>
                @endif
                <!-- End Filter Bar -->

                <!-- Start Best Seller -->
                <section class="lattest-product-area pb-40 category-list">
                    <div class="container-fluid px-0">
                        <div class="row" id="appendProducts">
                            @include('frontend.pages.product.product_filter')
                        </div>
                    </div>
                </section>
                <!-- End Best Seller -->
            </div>
        </div>
    </div>
    <!-- End Product Area -->

    <!-- Start Product new  -->
    @foreach ($getAllCate as $cates)
        @if ($cates->cate_id == 6) 
            <section class="product-list__relate">
                <div class="container-fluid px-5">
                    <div class="row justify-content-center">
                        <div class="col-lg-6 text-center" data-aos="fade-right" data-aos-duration="2000">
                            <div class="section-title">
                                <h1>{{$cates->cate_name}}</h1>
                                <p>
                                    Phụ kiện hoàn hảo cho đôi giày của bạn - cùng shop khám phá ngay
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="product-relate_item mb-5">
                        <!-- Product Area Item-->
                        @foreach ($getAccessories as $accessories)
                            @foreach ($accessories->getProductsInCate->where('pro_hidden', 1) as $accessories)
                                <!-- Product Area Item-->
                                <div class="rounded item__product border">
                                    <div class="overflow-hidden rounded-top img_product-relate w-100" id="img_product">
                                        <a href="{{ route('product.detail', $accessories->pro_slug) }}">
                                            <img class="img-fluid w-100 h-100 zoom border-bottom" onerror="this.src='/uploads/img_error2.jpg'"
                                                src="{{ asset($accessories->pro_img) }}" alt="{{ route('product.detail', $accessories->pro_name) }}">
                                        </a>
                                    </div>
                                    <div class="product-details">
                                        <a href="{{ route('product.detail', $accessories->pro_slug) }}">
                                            <h6 class="px-2 title__truncate">
                                                {{ $accessories->pro_name }}
                                            </h6>
                                        </a>
                                        @php
                                            $avgRating = $accessories->getAverageRating();
                                            $reviewCount = $accessories->getReviewCount();
                                        @endphp
                                        <div class="rating-box d-flex align-items-center justify-content-center gap-1 mb-2">
                                            @if ($reviewCount > 0)
                                                @include('components.rating_stars', ['rating' => $avgRating, 'size' => '11px'])
                                                <small class="text-muted" style="font-size: 11px;">({{ $avgRating }})</small>
                                            @else
                                                <div class="stars text-muted" style="font-size: 13px;">
                                                    <i class="far fa-star"></i>
                                                    <i class="far fa-star"></i>
                                                    <i class="far fa-star"></i>
                                                    <i class="far fa-star"></i>
                                                    <i class="far fa-star"></i>
                                                </div>
                                                <small class="text-muted" style="font-size: 11px;">(0)</small>
                                            @endif
                                        </div>
                                        <div class="price d-flex gap-3 justify-content-center mb-3">
                                            @if ($accessories->isOnSale())
                                                <h6 class="price__product">
                                                    {{ $accessories->displaySellingPrice() }} VNĐ
                                                </h6>
                                                <h6 class="price__product l-through px-0">
                                                    {{ $accessories->displayListPrice() }} VNĐ
                                                </h6>
                                            @else
                                                <h6 class="price__product">
                                                    {{ $accessories->displayListPrice() }} VNĐ
                                                </h6>
                                            @endif
                                        </div>
                                        <div class="prd-bottom d-flex justify-content-center">
                                            <a href="{{ route('product.detail', $accessories->pro_slug) }}" class="btn btn-order mb-3 px-3 text-white">
                                                Mua ngay
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </section>
        @endif
    @endforeach
    <!-- End Product new  -->
@endsection

<section class="home-picks product-list__relate section_gap pt-0">
    <div class="container-fluid px-5">
        <div class="row justify-content-center">
            <div class="col-lg-8 text-center">
                <div class="section-title">
                    <h1>Gợi ý cho bạn</h1>
                    <p>
                        {{ $personal
                            ? 'Chọn theo những sản phẩm bạn quan tâm gần đây.'
                            : 'Những sản phẩm được khách hàng quan tâm nhiều trong tháng.' }}
                    </p>
                </div>
            </div>
        </div>

        <div class="product-relate_item home-picks__grid">
            @foreach ($products as $product)
                @include('components.product_tile', [
                    'product' => $product,
                    'reasons' => [],
                    'url' => route('product.detail', [$product->pro_slug, 'tu' => $tu]),
                ])
            @endforeach
        </div>
    </div>
</section>

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The filter column beside the product listing: the price range, the brand
 * and accessory lists, and the row that says what is being filtered.
 */
class ProductListingFilterTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
        DB::table('category')->insert([
            ['cate_id' => 2, 'cate_name' => 'Nike', 'cate_slug' => 'nike', 'cate_sort' => 2, 'cate_hidden' => 1, 'cate_parent_id' => 1],
            ['cate_id' => 3, 'cate_name' => 'Adidas', 'cate_slug' => 'adidas', 'cate_sort' => 3, 'cate_hidden' => 1, 'cate_parent_id' => 1],
        ]);
        $this->makeProduct(price: 500_000, slug: 'nike-re')->update(['cate_id' => 2]);
        $this->makeProduct(price: 1_500_000, slug: 'nike-vua')->update(['cate_id' => 2]);
        $this->makeProduct(price: 2_500_000, slug: 'adidas-dat')->update(['cate_id' => 3]);
    }

    /**
     * @return list<string>
     */
    private function listed(TestResponse $response): array
    {
        return collect($response->assertOk()->viewData('getAllProduct')->items())->pluck('pro_slug')->sort()->values()->all();
    }

    // TC-A01-6
    public function test_bo_loc_khong_ra_san_pham_nao_thi_quay_lai_trang_truoc_kem_thong_bao(): void
    {
        $this->from(route('product.page'))
            ->get(route('product.page', ['min_price' => 9_000_000]))
            ->assertRedirect(route('product.page'))
            ->assertSessionHas('message', 'Không tìm thấy sản phẩm nào.');
    }

    public function test_loc_theo_khoang_gia_chi_con_san_pham_trong_khoang(): void
    {
        $response = $this->get(route('product.page', ['min_price' => 1_000_000, 'max_price' => 2_000_000]));

        $this->assertSame(['nike-vua'], $this->listed($response));
    }

    public function test_chi_co_gia_tu_thi_khong_gioi_han_gia_den(): void
    {
        $response = $this->get(route('product.page', ['min_price' => 1_000_000]));

        $this->assertSame(['adidas-dat', 'nike-vua'], $this->listed($response));
    }

    public function test_gia_den_bang_khong_thi_bi_bo_qua(): void
    {
        $response = $this->get(route('product.page', ['min_price' => 0, 'max_price' => 0]));

        $this->assertSame(['adidas-dat', 'nike-re', 'nike-vua'], $this->listed($response));
    }

    public function test_loc_gia_tren_trang_thuong_hieu_chi_loc_trong_thuong_hieu_do(): void
    {
        $response = $this->get(route('product.by.cate', ['nike', 'min_price' => 1_000_000]));

        $this->assertSame(['nike-vua'], $this->listed($response));
    }

    public function test_loc_gia_giu_nguyen_cach_sap_xep(): void
    {
        $this->get(route('product.page', ['sort' => 'gia-giam', 'min_price' => 1_000_000]))
            ->assertOk()
            ->assertSee('name="sort" value="gia-giam"', false);
    }

    public function test_doi_thuong_hieu_khong_lam_mat_khoang_gia_va_cach_sap_xep(): void
    {
        $this->get(route('product.page', ['min_price' => 1_000_000, 'sort' => 'gia-giam']))
            ->assertOk()
            ->assertSee('href="'.e(route('product.page').'?danh-muc%5B%5D=adidas&min_price=1000000&sort=gia-giam').'"', false)
            ->assertSee('href="'.e(route('product.page').'?min_price=1000000&moi=1&sort=gia-giam').'"', false);
    }

    public function test_dang_loc_liet_ke_tung_dieu_kien_kem_link_bo_rieng_dieu_kien_do(): void
    {
        $response = $this->get(route('product.by.cate', ['nike', 'min_price' => 1_000_000, 'max_price' => 2_000_000]))
            ->assertOk()
            ->assertSee('Đang lọc:')
            ->assertSee('Xoá tất cả')
            ->assertSee('<span class="pf-badge">2</span>', false);

        $this->assertSame([
            ['label' => 'Nike', 'remove' => route('product.page').'?min_price=1000000&max_price=2000000'],
            ['label' => '1.000.000 – 2.000.000 đ', 'remove' => route('product.page').'?danh-muc%5B%5D=nike'],
        ], $response->viewData('activeFilters'));
    }

    public function test_tim_kiem_hien_tu_khoa_trong_dang_loc_va_giu_tu_khoa_khi_chon_thuong_hieu(): void
    {
        $response = $this->get(route('product.page', ['keyword' => 'nike']))
            ->assertOk()
            ->assertSee('href="'.e(route('product.page').'?keyword=nike&danh-muc%5B%5D=nike').'"', false);

        $this->assertSame([['label' => '"nike"', 'remove' => route('product.page')]], $response->viewData('activeFilters'));
    }

    public function test_duong_dan_hot_va_sale_cu_chuyen_sang_cong_tac_tren_trang_danh_sach(): void
    {
        $this->get('/san-pham-hot')->assertStatus(301)->assertRedirect(route('product.page').'?hot=1');
        $this->get('/san-pham-sale')->assertStatus(301)->assertRedirect(route('product.page').'?giam-gia=1');
    }

    public function test_bat_san_pham_hot_cung_voi_thuong_hieu(): void
    {
        DB::table('products')->whereIn('pro_slug', ['nike-vua', 'adidas-dat'])->update(['pro_hot' => 1]);

        $response = $this->get(route('product.page', ['danh-muc' => ['nike'], 'hot' => 1]));

        $this->assertSame(['nike-vua'], $this->listed($response));
        $this->assertSame([
            ['label' => 'Nike', 'remove' => route('product.page').'?hot=1'],
            ['label' => 'Sản phẩm hot', 'remove' => route('product.page').'?danh-muc%5B%5D=nike'],
        ], $response->viewData('activeFilters'));
        $this->assertMatchesRegularExpression('/href="[^"]*\?danh-muc%5B%5D=nike" role="switch"\s+aria-checked="true"/', $response->getContent());
    }

    public function test_cong_tac_dang_giam_gia_chi_con_san_pham_dang_giam(): void
    {
        DB::table('products')->where('pro_slug', 'adidas-dat')->update(['pro_price_sale' => 2_000_000]);

        $this->assertSame(['adidas-dat'], $this->listed($this->get(route('product.page', ['giam-gia' => 1]))));
    }

    public function test_cong_tac_hang_moi_ve_bo_san_pham_mo_ban_qua_30_ngay(): void
    {
        DB::table('products')->where('pro_slug', 'nike-re')->update(['pro_date' => now()->subDays(31)->toDateString()]);

        $this->assertSame(['adidas-dat', 'nike-vua'], $this->listed($this->get(route('product.page', ['moi' => 1]))));
    }

    public function test_chon_nhieu_thuong_hieu_cung_luc(): void
    {
        $this->makeProduct(slug: 'giay-khac');

        $response = $this->get(route('product.page', ['danh-muc' => ['nike', 'adidas']]));

        $this->assertSame(['adidas-dat', 'nike-re', 'nike-vua'], $this->listed($response));
        $this->assertSame('Tất cả sản phẩm tại Sneaker Square', trim((string) $response->viewData('filters')->title($response->viewData('getAllCate'))));
    }

    public function test_bo_chon_thuong_hieu_dang_chon_tu_trang_danh_muc(): void
    {
        $html = $this->get(route('product.by.cate', 'nike'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/href="'.preg_quote(e(route('product.page')), '/').'"\s+data-filter-link role="checkbox" aria-checked="true"/', $html);
    }

    public function test_loc_size_chi_con_san_pham_con_hang_size_do(): void
    {
        $soldOut = $this->makeProduct(slug: 'nike-het-size-42', stock: 0);
        $soldOut->update(['cate_id' => 2]);

        $response = $this->get(route('product.page', ['size' => 42]));

        $this->assertSame(['adidas-dat', 'nike-re', 'nike-vua'], $this->listed($response));
        $this->assertSame([['label' => 'Size 42', 'remove' => route('product.page')]], $response->viewData('activeFilters'));
    }

    public function test_thuong_hieu_khong_con_san_pham_khop_bi_khoa(): void
    {
        $this->get(route('product.page', ['max_price' => 2_000_000]))
            ->assertOk()
            ->assertSee('<span class="pf-list__item is-off" aria-disabled="true">', false);
    }

    public function test_size_khong_con_hang_nao_bi_khoa(): void
    {
        DB::table('size')->insert(['size_id' => 2, 'size' => '43', 'size_hidden' => 1]);

        $response = $this->get(route('product.page'))
            ->assertOk()
            ->assertSee('<span class="pf-size is-out" aria-disabled="true" title="Hết hàng">43</span>', false);

        $this->assertSame([42 => 3, 43 => 0], $response->viewData('sizeCounts'));
    }

    public function test_so_dem_moi_lua_chon_tinh_theo_cac_bo_loc_khac_dang_bat(): void
    {
        DB::table('products')->where('pro_slug', 'adidas-dat')->update(['pro_hot' => 1]);

        $response = $this->get(route('product.page', ['danh-muc' => ['nike'], 'min_price' => 1_000_000]))->assertOk();

        // Brands drop the brand filter but keep the price: one Nike and one Adidas cost a million or more.
        $this->assertSame([2 => 1, 3 => 1], $response->viewData('categoryCounts'));
        $this->assertSame([42 => 1], $response->viewData('sizeCounts'));
        $this->assertSame(['giam-gia' => 0, 'hot' => 0, 'moi' => 1], $response->viewData('toggleCounts'));
    }

    public function test_goi_y_size_cua_khach_da_do_chan(): void
    {
        $this->withSession(['shoe_size' => 42])
            ->get(route('product.page'))
            ->assertOk()
            ->assertSee('Size của bạn: <b>42</b> (đã đo chân)', false)
            ->assertSee('class="pf-size  is-mine"', false);
    }

    public function test_tim_nhieu_chu_khong_can_dung_thu_tu(): void
    {
        $this->makeProduct(slug: 'superstar-hanami')->update(['pro_name' => 'GIÀY SUPERSTAR HANAMI']);

        $this->assertSame(['superstar-hanami'], $this->listed($this->get(route('product.page', ['keyword' => 'hanami  superstar']))));
    }

    public function test_chua_loc_gi_thi_khong_hien_dong_dang_loc(): void
    {
        $response = $this->get(route('product.page'))
            ->assertOk()
            ->assertDontSee('Đang lọc:')
            ->assertDontSee('Xoá tất cả')
            ->assertDontSee('pf-badge');

        $this->assertSame([], $response->viewData('activeFilters'));
    }

    public function test_muc_gia_chon_nhanh_dang_ap_dung_duoc_danh_dau(): void
    {
        $html = $this->get(route('product.page', ['min_price' => 1_000_000, 'max_price' => 2_000_000]))
            ->assertOk()
            ->assertSee('href="'.e(route('product.page').'?max_price=1000000').'"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/class="pf-chip is-active"\s+href="[^"]*\?min_price=1000000&amp;max_price=2000000"/', $html);
        $this->assertSame(1, substr_count($html, 'pf-chip is-active'));
    }

    public function test_thanh_truot_gia_dung_o_gia_cao_nhat_lam_tron_len_nua_trieu(): void
    {
        $this->makeProduct(price: 2_700_000, slug: 'adidas-dat-hon');

        $this->get(route('product.page'))
            ->assertOk()
            ->assertSee('data-max="3000000"', false)
            ->assertSee('<span data-price-to>3.000.000 đ</span>', false);
    }

    public function test_sang_trang_hai_van_giu_khoang_gia(): void
    {
        foreach (range(1, 9) as $i) {
            $this->makeProduct(price: 1_200_000, slug: 'giay-tam-trung-'.$i);
        }

        $next = $this->get(route('product.page', ['min_price' => 1_000_000, 'max_price' => 2_000_000]))
            ->assertOk()
            ->viewData('getAllProduct')
            ->nextPageUrl();

        $this->assertSame(route('product.page').'?min_price=1000000&max_price=2000000&page=2', $next);
    }

    public function test_tim_superstar_ra_san_pham_co_chu_superstar_o_giua_ten(): void
    {
        $this->makeProduct(slug: 'giay-superstar')->update(['pro_name' => 'GIÀY SUPERSTAR', 'cate_id' => 3]);

        $response = $this->get(route('product.page', ['keyword' => 'superstar']));

        $this->assertSame(['giay-superstar'], $this->listed($response));
    }

    public function test_duong_dan_tim_kiem_cu_chuyen_sang_trang_danh_sach_giu_tu_khoa(): void
    {
        $this->get('/tim-kiem?keyword=superstar')
            ->assertStatus(301)
            ->assertRedirect(route('product.page', ['keyword' => 'superstar']));
    }

    public function test_ket_qua_tim_kiem_loc_tiep_duoc_theo_thuong_hieu_va_gia(): void
    {
        $this->makeProduct(price: 1_800_000, slug: 'adidas-nike-collab')->update(['pro_name' => 'Adidas Nike Collab', 'cate_id' => 3]);

        $response = $this->get(route('product.by.cate', ['adidas', 'keyword' => 'nike', 'min_price' => 1_000_000]));

        $this->assertMatchesRegularExpression('/<title>\s*Tìm kiếm &quot;nike&quot; tại Sneaker Square/u', $response->getContent());
        $this->assertSame(['adidas-nike-collab'], $this->listed($response));
    }
}

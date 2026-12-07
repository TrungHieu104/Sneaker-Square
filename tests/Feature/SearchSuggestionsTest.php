<?php

namespace Tests\Feature;

use App\Models\UserEventModel as Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The search panel under the header: what it suggests while the shopper types
 * and before they do.
 */
class SearchSuggestionsTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seedLookupTables();
        DB::table('category')->insert([
            ['cate_id' => 2, 'cate_name' => 'Nike', 'cate_slug' => 'nike', 'cate_sort' => 2, 'cate_hidden' => 1, 'cate_parent_id' => 1],
            ['cate_id' => 3, 'cate_name' => 'Adidas', 'cate_slug' => 'adidas', 'cate_sort' => 3, 'cate_hidden' => 1, 'cate_parent_id' => 1],
        ]);
        $this->makeProduct(price: 3_690_000, salePrice: 3_299_000, slug: 'giay-superstar')->update(['pro_name' => 'GIÀY SUPERSTAR', 'cate_id' => 3]);
        $this->makeProduct(price: 2_600_000, salePrice: 2_599_000, slug: 'superstar-hanami')->update(['pro_name' => 'GIÀY SUPERSTAR HANAMI', 'cate_id' => 3]);
        $this->makeProduct(slug: 'nike-air')->update(['pro_name' => 'Nike Air', 'cate_id' => 2]);
    }

    private function search(int $results, string $keyword, string $session): void
    {
        Event::create([
            'session_id' => str_pad($session, 40, '0'),
            'event_type' => Event::SEARCH,
            'meta' => ['keyword' => $keyword, 'results' => $results],
            'created_at' => now(),
        ]);
    }

    public function test_go_tu_khoa_tra_san_pham_khop_va_so_theo_danh_muc(): void
    {
        $response = $this->getJson(route('search.suggest', ['keyword' => 'superstar']))->assertOk();

        $this->assertSame(2, $response->json('total'));
        $this->assertEqualsCanonicalizing(['GIÀY SUPERSTAR', 'GIÀY SUPERSTAR HANAMI'], array_column($response->json('products'), 'name'));
        $this->assertSame([[
            'name' => 'Adidas',
            'url' => route('product.page').'?keyword=superstar&danh-muc%5B%5D=adidas',
            'count' => 2,
        ]], $response->json('categories'));
        $this->assertSame(route('product.page').'?keyword=superstar', $response->json('all_url'));
    }

    public function test_gia_giam_hien_gia_goc_va_phan_tram_bo_qua_muc_giam_duoi_mot_phan_tram(): void
    {
        $products = collect($this->getJson(route('search.suggest', ['keyword' => 'superstar']))->json('products'))->keyBy('name');

        $this->assertSame(
            ['price' => '3.299.000 đ', 'list_price' => '3.690.000 đ', 'off' => 11],
            array_intersect_key($products['GIÀY SUPERSTAR'], array_flip(['price', 'list_price', 'off'])),
        );
        $this->assertNull($products['GIÀY SUPERSTAR HANAMI']['off']);
    }

    public function test_go_nhieu_chu_khong_can_dung_thu_tu(): void
    {
        $this->assertSame(1, $this->getJson(route('search.suggest', ['keyword' => 'hanami superstar']))->json('total'));
    }

    public function test_chua_go_du_hai_ky_tu_tra_tu_khoa_hay_tim_va_thuong_hieu(): void
    {
        $this->search(3, 'Nike Air', 'a');
        $this->search(3, 'nike air', 'b');
        $this->search(3, 'nike air ', 'c');
        $this->search(2, 'superstar', 'a');
        $this->search(2, 'superstar', 'b');
        // One shopper repeating a search counts once.
        foreach (range(1, 5) as $i) {
            $this->search(1, 'giày thể', 'd');
        }
        // A search that found nothing is not something to suggest.
        $this->search(0, 'crocs', 'e');
        $this->search(0, 'crocs', 'f');
        $this->search(0, 'crocs', 'g');

        $response = $this->getJson(route('search.suggest', ['keyword' => 'n']))->assertOk();

        $this->assertSame(['nike air', 'superstar', 'giày thể'], array_column($response->json('trending'), 'label'));
        $this->assertSame(route('product.page').'?keyword=nike+air', $response->json('trending.0.url'));
        $this->assertSame([
            ['label' => 'Nike', 'url' => route('product.page').'?danh-muc%5B%5D=nike'],
            ['label' => 'Adidas', 'url' => route('product.page').'?danh-muc%5B%5D=adidas'],
        ], $response->json('brands'));
    }

    public function test_tu_khoa_hay_tim_chi_tinh_30_ngay_gan_nhat(): void
    {
        $this->search(3, 'yeezy', 'a');
        Event::query()->update(['created_at' => now()->subDays(31)]);

        $this->assertSame([], $this->getJson(route('search.suggest'))->json('trending'));
    }

    public function test_goi_y_khong_ghi_vao_nhat_ky_tim_kiem(): void
    {
        $this->getJson(route('search.suggest', ['keyword' => 'superstar']))->assertOk();

        $this->assertSame(0, Event::where('event_type', Event::SEARCH)->count());
    }

    public function test_moi_trang_co_bang_tim_kiem_gui_toi_trang_danh_sach(): void
    {
        $this->get(route('home.page'))
            ->assertOk()
            ->assertSee('data-search-open', false)
            ->assertSee('data-endpoint="'.route('search.suggest').'"', false)
            ->assertSee('<form class="sq-bar" action="'.route('product.page').'" method="GET" role="search">', false)
            ->assertDontSee('id="form_search"', false);
    }
}

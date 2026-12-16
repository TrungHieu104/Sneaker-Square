<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\OrderDetailModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The home page's "Gợi ý cho bạn" block: eight products shared out between the
 * categories the shopper has lately shown interest in, popular ones for a
 * shopper the shop knows nothing about.
 */
class HomeRecommendationTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const NIKE = 2;

    private const ADIDAS = 3;

    private const PUMA = 5;

    private const SOCKS = 7;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
        DB::table('category')->insert([
            ['cate_id' => self::NIKE, 'cate_name' => 'Nike', 'cate_slug' => 'nike', 'cate_sort' => 2, 'cate_hidden' => 1, 'cate_parent_id' => 1],
            ['cate_id' => self::ADIDAS, 'cate_name' => 'Adidas', 'cate_slug' => 'adidas', 'cate_sort' => 3, 'cate_hidden' => 1, 'cate_parent_id' => 1],
            ['cate_id' => self::PUMA, 'cate_name' => 'Puma', 'cate_slug' => 'puma', 'cate_sort' => 5, 'cate_hidden' => 1, 'cate_parent_id' => 1],
            ['cate_id' => 6, 'cate_name' => 'Phụ kiện', 'cate_slug' => 'phu-kien', 'cate_sort' => 6, 'cate_hidden' => 1, 'cate_parent_id' => null],
            ['cate_id' => self::SOCKS, 'cate_name' => 'Vớ', 'cate_slug' => 'vo', 'cate_sort' => 7, 'cate_hidden' => 1, 'cate_parent_id' => 6],
        ]);
    }

    private function product(string $slug, int $category, int $views = 0): ProductModel
    {
        $product = $this->makeProduct(slug: $slug);
        $product->cate_id = $category;
        $product->pro_views = $views;
        $product->save();

        return $product;
    }

    /**
     * Four products in each brand, and four Puma that are more viewed than
     * any of them: whatever a shopper's interest brings forward has to beat
     * plain popularity.
     *
     * @return array<string, Collection<int, ProductModel>>
     */
    private function shelves(): array
    {
        $shelves = [];

        foreach (['nike' => self::NIKE, 'adidas' => self::ADIDAS, 'puma' => self::PUMA] as $brand => $category) {
            $shelves[$brand] = collect(range(1, 4))
                ->map(fn (int $i) => $this->product($brand.'-'.$i, $category, $brand === 'puma' ? 100 : $i));
        }

        return $shelves;
    }

    private function history(string $type, ProductModel $product, int $daysAgo = 0, array $fields = []): void
    {
        Event::create($fields + [
            'session_id' => self::VISITOR,
            'event_type' => $type,
            'pro_id' => $product->pro_id,
            'created_at' => now()->subDays($daysAgo),
        ]);
    }

    private function buy(UserModel $user, ProductModel $product, OrderStatus $status, int $daysAgo = 0): OrderModel
    {
        $order = OrderModel::create([
            'order_code' => 'DH'.random_int(1000000, 9999999),
            'order_name' => 'Nguyễn Văn A',
            'order_email' => 'khach@example.test',
            'order_address' => '1 Võ Văn Ngân',
            'order_local' => 'Thủ Đức, TP.HCM',
            'order_phone' => '0912345678',
            'order_delivery_fee' => 30000,
            'order_coupon_value' => 0,
            'order_total' => 1_030_000,
            'order_payment' => 'cod',
            'order_payment_status' => 0,
            'order_date' => now()->subDays($daysAgo)->toDateString(),
            'order_status' => $status,
            'user_id' => $user->user_id,
        ]);

        OrderDetailModel::create([
            'order_id' => $order->order_id,
            'pro_id' => $product->pro_id,
            'pro_name' => $product->pro_name,
            'size' => '42',
            'size_id' => 1,
            'color_id' => 1,
            'price' => 1_000_000,
            'quantity' => 1,
        ]);

        return $order;
    }

    private function visit(): TestResponse
    {
        return $this->withCookie(UserEventLog::COOKIE, self::VISITOR)->get(route('home.recommendations'));
    }

    /**
     * @return array{source: string, pro_ids: array<int, int>}
     */
    private function offered(): array
    {
        $shown = Event::where('event_type', Event::RECOMMEND)->latest('event_id')->firstOrFail();

        return ['source' => $shown->meta['source'], 'pro_ids' => $shown->meta['pro_ids']];
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function countIn(array $ids, int $category): int
    {
        return ProductModel::whereIn('pro_id', $ids)->where('cate_id', $category)->count();
    }

    public function test_trang_chu_co_cho_chen_khoi_goi_y(): void
    {
        $this->get(route('home.page'))
            ->assertOk()
            ->assertSee('id="home-picks"', false)
            ->assertSee(route('home.recommendations'), false);
    }

    // Khách 1
    public function test_khach_thuong_xem_nike_duoc_uu_tien_nike(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        foreach ($shelves['nike'] as $nike) {
            $this->history(Event::VIEW_PRODUCT, $nike);
        }

        $this->visit()->assertOk()->assertSee('Gợi ý cho bạn');

        $offered = $this->offered();
        $this->assertSame('home_personal', $offered['source']);
        $this->assertCount(8, $offered['pro_ids']);
        $this->assertSame(4, $this->countIn(array_slice($offered['pro_ids'], 0, 4), self::NIKE), 'Nike comes first');
    }

    // Khách 2
    public function test_khach_thuong_xem_adidas_duoc_uu_tien_adidas(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        $this->history(Event::VIEW_PRODUCT, $shelves['adidas'][0]);
        $this->history(Event::ADD_CART, $shelves['adidas'][1]);
        $this->history(Event::VIEW_PRODUCT, $shelves['nike'][0], daysAgo: 60);

        $this->visit()->assertOk();

        $ids = $this->offered()['pro_ids'];
        $this->assertSame(4, $this->countIn($ids, self::ADIDAS));
        $this->assertSame(0, $this->countIn($ids, self::NIKE), 'A glance two months ago is under a tenth of the interest');
        $this->assertSame(self::ADIDAS, (int) ProductModel::find($ids[0])->cate_id);
    }

    // Khách 3
    public function test_khach_chuyen_tu_nike_sang_adidas_goi_y_doi_dan_theo(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        foreach ($shelves['nike']->take(3) as $nike) {
            $this->history(Event::VIEW_PRODUCT, $nike, daysAgo: 21);
        }
        foreach ($shelves['adidas']->take(3) as $adidas) {
            $this->history(Event::VIEW_PRODUCT, $adidas);
        }

        $this->visit()->assertOk();

        $ids = $this->offered()['pro_ids'];
        $this->assertSame(self::ADIDAS, (int) ProductModel::find($ids[0])->cate_id, 'The new interest leads');
        $this->assertSame(4, $this->countIn($ids, self::ADIDAS));
        $this->assertSame(1, $this->countIn($ids, self::NIKE), 'The old one fades but has not gone');
    }

    // Khách 4
    public function test_khach_da_mua_nike_duoc_uu_tien_nike_va_khong_goi_y_lai_doi_da_mua(): void
    {
        $shelves = $this->shelves();
        $user = $this->makeUser();
        $this->buy($user, $shelves['nike'][0], OrderStatus::Delivered);

        // No consent: the block still comes from the account's own orders.
        $html = (string) $this->actingAs($user)->get(route('home.recommendations'))->assertOk()->getContent();

        $this->assertStringNotContainsString(route('product.detail', [$shelves['nike'][0]->pro_slug, 'tu' => 'tc-goi-y']), $html, 'Not the pair already bought');
        $positions = $shelves['nike']->slice(1)
            ->map(fn (ProductModel $nike) => strpos($html, route('product.detail', [$nike->pro_slug, 'tu' => 'tc-goi-y'])));
        $this->assertNotContains(false, $positions->all(), 'The rest of the Nike shelf is offered');
        $this->assertLessThan(strpos($html, $shelves['puma'][0]->pro_slug), $positions->max(), 'Ahead of the popular Puma');
    }

    // Khách 5
    public function test_khach_chua_co_lich_su_thay_san_pham_pho_bien(): void
    {
        $shelves = $this->shelves();
        DB::table('event_daily_variants')->insert([
            'day' => now()->subDay()->toDateString(), 'event_type' => Event::PURCHASE,
            'pro_id' => $shelves['adidas'][0]->pro_id, 'size_id' => 1, 'color_id' => 1, 'events' => 3, 'quantity' => 3,
        ]);

        $html = (string) $this->get(route('home.recommendations'))->assertOk()->getContent();

        $first = strpos($html, route('product.detail', [$shelves['adidas'][0]->pro_slug, 'tu' => 'tc-pho-bien']));
        $this->assertNotFalse($first, 'The best seller is in the block');
        $this->assertLessThan(strpos($html, $shelves['puma'][0]->pro_slug), $first, 'Sales outrank views');
        $this->assertSame(8, substr_count($html, 'item__product'));
    }

    public function test_khach_da_dong_y_khong_lich_su_duoc_ghi_lai_khoi_pho_bien(): void
    {
        $this->withTrackingConsent();
        $this->shelves();

        $this->visit()->assertOk();

        $this->assertSame('home_popular', $this->offered()['source']);
    }

    public function test_cua_hang_qua_it_san_pham_thi_khong_co_khoi(): void
    {
        $this->product('duy-nhat', self::NIKE);

        $this->get(route('home.recommendations'))->assertNoContent();
    }

    public function test_don_bi_huy_khong_tinh_la_quan_tam(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        $user = $this->makeUser();
        $order = $this->buy($user, $shelves['nike'][0], OrderStatus::Cancelled);
        $this->history(Event::PURCHASE, $shelves['nike'][0], fields: ['order_id' => $order->order_id, 'user_id' => $user->user_id]);

        $this->actingAs($user)->withCookie(UserEventLog::COOKIE, self::VISITOR)->get(route('home.recommendations'))->assertOk();

        $this->assertSame('home_popular', $this->offered()['source']);
    }

    public function test_phu_kien_mua_hon_mot_thang_truoc_duoc_goi_y_lai(): void
    {
        $this->shelves();
        $socks = $this->product('vo-co-ngan', self::SOCKS);
        $user = $this->makeUser();
        $this->buy($user, $socks, OrderStatus::Completed, daysAgo: 40);

        $this->actingAs($user)->get(route('home.recommendations'))
            ->assertOk()
            ->assertSee(route('product.detail', [$socks->pro_slug, 'tu' => 'tc-goi-y']), false);
    }

    public function test_phu_kien_vua_mua_khong_goi_y_lai(): void
    {
        $this->shelves();
        $socks = $this->product('vo-co-ngan', self::SOCKS);
        $user = $this->makeUser();
        $this->buy($user, $socks, OrderStatus::Completed, daysAgo: 10);

        $this->actingAs($user)->get(route('home.recommendations'))
            ->assertOk()
            ->assertDontSee($socks->pro_slug, false);
    }

    public function test_giay_con_size_cua_khach_duoc_dua_len_truoc(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        DB::table('size')->insert(['size_id' => 2, 'size' => '40', 'size_hidden' => 1]);
        // Every Nike but the least viewed lost size 42.
        foreach ($shelves['nike']->slice(1) as $nike) {
            DB::table('products_quantity')->where('pro_id', $nike->pro_id)->update(['size_id' => 2]);
        }
        $this->history(Event::VIEW_PRODUCT, $shelves['nike'][1]);
        $this->history(Event::VIEW_PRODUCT, $shelves['nike'][2]);

        $this->withSession(['shoe_size' => 42])->visit()->assertOk();

        $this->assertSame((int) $shelves['nike'][0]->pro_id, $this->offered()['pro_ids'][0]);
    }

    public function test_bam_vao_goi_y_trang_chu_duoc_tinh_la_luot_bam(): void
    {
        $this->withTrackingConsent();
        $shelves = $this->shelves();
        $this->history(Event::VIEW_PRODUCT, $shelves['nike'][0]);
        $this->visit()->assertOk();
        $clicked = ProductModel::find($this->offered()['pro_ids'][0]);

        $this->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->get(route('product.detail', [$clicked->pro_slug, 'tu' => 'tc-goi-y']))
            ->assertOk();

        $view = Event::where('event_type', Event::VIEW_PRODUCT)->where('pro_id', $clicked->pro_id)->latest('event_id')->first();
        $this->assertSame('home_personal', $view?->meta['source'] ?? null);
    }
}

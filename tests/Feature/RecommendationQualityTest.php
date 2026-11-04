<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\OrderDetailModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\Returns\OrderReturns;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * What the product page offers has to be something the shopper can buy, for a
 * reason that is true of them.
 */
class RecommendationQualityTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        $this->seedLookupTables();
        DB::table('category')->insertOrIgnore([
            'cate_id' => 2, 'cate_name' => 'Phụ kiện', 'cate_slug' => 'phu-kien', 'cate_sort' => 2, 'cate_hidden' => 1,
        ]);
    }

    private function asVisitor(): static
    {
        return $this->withCookie(UserEventLog::COOKIE, self::VISITOR);
    }

    private function product(string $slug, int $price = 1_000_000, int $category = 1, int $stock = 10): ProductModel
    {
        $product = $this->makeProduct(price: $price, stock: $stock, slug: $slug);
        $product->cate_id = $category;
        $product->save();

        return $product;
    }

    private function viewed(ProductModel $product): void
    {
        Event::create([
            'session_id' => self::VISITOR, 'event_type' => Event::VIEW_PRODUCT,
            'pro_id' => $product->pro_id, 'created_at' => now(),
        ]);
    }

    private function hide(ProductModel $product): void
    {
        $product->pro_hidden = 0;
        $product->save();
    }

    /**
     * @return array<int, int>
     */
    private function shown(string $source): array
    {
        return Event::where('event_type', Event::RECOMMEND)->latest('event_id')->get()
            ->first(fn (Event $event) => $event->meta['source'] === $source)?->meta['pro_ids'] ?? [];
    }

    // B-04
    public function test_da_xem_gan_day_lay_du_nam_o_khi_san_pham_moi_nhat_bi_an(): void
    {
        $this->product('dang-xem');
        $products = [];

        for ($i = 1; $i <= 8; $i++) {
            $products[$i] = $this->product("xem-$i");
            $this->viewed($products[$i]);
        }
        $this->hide($products[8]);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))->assertOk();

        $this->assertSame(
            [$products[7]->pro_id, $products[6]->pro_id, $products[5]->pro_id, $products[4]->pro_id, $products[3]->pro_id],
            $this->shown('recent'),
        );
    }

    // B-04
    public function test_nam_san_pham_moi_nhat_bi_an_van_con_muc_da_xem(): void
    {
        $this->product('dang-xem');
        $products = [];

        for ($i = 1; $i <= 8; $i++) {
            $products[$i] = $this->product("xem-$i");
            $this->viewed($products[$i]);
        }
        foreach ([4, 5, 6, 7, 8] as $i) {
            $this->hide($products[$i]);
        }

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Sản phẩm bạn đã xem');

        $this->assertSame([$products[3]->pro_id, $products[2]->pro_id, $products[1]->pro_id], $this->shown('recent'));
    }

    // B-05/C-21
    public function test_goi_y_tuong_tu_bo_san_pham_het_hang(): void
    {
        $this->product('dang-xem');
        $soldOut = $this->product('het-sach', stock: 0);
        $inStock = $this->product('con-hang', price: 3_000_000);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))->assertOk();

        $shown = $this->shown('similar');
        $this->assertNotContains($soldOut->pro_id, $shown);
        $this->assertContains($inStock->pro_id, $shown);
    }

    // B-05/C-21 guard: one variant left is enough.
    public function test_goi_y_tuong_tu_giu_san_pham_con_mot_bien_the(): void
    {
        $this->product('dang-xem');
        $partly = $this->product('con-mot-bien-the', stock: 0);
        $this->addVariant($partly, colorId: 2, stock: 1);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))->assertOk();

        $this->assertContains($partly->pro_id, $this->shown('similar'));
    }

    // B-05/C-21
    public function test_o_da_xem_het_hang_co_nhan_het_hang(): void
    {
        $this->product('dang-xem');
        $soldOut = $this->product('het-sach', stock: 0);
        $this->viewed($soldOut);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Hết hàng');

        $this->assertSame([$soldOut->pro_id], $this->shown('recent'), 'The shopper saw it, so it may stay');
    }

    // B-05/C-21 guard
    public function test_o_da_xem_con_hang_khong_co_nhan_het_hang(): void
    {
        $this->product('dang-xem');
        $this->viewed($this->product('con-hang'));

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Sản phẩm bạn đã xem')
            ->assertDontSee('Hết hàng');
    }

    // B-06: another category at the same price, so the colour reason is among the two printed.
    public function test_mau_lay_tu_san_pham_dang_xem_thi_ghi_cung_mau(): void
    {
        $this->product('dang-xem');
        $candidate = $this->product('khac-loai-cung-gia', category: 2);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Cùng màu')
            ->assertDontSee('Có màu bạn quan tâm');

        $this->assertSame([$candidate->pro_id], $this->shown('similar'), 'The wording changes, the score does not');
    }

    // B-06 guard
    public function test_mau_lay_tu_lich_su_cua_khach_thi_ghi_co_mau_ban_quan_tam(): void
    {
        $this->product('dang-xem');
        $candidate = $this->product('khac-loai-cung-gia', category: 2);
        $this->addVariant($candidate, colorId: 2);
        Event::create([
            'session_id' => self::VISITOR, 'event_type' => Event::SELECT_VARIANT,
            'pro_id' => $candidate->pro_id, 'color_id' => 2, 'size_id' => 1, 'created_at' => now(),
        ]);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Có màu bạn quan tâm')
            ->assertDontSee('Cùng màu');
    }

    /**
     * A completed order and a return request for pairs of one size.
     *
     * @param  array<int, int>  $pairsBySize
     */
    private function returnRequested(UserModel $user, ProductModel $product, array $pairsBySize, int $sentBackSize, int $sentBackPairs = 1): OrderModel
    {
        $order = OrderModel::create([
            'order_code' => 'DH'.random_int(1_000_000, 9_999_999),
            'order_name' => 'Nguyễn Văn A',
            'order_email' => 'khach@example.test',
            'order_address' => '1 Võ Văn Ngân',
            'order_local' => 'Thủ Đức, TP.HCM',
            'order_phone' => '0912345678',
            'order_delivery_fee' => 30_000,
            'order_coupon_value' => 0,
            'order_total' => 2_030_000,
            'order_payment' => 'cod',
            'order_payment_status' => 1,
            'order_date' => now()->toDateString(),
            'order_status' => OrderStatus::Completed,
            'user_id' => $user->user_id,
        ]);
        $items = [];

        foreach ($pairsBySize as $size => $pairs) {
            $line = OrderDetailModel::create([
                'order_id' => $order->order_id, 'pro_id' => $product->pro_id, 'pro_name' => $product->pro_name,
                'size' => (string) $size, 'price' => 1_000_000, 'quantity' => $pairs,
            ]);

            if ($size === $sentBackSize) {
                $items[$line->order_details_id] = $sentBackPairs;
            }
        }

        app(OrderReturns::class)->request($order, ['reason' => 'sai_size'], $items);

        return $order;
    }

    private function received(OrderModel $order): void
    {
        $returns = app(OrderReturns::class);
        $returns->approve($order);
        $returns->receive($order);
        $this->assertSame(OrderStatus::PartiallyReturned, $order->fresh()->order_status);
    }

    // B-07: the returned line comes first, which is what the size lookup reads first.
    public function test_dong_da_tra_cua_don_tra_mot_phan_khong_duoc_nho_la_size_da_mua(): void
    {
        $customer = $this->makeUser();
        $this->received($this->returnRequested($customer, $this->product('da-mua'), [43 => 1, 41 => 1], sentBackSize: 43));

        $this->actingAs($customer)->getJson(route('foot.show'))
            ->assertExactJson(['size' => 41, 'source' => 'purchased']);
    }

    // B-07 guard: must not lose the kept line by dropping the whole order.
    public function test_dong_giu_lai_cua_don_tra_mot_phan_van_duoc_nho(): void
    {
        $customer = $this->makeUser();
        $this->received($this->returnRequested($customer, $this->product('da-mua'), [41 => 1, 43 => 1], sentBackSize: 43));

        $this->actingAs($customer)->getJson(route('foot.show'))
            ->assertExactJson(['size' => 41, 'source' => 'purchased']);
    }

    // B-07 guard: a refused return sent nothing back.
    public function test_yeu_cau_tra_bi_tu_choi_van_nho_size(): void
    {
        $customer = $this->makeUser();
        $order = $this->returnRequested($customer, $this->product('da-mua'), [43 => 1, 41 => 1], sentBackSize: 43);
        app(OrderReturns::class)->reject($order, 'Không đủ điều kiện');

        $this->actingAs($customer)->getJson(route('foot.show'))
            ->assertExactJson(['size' => 43, 'source' => 'purchased']);
    }

    // B-07 guard: one pair of that size is still at the customer's house.
    public function test_dong_hai_doi_tra_mot_doi_van_nho_size(): void
    {
        $customer = $this->makeUser();
        $this->received($this->returnRequested($customer, $this->product('da-mua'), [43 => 2], sentBackSize: 43));

        $this->actingAs($customer)->getJson(route('foot.show'))
            ->assertExactJson(['size' => 43, 'source' => 'purchased']);
    }

    // B-10
    public function test_gia_cua_bien_the_het_hang_khong_tinh_la_cung_tam_gia(): void
    {
        $this->product('dang-xem');
        $candidate = $this->product('re-nhung-het', price: 3_000_000, stock: 0);
        $this->priceVariant($candidate, price: 1_000_000);
        $this->addVariant($candidate, colorId: 2, stock: 10, price: 3_000_000);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Cùng danh mục')
            ->assertDontSee('Cùng tầm giá');

        $this->assertSame([$candidate->pro_id], $this->shown('similar'));
    }

    // B-10
    public function test_bien_the_con_hang_re_nhat_trong_tam_gia_thi_tinh_la_cung_tam_gia(): void
    {
        $this->product('dang-xem');
        $candidate = $this->product('gia-hop', price: 1_100_000, stock: 0);
        $this->priceVariant($candidate, price: 500_000);
        $this->addVariant($candidate, colorId: 2, stock: 10, price: 1_100_000);

        $this->asVisitor()->get(route('product.recommendations', 'dang-xem'))
            ->assertOk()
            ->assertSee('Cùng tầm giá');
    }

    // B-12
    public function test_goi_y_cua_san_pham_chua_mo_ban_tra_404_va_khong_ghi_gi(): void
    {
        $future = $this->product('sap-ban');
        $future->pro_date = now()->addDay()->toDateString();
        $future->save();
        $this->product('con-hang');

        $this->asVisitor()->get(route('product.recommendations', 'sap-ban'))->assertNotFound();

        $this->assertSame(0, Event::count());
    }

    // B-12 guard
    public function test_goi_y_cua_san_pham_da_mo_ban_van_hoat_dong(): void
    {
        $this->product('dang-ban');
        $this->product('con-hang');

        $this->asVisitor()->get(route('product.recommendations', 'dang-ban'))->assertOk();

        $this->assertSame(1, Event::where('event_type', Event::RECOMMEND)->count());
    }
}

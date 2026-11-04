<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\OrderModel;
use App\Models\OrderReturnModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\Analytics\BehaviourReport;
use App\Services\Returns\OrderReturns;
use App\Services\Shipping\FakeCarrier;
use App\Services\Shipping\ShippingCarrier;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Concerns\ReportFixtures;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * A sale that came undone stops counting as one, on every figure and on the
 * days already rolled up. The raw log stays as it was written.
 */
class DeadOrdersReportTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ReportFixtures;
    use ShopFixtures;

    private UserModel $customer;

    private Carbon $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        $this->customer = $this->makeUser();
        $this->day = Carbon::yesterday()->setTime(10, 0);
    }

    private function nightly(): void
    {
        $this->artisan('events:aggregate')->assertSuccessful();
    }

    private function funnelStep(string $type): int
    {
        return collect($this->report()->funnel())->firstWhere('type', $type)['sessions'];
    }

    private function soldEvents(ProductModel $product): int
    {
        return (int) DB::table('event_daily_variants')
            ->where('event_type', Event::PURCHASE)
            ->where('pro_id', $product->pro_id)
            ->sum('events');
    }

    private function customerCancels(OrderModel $order): void
    {
        $this->actingAs($this->customer)
            ->patch(route('cancelOrder', $order->order_code), ['inputCancelOrder' => 'Đổi ý']);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);
    }

    private function assertPurchaseGone(ProductModel $product): void
    {
        $this->assertSame(0, (int) DB::table('event_daily_totals')->where('event_type', Event::PURCHASE)->sum('events'));
        $this->assertSame(0, $this->soldQuantity($product));
        $this->assertSame(0, $this->soldEvents($product));
        $this->assertSame(1, (int) DB::table('event_daily_totals')->where('event_type', Event::PLACE_ORDER)->sum('events'));
    }

    private function soldQuantity(ProductModel $product): int
    {
        return (int) DB::table('event_daily_variants')
            ->where('event_type', Event::PURCHASE)
            ->where('pro_id', $product->pro_id)
            ->sum('quantity');
    }

    // A-01
    #[DataProvider('deadOrderPaths')]
    public function test_don_chet_khong_tinh_vao_mua_thanh_cong_nhung_van_tinh_dat_hang(string $path): void
    {
        $product = $this->makeProduct();
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$product, 1, 1_000_000]]), 'song', $this->day);
        $this->recordSale($this->deadOrder($path, $this->customer, [[$product, 1, 1_000_000]]), 'chet', $this->day);

        $this->nightly();

        $this->assertSame(2, $this->funnelStep(Event::PLACE_ORDER));
        $this->assertSame(1, $this->funnelStep(Event::PURCHASE));
        $this->assertSame(1, (int) DB::table('event_daily_totals')->where('event_type', Event::PURCHASE)->sum('events'));
    }

    // A-01
    #[DataProvider('deadOrderPaths')]
    public function test_don_chet_khong_tinh_vao_so_da_ban_cua_bien_the(string $path): void
    {
        $product = $this->makeProduct();
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$product, 1, 1_000_000]]), 'song', $this->day);
        $this->recordSale($this->deadOrder($path, $this->customer, [[$product, 3, 1_000_000]]), 'chet', $this->day);

        $this->nightly();

        $this->assertSame(1, $this->soldQuantity($product));
        $this->assertSame(1, $this->soldEvents($product));
    }

    // A-01
    #[DataProvider('deadOrderPaths')]
    public function test_don_chet_khong_tinh_vao_luot_mua_cua_xem_nhieu_mua_it(string $path): void
    {
        $product = $this->makeProduct();

        for ($i = 0; $i < 10; $i++) {
            $this->event(Event::VIEW_PRODUCT, "xem-$i", ['pro_id' => $product->pro_id], $this->day);
        }
        $this->recordSale($this->deadOrder($path, $this->customer, [[$product, 1, 1_000_000]]), 'chet', $this->day);

        $this->nightly();

        $row = $this->report()->viewedNotBought()->first();
        $this->assertSame([0, 0.0], [$row->purchases, $row->conversion]);
    }

    // A-01
    #[DataProvider('deadOrderPaths')]
    public function test_don_chet_khong_lam_hien_de_xuat_sap_thieu(string $path): void
    {
        $product = $this->makeProduct(stock: 0);
        $this->recordSale($this->deadOrder($path, $this->customer, [[$product, 3, 1_000_000]]), 'chet', $this->day);
        $this->assertSame(3, $this->stockOf($product));

        $this->nightly();

        $this->assertCount(0, $this->report()->restock());
    }

    // A-01 guard
    public function test_don_song_van_lam_hien_de_xuat_sap_thieu(): void
    {
        $product = $this->makeProduct(stock: 3);
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$product, 3, 1_000_000]]), 'song', $this->day);

        $this->nightly();

        $this->assertSame([BehaviourReport::RUNNING_LOW], $this->report()->restock()->pluck('advice')->all());
    }

    // C-01
    #[DataProvider('deadOrderPaths')]
    public function test_goi_y_khong_tinh_luot_mua_cua_don_chet(string $path): void
    {
        $product = $this->makeProduct();
        $this->event(Event::RECOMMEND, 'a', ['pro_id' => 99, 'meta' => ['source' => 'similar', 'pro_ids' => [$product->pro_id]]], $this->day);
        $this->event(Event::VIEW_PRODUCT, 'a', ['pro_id' => $product->pro_id, 'meta' => ['source' => 'similar']], $this->day);
        $this->event(Event::ADD_CART, 'a', ['pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1, 'meta' => ['quantity' => 1]], $this->day);
        $this->recordSale($this->deadOrder($path, $this->customer, [[$product, 1, 1_000_000]]), 'a', $this->day);

        $this->nightly();

        $similar = collect($this->report()->recommendations())->firstWhere('source', 'similar');
        $this->assertSame([1, 1, 0, 0.0], [$similar['clicks'], $similar['carts'], $similar['purchases'], $similar['purchaseRate']]);
    }

    // C-01: the rest of the order stands, but this pair came back.
    public function test_goi_y_khong_tinh_dong_da_tra_het_cua_don_tra_mot_phan(): void
    {
        $returned = $this->makeProduct(slug: 'goi-y-tra-lai');
        $kept = $this->makeProduct(slug: 'goi-y-giu-lai');

        foreach ([$returned, $kept] as $product) {
            $this->event(Event::RECOMMEND, 'a', ['pro_id' => 99, 'meta' => ['source' => 'similar', 'pro_ids' => [$product->pro_id]]], $this->day);
            $this->event(Event::VIEW_PRODUCT, 'a', ['pro_id' => $product->pro_id, 'meta' => ['source' => 'similar']], $this->day);
        }

        $order = $this->order($this->customer, OrderStatus::Completed, [[$returned, 1, 1_000_000], [$kept, 1, 1_000_000]]);
        $this->recordSale($order, 'a', $this->day);
        $this->returnGoods($order, [$returned->pro_id => 1]);

        $this->nightly();

        $this->assertSame(1, collect($this->report()->recommendations())->firstWhere('source', 'similar')['purchases']);
    }

    // C-01 guard
    public function test_goi_y_van_tinh_luot_mua_cua_don_song(): void
    {
        $product = $this->makeProduct();
        $this->event(Event::RECOMMEND, 'a', ['pro_id' => 99, 'meta' => ['source' => 'similar', 'pro_ids' => [$product->pro_id]]], $this->day);
        $this->event(Event::VIEW_PRODUCT, 'a', ['pro_id' => $product->pro_id, 'meta' => ['source' => 'similar']], $this->day);
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$product, 1, 1_000_000]]), 'a', $this->day);

        $this->nightly();

        $this->assertSame(1, collect($this->report()->recommendations())->firstWhere('source', 'similar')['purchases']);
    }

    // A-01
    public function test_tra_mot_phan_chi_bot_so_doi_da_tra_cua_dong_do(): void
    {
        $partly = $this->makeProduct(slug: 'tra-mot-doi');
        $whole = $this->makeProduct(slug: 'tra-het');
        $kept = $this->makeProduct(slug: 'giu-lai');
        $order = $this->order($this->customer, OrderStatus::Completed, [
            [$partly, 3, 1_000_000], [$whole, 1, 1_000_000], [$kept, 1, 1_000_000],
        ]);
        $this->recordSale($order, 'a', $this->day);
        $this->returnGoods($order, [$partly->pro_id => 1, $whole->pro_id => 1]);
        $this->assertSame(OrderStatus::PartiallyReturned, $order->fresh()->order_status);

        $this->nightly();

        $this->assertSame([2, 0, 1], [$this->soldQuantity($partly), $this->soldQuantity($whole), $this->soldQuantity($kept)]);
        $this->assertSame(1, $this->funnelStep(Event::PURCHASE), 'The rest of the order is still a sale');
    }

    // A-01: goods back on the shelf stop being sold, refunded yet or not.
    public function test_hang_da_ve_kho_la_bot_so_da_ban_du_chua_hoan_tien(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);
        $this->recordSale($order, 'a', $this->day);
        $this->returnGoods($order, [$product->pro_id => 1]);
        $this->assertSame(OrderReturnModel::RECEIVED, OrderReturnModel::firstOrFail()->status);

        $this->nightly();

        $this->assertSame(1, $this->soldQuantity($product));
    }

    // A-01 guard: nothing has reached the shelf yet.
    #[DataProvider('unreceivedReturns')]
    public function test_yeu_cau_tra_chua_ve_kho_khong_bot_so_da_ban(string $returnStatus, OrderStatus $orderStatus): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);
        $this->recordSale($order, 'a', $this->day);
        $this->returnGoods($order, [$product->pro_id => 1], $returnStatus);
        $this->assertSame($orderStatus, $order->fresh()->order_status);

        $this->nightly();

        $this->assertSame(2, $this->soldQuantity($product));
    }

    // A-01 guard
    public function test_luot_mua_khong_gan_don_van_duoc_tinh(): void
    {
        $product = $this->makeProduct();
        $this->event(Event::PURCHASE, 'mau', [
            'pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1, 'meta' => ['quantity' => 2, 'price' => 1_000_000],
        ], $this->day);

        $this->nightly();

        $this->assertSame(1, $this->funnelStep(Event::PURCHASE));
        $this->assertSame(2, $this->soldQuantity($product));
    }

    // A-01 guard
    public function test_tong_hop_khong_sua_khong_xoa_dong_nhat_ky(): void
    {
        $product = $this->makeProduct();
        $this->recordSale($this->order($this->customer, OrderStatus::Cancelled, [[$product, 1, 1_000_000]]), 'a', $this->day);
        $before = Event::orderBy('event_id')->get()->toArray();

        $this->nightly();

        $this->assertSame($before, Event::orderBy('event_id')->get()->toArray());
    }

    /**
     * The roll-ups of the two nights before the order died, then the one after
     * it. The middle run makes "since the last run" mean something: the day
     * being corrected is not one the nightly run would otherwise touch.
     *
     * @param  callable(OrderModel): void  $undo
     * @param  (callable(OrderModel): void)|null  $beforeLastRun  what had already happened when the last run read the order
     */
    private function saleUndoneLater(OrderModel $order, callable $undo, ?callable $beforeLastRun = null, int $soldDaysAgo = 6): Carbon
    {
        $today = Carbon::today();
        $soldOn = $today->copy()->subDays($soldDaysAgo)->setTime(10, 0);
        $this->recordSale($order, 'a', $soldOn);

        $this->travelTo($soldOn->copy()->addDay()->setTime(1, 0));
        $this->nightly();
        $this->assertSame(1, (int) DB::table('event_daily_totals')->where('event_type', Event::PURCHASE)->sum('events'));

        if ($beforeLastRun !== null) {
            $this->travelTo($today->copy()->subDays(2)->setTime(15, 0));
            $beforeLastRun($order->fresh());
        }

        $this->travelTo($today->copy()->subDay()->setTime(1, 0));
        $this->nightly();

        $this->travelTo($today->copy()->subDay()->setTime(15, 0));
        $undo($order->fresh());

        $this->travelTo($today->copy()->setTime(1, 0));
        $this->nightly();

        return $soldOn;
    }

    // A-01: the nightly run corrects a day it would not otherwise rebuild.
    public function test_huy_don_tuan_sau_thi_lan_chay_dem_sua_so_tuan_truoc(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::New, [[$product, 2, 1_000_000]]);

        $this->saleUndoneLater($order, fn (OrderModel $order) => $this->customerCancels($order));

        $this->assertPurchaseGone($product);
        $this->assertSame(1, $this->funnelStep(Event::PLACE_ORDER));
        $this->assertSame(0, $this->funnelStep(Event::PURCHASE));
    }

    // A-01: too old for any "rebuild the last few days" to reach.
    public function test_huy_don_mua_tu_60_ngay_truoc_van_duoc_sua(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::New, [[$product, 2, 1_000_000]]);

        $this->saleUndoneLater($order, fn (OrderModel $order) => $this->customerCancels($order), soldDaysAgo: 60);

        $this->assertPurchaseGone($product);
    }

    // A-01: the nights after the cancel never ran, so "since yesterday" misses it.
    public function test_huy_don_truoc_dem_bi_lo_van_duoc_sua_o_lan_chay_sau(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::New, [[$product, 2, 1_000_000]]);
        $today = Carbon::today();
        $soldOn = $today->copy()->subDays(10)->setTime(10, 0);
        $this->recordSale($order, 'a', $soldOn);

        $this->travelTo($soldOn->copy()->addDay()->setTime(1, 0));
        $this->nightly();
        $this->assertSame(1, $this->soldEvents($product));

        $this->travelTo($today->copy()->subDays(3)->setTime(15, 0));
        $this->customerCancels($order);

        $this->travelTo($today->copy()->setTime(1, 0));
        $this->nightly();

        $this->assertPurchaseGone($product);
    }

    // A-01: the shop's cancel, by the admin route.
    public function test_cua_hang_huy_don_thi_lan_chay_dem_cung_sua_so(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::New, [[$product, 2, 1_000_000]]);
        $admin = $this->makeUser(email: 'donhang@example.test', username: 'quanlydon', role: 1);
        $admin->givePermissionTo(Permission::findOrCreate('Quản trị Đơn hàng', 'web'));

        $this->saleUndoneLater($order, function (OrderModel $order) use ($admin) {
            $this->actingAs($admin)->post(route('order.cancel_by_shop', $order->order_id), ['shop_cancel_reason' => 'Hết size 42 trong kho']);
            $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);
        });

        $this->assertPurchaseGone($product);
    }

    // A-01: approved before the last run, on the shelf only since.
    public function test_tra_het_hang_tuan_sau_thi_lan_chay_dem_sua_so_tuan_truoc(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);

        $this->saleUndoneLater(
            $order,
            fn (OrderModel $order) => app(OrderReturns::class)->receive($order),
            fn (OrderModel $order) => $this->returnGoods($order, [$product->pro_id => 2], OrderReturnModel::APPROVED),
        );

        $this->assertSame(OrderStatus::Returned, $order->fresh()->order_status);
        $this->assertSame(0, $this->funnelStep(Event::PURCHASE));
        $this->assertPurchaseGone($product);
    }

    // A-01: as above, for part of the order.
    public function test_tra_mot_phan_tuan_sau_thi_lan_chay_dem_sua_so_tuan_truoc(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);

        $this->saleUndoneLater(
            $order,
            fn (OrderModel $order) => app(OrderReturns::class)->receive($order),
            fn (OrderModel $order) => $this->returnGoods($order, [$product->pro_id => 1], OrderReturnModel::APPROVED),
        );

        $this->assertSame(OrderStatus::PartiallyReturned, $order->fresh()->order_status);
        $this->assertSame(1, $this->funnelStep(Event::PURCHASE));
        $this->assertSame(1, $this->soldQuantity($product));
    }

    // A-01 guard: the refund moves money, not goods.
    public function test_hoan_tien_sau_do_khong_doi_so_lieu(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);
        $soldBefore = null;

        $this->saleUndoneLater(
            $order,
            function (OrderModel $order) use ($product, &$soldBefore) {
                $soldBefore = $this->soldQuantity($product);
                app(OrderReturns::class)->refund($order, 1_000_000);
            },
            fn (OrderModel $order) => $this->returnGoods($order, [$product->pro_id => 1]),
        );

        $this->assertSame(OrderReturnModel::REFUNDED, OrderReturnModel::firstOrFail()->status);
        $this->assertSame($soldBefore, $this->soldQuantity($product));
    }

    // A-01 guard
    public function test_don_con_song_van_giu_nguyen_so_sau_nhieu_dem(): void
    {
        $product = $this->makeProduct();
        $order = $this->order($this->customer, OrderStatus::Completed, [[$product, 2, 1_000_000]]);

        $this->saleUndoneLater($order, fn () => null);

        $this->assertSame(1, $this->funnelStep(Event::PURCHASE));
        $this->assertSame(2, $this->soldQuantity($product));
    }

    // A-01: the verifier's path, through checkout and the order page.
    public function test_dat_cod_roi_huy_o_trang_don_khong_con_la_mua_thanh_cong(): void
    {
        $this->app->instance(ShippingCarrier::class, new FakeCarrier);
        $product = $this->makeProduct(slug: 'giay-cod');
        $this->makeAddress($this->customer);
        $visitor = $this->actingAs($this->customer)->withCookie(UserEventLog::COOKIE, str_pad('a', 40, 'b'));

        $visitor->withSession(['cart' => [$this->cartLine($product, 2)]])
            ->post('/thanh-toan', ['payment' => 'cod'])
            ->assertRedirect(route('success.checkout'));
        $visitor->patch(route('cancelOrder', OrderModel::firstOrFail()->order_code), ['inputCancelOrder' => 'Đổi ý']);
        $this->assertSame(OrderStatus::Cancelled, OrderModel::firstOrFail()->order_status);

        $this->travelTo(now()->addDay());
        $this->nightly();

        $this->assertSame(1, $this->funnelStep(Event::PLACE_ORDER));
        $this->assertSame(0, $this->funnelStep(Event::PURCHASE));
    }
}

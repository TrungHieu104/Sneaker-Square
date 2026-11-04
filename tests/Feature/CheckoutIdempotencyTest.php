<?php

namespace Tests\Feature;

use App\Actions\PlaceOrderAction;
use App\Enums\OrderStatus;
use App\Mail\ConfirmOrder;
use App\Models\CouponModel;
use App\Models\DeliveryInfoModel;
use App\Models\OrderModel;
use App\Models\PaymentAttemptModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Models\WalletTransactionModel;
use App\Services\Wallet\WalletService;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The "Đặt hàng" button pressed twice, or the POST replayed: one token is one
 * order, however often it arrives. Real concurrency cannot be shown on SQLite;
 * the MySQL verifier runs that.
 */
class CheckoutIdempotencyTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const MOMO_ENDPOINT = 'https://momo.test/v2/gateway/api/create';

    private const TOTAL = 1_027_000;

    private UserModel $customer;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        Http::preventStrayRequests();
        Http::fake([self::MOMO_ENDPOINT => Http::response(['payUrl' => 'https://momo.test/pay/abc', 'resultCode' => 0])]);
        Mail::fake();
        $this->seedLookupTables();
        config([
            'services.momo.secret_key' => 'bi-mat-momo-cho-test',
            'services.momo.access_key' => 'khoa-truy-cap-momo',
            'services.momo.partner_code' => 'MOMOTEST',
            'services.momo.endpoint' => self::MOMO_ENDPOINT,
        ]);
        $this->customer = $this->makeUser();
        $this->makeAddress($this->customer);
        $this->product = $this->makeProduct(stock: 5, slug: 'giay-dat-hai-lan');
    }

    /**
     * The cart goes back into the session before every POST, so a replay is
     * proved to be caught by the token and not by the cart having emptied.
     *
     * @param  array<string, mixed>  $fields
     */
    private function submit(array $fields, ?UserModel $as = null, ?CouponModel $coupon = null, ?ProductModel $product = null): TestResponse
    {
        return $this->actingAs($as ?? $this->customer)
            ->withSession(['cart' => [$this->cartLine($product ?? $this->product)], 'coupon_data' => $coupon])
            ->post(route('product.checkoutPOST'), $fields + ['payment' => 'cod']);
    }

    /**
     * The token the page gave this cart. While the page renders none, a made-up
     * one lets the replay tests fail on the duplicate order itself; the missing
     * field has its own test.
     */
    private function token(?ProductModel $product = null): string
    {
        $page = $this->actingAs($this->customer)
            ->withSession(['cart' => [$this->cartLine($product ?? $this->product)]])
            ->get(route('product.checkout'))
            ->assertOk();

        return $this->formField($page, 'checkout_token') ?? Str::random(40);
    }

    private function purchases(): int
    {
        return Event::where('event_type', Event::PURCHASE)->count();
    }

    private function formField(TestResponse $page, string $name): ?string
    {
        $html = new DOMDocument;
        @$html->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $found = (new DOMXPath($html))->query('//form[@id="checkoutForm"]//input[@type="hidden"][@name="'.$name.'"]/@value');

        return $found !== false && $found->length > 0 ? $found->item(0)?->nodeValue : null;
    }

    // --------------------------------------------------------------- the page

    // C-06
    public function test_trang_thanh_toan_co_checkout_token_moi_moi_lan_tai(): void
    {
        $this->actingAs($this->customer)->withSession(['cart' => [$this->cartLine($this->product)]]);

        $first = $this->formField($this->get(route('product.checkout'))->assertOk(), 'checkout_token');
        $second = $this->formField($this->get(route('product.checkout'))->assertOk(), 'checkout_token');

        $this->assertNotEmpty($first, 'Form đặt hàng phải có checkout_token ẩn');
        $this->assertNotSame($first, $second, 'Mỗi lần tải trang phải có token mới');
    }

    // C-06
    public function test_trang_thanh_toan_co_chot_chan_bam_lan_hai(): void
    {
        $page = $this->actingAs($this->customer)->withSession(['cart' => [$this->cartLine($this->product)]])
            ->get(route('product.checkout'))
            ->assertOk();

        $this->assertMatchesRegularExpression('/data-submitting|dataset\.submitting/', (string) $page->getContent());
    }

    // C-06
    public function test_token_lay_tu_trang_gui_hai_lan_chi_ra_mot_don(): void
    {
        $this->actingAs($this->customer)->withSession(['cart' => [$this->cartLine($this->product)]]);
        $token = $this->formField($this->get(route('product.checkout')), 'checkout_token');
        $this->assertNotEmpty($token, 'Form đặt hàng phải có checkout_token ẩn');

        $this->submit(['checkout_token' => $token]);
        $this->submit(['checkout_token' => $token]);

        $this->assertSame(1, OrderModel::count());
    }

    // C-06
    public function test_cot_checkout_token_cho_phep_null_va_khong_trung(): void
    {
        $this->assertTrue(Schema::hasColumn('order', 'checkout_token'), 'Thiếu cột order.checkout_token');

        $this->submit([]);
        $this->submit([]);
        $this->assertSame(2, OrderModel::whereNull('checkout_token')->count(), 'Nhiều đơn không có token vẫn phải lưu được');

        $token = $this->token();
        $this->submit(['checkout_token' => $token]);
        $this->assertSame($token, OrderModel::orderByDesc('order_id')->value('checkout_token'));

        $this->expectException(QueryException::class);
        DB::table('order')->where('order_id', OrderModel::min('order_id'))->update(['checkout_token' => $token]);
    }

    // ---------------------------------------------------------------- the replay

    // C-06
    public function test_gui_lai_cung_token_chi_tao_mot_don_mot_lan_tru_kho_va_mot_luot_ma(): void
    {
        $coupon = CouponModel::create([
            'coupon_name' => 'Giảm 10%', 'coupon_code' => 'SALE10', 'coupon_value' => 10,
            'coupon_quantity' => 3, 'coupon_used' => 0, 'coupon_condition' => 0,
            'coupon_start' => now()->subDay()->toDateString(), 'coupon_end' => now()->addDay()->toDateString(),
        ]);
        $token = $this->token();

        $this->submit(['checkout_token' => $token], coupon: $coupon)->assertRedirect(route('success.checkout'));
        $this->submit(['checkout_token' => $token], coupon: $coupon)->assertRedirect(route('success.checkout'));

        $this->assertSame(1, OrderModel::count());
        $this->assertSame(4, $this->stockOf($this->product));
        $this->assertSame([2, 1], [(int) $coupon->fresh()->coupon_quantity, (int) $coupon->fresh()->coupon_used]);
        Mail::assertQueued(ConfirmOrder::class, 1);
        $this->assertSame(1, $this->purchases());
        $this->assertEmpty(session('cart'), 'Lần gửi lại vẫn phải để giỏ trống');
        $this->assertNull(session('coupon_data'), 'Lần gửi lại vẫn phải bỏ mã khỏi session');
    }

    // C-06: the other request's order lands just before this one's insert, so any
    // check made first has already passed. A rollback here must not undo the other
    // request's committed row, so it is put back for whoever looks it up next.
    public function test_hai_request_cung_token_chen_nhau_van_ve_cung_ket_qua(): void
    {
        $this->assertTrue(Schema::hasColumn('order', 'checkout_token'), 'Thiếu cột order.checkout_token');
        $token = $this->token();
        $committedByOther = fn () => DB::table('order')->where('checkout_token', $token)->exists() || DB::table('order')->insert([
            'order_code' => 'DHKHAC'.random_int(1000, 9999), 'order_name' => 'A', 'order_email' => 'khach@example.test',
            'order_address' => '1 Võ Văn Ngân', 'order_local' => 'Thủ Đức', 'order_phone' => '0912345678',
            'order_delivery_fee' => 27_000, 'order_total' => self::TOTAL, 'order_payment' => 'cod', 'order_payment_status' => 0,
            'order_date' => now()->toDateString(), 'order_status' => OrderStatus::New->value,
            'user_id' => $this->customer->user_id, 'checkout_token' => $token, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $raced = false;
        DB::beforeExecuting(function (string $query) use (&$raced, $committedByOther) {
            if (! $raced && preg_match('/^insert\b.*"order"\s*\(/i', $query)) {
                $raced = true;
                $committedByOther();
            }
        });
        app('events')->listen(TransactionRolledBack::class, function () use (&$raced, $committedByOther) {
            if ($raced) {
                $committedByOther();
            }
        });

        $response = $this->submit(['checkout_token' => $token]);

        $this->assertTrue($raced, 'Phải có lệnh ghi đơn để tranh');
        $response->assertRedirect(route('success.checkout'));
        $this->assertSame(1, OrderModel::count());
        $this->assertSame(5, $this->stockOf($this->product), 'Request thua không được trừ kho');
        Mail::assertNothingQueued();
        $this->assertEmpty(session('cart'));
    }

    // C-06
    public function test_gui_lai_cung_token_chi_tru_vi_mot_lan(): void
    {
        $wallets = app(WalletService::class);
        $wallets->credit($wallets->for($this->customer), 5_000_000, WalletTransactionModel::TYPE_TOPUP, 'Nạp', WalletService::REF_TOPUP, 1);
        $token = $this->token();

        $this->submit(['checkout_token' => $token, 'payment' => PlaceOrderAction::PAY_FROM_WALLET])->assertRedirect(route('success.checkout'));
        $this->submit(['checkout_token' => $token, 'payment' => PlaceOrderAction::PAY_FROM_WALLET])->assertRedirect(route('success.checkout'));

        $this->assertSame(1, OrderModel::count());
        $this->assertSame(5_000_000 - self::TOTAL, $wallets->for($this->customer)->balance);
        $this->assertSame(1, WalletTransactionModel::where('type', WalletTransactionModel::TYPE_PAYMENT)->count());
    }

    // C-06
    public function test_gui_lai_don_cong_thanh_toan_ve_trang_don_khong_goi_lai_cong(): void
    {
        $token = $this->token();

        $this->submit(['checkout_token' => $token, 'payment' => 'payUrl'])->assertRedirect('https://momo.test/pay/abc');
        $replay = $this->submit(['checkout_token' => $token, 'payment' => 'payUrl']);

        $this->assertSame(1, OrderModel::count());
        $replay->assertRedirect(route('orderBill.checkout', OrderModel::firstOrFail()->order_code));
        Http::assertSentCount(1);
        $this->assertSame(1, PaymentAttemptModel::count());
        $this->assertEmpty(session('cart'), 'Lần gửi lại vẫn phải để giỏ trống');
    }

    // C-06
    public function test_gui_lai_khi_doi_cuoi_da_ban_van_ve_trang_thanh_cong(): void
    {
        $lastPair = $this->makeProduct(stock: 1, slug: 'doi-cuoi');
        $token = $this->token($lastPair);

        $this->submit(['checkout_token' => $token], product: $lastPair)->assertRedirect(route('success.checkout'));
        $replay = $this->submit(['checkout_token' => $token], product: $lastPair);

        $replay->assertRedirect(route('success.checkout'));
        $this->assertStringNotContainsString('không đủ số lượng', (string) session('message'));
        $this->assertSame(1, OrderModel::count());
    }

    // C-06 guard: nothing of the first customer's order leaks, and the second
    // customer gets a page rather than a duplicate-key 500.
    public function test_cung_token_khac_khach_khong_lo_va_khong_dung_lai_don_cua_nguoi_kia(): void
    {
        $other = $this->makeUser('khac@example.test', 'khachkhac');
        $this->makeAddress($other);
        $token = $this->token();

        $this->submit(['checkout_token' => $token, 'payment' => 'payUrl']);
        $theirs = OrderModel::where('user_id', $this->customer->user_id)->firstOrFail();

        $response = $this->submit(['checkout_token' => $token], as: $other);

        $response->assertRedirect();
        $this->assertStringNotContainsString($theirs->order_code, (string) $response->headers->get('Location'));
        $this->assertSame(1, OrderModel::where('user_id', $this->customer->user_id)->count());
        $this->assertSame($this->customer->user_id, $theirs->fresh()->user_id);
    }

    // C-06: a double click empties the cart; an old page sent again much later
    // must not take what the customer has put in the cart since.
    public function test_gui_lai_token_cu_sau_mot_luc_khong_xoa_gio_moi(): void
    {
        $token = $this->token();
        $this->submit(['checkout_token' => $token])->assertRedirect(route('success.checkout'));

        $this->travel(10)->minutes();
        $this->submit(['checkout_token' => $token])->assertRedirect(route('success.checkout'));

        $this->assertSame(1, OrderModel::count());
        $this->assertNotEmpty(session('cart'));
    }

    // C-06 guard
    public function test_hai_token_khac_nhau_la_hai_don(): void
    {
        $this->submit(['checkout_token' => $this->token()])->assertRedirect(route('success.checkout'));
        $this->submit(['checkout_token' => $this->token()])->assertRedirect(route('success.checkout'));

        $this->assertSame(2, OrderModel::count());
        $this->assertSame(3, $this->stockOf($this->product));
    }

    // C-06 guard: a tab opened before the deploy posts no token at all.
    public function test_khong_co_token_van_dat_hang_duoc(): void
    {
        $this->submit([])->assertRedirect(route('success.checkout'));
        $this->submit([])->assertRedirect(route('success.checkout'));

        $this->assertSame(2, OrderModel::count());
    }

    // ------------------------------------------------- changing to cash, twice

    /**
     * @return array{0: OrderModel, 1: TestResponse}
     */
    private function changedToCod(): array
    {
        $order = app(PlaceOrderAction::class)->execute(
            $this->customer,
            [$this->cartLine($this->product)],
            null,
            DeliveryInfoModel::where('user_id', $this->customer->user_id)->firstOrFail(),
            ['payment' => 'redirect', 'note_customer' => null],
        );

        return [$order, $this->actingAs($this->customer)->patch(route('order.change_payment', $order->order_code), ['payment' => 'cod'])];
    }

    // NEW double change to COD, guard: the first change still goes through.
    public function test_doi_sang_cod_lan_dau_van_gui_mail_va_ghi_mua(): void
    {
        [$order, $response] = $this->changedToCod();

        $response->assertRedirect(route('orderBill.checkout', $order->order_code));
        $this->assertSame('cod', $order->fresh()->order_payment);
        Mail::assertQueued(ConfirmOrder::class, 1);
        $this->assertSame(1, $this->purchases());
    }

    // NEW double change to COD
    public function test_doi_sang_cod_lan_hai_bi_tu_choi_khong_gui_them_mail(): void
    {
        [$order] = $this->changedToCod();

        $this->patch(route('order.change_payment', $order->order_code), ['payment' => 'cod'])
            ->assertRedirect(route('orderBill.checkout', $order->order_code));

        $this->assertStringNotContainsString('Đã đổi phương thức', (string) session('message'), 'Lần hai phải bị từ chối');
        $this->assertNotEmpty(session('message'));
        Mail::assertQueued(ConfirmOrder::class, 1);
        $this->assertSame(1, $this->purchases());
    }
}

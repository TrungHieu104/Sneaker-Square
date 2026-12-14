<?php

namespace Tests\Feature;

use App\Actions\PlaceOrderAction;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\ProductQuantityModel;
use App\Models\UserModel;
use App\Models\WalletTransactionModel;
use App\Services\Wallet\WalletService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The goods total the customer saw, posted back with the order: when the server
 * now makes it something else, the customer is asked to look again rather than
 * charged a figure they never saw.
 */
class CheckoutPriceChangeTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    private const SHOWN_WITH_COUPON = 800_000;

    private const FULL_PRICE = 1_000_000;

    private UserModel $customer;

    private ProductModel $product;

    private CouponModel $coupon;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        $this->customer = $this->makeUser();
        $this->makeAddress($this->customer);
        $this->product = $this->makeProduct(price: self::FULL_PRICE, stock: 5, slug: 'giay-doi-gia');
        $this->coupon = CouponModel::create([
            'coupon_name' => 'Giảm 20%', 'coupon_code' => 'SALE20', 'coupon_value' => 20,
            'coupon_quantity' => 1, 'coupon_used' => 0, 'coupon_condition' => 0,
            'coupon_start' => now()->subDay()->toDateString(), 'coupon_end' => now()->addDay()->toDateString(),
        ]);
    }

    private function inCart(bool $withCoupon = true): static
    {
        return $this->actingAs($this->customer)->withSession([
            'cart' => [$this->cartLine($this->product)],
            'coupon_data' => $withCoupon ? $this->coupon : null,
        ]);
    }

    private function hideProductBesideAnother(): void
    {
        $kept = $this->makeProduct(price: 500_000, stock: 5, slug: 'giay-van-ban');
        $this->product->pro_hidden = 0;
        $this->product->save();

        $this->actingAs($this->customer)->withSession([
            'cart' => [$this->cartLine($this->product), $this->cartLine($kept)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function place(array $fields = []): TestResponse
    {
        return $this->post(route('product.checkoutPOST'), $fields + ['payment' => 'cod']);
    }

    private function assertAskedToLookAgain(TestResponse $response): void
    {
        $this->assertSame(0, OrderModel::count(), 'Giá đã đổi thì không được tạo đơn');
        $this->assertSame(5, $this->stockOf($this->product));
        $response->assertRedirect(route('product.checkout'));
        $this->assertStringContainsString('vừa thay đổi', (string) session('message'));
    }

    private function expectedGoodsOn(TestResponse $page): ?string
    {
        $html = new DOMDocument;
        @$html->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $found = (new DOMXPath($html))->query('//form[@id="checkoutForm"]//input[@type="hidden"][@name="expected_goods"]/@value');

        return $found !== false && $found->length > 0 ? $found->item(0)?->nodeValue : null;
    }

    // C-11
    public function test_trang_thanh_toan_ghi_tien_hang_sau_ma_truoc_phi_ship(): void
    {
        $page = $this->inCart()->get(route('product.checkout'))->assertOk();

        $this->assertSame((string) self::SHOWN_WITH_COUPON, $this->expectedGoodsOn($page));
    }

    // C-11
    public function test_ma_het_luot_thi_khong_tao_don_va_tai_lai_roi_dat_duoc(): void
    {
        $this->inCart();
        $this->coupon->update(['coupon_quantity' => 0, 'coupon_used' => 1]);

        $this->assertAskedToLookAgain($this->place(['expected_goods' => self::SHOWN_WITH_COUPON]));

        $reloaded = $this->expectedGoodsOn($this->get(route('product.checkout'))->assertOk());
        $this->assertSame((string) self::FULL_PRICE, $reloaded);

        $this->place(['expected_goods' => $reloaded])->assertRedirect(route('success.checkout'));
        $this->assertSame(0, (int) OrderModel::firstOrFail()->order_coupon_value);
    }

    // C-11
    public function test_ma_het_han_thi_khong_tao_don(): void
    {
        $this->inCart();
        $this->coupon->update(['coupon_end' => now()->subDay()->toDateString()]);

        $this->assertAskedToLookAgain($this->place(['expected_goods' => self::SHOWN_WITH_COUPON]));
    }

    // C-11
    public function test_ma_bi_xoa_thi_khong_tao_don(): void
    {
        $this->inCart();
        $this->coupon->delete();

        $this->assertAskedToLookAgain($this->place(['expected_goods' => self::SHOWN_WITH_COUPON]));
    }

    // C-11
    public function test_gia_tang_thi_khong_tao_don(): void
    {
        $this->inCart(withCoupon: false);
        $this->product->update(['pro_price' => 1_200_000]);

        $this->assertAskedToLookAgain($this->place(['expected_goods' => self::FULL_PRICE]));
    }

    // C-11
    public function test_gia_giam_cung_khong_tao_don(): void
    {
        $this->inCart(withCoupon: false);
        $this->product->update(['pro_price' => 900_000]);

        $this->assertAskedToLookAgain($this->place(['expected_goods' => self::FULL_PRICE]));
    }

    // C-11
    public function test_gia_doi_khi_tra_bang_vi_thi_khong_tru_vi(): void
    {
        $wallets = app(WalletService::class);
        $wallets->credit($wallets->for($this->customer), 5_000_000, WalletTransactionModel::TYPE_TOPUP, 'Nạp', WalletService::REF_TOPUP, 1);
        $this->inCart(withCoupon: false);
        $this->product->update(['pro_price' => 1_200_000]);

        $response = $this->place(['expected_goods' => self::FULL_PRICE, 'payment' => PlaceOrderAction::PAY_FROM_WALLET]);

        $this->assertAskedToLookAgain($response);
        $this->assertSame(5_000_000, $wallets->for($this->customer)->balance);
    }

    // C-11 guard
    public function test_so_tien_khop_thi_dat_hang_binh_thuong(): void
    {
        $this->inCart();

        $this->place(['expected_goods' => self::SHOWN_WITH_COUPON])->assertRedirect(route('success.checkout'));

        $this->assertSame(200_000, (int) OrderModel::firstOrFail()->order_coupon_value);
        $this->assertSame(4, $this->stockOf($this->product));
    }

    // C-11: the fee is on the page too, and a carrier can change it.
    public function test_phi_giao_doi_thi_khong_tao_don_va_tai_lai_roi_dat_duoc(): void
    {
        $page = $this->inCart()->get(route('product.checkout'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="expected_shipping" value="(\d+)"/', (string) $page, $fee));

        $this->assertAskedToLookAgain($this->place([
            'expected_goods' => self::SHOWN_WITH_COUPON, 'expected_shipping' => (int) $fee[1] + 10_000,
        ]));
        $this->assertSame(0, OrderModel::count());

        $this->place(['expected_goods' => self::SHOWN_WITH_COUPON, 'expected_shipping' => (int) $fee[1]])
            ->assertRedirect(route('success.checkout'));
        $this->assertSame(1, OrderModel::count());
    }

    // The cart's only line has gone: the customer lands on the empty cart, and
    // has to be told why it is empty.
    public function test_dong_duy_nhat_bi_an_thi_trang_gio_trong_co_loi_giai_thich(): void
    {
        $this->product->pro_hidden = 0;
        $this->product->save();
        $this->inCart(withCoupon: false);

        $this->followingRedirects()->place()->assertSee('vừa bị ẩn');

        $this->assertSame(0, OrderModel::count());
    }

    // One line of two has gone: the customer stays on checkout and is told why.
    public function test_mot_dong_bi_an_thi_trang_thanh_toan_bao_san_pham_bi_an(): void
    {
        $this->hideProductBesideAnother();

        $this->get(route('product.checkout'))->assertRedirect();

        $this->assertStringContainsString('vừa bị ẩn', (string) session('message'));
    }

    public function test_mot_dong_bi_an_khi_dat_hang_thi_khong_tao_don_va_bao_san_pham_bi_an(): void
    {
        $this->hideProductBesideAnother();

        $this->place()->assertRedirect();

        $this->assertStringContainsString('vừa bị ẩn', (string) session('message'));
        $this->assertSame(0, OrderModel::count());
    }

    // Nothing left to reduce: "giảm số lượng" would make no sense on an empty cart.
    public function test_dong_duy_nhat_het_hang_thi_trang_gio_trong_bao_het_hang(): void
    {
        ProductQuantityModel::where('pro_id', $this->product->pro_id)->update(['quantity' => 0]);
        $this->inCart(withCoupon: false);

        $this->followingRedirects()->place()
            ->assertSee('vừa hết hàng')
            ->assertDontSee('hãy giảm số lượng mua');
    }

    // C-11 guard: a tab opened before the deploy posts no figure.
    public function test_khong_gui_expected_goods_thi_van_nhu_cu(): void
    {
        $this->inCart();
        $this->coupon->update(['coupon_quantity' => 0, 'coupon_used' => 1]);

        $this->place()->assertRedirect(route('success.checkout'));

        $this->assertSame(0, (int) OrderModel::firstOrFail()->order_coupon_value);
        $this->assertSame(0, (int) $this->coupon->fresh()->coupon_quantity);
    }

    // C-11: another customer takes the last use just before this order opens a
    // transaction, outside it, so a rollback and retry cannot undo their write.
    // Whatever was judged before then is stale; whatever is judged or claimed
    // inside must see the coupon empty. A fix that claims the use before opening
    // a transaction has won it, and the hook then finds nothing left to take.
    public function test_luot_cuoi_mat_giua_chung_thi_khong_giam_qua_so_luot(): void
    {
        $takenByOther = 0;
        DB::beforeStartingTransaction(function () use (&$takenByOther) {
            $takenByOther += CouponModel::where('coupon_id', $this->coupon->coupon_id)
                ->where('coupon_quantity', '>', 0)
                ->update(['coupon_quantity' => 0, 'coupon_used' => 1]);
        });
        $this->inCart();

        $this->place();

        $this->assertLessThanOrEqual(
            1,
            $takenByOther + OrderModel::where('order_coupon_value', '>', 0)->count(),
            'Mã một lượt không được giảm cho hai người',
        );
        $this->assertSame([0, 1], [(int) $this->coupon->fresh()->coupon_quantity, (int) $this->coupon->fresh()->coupon_used]);
    }
}

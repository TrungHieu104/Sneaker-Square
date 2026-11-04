<?php

namespace Tests\Feature;

use App\Enums\CustomerSegment;
use App\Enums\OrderStatus;
use App\Mail\CartReminderMail;
use App\Models\CampaignRecipientModel;
use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\CartReminders\AbandonedCarts;
use App\Services\CartReminders\OpenCartBoard;
use App\Services\ShopSettings;
use App\Services\UserEventLog;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\ConsentsToTracking;
use Tests\Support\SegmentFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Whether a reminder tells the truth: the right cart, the right quantity, sent
 * once for that cart, and what its link says when it can no longer do all it
 * promised.
 */
class CartReminderAccuracyTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use SegmentFixtures;
    use ShopFixtures;

    private const PASSWORD = 'SecretPass123!';

    private const LAPTOP = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const RESTORED = 'Giỏ hàng của bạn đã được khôi phục.';

    private const NOTHING_LEFT = 'Rất tiếc, các sản phẩm trong giỏ đã hết hàng hoặc ngừng bán.';

    private UserModel $shopper;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        config([
            'services.vnpay.hash_secret' => 'bi-mat-vnpay-cho-test',
            'services.vnpay.tmn_code' => 'TESTCODE',
            'services.vnpay.url' => 'https://vnpay.test/pay',
        ]);
        // LoginRequest only takes a gmail address.
        $this->shopper = $this->makeUser('khachhang@gmail.com', 'khachhang');
        $this->shopper->password = Hash::make(self::PASSWORD);
        $this->shopper->save();
        $this->makeAddress($this->shopper);
        $this->product = $this->makeProduct(slug: 'giay-trong-gio');
    }

    private function addToCart(Carbon $at, int $quantity = 1, ?ProductModel $product = null): void
    {
        Event::create([
            'session_id' => str_pad('dienthoai', 40, '0'),
            'user_id' => $this->shopper->user_id,
            'event_type' => Event::ADD_CART,
            'pro_id' => ($product ?? $this->product)->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => $quantity, 'price' => 1_000_000],
            'created_at' => $at,
        ]);
    }

    private function remind(): void
    {
        $this->artisan('carts:remind')->assertSuccessful();
    }

    /**
     * @return array<int, int>
     */
    private function steps(): array
    {
        return CartReminderModel::orderBy('id')->pluck('step')->map(fn ($step) => (int) $step)->all();
    }

    private function admin(): UserModel
    {
        $admin = $this->makeUser('admin@example.test', 'quantri', role: 1);
        $admin->givePermissionTo(
            Permission::findOrCreate('Quản trị Đơn hàng', 'web'),
            Permission::findOrCreate('Quản trị Mã giảm giá', 'web'),
            Permission::findOrCreate('Thống kê truy cập', 'web'),
        );

        return $admin;
    }

    private function gift(UserModel $admin): TestResponse
    {
        return $this->actingAs($admin)->post(route('open_cart.offer', $this->shopper->user_id), [
            'coupon_percent' => 10, 'coupon_days' => 5, 'min_order' => 0, 'max_discount' => null,
        ]);
    }

    // --------------------------------------------- C-09: the cart keeps its key

    private function guestCartOnLaptop(Carbon $at): void
    {
        Event::create([
            'session_id' => self::LAPTOP,
            'user_id' => null,
            'event_type' => Event::ADD_CART,
            'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => 1, 'price' => 1_000_000],
            'created_at' => $at,
        ]);
    }

    private function logInOnLaptop(): void
    {
        auth()->guard('web')->logout();
        $this->withCookie(UserEventLog::COOKIE, self::LAPTOP)
            ->post(route('user.login_post'), ['email' => $this->shopper->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('home.page'));
        $this->assertSame(0, Event::whereNull('user_id')->where('event_type', Event::ADD_CART)->count(), 'Sự kiện khách trên laptop phải được nhận');
    }

    // C-09
    public function test_dang_nhap_may_khac_co_gio_cu_khong_nhan_them_lan_nhac(): void
    {
        $this->guestCartOnLaptop(now()->subHours(7));
        $this->addToCart(now()->subHours(6));
        $this->remind();
        $this->assertSame([CartReminderModel::FIRST], $this->steps());

        $this->logInOnLaptop();
        $this->remind();

        $this->assertSame([CartReminderModel::FIRST], $this->steps());
        Mail::assertQueued(CartReminderMail::class, 1);
    }

    // C-09
    public function test_dang_nhap_may_khac_van_nhac_lan_hai_dung_hen(): void
    {
        $this->guestCartOnLaptop(now()->subHours(7));
        $this->addToCart(now()->subHours(6));
        $this->remind();
        $this->logInOnLaptop();

        $this->travel(25)->hours();
        $this->remind();

        $this->assertSame([CartReminderModel::FIRST, CartReminderModel::SECOND], $this->steps());
    }

    // C-09
    public function test_gio_da_tang_ma_van_tinh_la_da_tang_sau_khi_dang_nhap_may_khac(): void
    {
        $admin = $this->admin();
        $this->guestCartOnLaptop(now()->subHours(7));
        $this->addToCart(now()->subHours(6));
        $this->gift($admin);
        $this->assertSame([CartReminderModel::OFFER], $this->steps());

        $this->logInOnLaptop();
        $this->remind();
        $this->assertSame([CartReminderModel::OFFER], $this->steps(), 'Đã tặng mã thì không nhắc tự động nữa');

        $this->gift($admin)->assertSessionHas('message', 'Giỏ hàng này đã được tặng mã.');
        $this->assertSame(1, CouponModel::count());
    }

    // C-09 guard: a fix that gives an account one key for all time would lose this.
    public function test_bo_het_gio_roi_mua_lai_la_gio_moi_va_duoc_nhac_lai(): void
    {
        $this->addThroughShop();
        $this->travel(5)->hours();
        $this->remind();
        $this->assertSame([CartReminderModel::FIRST], $this->steps());

        $this->get(route('del.cart'))->assertRedirect(route('empty.cart'));
        $this->travel(1)->minutes();
        $this->addThroughShop();
        $this->travel(5)->hours();
        $this->remind();

        $this->assertSame([CartReminderModel::FIRST, CartReminderModel::FIRST], $this->steps());
    }

    // ---------------------------------------------- C-10: the quantity in the cart

    private function addThroughShop(string $slug = 'giay-trong-gio'): void
    {
        $this->actingAs($this->shopper)
            ->withCookie(UserEventLog::COOKIE, self::LAPTOP)
            ->from('/san-pham/'.$slug)
            ->post(route('addProduct.cart', $slug), [
                'action' => 'stay', 'quantity' => 1, 'options-color' => 1, 'options-size' => 1,
            ]);
    }

    // C-10
    public function test_su_kien_them_gio_ghi_so_luong_dang_co_trong_session(): void
    {
        $this->addThroughShop();
        $this->addThroughShop();

        $this->assertSame([1, 2], Event::where('event_type', Event::ADD_CART)->orderBy('event_id')->get()
            ->map(fn (Event $event) => $event->meta['cart_quantity'] ?? null)->all());
    }

    // C-10
    public function test_mat_session_roi_them_lai_thi_mail_nhac_ghi_mot_doi(): void
    {
        $this->addThroughShop();
        $this->flushSession();
        $this->addThroughShop();

        $this->travel(5)->hours();
        $this->remind();

        $reminder = CartReminderModel::firstOrFail();
        $this->assertSame(1, $reminder->lines[0]['quantity']);
        $this->assertSame(1_000_000, (int) $reminder->cart_value);
    }

    // C-10 guard
    public function test_them_hai_lan_trong_mot_session_thi_mail_nhac_ghi_hai_doi(): void
    {
        $this->addThroughShop();
        $this->addThroughShop();

        $this->travel(5)->hours();
        $this->remind();

        $this->assertSame(2, CartReminderModel::firstOrFail()->lines[0]['quantity']);
    }

    // C-10 guard: rows written before the key existed.
    public function test_su_kien_cu_khong_co_cart_quantity_van_cong_don(): void
    {
        $this->addToCart(now()->subHours(6), quantity: 1);
        $this->addToCart(now()->subHours(5), quantity: 2);

        $this->remind();

        $this->assertSame(3, CartReminderModel::firstOrFail()->lines[0]['quantity']);
    }

    // ---------------------------------------------------- C-15: what the link says

    private function sentReminder(): CartReminderModel
    {
        $this->remind();

        return CartReminderModel::firstOrFail();
    }

    private function restore(CartReminderModel $reminder): TestResponse
    {
        return $this->followingRedirects()->get(route('cart.restore', $reminder->token));
    }

    // C-15
    public function test_khong_con_gi_de_khoi_phuc_thi_trang_gio_trong_bao_ro(): void
    {
        $this->addToCart(now()->subHours(5));
        $reminder = $this->sentReminder();
        DB::table('products_quantity')->update(['quantity' => 0]);

        $this->restore($reminder)
            ->assertOk()
            ->assertSee('Không có bất kì sản phẩm nào trong giỏ')
            ->assertSee(self::NOTHING_LEFT);
    }

    // C-15
    public function test_mot_dong_da_het_hang_thi_bao_khoi_phuc_mot_phan(): void
    {
        $gone = $this->makeProduct(slug: 'giay-het-hang');
        $this->addToCart(now()->subHours(5));
        $this->addToCart(now()->subHours(5), product: $gone);
        $reminder = $this->sentReminder();
        DB::table('products_quantity')->where('pro_id', $gone->pro_id)->update(['quantity' => 0]);

        $this->restore($reminder)
            ->assertOk()
            ->assertSee('khôi phục')
            ->assertSee('hết hàng hoặc không đủ số lượng');
    }

    // C-15
    public function test_so_luong_bi_cat_thi_bao_khoi_phuc_mot_phan(): void
    {
        $this->addToCart(now()->subHours(5), quantity: 3);
        $reminder = $this->sentReminder();
        DB::table('products_quantity')->update(['quantity' => 1]);

        $this->restore($reminder)
            ->assertOk()
            ->assertSee('khôi phục')
            ->assertSee('hết hàng hoặc không đủ số lượng');
        $this->assertSame(1, session('cart')[0]['quantity']);
    }

    // C-15
    public function test_ma_cua_lan_nhac_khong_dung_duoc_thi_bao_ro(): void
    {
        $this->addToCart(now()->subHours(5));
        $this->gift($this->admin());
        auth()->guard('web')->logout();
        $reminder = CartReminderModel::where('step', CartReminderModel::OFFER)->firstOrFail();
        $reminder->coupon->update(['coupon_end' => now()->subDay()->toDateString()]);

        $this->restore($reminder)
            ->assertOk()
            ->assertSee('khôi phục')
            ->assertSee('mã giảm giá không còn dùng được');
    }

    // C-15 guard
    public function test_moi_thu_con_nguyen_thi_giu_loi_bao_cu(): void
    {
        $this->addToCart(now()->subHours(5));

        $this->restore($this->sentReminder())->assertOk()->assertSee(self::RESTORED);
    }

    // -------------------------------------------------------- C-22: a dead link

    private function assertLinkDead(CartReminderModel $reminder): void
    {
        $this->restore($reminder)->assertOk()->assertSee('hết hiệu lực');

        $this->assertEmpty(session('cart'), 'Link hết hiệu lực không được đụng vào giỏ');
        $this->assertNull($reminder->fresh()->clicked_at);
    }

    // C-22
    public function test_da_dat_don_sau_lan_nhac_thi_link_het_hieu_luc(): void
    {
        $this->addToCart(now()->subHours(5));
        $reminder = $this->sentReminder();
        $this->travel(1)->hours();
        $this->completedOrder($this->shopper, daysAgo: 0, status: OrderStatus::New);

        $this->assertLinkDead($reminder);
    }

    // C-22
    public function test_da_dat_don_sau_lan_nhac_thi_link_het_hieu_luc_ca_khi_dang_nhap(): void
    {
        $this->addToCart(now()->subHours(5));
        $reminder = $this->sentReminder();
        $this->travel(1)->hours();
        $this->completedOrder($this->shopper, daysAgo: 0, status: OrderStatus::New);

        $this->actingAs($this->shopper);
        $this->assertLinkDead($reminder);
    }

    // C-22
    public function test_lan_nhac_qua_han_thi_link_het_hieu_luc(): void
    {
        $this->addToCart(now()->subHours(5));
        $reminder = $this->sentReminder();

        $this->travel(app(ShopSettings::class)->cartReminder()['max_age_days'] + 1)->days();

        $this->assertLinkDead($reminder);
    }

    // C-22 guard: a cancelled order is not a live one.
    public function test_don_da_huy_khong_lam_het_hieu_luc_link(): void
    {
        $this->addToCart(now()->subHours(5));
        $reminder = $this->sentReminder();
        $this->travel(1)->hours();
        $this->completedOrder($this->shopper, daysAgo: 0, status: OrderStatus::Cancelled);

        $this->restore($reminder)->assertOk()->assertSee(self::RESTORED);
        $this->assertNotNull($reminder->fresh()->clicked_at);
    }

    // C-22 guard: the same day, so a check by date alone would kill this link.
    public function test_don_cung_ngay_truoc_lan_nhac_khong_lam_het_hieu_luc_link(): void
    {
        $this->travelTo(Carbon::today()->setTime(8, 0));
        $this->completedOrder($this->shopper, daysAgo: 0);
        $this->travelTo(Carbon::today()->setTime(9, 0));
        $this->addToCart(now());
        $this->travelTo(Carbon::today()->setTime(14, 0));

        $this->restore($this->sentReminder())->assertOk()->assertSee(self::RESTORED);
    }

    // ------------------------------------------- DECISION: a lapsed gateway order

    private function placeThroughCheckout(string $payment, int $quantity = 1): void
    {
        $this->actingAs($this->shopper)->withSession(['cart' => [$this->cartLine($this->product, $quantity)]]);
        $this->checkOutSessionCart($payment);
    }

    private function checkOutSessionCart(string $payment): void
    {
        $this->post(route('product.checkoutPOST'), ['payment' => $payment])->assertRedirect();
    }

    private function lapse(): void
    {
        $this->travel(31)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertTrue(OrderModel::where('order_payment', 'redirect')->firstOrFail()->hasStatus(OrderStatus::Cancelled), 'Đơn phải đã bị huỷ vì quá hạn');
    }

    // DECISION gateway abandon
    public function test_don_cong_het_han_thi_gio_duoc_nhac_voi_dung_san_pham(): void
    {
        $this->addToCart(now()->subHours(6), quantity: 2);
        $this->placeThroughCheckout('redirect', quantity: 2);
        $this->lapse();

        $this->remind();

        $this->assertSame([CartReminderModel::FIRST], $this->steps());
        $this->assertSame(
            [['pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1, 'quantity' => 2]],
            CartReminderModel::firstOrFail()->lines,
        );
    }

    // DECISION gateway abandon
    public function test_don_cong_het_han_van_doi_du_so_gio_moi_nhac(): void
    {
        $this->addToCart(now());
        $this->placeThroughCheckout('redirect');
        $this->lapse();

        $this->remind();
        $this->assertSame([], $this->steps(), 'Giỏ chưa nằm đủ số giờ');

        $this->travel(5)->hours();
        $this->remind();
        $this->assertSame([CartReminderModel::FIRST], $this->steps());
    }

    // DECISION gateway abandon: the live order before it still ends the cart it bought.
    public function test_don_cod_truoc_don_cong_het_han_thi_chi_nhac_phan_sau_don_cod(): void
    {
        $later = $this->makeProduct(slug: 'giay-sau-don-cod');
        $this->addThroughShop();
        $this->checkOutSessionCart('cod');
        $this->travel(1)->minutes();
        $this->addThroughShop($later->pro_slug);
        $this->travel(1)->minutes();
        $this->checkOutSessionCart('redirect');
        $this->lapse();

        $this->travel(5)->hours();
        $this->remind();

        $this->assertSame([CartReminderModel::FIRST], $this->steps());
        $this->assertSame(
            [['pro_id' => $later->pro_id, 'size_id' => 1, 'color_id' => 1, 'quantity' => 1]],
            CartReminderModel::firstOrFail()->lines,
        );
    }

    // DECISION gateway abandon, guard
    public function test_don_cong_con_trong_han_thanh_toan_thi_khong_nhac(): void
    {
        $this->addToCart(now()->subHours(6));
        $this->placeThroughCheckout('redirect');

        $this->remind();

        $this->assertSame([], $this->steps());
    }

    // DECISION gateway abandon, guard
    public function test_don_cong_da_thanh_toan_thi_khong_nhac(): void
    {
        $this->addToCart(now()->subHours(6));
        $this->placeThroughCheckout('redirect');
        $order = OrderModel::firstOrFail();
        $order->order_payment_status = 1;
        $order->save();

        $this->travel(31)->minutes();
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->remind();

        $this->assertSame([], $this->steps());
    }

    // DECISION gateway abandon, guard
    public function test_khach_tu_huy_don_thi_khong_nhac(): void
    {
        $this->addToCart(now()->subHours(6));
        $this->placeThroughCheckout('redirect');
        $order = OrderModel::firstOrFail();
        $this->patch(route('cancelOrder', $order->order_code), ['inputCancelOrder' => 'Đổi ý']);
        $this->assertTrue($order->fresh()->hasStatus(OrderStatus::Cancelled));

        $this->travel(31)->minutes();
        $this->remind();

        $this->assertSame([], $this->steps());
    }

    // DECISION gateway abandon, guard
    public function test_don_cod_thi_khong_nhac(): void
    {
        $this->addToCart(now()->subHours(6));
        $this->placeThroughCheckout('cod');

        $this->travel(5)->hours();
        $this->remind();

        $this->assertSame([], $this->steps());
    }

    // -------------------------------------------- DECISION C-20: campaign coupons

    private function remindedTwiceAndOpened(): void
    {
        $this->addToCart(now()->subHours(30), quantity: 2);
        $this->travelTo(now()->subHours(25));
        $this->remind();
        $this->travelBack();
        $this->remind();
        CartReminderModel::query()->update(['opened_at' => now()]);
    }

    private function campaignCouponSent(Carbon $at): void
    {
        $this->inSegment($this->shopper, CustomerSegment::AtRisk);
        $this->travelTo($at);
        $this->actingAs($this->admin())->post(route('admin.campaigns.store', CustomerSegment::AtRisk), [
            'name' => 'Mời quay lại', 'percent' => 15, 'max_discount' => 200_000, 'days' => 7,
            'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
            'recipients' => DB::table('customer_segments')->pluck('user_id')->all(),
        ])->assertRedirect();
        $this->travelBack();
        $this->assertSame(1, CampaignRecipientModel::where('user_id', $this->shopper->user_id)->count());
    }

    /**
     * @return list<string>
     */
    private function suggestionReasons(): array
    {
        $row = collect(app(OpenCartBoard::class)->rows())->first(fn (array $row) => $row['user']->is($this->shopper));

        return $row['reasons'] ?? [];
    }

    // DECISION C-20
    public function test_ma_chien_dich_gan_day_chan_de_xuat_tang_ma(): void
    {
        $this->remindedTwiceAndOpened();
        $this->assertNotSame([], $this->suggestionReasons(), 'Chưa có mã nào thì phải được đề xuất');

        $this->campaignCouponSent(now()->subDay());

        $this->assertSame([], $this->suggestionReasons());
    }

    // DECISION C-20 guard
    public function test_ma_chien_dich_qua_thoi_gian_cho_khong_chan_de_xuat(): void
    {
        $this->remindedTwiceAndOpened();
        $cooldown = app(ShopSettings::class)->cartReminder()['offer_cooldown_days'];

        $this->campaignCouponSent(now()->subDays($cooldown + 1));

        $this->assertNotSame([], $this->suggestionReasons());
    }

    // DECISION C-20
    public function test_chu_giai_de_xuat_nhac_ca_ma_chien_dich(): void
    {
        $page = $this->actingAs($this->admin())->get(route('open_cart.index'))->assertOk();

        $html = new DOMDocument;
        @$html->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $title = (new DOMXPath($html))->query('//*[@data-bs-custom-class="tooltip-de-xuat"]/@title');

        $this->assertNotFalse($title);
        $this->assertSame(1, $title->length, 'Không tìm thấy chú giải điều kiện đề xuất');
        $this->assertStringContainsString('chiến dịch', (string) $title->item(0)?->nodeValue);
    }

    // --------------------------------------------------- NEW two admins gift at once

    // NEW two admins gift at once: the other admin's row lands just before this
    // one's insert reaches the table, by whatever call it gets there. That is the
    // interleaving behind the duplicate key the verifier saw on MySQL.
    public function test_hai_admin_cung_tang_ma_thi_nguoi_cham_duoc_bao_da_tang(): void
    {
        $this->addToCart(now()->subHour());
        $key = (string) app(AbandonedCarts::class)->openCart($this->shopper->user_id)?->key;
        $raced = false;
        DB::beforeExecuting(function (string $query) use (&$raced, $key) {
            if ($raced || ! preg_match('/^insert\b.*"cart_reminders"/i', $query)) {
                return;
            }

            $raced = true;
            DB::table('cart_reminders')->insert([
                'user_id' => $this->shopper->user_id, 'cart_key' => $key, 'step' => CartReminderModel::OFFER,
                'lines' => '[]', 'token' => Str::random(40), 'sent_at' => now(),
            ]);
        });

        $response = $this->gift($this->admin());

        $this->assertTrue($raced, 'Phải có lệnh ghi vào cart_reminders để tranh');
        $response->assertRedirect();
        $this->assertStringContainsString('đã được tặng mã', (string) session('message'));
        Mail::assertNothingQueued();
        $this->assertSame(0, CouponModel::count(), 'Người chậm không được để lại mã mồ côi');
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CustomerSegment;
use App\Models\CampaignRecipientModel;
use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\Support\SegmentFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * A coupon made for one customer is that customer's: another account cannot
 * spend it, though the email's link still works before logging in.
 */
class GiftCouponOwnerTest extends TestCase
{
    use RefreshDatabase;
    use SegmentFixtures;
    use ShopFixtures;

    private const PASSWORD = 'SecretPass123!';

    private const NOT_YOURS = 'không dành cho tài khoản này';

    private UserModel $owner;

    private UserModel $stranger;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        // LoginRequest only takes a gmail address.
        $this->owner = $this->withPassword($this->makeUser('chuma@gmail.com', 'chuma'));
        $this->stranger = $this->withPassword($this->makeUser('nguoikhac@gmail.com', 'nguoikhac'));
        $this->makeAddress($this->stranger);
        $this->product = $this->makeProduct(slug: 'giay-tang-ma');
    }

    private function withPassword(UserModel $user): UserModel
    {
        $user->password = Hash::make(self::PASSWORD);
        $user->save();

        return $user;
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

    /**
     * What the owner's email carries, made the way the admin makes it.
     */
    private function offer(): CartReminderModel
    {
        Event::create([
            'session_id' => str_pad('phien', 40, '0'),
            'user_id' => $this->owner->user_id,
            'event_type' => Event::ADD_CART,
            'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => 1, 'price' => 1_000_000],
            'created_at' => now()->subHour(),
        ]);

        $this->actingAs($this->admin())->post(route('open_cart.offer', $this->owner->user_id), [
            'coupon_percent' => 10, 'coupon_days' => 5, 'min_order' => 0, 'max_discount' => null,
        ]);
        auth()->guard('web')->logout();

        return CartReminderModel::where('step', CartReminderModel::OFFER)->firstOrFail();
    }

    private function applyCode(CouponModel $coupon): void
    {
        $this->withSession(['cart' => [$this->cartLine($this->product)]])
            ->from(route('product.cart'))
            ->post(route('checkCoupon.cart'), ['coupon' => $coupon->coupon_code, 'giatri_donhang' => 1_000_000]);
    }

    private function logIn(UserModel $user): void
    {
        $this->post(route('user.login_post'), ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('home.page'));
    }

    private function assertBoughtAtFullPriceAndCouponKept(CouponModel $coupon): void
    {
        $this->post(route('product.checkoutPOST'), ['payment' => 'cod'])->assertRedirect(route('success.checkout'));

        $order = OrderModel::where('user_id', $this->stranger->user_id)->firstOrFail();
        $this->assertSame(0, (int) $order->order_coupon_value, 'Người khác phải trả đủ giá');
        $this->assertNull($order->coupon_id);
        $this->assertSame([1, 0], [(int) $coupon->fresh()->coupon_quantity, (int) $coupon->fresh()->coupon_used]);
    }

    // C-05
    public function test_ma_tang_gio_hang_gan_voi_khach_duoc_tang(): void
    {
        $coupon = $this->offer()->coupon;

        $this->assertSame($this->owner->user_id, $coupon->coupon_user_id);
    }

    // C-05
    public function test_ma_chien_dich_gan_voi_khach_duoc_gui(): void
    {
        $this->inSegment($this->owner, CustomerSegment::AtRisk);

        $this->actingAs($this->admin())->post(route('admin.campaigns.store', CustomerSegment::AtRisk), [
            'name' => 'Mời quay lại', 'percent' => 15, 'max_discount' => 200_000, 'days' => 7,
            'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
            'recipients' => DB::table('customer_segments')->pluck('user_id')->all(),
        ])->assertRedirect();

        $this->assertSame($this->owner->user_id, CampaignRecipientModel::firstOrFail()->coupon->coupon_user_id);
    }

    // C-05
    public function test_nguoi_khac_go_ma_tang_bi_tu_choi(): void
    {
        $coupon = $this->offer()->coupon;

        $this->actingAs($this->stranger);
        $this->applyCode($coupon);

        $this->assertStringContainsString(self::NOT_YOURS, (string) session('message'));
        $this->assertNull(session('coupon_data'));
    }

    // C-05
    public function test_nguoi_khac_mo_link_tang_ma_roi_dat_hang_van_tra_du_gia(): void
    {
        $offer = $this->offer();

        $this->actingAs($this->stranger)->get(route('cart.restore', $offer->token));

        $this->assertBoughtAtFullPriceAndCouponKept($offer->coupon);
    }

    // C-05
    public function test_khach_vang_lai_ap_ma_roi_dang_nhap_nguoi_khac_thi_bi_xet_lai(): void
    {
        $coupon = $this->offer()->coupon;
        $this->applyCode($coupon);
        $this->logIn($this->stranger);

        $this->assertBoughtAtFullPriceAndCouponKept($coupon);
    }

    /**
     * A coupon judged only at the POST would show one figure and refuse it for
     * not being the other, on every reload.
     */
    private function assertPageAndOrderBothAtFullPrice(CouponModel $coupon): void
    {
        $page = $this->get(route('product.checkout'))->assertOk();
        $html = new DOMDocument;
        @$html->loadHTML('<?xml encoding="UTF-8">'.$page->getContent());
        $field = (new DOMXPath($html))->query('//form[@id="checkoutForm"]//input[@name="expected_goods"]/@value');
        $shown = $field !== false && $field->length > 0 ? $field->item(0)?->nodeValue : null;

        $this->assertSame('1000000', $shown, 'Trang phải hiện đủ giá cho người không phải chủ mã');

        $this->post(route('product.checkoutPOST'), ['payment' => 'cod', 'expected_goods' => $shown])
            ->assertRedirect(route('success.checkout'));

        $order = OrderModel::where('user_id', $this->stranger->user_id)->firstOrFail();
        $this->assertSame(0, (int) $order->order_coupon_value);
        $this->assertSame([1, 0], [(int) $coupon->fresh()->coupon_quantity, (int) $coupon->fresh()->coupon_used]);
    }

    // C-05
    public function test_nguoi_khac_mo_link_tang_ma_trang_thanh_toan_va_don_deu_du_gia(): void
    {
        $offer = $this->offer();

        $this->actingAs($this->stranger)->get(route('cart.restore', $offer->token));

        $this->assertPageAndOrderBothAtFullPrice($offer->coupon);
    }

    // C-05
    public function test_nguoi_khac_mo_link_chien_dich_trang_thanh_toan_va_don_deu_du_gia(): void
    {
        $this->inSegment($this->owner, CustomerSegment::AtRisk);
        $this->actingAs($this->admin())->post(route('admin.campaigns.store', CustomerSegment::AtRisk), [
            'name' => 'Mời quay lại', 'percent' => 15, 'max_discount' => 200_000, 'days' => 7,
            'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
            'recipients' => DB::table('customer_segments')->pluck('user_id')->all(),
        ])->assertRedirect();
        $recipient = CampaignRecipientModel::firstOrFail();

        $this->actingAs($this->stranger)
            ->withSession(['cart' => [$this->cartLine($this->product)]])
            ->get(route('campaign.visit', $recipient->token));

        $this->assertPageAndOrderBothAtFullPrice($recipient->coupon);
    }

    // C-05 guard
    public function test_chu_ma_ap_ma_binh_thuong(): void
    {
        $coupon = $this->offer()->coupon;

        $this->actingAs($this->owner);
        $this->applyCode($coupon);

        $this->assertSame($coupon->coupon_id, session('coupon_data')->coupon_id);
    }

    // C-05 guard: the email's link works logged out, so a guest may hold the code.
    public function test_khach_vang_lai_van_ap_duoc_ma_tang(): void
    {
        $coupon = $this->offer()->coupon;

        $this->applyCode($coupon);

        $this->assertSame($coupon->coupon_id, session('coupon_data')->coupon_id);
    }

    // C-05 guard
    public function test_khach_vang_lai_ap_ma_roi_dang_nhap_dung_chu_ma_van_duoc_giam(): void
    {
        $this->makeAddress($this->owner);
        $coupon = $this->offer()->coupon;
        $this->applyCode($coupon);
        $this->logIn($this->owner);

        $this->post(route('product.checkoutPOST'), ['payment' => 'cod'])->assertRedirect(route('success.checkout'));

        $this->assertSame(100_000, (int) OrderModel::firstOrFail()->order_coupon_value);
    }

    // C-05 guard
    public function test_ma_thuong_khong_co_chu_ai_cung_ap_duoc(): void
    {
        $coupon = CouponModel::create([
            'coupon_name' => 'Giảm 10%', 'coupon_code' => 'SALE10', 'coupon_value' => 10,
            'coupon_quantity' => 3, 'coupon_used' => 0, 'coupon_condition' => 0,
            'coupon_start' => now()->subDay()->toDateString(), 'coupon_end' => now()->addDay()->toDateString(),
        ]);

        $this->actingAs($this->stranger);
        $this->applyCode($coupon);

        $this->assertSame($coupon->coupon_id, session('coupon_data')->coupon_id);
    }
}

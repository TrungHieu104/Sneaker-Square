<?php

namespace Tests\Feature;

use App\Actions\SendCampaignAction;
use App\Enums\CustomerSegment;
use App\Mail\CampaignMail;
use App\Mail\CartReminderMail;
use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\CartReminders\OpenCartBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\Support\SegmentFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * An account an admin switched off (user_status = 0) cannot get in, cannot buy,
 * and is not written to.
 */
class DisabledAccountTest extends TestCase
{
    use RefreshDatabase;
    use SegmentFixtures;
    use ShopFixtures;

    private const PASSWORD = 'SecretPass123!';

    private const REFUSAL = 'vô hiệu hoá';

    private const ACTIVE_EMAIL = 'conhoatdong@example.test';

    private UserModel $disabled;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        // LoginRequest only takes a gmail address.
        $this->disabled = $this->makeUser(email: 'vohieu@gmail.com', username: 'vohieu');
        $this->disabled->password = Hash::make(self::PASSWORD);
        $this->disabled->save();
        $this->product = $this->makeProduct(slug: 'giay-trong-gio');
    }

    private function disable(): void
    {
        $this->disabled->user_status = 0;
        $this->disabled->save();
    }

    private function logIn(string $password = self::PASSWORD): TestResponse
    {
        return $this->from(route('user.login'))->post(route('user.login_post'), [
            'email' => $this->disabled->email,
            'password' => $password,
        ]);
    }

    private function socialProvider(string $driver, string $id): void
    {
        $profile = (new SocialUser)->map(['id' => $id, 'name' => 'Vô Hiệu', 'email' => $this->disabled->email, 'avatar' => 'https://example.test/a.png']);

        $socialite = Mockery::mock(AbstractProvider::class);
        $socialite->shouldReceive('stateless')->andReturnSelf();
        $socialite->shouldReceive('user')->andReturn($profile);
        Socialite::shouldReceive('driver')->with($driver)->andReturn($socialite);
    }

    private function leaveCart(UserModel $user): void
    {
        Event::create([
            'session_id' => str_pad('phien'.$user->user_id, 40, '0'),
            'user_id' => $user->user_id,
            'event_type' => Event::ADD_CART,
            'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => 1, 'price' => 1_000_000],
            'created_at' => now()->subHours(5),
        ]);
    }

    private function admin(): UserModel
    {
        $admin = $this->makeUser('admin@example.test', 'quantri', role: 1);
        $admin->givePermissionTo(
            Permission::findOrCreate('Quản trị Đơn hàng', 'web'),
            Permission::findOrCreate('Quản trị Mã giảm giá', 'web'),
        );

        return $admin;
    }

    // ---------------------------------------------------------------- getting in

    // C-08
    public function test_tai_khoan_vo_hieu_dang_nhap_mat_khau_bi_tu_choi(): void
    {
        $this->disable();

        $this->logIn();

        $this->assertGuest();
        $this->assertStringContainsString(self::REFUSAL, (string) session('message'));
    }

    // C-08 guard
    public function test_tai_khoan_vo_hieu_sai_mat_khau_van_bao_nhu_cu(): void
    {
        $this->disable();

        $this->logIn('SaiMatKhau123!')->assertSessionHas('message', 'Tài khoản hoặc mật khẩu không chính xác.');

        $this->assertGuest();
    }

    // C-08 guard
    public function test_tai_khoan_dang_hoat_dong_van_dang_nhap_duoc(): void
    {
        $this->logIn()->assertRedirect(route('home.page'));

        $this->assertAuthenticatedAs($this->disabled);
    }

    // C-08
    public function test_tai_khoan_vo_hieu_dang_nhap_google_bi_tu_choi(): void
    {
        $this->disabled->google_id = 'g-1';
        $this->disable();
        $this->socialProvider('google', 'g-1');

        $this->get('/auth/google/callback')->assertRedirect(route('user.login'));

        $this->assertGuest();
        $this->assertStringContainsString(self::REFUSAL, (string) session('message'));
    }

    // C-08
    public function test_tai_khoan_vo_hieu_dang_nhap_facebook_bi_tu_choi(): void
    {
        $this->disabled->facebook_id = 'f-1';
        $this->disable();
        $this->socialProvider('facebook', 'f-1');

        $this->get('/auth/facebook/callback')->assertRedirect(route('user.login'));

        $this->assertGuest();
        $this->assertStringContainsString(self::REFUSAL, (string) session('message'));
    }

    // ------------------------------------------------- switched off while inside

    // C-08
    public function test_bi_vo_hieu_luc_dang_dang_nhap_thi_bi_dang_xuat_o_lan_tai_trang_ke_tiep(): void
    {
        $this->actingAs($this->disabled)->get('/san-pham')->assertOk();
        $this->assertAuthenticated();

        $this->disable();
        $this->get('/san-pham');

        $this->assertGuest();
    }

    // C-08
    public function test_bi_vo_hieu_luc_dang_dang_nhap_thi_khong_dat_duoc_hang(): void
    {
        $this->makeAddress($this->disabled);
        $this->actingAs($this->disabled);
        $this->disable();

        $this->withSession(['cart' => [$this->cartLine($this->product)]])
            ->post(route('product.checkoutPOST'), ['payment' => 'cod']);

        $this->assertSame(0, OrderModel::count());
        $this->assertSame(10, $this->stockOf($this->product));
        $this->assertGuest();
    }

    // ---------------------------------------------------------- not written to

    // C-08
    public function test_tai_khoan_vo_hieu_khong_bi_nhac_gio_hang(): void
    {
        $active = $this->makeUser(self::ACTIVE_EMAIL, 'conhoatdong');
        $this->leaveCart($this->disabled);
        $this->leaveCart($active);
        $this->disable();

        $this->artisan('carts:remind')->assertSuccessful();

        $this->assertSame([$active->user_id], CartReminderModel::pluck('user_id')->all());
        Mail::assertQueued(CartReminderMail::class, 1);
    }

    // C-08
    public function test_tai_khoan_vo_hieu_khong_nam_tren_bang_gio_treo(): void
    {
        $active = $this->makeUser(self::ACTIVE_EMAIL, 'conhoatdong');
        $this->leaveCart($this->disabled);
        $this->leaveCart($active);
        $this->disable();

        $rows = collect(app(OpenCartBoard::class)->rows())->map(fn (array $row) => $row['user']->user_id)->all();
        $this->assertSame([$active->user_id], $rows);

        $this->actingAs($this->admin())->get(route('open_cart.index'))
            ->assertOk()
            ->assertSee(self::ACTIVE_EMAIL)
            ->assertDontSee($this->disabled->email);
    }

    // C-08
    public function test_admin_khong_tang_ma_duoc_cho_tai_khoan_vo_hieu(): void
    {
        $this->leaveCart($this->disabled);
        $this->disable();

        $response = $this->actingAs($this->admin())->post(route('open_cart.offer', $this->disabled->user_id), [
            'coupon_percent' => 10, 'coupon_days' => 5, 'min_order' => 0, 'max_discount' => null,
        ]);

        $response->assertRedirect();
        $this->assertSame(0, CouponModel::count());
        $this->assertSame(0, CartReminderModel::count());
        Mail::assertNothingQueued();
        $this->assertNotSame('Đã tặng mã và gửi email cho khách.', session('message'));
    }

    // C-08
    public function test_chien_dich_khong_toi_tai_khoan_vo_hieu(): void
    {
        $active = $this->customer();
        $this->inSegment($active, CustomerSegment::AtRisk);
        $this->inSegment($this->disabled, CustomerSegment::AtRisk);
        $this->disable();

        $reachable = app(SendCampaignAction::class)->reachable(CustomerSegment::AtRisk);

        $this->assertSame([$active->user_id], $reachable->pluck('user_id')->all());

        app(SendCampaignAction::class)->execute(CustomerSegment::AtRisk, [
            'name' => 'Mời quay lại', 'percent' => 15, 'min_order' => 0, 'max_discount' => null, 'days' => 7,
            'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
        ], [$active->user_id, $this->disabled->user_id], $active->user_id);

        Mail::assertQueued(CampaignMail::class, 1);
        Mail::assertNotQueued(CampaignMail::class, fn (CampaignMail $mail) => $mail->hasTo($this->disabled->email));
    }
}

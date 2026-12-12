<?php

namespace Tests\Feature;

use App\Models\UserModel;
use App\Services\ShopSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Signing in through Google or Facebook: a first visit makes the account, a
 * later one finds it, and an email already used another way is turned away.
 */
class SocialLoginTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    /**
     * @param  array<string, mixed>  $raw
     */
    private function provider(string $driver, string $id, ?string $email, string $name = 'Trần Văn B', array $raw = []): void
    {
        $user = (new SocialUser)->setRaw($raw)->map(['id' => $id, 'name' => $name, 'email' => $email, 'avatar' => 'https://example.test/a.png']);

        $socialite = Mockery::mock(AbstractProvider::class);
        $socialite->shouldReceive('stateless')->andReturnSelf();
        $socialite->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with($driver)->andReturn($socialite);
    }

    public function test_mac_dinh_trang_dang_nhap_hien_ca_nut_google_va_facebook(): void
    {
        $this->get(route('user.login'))
            ->assertOk()
            ->assertSee(route('login_google'), false)
            ->assertSee(route('login_facebook'), false);
    }

    public function test_tat_google_thi_trang_dang_nhap_chi_con_nut_facebook(): void
    {
        app(ShopSettings::class)->setSocialLogin(['facebook' => true]);

        $this->get(route('user.login'))
            ->assertOk()
            ->assertDontSee(route('login_google'), false)
            ->assertDontSee('Đăng nhập bằng Google')
            ->assertSee(route('login_facebook'), false);
    }

    public function test_tat_ca_hai_thi_trang_dang_nhap_khong_con_nut_mang_xa_hoi(): void
    {
        app(ShopSettings::class)->setSocialLogin([]);

        $this->get(route('user.login'))
            ->assertOk()
            ->assertDontSee(route('login_google'), false)
            ->assertDontSee(route('login_facebook'), false);
    }

    public function test_tat_facebook_thi_duong_dan_dang_nhap_facebook_bi_chan(): void
    {
        app(ShopSettings::class)->setSocialLogin(['google' => true]);
        Socialite::shouldReceive('driver')->never();

        $this->get(route('login_facebook'))
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Đăng nhập bằng Facebook đang tạm tắt, vui lòng đăng nhập bằng email và mật khẩu.');
    }

    public function test_tat_google_thi_khach_quay_ve_tu_google_khong_dang_nhap_duoc(): void
    {
        app(ShopSettings::class)->setSocialLogin(['facebook' => true]);
        Socialite::shouldReceive('driver')->never();

        $this->get('/auth/google/callback')
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Đăng nhập bằng Google đang tạm tắt, vui lòng đăng nhập bằng email và mật khẩu.');

        $this->assertGuest();
        $this->assertSame(0, UserModel::count());
    }

    public function test_bat_lai_google_thi_dang_nhap_google_hoat_dong_tro_lai(): void
    {
        app(ShopSettings::class)->setSocialLogin([]);
        app(ShopSettings::class)->setSocialLogin(['google' => true, 'facebook' => true]);
        $this->provider('google', 'g-456', 'batlai@example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertAuthenticatedAs(UserModel::where('email', 'batlai@example.test')->firstOrFail());
    }

    public function test_lan_dau_dang_nhap_google_thi_tao_tai_khoan(): void
    {
        $this->provider('google', 'g-123', 'moi@example.test');

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $user = UserModel::where('email', 'moi@example.test')->firstOrFail();
        $this->assertSame('g-123', $user->google_id);
        $this->assertAuthenticatedAs($user);
    }

    public function test_google_xac_nhan_email_thi_tai_khoan_moi_da_xac_minh_email(): void
    {
        $this->provider('google', 'g-123', 'moi@example.test', raw: ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertNotNull(UserModel::where('email', 'moi@example.test')->firstOrFail()->email_verified_at);
    }

    public function test_google_khong_xac_nhan_email_thi_tai_khoan_moi_chua_xac_minh(): void
    {
        $this->provider('google', 'g-123', 'moi@example.test', raw: ['email_verified' => false]);

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertNull(UserModel::where('email', 'moi@example.test')->firstOrFail()->email_verified_at);
    }

    public function test_facebook_khong_gui_co_xac_minh_thi_tai_khoan_moi_chua_xac_minh(): void
    {
        $this->provider('facebook', 'f-123', 'moi@example.test');

        $this->get('/auth/facebook/callback')->assertRedirect(route('home.page'));

        $this->assertNull(UserModel::where('email', 'moi@example.test')->firstOrFail()->email_verified_at);
    }

    public function test_tai_khoan_google_cu_chua_xac_minh_dang_nhap_lai_thi_duoc_xac_minh(): void
    {
        $existing = $this->makeUser(email: 'cu@example.test');
        $existing->google_id = 'g-9';
        $existing->email_verified_at = null;
        $existing->save();
        $this->provider('google', 'g-9', 'cu@example.test', raw: ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertNotNull($existing->fresh()->email_verified_at);
    }

    public function test_da_doi_sang_email_khac_thi_dang_nhap_google_khong_xac_minh_email_moi(): void
    {
        $existing = $this->makeUser(email: 'moi-doi@example.test');
        $existing->google_id = 'g-9';
        $existing->email_verified_at = null;
        $existing->save();
        $this->provider('google', 'g-9', 'cu@example.test', raw: ['email_verified' => true]);

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertNull($existing->fresh()->email_verified_at);
    }

    public function test_lan_sau_dang_nhap_facebook_thi_vao_dung_tai_khoan_cu(): void
    {
        $existing = $this->makeUser(email: 'cu@example.test');
        $existing->facebook_id = 'f-9';
        $existing->save();
        $this->provider('facebook', 'f-9', 'cu@example.test', 'Tên Mới');

        $this->get('/auth/facebook/callback')->assertRedirect(route('home.page'));

        $this->assertAuthenticatedAs($existing);
        $this->assertSame('Tên Mới', $existing->fresh()->name);
        $this->assertSame(1, UserModel::count());
    }

    public function test_email_da_dang_ky_cach_khac_thi_khong_cho_dang_nhap(): void
    {
        $this->makeUser(email: 'trung@example.test');
        $this->provider('google', 'g-555', 'trung@example.test');

        $this->get('/auth/google/callback')
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Email này đã được đăng ký bằng phương thức khác.');

        $this->assertGuest();
    }

    public function test_dang_nhap_facebook_khong_co_email_bao_ro_loi(): void
    {
        $this->provider('facebook', 'f-1', null);

        $this->get('/auth/facebook/callback')
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Tài khoản Facebook của bạn không chia sẻ email. Vui lòng cho phép chia sẻ email hoặc đăng ký bằng email.');

        $this->assertGuest();
        $this->assertSame(0, UserModel::count());
    }

    public function test_dang_nhap_facebook_khong_co_email_nhung_da_lien_ket_van_vao_duoc(): void
    {
        $existing = $this->makeUser(email: 'cu@example.test');
        $existing->facebook_id = 'f-9';
        $existing->save();
        $this->provider('facebook', 'f-9', null);

        $this->get('/auth/facebook/callback')->assertRedirect(route('home.page'));

        $this->assertAuthenticatedAs($existing);
    }

    public function test_email_da_gan_tai_khoan_google_khac_bao_ro_loi(): void
    {
        $existing = $this->makeUser(email: 'trung@example.test');
        $existing->google_id = 'g-cu';
        $existing->save();
        $this->provider('google', 'g-moi', 'trung@example.test');

        $this->get('/auth/google/callback')
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Email này đã gắn với một tài khoản Google khác. Vui lòng đăng nhập bằng đúng tài khoản đó, hoặc dùng "Quên mật khẩu" để đặt mật khẩu cho email này.');

        $this->assertGuest();
        $this->assertSame(1, UserModel::count());
    }

    public function test_nha_cung_cap_loi_thi_bao_khong_dang_nhap_duoc(): void
    {
        Socialite::shouldReceive('driver')->with('facebook')->andThrow(new \RuntimeException('boom'));

        $this->get('/auth/facebook/callback')
            ->assertRedirect(route('user.login'))
            ->assertSessionHas('message', 'Không đăng nhập được bằng Facebook, vui lòng thử lại.');
    }
}

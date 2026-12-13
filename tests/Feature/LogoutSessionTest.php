<?php

namespace Tests\Feature;

use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\ProductQuantityModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\ShoeSizeMemory;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialUser;
use Mockery;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * One browser, two people. Logging out ends the first person's visit, so the
 * next one finds nothing of theirs; logging in is still how a guest's cart and
 * history become the account's.
 */
class LogoutSessionTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const PASSWORD = 'SecretPass123!';

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const SIZE_44 = 4;

    private UserModel $first;

    private UserModel $next;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        Http::preventStrayRequests();
        Mail::fake();
        $this->seedLookupTables();
        DB::table('category')->insertOrIgnore([
            'cate_id' => 2, 'cate_name' => 'Phụ kiện', 'cate_slug' => 'phu-kien', 'cate_sort' => 2, 'cate_hidden' => 1,
        ]);
        DB::table('size')->insertOrIgnore(['size_id' => self::SIZE_44, 'size' => '44', 'size_hidden' => 1]);
        // LoginRequest only takes a gmail address.
        $this->first = $this->withPassword($this->makeUser('nguoidau@gmail.com', 'nguoidau'));
        $this->next = $this->withPassword($this->makeUser('nguoisau@gmail.com', 'nguoisau'));
        $this->makeAddress($this->next);
        $this->product = $this->makeProduct(slug: 'giay-may-chung');
        $this->withCookie(UserEventLog::COOKIE, self::VISITOR);
    }

    private function withPassword(UserModel $user): UserModel
    {
        $user->password = Hash::make(self::PASSWORD);
        $user->save();

        return $user;
    }

    /**
     * Does to the visitor cookie what the browser would on reading the
     * response, so nothing here assumes the cookie was dropped.
     */
    private function asBrowser(TestResponse $response): TestResponse
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() !== UserEventLog::COOKIE) {
                continue;
            }

            if ($cookie->isCleared()) {
                unset($this->defaultCookies[UserEventLog::COOKIE]);
            } else {
                $this->withCookie(UserEventLog::COOKIE, (string) $response->getCookie(UserEventLog::COOKIE)?->getValue());
            }
        }

        return $response;
    }

    private function logIn(UserModel $user): TestResponse
    {
        return $this->asBrowser($this->post(route('user.login_post'), ['email' => $user->email, 'password' => self::PASSWORD]));
    }

    private function logOut(): TestResponse
    {
        return $this->asBrowser($this->get(route('user.logout')));
    }

    private function visit(string $url): TestResponse
    {
        return $this->asBrowser($this->get($url));
    }

    private function addToCart(ProductModel $product, int $colorId = 1, int $sizeId = 1): void
    {
        $this->asBrowser($this->from('/san-pham/'.$product->pro_slug)->post(route('addProduct.cart', $product->pro_slug), [
            'action' => 'stay', 'quantity' => 1, 'options-color' => $colorId, 'options-size' => $sizeId,
        ]));
    }

    private function sessionWithEverything(): CouponModel
    {
        $coupon = CouponModel::create([
            'coupon_name' => 'Giảm 20%', 'coupon_code' => 'SALE20', 'coupon_value' => 20,
            'coupon_quantity' => 1, 'coupon_used' => 0, 'coupon_condition' => 0,
            'coupon_start' => now()->subDay()->toDateString(), 'coupon_end' => now()->addDay()->toDateString(),
        ]);
        $this->withSession([
            'cart' => [$this->cartLine($this->product)],
            'coupon_data' => $coupon,
            ShoeSizeMemory::SESSION_KEY => 44,
        ]);

        return $coupon;
    }

    /**
     * @return array<int, int> what the last recommendation block of this kind showed
     */
    private function shown(string $source, UserModel $to): array
    {
        return Event::where('event_type', Event::RECOMMEND)->where('user_id', $to->user_id)->latest('event_id')->get()
            ->first(fn (Event $event) => $event->meta['source'] === $source)?->meta['pro_ids'] ?? [];
    }

    // -------------------------------------------------------- what logout leaves

    // B-02, B-03/C-16
    public function test_dang_xuat_xoa_gio_ma_giam_gia_va_size_khoi_session(): void
    {
        $this->logIn($this->first);
        $this->sessionWithEverything();

        $this->logOut()->assertRedirect(route('user.login'));

        $this->assertGuest();
        $this->assertNull(session('cart'));
        $this->assertNull(session('coupon_data'));
        $this->assertNull(session(ShoeSizeMemory::SESSION_KEY));
    }

    // B-03/C-16
    public function test_nguoi_ke_tiep_thay_gio_trong(): void
    {
        $this->logIn($this->first);
        $this->sessionWithEverything();
        $this->logOut();

        $this->visit(route('product.cart'))->assertRedirect('/gio-hang-trong');
    }

    // B-03/C-16
    public function test_nguoi_ke_tiep_khong_dung_duoc_ma_cua_nguoi_truoc(): void
    {
        $this->logIn($this->first);
        $coupon = $this->sessionWithEverything();
        $this->logOut();
        $this->logIn($this->next);

        $this->withSession(['cart' => [$this->cartLine($this->product)]])
            ->post(route('product.checkoutPOST'), ['payment' => 'cod'])
            ->assertRedirect(route('success.checkout'));

        $this->assertSame(0, (int) OrderModel::firstOrFail()->order_coupon_value);
        $this->assertSame(1, (int) $coupon->fresh()->coupon_quantity);
    }

    // B-02
    public function test_size_da_do_cua_nguoi_truoc_khong_sang_khach_sau(): void
    {
        $this->logIn($this->first);
        $this->sessionWithEverything();
        $this->logOut();

        $this->visit(route('foot.show'))->assertExactJson(['size' => null, 'source' => null]);

        $this->logIn($this->next);
        $this->visit(route('foot.show'))->assertExactJson(['size' => null, 'source' => null]);
        $this->assertNull($this->next->fresh()->shoe_size, 'Không được ghi size người trước vào tài khoản người sau');
    }

    // ------------------------------------------------------------ the visitor id

    // B-01
    public function test_dang_xuat_lam_het_han_cookie_khach(): void
    {
        $this->logIn($this->first);

        $this->logOut()->assertCookieExpired(UserEventLog::COOKIE);
    }

    // B-01
    public function test_nguoi_ke_tiep_duoc_cap_ma_khach_moi(): void
    {
        $this->logIn($this->first);
        $this->logOut();

        $next = $this->visit('/san-pham')->assertOk();

        $this->assertNotNull($next->getCookie(UserEventLog::COOKIE), 'Phải cấp mã khách mới');
        $this->assertNotSame(self::VISITOR, $next->getCookie(UserEventLog::COOKIE)->getValue());
    }

    // B-01
    public function test_nguoi_sau_khong_thay_mau_size_va_san_pham_da_xem_cua_nguoi_truoc(): void
    {
        $current = $this->makeProduct(slug: 'dang-xem');
        $viewed = $this->makeProduct(price: 90_000, slug: 'nguoi-truoc-da-xem');
        // Same price as the page, another category, and only in red: on the
        // shelf solely because of who likes red.
        $red = $this->makeProduct(slug: 'chi-co-mau-do');
        $red->cate_id = 2;
        $red->save();
        ProductQuantityModel::where('pro_id', $red->pro_id)->update(['color_id' => 2, 'size_id' => self::SIZE_44]);

        $this->logIn($this->first);
        $this->visit('/san-pham/nguoi-truoc-da-xem');
        $this->addToCart($red, colorId: 2, sizeId: self::SIZE_44);
        $this->visit(route('product.recommendations', 'dang-xem'))->assertOk();
        $this->assertContains($viewed->pro_id, $this->shown('recent', $this->first), 'Người trước phải thấy lịch sử của chính mình');
        $this->assertContains($red->pro_id, $this->shown('similar', $this->first), 'Người trước phải được gợi ý theo màu của mình');

        $this->logOut();
        $this->logIn($this->next);
        $this->visit(route('product.recommendations', $current->pro_slug))->assertOk();

        $this->assertSame([], $this->shown('recent', $this->next));
        $this->assertNotContains($red->pro_id, $this->shown('similar', $this->next));
        $this->visit(route('foot.show'))->assertExactJson(['size' => null, 'source' => null]);
    }

    // B-01: a row under the first person's old id must not follow the browser to
    // the next account. It stands for a request still in flight at logout.
    public function test_su_kien_duoi_ma_khach_cu_khong_thanh_cua_nguoi_sau(): void
    {
        $this->logIn($this->first);
        $this->logOut();
        Event::create([
            'session_id' => self::VISITOR, 'user_id' => null, 'event_type' => Event::VIEW_PRODUCT,
            'pro_id' => $this->product->pro_id, 'created_at' => now(),
        ]);

        $this->logIn($this->next);

        $this->assertSame(0, Event::where('event_type', Event::VIEW_PRODUCT)->where('user_id', $this->next->user_id)->count());
    }

    // B-01 guard: under the new id this cannot be told apart from the next person
    // browsing as a guest, so it is theirs like any guest's history.
    public function test_khach_xem_sau_khi_dang_xuat_duoc_nguoi_dang_nhap_sau_nhan(): void
    {
        $this->logIn($this->first);
        $this->logOut();
        $this->visit('/san-pham/giay-may-chung');

        $this->logIn($this->next);

        $this->assertSame(1, Event::where('event_type', Event::VIEW_PRODUCT)->where('user_id', $this->next->user_id)->count());
    }

    // ------------------------------------------------------ what must keep working

    // B-03/C-16 guard: checkout asks a guest to log in, so the cart has to survive it.
    public function test_khach_chua_tung_dang_nhap_giu_gio_qua_lan_dang_nhap(): void
    {
        $this->addToCart($this->product);

        $this->logIn($this->next)->assertRedirect(route('home.page'));

        $this->assertCount(1, session('cart'));
        $this->visit(route('product.checkout'))->assertOk();
    }

    // B-01 guard
    public function test_lich_su_khach_van_duoc_nhan_khi_dang_nhap(): void
    {
        $this->visit('/san-pham/giay-may-chung');
        $this->assertSame(1, Event::where('event_type', Event::VIEW_PRODUCT)->whereNull('user_id')->count());

        $this->logIn($this->next);

        $this->assertSame(1, Event::where('event_type', Event::VIEW_PRODUCT)->where('user_id', $this->next->user_id)->count());
    }

    // B-03/C-16 guard: the cart was theirs, so the reminder still is.
    public function test_nguoi_dang_xuat_van_duoc_nhac_gio_cua_minh(): void
    {
        $this->logIn($this->first);
        $this->addToCart($this->product);
        $this->logOut();

        $this->travel(5)->hours();
        $this->artisan('carts:remind')->assertSuccessful();

        $reminder = CartReminderModel::firstOrFail();
        $this->assertSame($this->first->user_id, $reminder->user_id);
        $this->assertSame($this->product->pro_id, $reminder->lines[0]['pro_id']);
    }

    // ------------------------------------------------- a size measured as a guest

    // B-08
    public function test_khach_do_chan_roi_dang_nhap_thi_luu_size_vao_tai_khoan(): void
    {
        $this->postJson(route('foot.store'), ['size' => 43])->assertOk();

        $this->logIn($this->next);

        $this->assertSame(43, (int) $this->next->fresh()->shoe_size);
    }

    // B-08
    public function test_khach_do_chan_roi_dang_nhap_google_thi_luu_size_vao_tai_khoan(): void
    {
        $this->next->google_id = 'g-1';
        $this->next->save();
        $profile = (new SocialUser)->map(['id' => 'g-1', 'name' => 'Người Sau', 'email' => $this->next->email, 'avatar' => 'https://example.test/a.png']);
        $google = Mockery::mock(AbstractProvider::class);
        $google->shouldReceive('user')->andReturn($profile);
        Socialite::shouldReceive('driver')->with('google')->andReturn($google);
        $this->postJson(route('foot.store'), ['size' => 43])->assertOk();

        $this->get('/auth/google/callback')->assertRedirect(route('home.page'));

        $this->assertAuthenticatedAs($this->next);
        $this->assertSame(43, (int) $this->next->fresh()->shoe_size);
    }

    // B-08 guard
    public function test_tai_khoan_da_co_size_giu_size_cua_minh_khi_khach_do_khac(): void
    {
        $this->next->shoe_size = 41;
        $this->next->save();
        $this->postJson(route('foot.store'), ['size' => 43])->assertOk();

        $this->logIn($this->next);

        $this->assertSame(41, (int) $this->next->fresh()->shoe_size);
        $this->visit(route('foot.show'))->assertExactJson(['size' => 41, 'source' => 'measured']);
    }
}

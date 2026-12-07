<?php

namespace Tests\Feature;

use App\Models\DataConsentModel;
use App\Models\UserEventModel as Event;
use App\Services\DataConsent;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The data collection notice: nothing is tracked until the visitor agrees,
 * and every choice is kept as proof.
 */
class DataConsentTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
    }

    private function choose(string $choice, array $extra = []): TestResponse
    {
        return $this->postJson(route('consent.store'), ['choice' => $choice] + $extra);
    }

    public function test_moi_trang_co_thong_bao_an_san_de_script_hien_khi_chua_chon(): void
    {
        $this->get(route('home.page'))
            ->assertOk()
            ->assertSee('<section class="cs" id="data-consent" role="region" aria-labelledby="cs-title"', false)
            ->assertSee('data-cookie="'.DataConsent::COOKIE.'" data-version="'.DataConsent::VERSION.'" hidden>', false)
            ->assertSee('<form action="'.route('consent.store').'" method="POST">', false)
            ->assertSee('Chỉ dùng cookie cần thiết')
            ->assertSee('href="'.route('policy.detail', 'chinh-sach-bao-mat').'"', false)
            ->assertSee('data-consent-open', false)
            ->assertSee('Cài đặt thu thập thông tin');
    }

    public function test_chua_chon_thi_khong_dat_cookie_nhan_dien_va_khong_ghi_nhat_ky(): void
    {
        $this->get(route('home.page'))
            ->assertOk()
            ->assertCookieMissing(UserEventLog::COOKIE);

        $this->assertSame(0, Event::count());
    }

    public function test_cookie_nhan_dien_cu_khi_chua_dong_y_bi_xoa_va_khong_ghi(): void
    {
        $this->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->get(route('home.page'))
            ->assertOk()
            ->assertCookieExpired(UserEventLog::COOKIE);

        $this->assertSame(0, Event::count());
    }

    public function test_da_dong_y_thi_duoc_ghi_nhat_ky(): void
    {
        $this->withTrackingConsent()
            ->get(route('home.page'))
            ->assertOk()
            ->assertCookieNotExpired(UserEventLog::COOKIE);

        $this->assertSame([Event::PAGE_VIEW], Event::pluck('event_type')->all());
    }

    public function test_dong_y_tat_ca_dat_cookie_script_doc_duoc_va_luu_bang_chung(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', 'TrinhDuyetThu/1.0')
            ->choose('all')
            ->assertNoContent();

        $cookie = $response->getCookie(DataConsent::COOKIE, false);
        $this->assertSame('1.1', $cookie->getValue());
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addYear()->timestamp, $cookie->getExpiresTime(), 5);

        $consent = DataConsentModel::sole();
        $this->assertTrue($consent->analytics);
        $this->assertSame(DataConsent::VERSION, $consent->notice_version);
        $this->assertNull($consent->user_id);
        $this->assertSame('203.0.113.7', $consent->ip);
        $this->assertSame('TrinhDuyetThu/1.0', $consent->user_agent);
    }

    public function test_chi_dung_cookie_can_thiet_xoa_cookie_nhan_dien_va_ngung_ghi(): void
    {
        $this->withTrackingConsent()->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->choose('necessary')
            ->assertNoContent()
            ->assertCookie(DataConsent::COOKIE, '1.0', false)
            ->assertCookieExpired(UserEventLog::COOKIE);

        $this->assertFalse(DataConsentModel::sole()->analytics);

        $this->withUnencryptedCookie(DataConsent::COOKIE, '1.0')->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->get(route('home.page'))
            ->assertOk();
        $this->assertSame(0, Event::count());
    }

    public function test_luu_lua_chon_theo_cong_tac(): void
    {
        $this->choose('custom', ['analytics' => '1'])->assertCookie(DataConsent::COOKIE, '1.1', false);
        $this->choose('custom')->assertCookie(DataConsent::COOKIE, '1.0', false);

        $this->assertSame([true, false], DataConsentModel::orderBy('consent_id')->pluck('analytics')->all());
    }

    public function test_khach_da_dang_nhap_luu_kem_tai_khoan(): void
    {
        $customer = $this->makeUser();

        $this->actingAs($customer)->choose('all')->assertNoContent();

        $this->assertSame($customer->user_id, DataConsentModel::sole()->user_id);
    }

    public function test_dong_y_theo_noi_dung_cu_khong_con_hieu_luc(): void
    {
        $this->withUnencryptedCookie(DataConsent::COOKIE, (DataConsent::VERSION - 1).'.1')
            ->get(route('home.page'))
            ->assertOk()
            ->assertCookieMissing(UserEventLog::COOKIE);

        $this->assertSame(0, Event::count());
    }

    public function test_lua_chon_khong_hop_le_bi_tu_choi(): void
    {
        $this->choose('tat-ca')->assertUnprocessable()->assertJsonValidationErrors(['choice' => 'Lựa chọn thu thập thông tin không hợp lệ.']);
        $this->choose('custom', ['analytics' => 'co'])->assertUnprocessable()->assertJsonValidationErrors('analytics');

        $this->assertSame(0, DataConsentModel::count());
    }

    public function test_gui_form_khong_qua_script_thi_quay_lai_trang_dang_xem(): void
    {
        $this->from(route('faq.page'))
            ->post(route('consent.store'), ['choice' => 'all'])
            ->assertRedirect(route('faq.page'))
            ->assertCookie(DataConsent::COOKIE, '1.1', false);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\CustomerSegment;
use App\Models\CampaignModel;
use App\Models\CampaignRecipientModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\OneUseCoupons;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Who and what counts as a shopper looking at a page: not a tool, not a link
 * preview, not the shop's own redirect and not an image tag pointing at "/".
 */
class VisitorNoiseTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';

    private const PAGE = '/san-pham/giay-xem';

    private const EMPTY_IMAGE = '/<img\b[^>]*\bsrc\s*=\s*["\'](?:https?:\/\/[^\/"\']+)?\/?["\'][^>]*>/i';

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        $this->seedLookupTables();
        $this->product = $this->makeProduct(slug: 'giay-xem');
    }

    private function asVisitor(): static
    {
        return $this->withCookie(UserEventLog::COOKIE, self::VISITOR);
    }

    private function views(): int
    {
        return (int) $this->product->fresh()->pro_views;
    }

    /**
     * @return list<string>
     */
    private function emptyImages(string $html): array
    {
        preg_match_all(self::EMPTY_IMAGE, $html, $tags);

        return $tags[0];
    }

    private function logged(string $type): int
    {
        return Event::where('event_type', $type)->count();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tools(): array
    {
        return [
            'curl' => ['curl/8.4.0'],
            'wget' => ['Wget/1.21.4'],
            'WhatsApp preview' => ['WhatsApp/2.23.20.0'],
            'python-requests' => ['python-requests/2.31.0'],
            'facebookexternalhit' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
            'meta-externalagent' => ['meta-externalagent/1.1'],
            'HeadlessChrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/130.0.0.0 Safari/537.36'],
            'Lighthouse' => ['Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse'],
            'Zalo preview' => ['Zalo-Link-Preview/1.0'],
            'Zalo preview liền chữ' => ['ZaloLinkPreview'],
            'không có agent' => [''],
        ];
    }

    // A-04
    #[DataProvider('tools')]
    public function test_cong_cu_khong_ghi_su_kien_va_khong_tang_luot_xem(string $agent): void
    {
        $this->withHeader('User-Agent', $agent)->get(self::PAGE)->assertOk();

        $this->assertSame(0, Event::count());
        $this->assertSame(0, $this->views());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function headAgents(): array
    {
        return ['trình duyệt' => [self::BROWSER], 'curl' => ['curl/8.4.0']];
    }

    // A-04
    #[DataProvider('headAgents')]
    public function test_request_head_khong_ghi_su_kien_va_khong_tang_luot_xem(string $agent): void
    {
        $this->withHeader('User-Agent', $agent)->call('HEAD', self::PAGE);

        $this->assertSame(0, Event::count());
        $this->assertSame(0, $this->views());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function people(): array
    {
        return [
            'trình duyệt' => [self::BROWSER],
            'client test của Laravel' => ['Symfony'],
            'Zalo Android' => ['Mozilla/5.0 (Linux; Android 12; SM-A525F Build/SP1A.210812.016; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/130.0.0.0 Mobile Safari/537.36 Zalo android/12110'],
            'Zalo iOS' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Zalo iOS/24.05'],
        ];
    }

    // A-04 guard
    #[DataProvider('people')]
    public function test_nguoi_that_van_duoc_ghi(string $agent): void
    {
        $this->withHeader('User-Agent', $agent)->get(self::PAGE)->assertOk();

        $this->assertSame(1, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
        $this->assertSame(1, $this->views());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function cubotPhones(): array
    {
        return [
            'chữ hoa' => ['Mozilla/5.0 (Linux; Android 11; CUBOT_X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36'],
            'chữ thường' => ['Mozilla/5.0 (Linux; Android 10; Cubot Note 20) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36'],
        ];
    }

    // A-12
    #[DataProvider('cubotPhones')]
    public function test_dien_thoai_cubot_la_nguoi_that(string $agent): void
    {
        $this->withHeader('User-Agent', $agent)->get(self::PAGE)->assertOk();

        $this->assertSame(1, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function crawlers(): array
    {
        return [
            'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
            'GPTBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'],
            'AhrefsBot' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'],
        ];
    }

    // A-12, A-04: no event already holds today; the view counter is what fails.
    #[DataProvider('crawlers')]
    public function test_bot_tim_kiem_van_khong_ghi_su_kien(string $agent): void
    {
        $this->withHeader('User-Agent', $agent)->get(self::PAGE)->assertOk();

        $this->assertSame(0, Event::count());
        $this->assertSame(0, $this->views());
    }

    /**
     * What the browser does after the form: the redirect keeps the page's own
     * referrer, so only the flash the redirect carries tells this load apart
     * from a reload.
     */
    private function postFormAndFollow(array $form): void
    {
        $location = $this->from(self::PAGE)
            ->post(route('addProduct.cart', 'giay-xem'), $form + ['action' => 'stay', 'options-color' => 1, 'options-size' => 1])
            ->assertRedirect()
            ->headers->get('Location');

        $this->get((string) $location)->assertOk();
    }

    // A-06
    public function test_quay_lai_sau_khi_them_gio_khong_ghi_them_luot_xem(): void
    {
        $this->asVisitor()->get(self::PAGE)->assertOk();

        $this->postFormAndFollow(['quantity' => 1]);
        $this->postFormAndFollow(['quantity' => 1]);

        $this->assertSame(1, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
        $this->assertSame(1, $this->views());
        $this->assertSame(2, $this->logged(Event::ADD_CART));
    }

    // A header holding bytes that are not UTF-8 is for MySQL to refuse; the event
    // and the log must not pay for it.
    public function test_referer_loi_ma_hoa_van_ghi_duoc_su_kien(): void
    {
        $this->asVisitor()->withHeader('Referer', "http://x.test/\xC3(")->get(self::PAGE)->assertOk();

        $event = Event::where('event_type', Event::VIEW_PRODUCT)->firstOrFail();
        $this->assertTrue(mb_check_encoding((string) $event->referrer, 'UTF-8'));
    }

    // Valid UTF-8, but four bytes to a character is more than the column takes on MySQL.
    public function test_referer_co_ky_tu_bon_byte_van_ghi_duoc_su_kien(): void
    {
        $this->asVisitor()->withHeader('Referer', 'http://x.test/giày👟')->get(self::PAGE)->assertOk();

        $event = Event::where('event_type', Event::VIEW_PRODUCT)->firstOrFail();
        $this->assertSame('http://x.test/giày', $event->referrer);
    }

    // A-06 guard: "Mua hàng" goes on to another page, which is a page of its own.
    public function test_mua_hang_chuyen_sang_gio_van_ghi_luot_xem_trang_gio(): void
    {
        $this->asVisitor()->get(self::PAGE)->assertOk();

        $this->asVisitor()->from(self::PAGE)->post(route('addProduct.cart', 'giay-xem'), [
            'quantity' => 1, 'options-color' => 1, 'options-size' => 1,
        ])->assertRedirect('/gio-hang');
        $this->asVisitor()->get('/gio-hang')->assertOk();

        $this->assertSame(2, $this->logged(Event::PAGE_VIEW));
    }

    // A-06
    public function test_quay_lai_sau_khi_bi_tu_choi_khong_ghi_them_luot_xem(): void
    {
        $this->asVisitor()->get(self::PAGE)->assertOk();

        $this->postFormAndFollow(['quantity' => 999]);

        $this->assertSame(1, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
        $this->assertSame(1, $this->views());
    }

    // A-06 guard
    public function test_tu_mo_lai_trang_sau_khi_them_gio_van_ghi_luot_xem(): void
    {
        $this->asVisitor()->get(self::PAGE)->assertOk();
        $this->postFormAndFollow(['quantity' => 1]);

        $this->get(self::PAGE)->assertOk();

        $this->assertGreaterThanOrEqual(2, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame($this->logged(Event::VIEW_PRODUCT), $this->views());
    }

    // A-06 guard
    public function test_tu_mo_trang_nhieu_lan_deu_ghi_luot_xem(): void
    {
        $this->asVisitor()->get(self::PAGE)->assertOk();
        $this->get(self::PAGE)->assertOk();
        $this->get(self::PAGE)->assertOk();

        $this->assertSame(3, $this->logged(Event::VIEW_PRODUCT));
        $this->assertSame(3, $this->logged(Event::PAGE_VIEW));
        $this->assertSame(3, $this->views());
    }

    // A-06
    public function test_gui_o_tim_kiem_rong_tu_trang_ket_qua_khong_ghi_them_luot_tim(): void
    {
        $results = '/san-pham?keyword=xem';
        $this->asVisitor()->get($results)->assertOk();

        $this->from($results)->get('/san-pham?keyword=')->assertOk();

        $this->assertSame(1, $this->logged(Event::SEARCH));
    }

    // A-06 guard
    public function test_tim_tu_khoa_moi_tu_trang_ket_qua_van_ghi_luot_tim(): void
    {
        $this->asVisitor()->get('/san-pham?keyword=xem')->assertOk();

        $this->from('/san-pham?keyword=xem')->get('/san-pham?keyword=giay')->assertOk();

        $this->assertSame(2, $this->logged(Event::SEARCH));
    }

    // A-06 guard: the flash on this redirect is not a sign of a page being reloaded.
    public function test_trang_den_tu_link_co_flash_van_ghi_luot_xem_trang(): void
    {
        $customer = $this->makeUser();
        $campaign = CampaignModel::create([
            'name' => 'Mời quay lại', 'segment' => CustomerSegment::AtRisk->value, 'percent' => 15,
            'max_discount' => null, 'days' => 7, 'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
            'sent_by' => $customer->user_id,
        ]);
        $recipient = CampaignRecipientModel::create([
            'campaign_id' => $campaign->id,
            'user_id' => $customer->user_id,
            'coupon_id' => app(OneUseCoupons::class)->create('Quà', 'UUDAI', ['percent' => 15, 'days' => 7, 'min_order' => 0, 'max_discount' => null], $customer->user_id)->coupon_id,
            'token' => Str::random(40),
            'sent_at' => now(),
        ]);

        $location = $this->asVisitor()->get(route('campaign.visit', $recipient->token))
            ->assertRedirect(route('product.page'))
            ->assertSessionHas('message')
            ->headers->get('Location');
        $this->get((string) $location)->assertOk();

        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
    }

    // A-08: asset('') prints the site root, so the browser loads the home page as an image.
    public function test_trang_admin_khong_co_the_img_rong_khi_chua_co_anh_dai_dien(): void
    {
        $admin = $this->makeUser(email: 'admin@example.test', username: 'quantri', role: 1);
        $admin->givePermissionTo(Permission::findOrCreate('Thống kê truy cập', 'web'));
        $this->assertNull($admin->user_img);

        $html = (string) $this->actingAs($admin)->get(route('admin.behaviour'))->assertOk()->getContent();

        $this->assertSame([], $this->emptyImages($html));
    }

    // A-08
    public function test_chi_tiet_bai_viet_khong_co_the_img_rong(): void
    {
        DB::table('cate_news')->insert([
            'cate_news_id' => 1, 'cate_news_name' => 'Tin tức', 'cate_news_slug' => 'tin-tuc', 'cate_news_sort' => 1,
        ]);
        DB::table('news')->insert([
            'news_title' => 'Bài viết', 'news_slug' => 'bai-viet', 'news_summarize' => 'Tóm tắt', 'news_content' => 'Nội dung',
            'news_hidden' => 1, 'news_img' => 'uploads/bai-viet.jpg', 'post_date' => now()->toDateString(), 'cate_news_id' => 1,
        ]);

        $html = (string) $this->get(route('news.detail', 'bai-viet'))->assertOk()->getContent();

        $this->assertSame([], $this->emptyImages($html));
    }

    // A-08
    public function test_request_tai_anh_khong_ghi_luot_xem_trang(): void
    {
        $this->asVisitor()->withHeader('Sec-Fetch-Dest', 'image')->get('/')->assertOk();

        $this->assertSame(0, $this->logged(Event::PAGE_VIEW));
    }

    // A-08 guard
    public function test_mo_trang_binh_thuong_van_ghi_luot_xem_trang(): void
    {
        $this->asVisitor()->withHeader('Sec-Fetch-Dest', 'document')->get('/')->assertOk();

        $this->assertSame(1, $this->logged(Event::PAGE_VIEW));
    }
}

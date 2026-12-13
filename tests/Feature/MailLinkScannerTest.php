<?php

namespace Tests\Feature;

use App\Enums\CustomerSegment;
use App\Models\CampaignModel;
use App\Models\CampaignRecipientModel;
use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\OneUseCoupons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Mail systems scan every link and image in an email before the customer sees
 * it. A scan is not the customer opening or clicking anything.
 */
class MailLinkScannerTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

    private const SCANNER = 'Mozilla/5.0 (compatible; Barracudabot/1.0; +https://www.barracuda.com)';

    // Contains "bot", which is what a filter on that word alone would catch.
    private const CUBOT_PHONE = 'Mozilla/5.0 (Linux; Android 11; CUBOT_X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';

    private const GMAIL_IMAGE_PROXY = 'Mozilla/5.0 (Windows NT 5.1; rv:11.0) Gecko Firefox/11.0 (via ggpht.com GoogleImageProxy)';

    private UserModel $customer;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seedLookupTables();
        $this->customer = $this->makeUser();
        $this->product = $this->makeProduct(slug: 'giay-quet');
    }

    /**
     * The reminder that carries a coupon, so a restore has both things to do.
     * The admin who gives it logs out again: the scan comes from outside.
     */
    private function reminder(): CartReminderModel
    {
        Event::create([
            'session_id' => str_pad('phien', 40, '0'),
            'user_id' => $this->customer->user_id,
            'event_type' => Event::ADD_CART,
            'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => 1, 'price' => 1_000_000],
            'created_at' => now()->subHours(5),
        ]);
        $admin = $this->makeUser('admin@example.test', 'quantri', role: 1);
        $admin->givePermissionTo(
            Permission::findOrCreate('Quản trị Đơn hàng', 'web'),
            Permission::findOrCreate('Quản trị Mã giảm giá', 'web'),
        );
        $this->actingAs($admin)->post(route('open_cart.offer', $this->customer->user_id), [
            'coupon_percent' => 10, 'coupon_days' => 5, 'min_order' => 0, 'max_discount' => null,
        ])->assertRedirect();
        auth()->guard('web')->logout();

        return CartReminderModel::where('step', CartReminderModel::OFFER)->firstOrFail();
    }

    private function recipient(): CampaignRecipientModel
    {
        $campaign = CampaignModel::create([
            'name' => 'Mời quay lại', 'segment' => CustomerSegment::AtRisk->value, 'percent' => 15,
            'max_discount' => null, 'days' => 7, 'subject' => 'Tặng bạn mã', 'message' => 'Đã lâu bạn chưa ghé.',
            'sent_by' => $this->customer->user_id,
        ]);

        return CampaignRecipientModel::create([
            'campaign_id' => $campaign->id,
            'user_id' => $this->customer->user_id,
            'coupon_id' => $this->coupon('UUDAI')->coupon_id,
            'token' => Str::random(40),
            'sent_at' => now(),
        ]);
    }

    private function coupon(string $prefix): CouponModel
    {
        return app(OneUseCoupons::class)->create('Quà', $prefix, ['percent' => 10, 'days' => 5, 'min_order' => 0, 'max_discount' => null], $this->customer->user_id);
    }

    private function headFromBrowser(string $url): TestResponse
    {
        return $this->withHeader('User-Agent', self::BROWSER)->call('HEAD', $url);
    }

    private function open(string $url, string $agent): TestResponse
    {
        return $this->withHeader('User-Agent', $agent)->get($url);
    }

    private function assertUntouched(CartReminderModel|CampaignRecipientModel $row): void
    {
        $this->assertNull($row->fresh()->opened_at, 'Máy quét không phải khách mở mail');
        $this->assertNull($row->fresh()->clicked_at, 'Máy quét không phải khách bấm link');
        $this->assertEmpty(session('cart'), 'Máy quét không được khôi phục giỏ');
        $this->assertNull(session('coupon_data'), 'Máy quét không được áp mã');
    }

    // ------------------------------------------------------------- the reminder

    // C-04
    public function test_head_len_link_khoi_phuc_khong_tinh_la_bam(): void
    {
        $reminder = $this->reminder();

        $this->headFromBrowser(route('cart.restore', $reminder->token));

        $this->assertUntouched($reminder);
    }

    // C-04
    public function test_head_len_anh_theo_doi_nhac_gio_khong_tinh_la_mo(): void
    {
        $reminder = $this->reminder();

        $this->headFromBrowser(route('cart.reminder.opened', $reminder->token));

        $this->assertUntouched($reminder);
    }

    // C-04
    public function test_bot_mo_link_khoi_phuc_khong_tinh_la_bam(): void
    {
        $reminder = $this->reminder();

        $this->open(route('cart.restore', $reminder->token), self::SCANNER);

        $this->assertUntouched($reminder);
    }

    // C-04
    public function test_bot_tai_anh_theo_doi_nhac_gio_khong_tinh_la_mo(): void
    {
        $reminder = $this->reminder();

        $this->open(route('cart.reminder.opened', $reminder->token), self::SCANNER)->assertOk();

        $this->assertUntouched($reminder);
    }

    // C-04 guard
    public function test_trinh_duyet_that_mo_link_khoi_phuc_van_tinh(): void
    {
        $reminder = $this->reminder();

        $this->open(route('cart.restore', $reminder->token), self::BROWSER)->assertRedirect(route('product.cart'));

        $this->assertNotNull($reminder->fresh()->clicked_at);
        $this->assertNotNull($reminder->fresh()->opened_at);
        $this->assertCount(1, session('cart'));
        $this->assertSame($reminder->coupon_id, session('coupon_data')->coupon_id);
    }

    // C-04 guard: Gmail fetches every image through this proxy, so it is the
    // customer opening the mail and not a scan.
    public function test_proxy_anh_cua_gmail_van_tinh_la_mo(): void
    {
        $reminder = $this->reminder();

        $this->open(route('cart.reminder.opened', $reminder->token), self::GMAIL_IMAGE_PROXY)->assertOk();

        $this->assertNotNull($reminder->fresh()->opened_at);
    }

    // C-04 guard
    public function test_dien_thoai_cubot_mo_mail_nhac_gio_van_tinh_la_nguoi(): void
    {
        $reminder = $this->reminder();

        $this->open(route('cart.reminder.opened', $reminder->token), self::CUBOT_PHONE)->assertOk();
        $this->assertNotNull($reminder->fresh()->opened_at);

        $this->open(route('cart.restore', $reminder->token), self::CUBOT_PHONE)->assertRedirect(route('product.cart'));
        $this->assertNotNull($reminder->fresh()->clicked_at);
        $this->assertCount(1, session('cart'));
    }

    // ------------------------------------------------------------- the campaign

    // C-04
    public function test_head_len_link_chien_dich_khong_tinh_la_bam(): void
    {
        $recipient = $this->recipient();

        $this->headFromBrowser(route('campaign.visit', $recipient->token));

        $this->assertUntouched($recipient);
    }

    // C-04
    public function test_head_len_anh_theo_doi_chien_dich_khong_tinh_la_mo(): void
    {
        $recipient = $this->recipient();

        $this->headFromBrowser(route('campaign.opened', $recipient->token));

        $this->assertUntouched($recipient);
    }

    // C-04
    public function test_bot_mo_link_chien_dich_khong_tinh_la_bam(): void
    {
        $recipient = $this->recipient();

        $this->open(route('campaign.visit', $recipient->token), self::SCANNER);

        $this->assertUntouched($recipient);
    }

    // C-04
    public function test_bot_tai_anh_theo_doi_chien_dich_khong_tinh_la_mo(): void
    {
        $recipient = $this->recipient();

        $this->open(route('campaign.opened', $recipient->token), self::SCANNER)->assertOk();

        $this->assertUntouched($recipient);
    }

    // C-04 guard
    public function test_trinh_duyet_that_mo_link_chien_dich_van_tinh(): void
    {
        $recipient = $this->recipient();

        $this->open(route('campaign.visit', $recipient->token), self::BROWSER)->assertRedirect(route('product.page'));

        $this->assertNotNull($recipient->fresh()->clicked_at);
        $this->assertSame($recipient->coupon_id, session('coupon_data')->coupon_id);
    }

    // C-04 guard
    public function test_dien_thoai_cubot_mo_mail_chien_dich_van_tinh_la_nguoi(): void
    {
        $recipient = $this->recipient();

        $this->open(route('campaign.opened', $recipient->token), self::CUBOT_PHONE)->assertOk();
        $this->assertNotNull($recipient->fresh()->opened_at);

        $this->open(route('campaign.visit', $recipient->token), self::CUBOT_PHONE)->assertRedirect(route('product.page'));
        $this->assertNotNull($recipient->fresh()->clicked_at);
        $this->assertSame($recipient->coupon_id, session('coupon_data')->coupon_id);
    }

    // C-04 guard
    public function test_proxy_anh_cua_gmail_van_tinh_la_mo_chien_dich(): void
    {
        $recipient = $this->recipient();

        $this->open(route('campaign.opened', $recipient->token), self::GMAIL_IMAGE_PROXY)->assertOk();

        $this->assertNotNull($recipient->fresh()->opened_at);
    }
}

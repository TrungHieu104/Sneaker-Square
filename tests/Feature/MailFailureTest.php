<?php

namespace Tests\Feature;

use App\Actions\PlaceOrderAction;
use App\Enums\CustomerSegment;
use App\Mail\CampaignMail;
use App\Mail\CartReminderMail;
use App\Models\CampaignRecipientModel;
use App\Models\CartReminderModel;
use App\Models\CouponModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Models\WalletTransactionModel;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Tests\Support\ConsentsToTracking;
use Tests\Support\SegmentFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * SMTP going down while the queue is sync: the send runs inside the request or
 * the command loop. The customer's order stands regardless, and a reminder is
 * only on record once its email was actually handed over.
 *
 * Mail goes through a transport held in memory, the real send path with no
 * network behind it.
 */
class MailFailureTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use SegmentFixtures;
    use ShopFixtures;

    private const VNPAY_SECRET = 'vnpay-test-secret';

    // makeUser() and makeAddress() both use it.
    private const BUYER_EMAIL = 'khach@example.test';

    /**
     * @var object{down: array<int, string>, delivered: array<int, string>}&TransportInterface
     */
    private object $smtp;

    private UserModel $buyer;

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        Http::preventStrayRequests();
        Exceptions::fake();
        $this->seedLookupTables();
        config(['services.vnpay.hash_secret' => self::VNPAY_SECRET]);

        $this->smtp = new class implements TransportInterface
        {
            /** @var array<int, string> */
            public array $down = [];

            /** @var array<int, string> */
            public array $delivered = [];

            public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
            {
                $to = $message instanceof Email ? $message->getTo()[0]->getAddress() : '';

                if (in_array($to, $this->down, true)) {
                    throw new TransportException('Connection could not be established with host smtp.test');
                }

                $this->delivered[] = $to;

                return new SentMessage($message, $envelope ?? Envelope::create($message));
            }

            public function __toString(): string
            {
                return 'in-memory://';
            }
        };
        Mail::extend('in-memory', fn () => $this->smtp);
        config(['mail.default' => 'in-memory', 'mail.mailers.in-memory' => ['transport' => 'in-memory']]);

        $this->buyer = $this->makeUser();
        $this->makeAddress($this->buyer);
        $this->product = $this->makeProduct(stock: 5, slug: 'giay-mail-hong');
    }

    private function smtpDownFor(string ...$addresses): void
    {
        $this->smtp->down = $addresses;
    }

    private function purchases(): int
    {
        return Event::where('event_type', Event::PURCHASE)->count();
    }

    private function placeThroughCheckout(string $payment): TestResponse
    {
        return $this->actingAs($this->buyer)
            ->withSession(['cart' => [$this->cartLine($this->product)]])
            ->post(route('product.checkoutPOST'), ['payment' => $payment]);
    }

    private function gatewayOrder(): OrderModel
    {
        return app(PlaceOrderAction::class)->execute(
            $this->buyer,
            [$this->cartLine($this->product)],
            null,
            $this->makeAddress($this->buyer),
            ['payment' => 'redirect', 'note_customer' => null],
        );
    }

    /**
     * @return array<string, string>
     */
    private function vnpayReply(OrderModel $order): array
    {
        $params = [
            'vnp_Amount' => (string) ((int) $order->order_total * 100),
            'vnp_BankCode' => 'NCB',
            'vnp_OrderInfo' => 'Thanh toan hoa don '.$order->order_code,
            'vnp_ResponseCode' => '00',
            'vnp_TmnCode' => 'TESTCODE',
            'vnp_TransactionNo' => '14022189',
            'vnp_TransactionStatus' => '00',
            'vnp_TxnRef' => $order->order_code,
        ];

        ksort($params);

        $pairs = [];
        foreach ($params as $key => $value) {
            $pairs[] = urlencode($key).'='.urlencode($value);
        }

        $params['vnp_SecureHash'] = hash_hmac('sha512', implode('&', $pairs), self::VNPAY_SECRET);

        return $params;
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

    private function giftAdmin(): UserModel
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
        return $this->actingAs($admin)->post(route('open_cart.offer', $this->buyer->user_id), [
            'coupon_percent' => 10, 'coupon_days' => 5, 'min_order' => 0, 'max_discount' => null,
        ]);
    }

    private function sendCampaign(UserModel $admin): TestResponse
    {
        return $this->actingAs($admin)->post(route('admin.campaigns.store', CustomerSegment::AtRisk), [
            'name' => 'Mời quay lại', 'percent' => 15, 'max_discount' => 200_000, 'days' => 7,
            'subject' => 'Tặng bạn mã giảm giá', 'message' => 'Đã lâu bạn chưa ghé.',
            'recipients' => DB::table('customer_segments')->pluck('user_id')->all(),
        ]);
    }

    private function atRisk(): UserModel
    {
        $customer = $this->customer();
        $this->inSegment($customer, CustomerSegment::AtRisk);

        return $customer;
    }

    // ------------------------------------------------- A-03: the customer's order

    // A-03 guard: the transport in memory really does deliver when SMTP is up.
    public function test_mail_khoe_thi_khach_nhan_duoc_xac_nhan(): void
    {
        $this->placeThroughCheckout('cod')->assertRedirect(route('success.checkout'));

        $this->assertSame([self::BUYER_EMAIL], $this->smtp->delivered);
    }

    // A-03
    public function test_mail_hong_khi_dat_cod_van_thanh_cong_va_ghi_mua(): void
    {
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->placeThroughCheckout('cod');

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect(route('success.checkout'));
        $this->assertSame(1, OrderModel::count());
        $this->assertSame(1, $this->purchases());
    }

    // A-03
    public function test_mail_hong_khi_tra_bang_vi_van_thanh_cong_va_ghi_mua(): void
    {
        $wallets = app(WalletService::class);
        $wallets->credit($wallets->for($this->buyer), 5_000_000, WalletTransactionModel::TYPE_TOPUP, 'Nạp', WalletService::REF_TOPUP, 1);
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->placeThroughCheckout(PlaceOrderAction::PAY_FROM_WALLET);

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect(route('success.checkout'));
        $this->assertSame(1, $this->purchases());
    }

    // A-03
    public function test_mail_hong_khi_doi_sang_cod_van_thanh_cong_va_ghi_mua(): void
    {
        $order = $this->gatewayOrder();
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->actingAs($this->buyer)
            ->patch(route('order.change_payment', $order->order_code), ['payment' => 'cod']);

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect(route('orderBill.checkout', $order->order_code));
        $this->assertSame('cod', $order->fresh()->order_payment);
        $this->assertSame(1, $this->purchases());
    }

    // A-03
    public function test_mail_hong_khi_cong_bao_ipn_van_tra_thanh_cong_va_ghi_mua(): void
    {
        $order = $this->gatewayOrder();
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->post(route('payment.ipn'), $this->vnpayReply($order));

        Exceptions::assertReported(TransportException::class);
        $response->assertOk()->assertJson(['resultCode' => 0]);
        $this->assertSame(1, (int) $order->fresh()->order_payment_status);
        $this->assertSame(1, $this->purchases());
    }

    // A-03
    public function test_mail_hong_khi_khach_quay_ve_tu_cong_van_ve_trang_thanh_cong(): void
    {
        $order = $this->gatewayOrder();
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->get(route('process.checkout', $this->vnpayReply($order)));

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect(route('success.checkout'));
        $this->assertSame(1, $this->purchases());
    }

    // ----------------------------------------------------- C-07: nothing recorded

    // C-07
    public function test_mail_nhac_gio_hong_thi_khong_giu_dong_va_van_nhac_khach_sau(): void
    {
        $unlucky = $this->makeUser('hong@example.test', 'hong');
        $next = $this->makeUser('sau@example.test', 'sau');
        $this->leaveCart($unlucky);
        $this->leaveCart($next);
        $this->smtpDownFor('hong@example.test');

        $this->artisan('carts:remind')->assertSuccessful();

        $this->assertSame([$next->user_id], CartReminderModel::pluck('user_id')->all());
        $this->assertSame(['sau@example.test'], $this->smtp->delivered);
        Exceptions::assertReported(TransportException::class);
    }

    // C-07
    public function test_lan_chay_sau_gui_lai_mail_nhac_da_hong(): void
    {
        $this->leaveCart($this->buyer);
        $this->smtpDownFor(self::BUYER_EMAIL);
        $this->artisan('carts:remind')->assertSuccessful();
        $this->assertSame(0, CartReminderModel::count());

        $this->smtpDownFor();
        $this->artisan('carts:remind')->assertSuccessful();

        $this->assertSame(1, CartReminderModel::where('step', CartReminderModel::FIRST)->count());
        $this->assertSame([self::BUYER_EMAIL], $this->smtp->delivered);
    }

    // C-07
    public function test_tang_ma_ma_mail_hong_thi_bao_khong_gui_duoc_va_cho_tang_lai(): void
    {
        $this->leaveCart($this->buyer);
        $admin = $this->giftAdmin();
        $this->smtpDownFor(self::BUYER_EMAIL);

        $response = $this->gift($admin);

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect();
        $this->assertStringContainsString('Không gửi được email', (string) session('message'));
        $this->assertSame(0, CartReminderModel::count());
        $this->assertSame(0, CouponModel::count());

        $this->smtpDownFor();
        $this->gift($admin)->assertSessionHas('message', 'Đã tặng mã và gửi email cho khách.');

        $this->assertSame(1, CouponModel::count());
        $this->assertSame([self::BUYER_EMAIL], $this->smtp->delivered);
    }

    // C-07
    public function test_chien_dich_mail_hong_thi_khong_giu_ma_va_van_gui_khach_sau(): void
    {
        $unlucky = $this->atRisk();
        $next = $this->atRisk();
        $this->smtpDownFor($unlucky->email);
        $admin = $this->giftAdmin();

        $response = $this->sendCampaign($admin);

        Exceptions::assertReported(TransportException::class);
        $response->assertRedirect();
        $this->assertSame([$next->user_id], CampaignRecipientModel::pluck('user_id')->all());
        $this->assertSame(1, CouponModel::where('coupon_code', 'like', 'UUDAI%')->count());
        $this->assertSame([$next->email], $this->smtp->delivered);

        $this->smtpDownFor();
        $this->sendCampaign($admin)->assertRedirect();

        $this->assertContains($unlucky->email, $this->smtp->delivered);
    }

    // ------------------------------------------ C-07: a queue worker giving up

    // C-07
    public function test_mail_nhac_gio_tu_thu_lai_ba_lan(): void
    {
        $job = new SendQueuedMailable(new CartReminderMail(new CartReminderModel));

        $this->assertSame(3, $job->tries);
        $this->assertNotNull($job->backoff());
    }

    // C-07
    public function test_mail_chien_dich_tu_thu_lai_ba_lan(): void
    {
        $job = new SendQueuedMailable(new CampaignMail(new CampaignRecipientModel));

        $this->assertSame(3, $job->tries);
        $this->assertNotNull($job->backoff());
    }

    // C-07
    public function test_hang_doi_gui_that_bai_thi_xoa_dong_nhac_de_lan_sau_gui_lai(): void
    {
        $this->leaveCart($this->buyer);
        $this->artisan('carts:remind')->assertSuccessful();
        $reminder = CartReminderModel::firstOrFail();

        (new SendQueuedMailable(new CartReminderMail($reminder)))->failed(new RuntimeException('SMTP down'));

        $this->assertSame(0, CartReminderModel::count(), 'Mail chưa tới tay khách thì chưa tính là đã nhắc');

        $this->artisan('carts:remind')->assertSuccessful();
        $this->assertSame(1, CartReminderModel::count());
    }

    // C-07
    public function test_hang_doi_gui_that_bai_thi_xoa_ca_ma_tang_chua_dung(): void
    {
        $this->leaveCart($this->buyer);
        $this->gift($this->giftAdmin());
        $offer = CartReminderModel::where('step', CartReminderModel::OFFER)->firstOrFail();

        (new SendQueuedMailable(new CartReminderMail($offer)))->failed(new RuntimeException('SMTP down'));

        $this->assertSame(0, CartReminderModel::count());
        $this->assertSame(0, CouponModel::count());
    }

    // C-07 guard: a coupon already spent is on an order and stays.
    public function test_hang_doi_gui_that_bai_khong_xoa_ma_da_dung(): void
    {
        $this->leaveCart($this->buyer);
        $this->gift($this->giftAdmin());
        $offer = CartReminderModel::where('step', CartReminderModel::OFFER)->firstOrFail();
        CouponModel::findOrFail($offer->coupon_id)->update(['coupon_quantity' => 0, 'coupon_used' => 1]);

        (new SendQueuedMailable(new CartReminderMail($offer)))->failed(new RuntimeException('SMTP down'));

        $this->assertSame(1, CouponModel::count());
    }

    // C-07
    public function test_hang_doi_gui_that_bai_thi_xoa_nguoi_nhan_chien_dich_va_ma(): void
    {
        $this->atRisk();
        $this->sendCampaign($this->giftAdmin());
        $recipient = CampaignRecipientModel::firstOrFail();

        (new SendQueuedMailable(new CampaignMail($recipient)))->failed(new RuntimeException('SMTP down'));

        $this->assertSame(0, CampaignRecipientModel::count());
        $this->assertSame(0, CouponModel::where('coupon_code', 'like', 'UUDAI%')->count());
    }

    // ---------------------------------------------------------- the jobs table

    // NEW jobs table
    public function test_migration_tao_bang_jobs_cho_hang_doi_database(): void
    {
        $this->assertTrue(Schema::hasTable('jobs'), 'QUEUE_CONNECTION=database cần bảng jobs');
        $this->assertTrue(
            Schema::hasColumns('jobs', ['id', 'queue', 'payload', 'attempts', 'reserved_at', 'available_at', 'created_at']),
            'Bảng jobs phải có đủ cột chuẩn của Laravel',
        );
    }
}

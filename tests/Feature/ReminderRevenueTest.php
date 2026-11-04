<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\CartReminderModel;
use App\Models\ProductModel;
use App\Models\UserModel;
use App\Services\Returns\OrderReturns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\ReportFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * What the reminder emails are credited with: goods actually paid for and kept,
 * under one reminder, in the carts they won back.
 */
class ReminderRevenueTest extends TestCase
{
    use RefreshDatabase;
    use ReportFixtures;
    use ShopFixtures;

    private UserModel $customer;

    private ProductModel $product;

    private Carbon $today;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->seedLookupTables();
        $this->customer = $this->makeUser();
        $this->product = $this->makeProduct(price: 1_909_000, slug: 'giay-trong-gio');

        $this->today = Carbon::today()->setTime(12, 0);
        $this->travelTo($this->today);
    }

    /**
     * @param  list<ProductModel>  $products
     */
    private function reminder(int $step, array $products, ?Carbon $clicked, ?Carbon $sent = null, ?UserModel $user = null): CartReminderModel
    {
        return CartReminderModel::create([
            'user_id' => ($user ?? $this->customer)->user_id,
            'cart_key' => Str::random(20),
            'step' => $step,
            'lines' => array_map(fn (ProductModel $product) => [
                'pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1, 'quantity' => 1,
            ], $products),
            'token' => Str::random(40),
            'sent_at' => $sent ?? $clicked?->copy()->subHour() ?? $this->today->copy()->subDays(2),
            'clicked_at' => $clicked,
        ]);
    }

    /**
     * @return array<string, array{orders: int, orderRate: ?float, value: int}>
     */
    private function stepOf(int $step): array
    {
        return collect($this->report()->cartReminders())->firstWhere('step', $step);
    }

    private function twoDaysAgo(int $hour = 10): Carbon
    {
        return $this->today->copy()->subDays(2)->setTime($hour, 0);
    }

    // C-03
    public function test_doanh_thu_nhac_gio_la_so_tien_sau_giam_gia(): void
    {
        $this->reminder(CartReminderModel::OFFER, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]], coupon: 381_800);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));

        $this->assertSame(1_527_200, $this->stepOf(CartReminderModel::OFFER)['value']);
        $this->behaviourPage()->assertSee('1.527.200 đ');
    }

    // C-03
    public function test_ma_giam_gia_duoc_chia_deu_theo_gia_tri_cac_dong(): void
    {
        $other = $this->makeProduct(slug: 'khong-trong-gio');
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [
            [$this->product, 1, 1_000_000], [$other, 1, 1_000_000],
        ], coupon: 400_000);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));

        $this->assertSame(800_000, $this->stepOf(CartReminderModel::FIRST)['value']);
    }

    // C-03 guard
    public function test_don_khong_co_ma_tinh_du_tien_hang_va_khong_tinh_phi_giao(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]], deliveryFee: 37_000);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));

        $this->assertSame(1_909_000, $this->stepOf(CartReminderModel::FIRST)['value']);
    }

    // C-02
    public function test_mot_email_nhieu_don_tinh_mot_gio_mua_lai_va_cong_du_tien(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());

        foreach ([11, 12, 13] as $hour) {
            $this->recordSale(
                $this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]]),
                "don-$hour",
                $this->twoDaysAgo($hour),
            );
        }

        $step = $this->stepOf(CartReminderModel::FIRST);
        $this->assertSame([1, 100.0, 5_727_000], [$step['orders'], $step['orderRate'], $step['value']]);
        $this->behaviourPage()->assertSee('5.727.000 đ')->assertSee('từ 1 giỏ mua lại');
    }

    // C-02 guard
    public function test_hai_email_cung_thang_tinh_hai_gio_mua_lai(): void
    {
        $other = $this->makeUser(email: 'khac@example.test', username: 'khachkhac');
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo(), user: $other);
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_000_000]]), 'a', $this->twoDaysAgo(11));
        $this->recordSale($this->order($other, OrderStatus::Completed, [[$this->product, 1, 1_000_000]]), 'b', $this->twoDaysAgo(11));

        $step = $this->stepOf(CartReminderModel::FIRST);
        $this->assertSame([2, 100.0, 2_000_000], [$step['orders'], $step['orderRate'], $step['value']]);
    }

    // C-01
    #[DataProvider('deadOrderPaths')]
    public function test_don_chet_khong_duoc_tinh_cho_email_nhac(string $path): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $this->recordSale($this->deadOrder($path, $this->customer, [[$this->product, 1, 1_909_000]]), 'a', $this->twoDaysAgo(11));

        $step = $this->stepOf(CartReminderModel::FIRST);
        $this->assertSame([0, 0], [$step['orders'], $step['value']]);
        $this->behaviourPage()->assertSee('từ 0 giỏ mua lại');
    }

    // C-01
    public function test_doi_da_ve_kho_cua_don_tra_mot_phan_khong_con_gia_tri(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 2, 1_000_000]]);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));
        $this->returnGoods($order, [$this->product->pro_id => 1]);

        $step = $this->stepOf(CartReminderModel::FIRST);
        $this->assertSame([1, 1_000_000], [$step['orders'], $step['value']]);
    }

    // C-01 guard: nothing has reached the shelf yet.
    #[DataProvider('unreceivedReturns')]
    public function test_yeu_cau_tra_chua_ve_kho_van_giu_gia_tri_cho_email_nhac(string $returnStatus, OrderStatus $orderStatus): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 2, 1_000_000]]);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));
        $this->returnGoods($order, [$this->product->pro_id => 1], $returnStatus);
        $this->assertSame($orderStatus, $order->fresh()->order_status);

        $this->assertSame(2_000_000, $this->stepOf(CartReminderModel::FIRST)['value']);
    }

    // C-01 guard: the refund moves money, not goods.
    public function test_hoan_tien_sau_do_khong_doi_gia_tri_cho_email_nhac(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 2, 1_000_000]]);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));
        $this->returnGoods($order, [$this->product->pro_id => 1]);
        $before = $this->stepOf(CartReminderModel::FIRST)['value'];

        app(OrderReturns::class)->refund($order, 1_000_000);

        $this->assertSame($before, $this->stepOf(CartReminderModel::FIRST)['value']);
    }

    // C-01 with C-03: the pair kept carries its share of the coupon.
    public function test_doi_giu_lai_cua_don_tra_mot_phan_tinh_sau_giam_gia(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $order = $this->order($this->customer, OrderStatus::Completed, [[$this->product, 2, 1_000_000]], coupon: 400_000);
        $this->recordSale($order, 'a', $this->twoDaysAgo(11));
        $this->returnGoods($order, [$this->product->pro_id => 1]);

        $this->assertSame(800_000, $this->stepOf(CartReminderModel::FIRST)['value']);
    }

    // A-05: the three faults above together, on the tester's own figures.
    public function test_don_giam_nua_gia_cong_don_huy_ra_dung_mot_gio(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $this->recordSale(
            $this->order($this->customer, OrderStatus::New, [[$this->product, 1, 2_496_000]], coupon: 1_248_000),
            'giu',
            $this->twoDaysAgo(11),
        );
        $this->recordSale(
            $this->deadOrder(self::CANCELLED_ORDER, $this->customer, [[$this->product, 1, 2_496_000]]),
            'huy',
            $this->twoDaysAgo(12),
        );

        $this->behaviourPage()->assertSee('1.248.000 đ')->assertSee('từ 1 giỏ mua lại');
    }

    // C-18
    public function test_don_duoc_tinh_cho_lan_bam_gan_nhat_co_chua_san_pham_da_mua(): void
    {
        $other = $this->makeProduct(slug: 'chi-trong-lan-hai');
        $this->reminder(CartReminderModel::FIRST, [$this->product, $other], $this->twoDaysAgo(8));
        $this->reminder(CartReminderModel::SECOND, [$other], $this->twoDaysAgo(9));
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]]), 'a', $this->twoDaysAgo(10));

        $first = $this->stepOf(CartReminderModel::FIRST);
        $second = $this->stepOf(CartReminderModel::SECOND);
        $this->assertSame([1, 1_909_000], [$first['orders'], $first['value']]);
        $this->assertSame([0, 0], [$second['orders'], $second['value']]);
    }

    // C-18 guard
    public function test_ca_hai_lan_bam_deu_co_san_pham_thi_tinh_cho_lan_gan_nhat(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo(8));
        $this->reminder(CartReminderModel::SECOND, [$this->product], $this->twoDaysAgo(9));
        $this->recordSale($this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]]), 'a', $this->twoDaysAgo(10));

        $this->assertSame(0, $this->stepOf(CartReminderModel::FIRST)['orders']);
        $this->assertSame(1, $this->stepOf(CartReminderModel::SECOND)['orders']);
    }

    // C-19: the verifier's run. Bought today, under a reminder only tomorrow's window can see.
    public function test_don_hom_nay_ngay_mai_moi_hien_va_khong_doi_buoc(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $this->reminder(CartReminderModel::SECOND, [$this->product], $this->today->copy()->subHours(2), $this->today->copy()->subHours(3));
        $this->recordSale(
            $this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]]),
            'a',
            $this->today->copy()->subHour(),
        );

        $this->assertSame(0, $this->stepOf(CartReminderModel::FIRST)['orders'], 'A purchase today is past the report\'s last day');
        $this->assertSame(0, $this->stepOf(CartReminderModel::SECOND)['orders']);

        $this->travelTo($this->today->copy()->addDay());

        $this->assertSame(0, $this->stepOf(CartReminderModel::FIRST)['orders']);
        $this->assertSame([1, 1_909_000], [$this->stepOf(CartReminderModel::SECOND)['orders'], $this->stepOf(CartReminderModel::SECOND)['value']]);

        $this->travelTo($this->today->copy()->addDays(2));

        $this->assertSame(0, $this->stepOf(CartReminderModel::FIRST)['orders']);
        $this->assertSame(1, $this->stepOf(CartReminderModel::SECOND)['orders']);
    }

    // C-19 guard: yesterday is inside the report.
    public function test_don_hom_qua_van_hien_trong_bao_cao(): void
    {
        $this->reminder(CartReminderModel::FIRST, [$this->product], $this->twoDaysAgo());
        $this->recordSale(
            $this->order($this->customer, OrderStatus::Completed, [[$this->product, 1, 1_909_000]]),
            'a',
            $this->today->copy()->subDay()->endOfDay(),
        );

        $this->assertSame(1, $this->stepOf(CartReminderModel::FIRST)['orders']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\UserEventLog;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Bad input must neither reach the event log nor upset the nightly roll-up.
 */
class EventAggregationSafetyTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        $this->seedLookupTables();
        $this->product = $this->makeProduct(slug: 'giay-gio');
    }

    private function addToCart(mixed $quantity)
    {
        return $this->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->from('/san-pham/giay-gio')
            ->post(route('addProduct.cart', 'giay-gio'), [
                'action' => 'stay', 'quantity' => $quantity, 'options-color' => 1, 'options-size' => 1,
            ]);
    }

    private function addCartRow(string $session, int $quantity, Carbon $at): void
    {
        Event::create([
            'session_id' => str_pad($session, 40, '0'), 'event_type' => Event::ADD_CART,
            'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => $quantity, 'price' => 1_000_000], 'created_at' => $at,
        ]);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function badQuantities(): array
    {
        return ['số âm' => [-5], 'số không' => [0], 'chữ' => ['abc']];
    }

    // A-11
    #[DataProvider('badQuantities')]
    public function test_so_luong_khong_hop_le_bi_tu_choi_khi_them_gio(mixed $quantity): void
    {
        $this->addToCart($quantity)
            ->assertRedirect('/san-pham/giay-gio')
            ->assertSessionHas('iconMessage', 'warning')
            ->assertSessionMissing('cart');

        $this->assertSame(0, Event::where('event_type', Event::ADD_CART)->count());
    }

    // A-11 guard
    public function test_so_luong_hop_le_van_vao_gio(): void
    {
        $this->addToCart(2)->assertSessionHas('iconMessage', 'success');

        $this->assertSame(2, session('cart')[0]['quantity']);
        $this->assertSame(1, Event::where('event_type', Event::ADD_CART)->count());
    }

    // A-11: a negative sum is what makes MySQL's unsigned column refuse the whole day.
    public function test_tong_hop_bo_qua_so_luong_am_da_nam_trong_nhat_ky(): void
    {
        $day = Carbon::yesterday()->setTime(10, 0);
        $alone = $this->makeProduct(slug: 'chi-co-so-am');
        $this->addCartRow('a', 6, $day);
        $this->addCartRow('b', -5, $day);
        Event::create([
            'session_id' => str_pad('c', 40, '0'), 'event_type' => Event::ADD_CART,
            'pro_id' => $alone->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => -1, 'price' => 1_000_000], 'created_at' => $day,
        ]);

        $this->artisan('events:aggregate')->assertSuccessful();

        $variants = DB::table('event_daily_variants')->where('event_type', Event::ADD_CART);
        $this->assertSame(6, (int) (clone $variants)->where('pro_id', $this->product->pro_id)->sum('quantity'));
        $this->assertSame(0, (int) (clone $variants)->where('pro_id', $alone->pro_id)->sum('quantity'));
        $this->assertGreaterThanOrEqual(0, (int) (clone $variants)->min('quantity'));
    }

    /**
     * The days PHP's date rollover turns these into hold an event, so running
     * for them would show.
     *
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function impossibleDates(): array
    {
        return [
            '30 tháng 2' => [['--from' => '2026-02-30'], '2026-03-02'],
            'tháng 13' => [['--from' => '2026-13-45'], '2027-02-14'],
            'to ngày 40' => [['--from' => '2026-10-20', '--to' => '2026-10-40'], '2026-10-25'],
        ];
    }

    // A-13
    #[DataProvider('impossibleDates')]
    public function test_ngay_khong_co_that_bi_tu_choi_va_khong_tong_hop_gi(array $options, string $rolledOverTo): void
    {
        Event::create([
            'session_id' => str_pad('a', 40, '0'), 'event_type' => Event::PAGE_VIEW,
            'created_at' => Carbon::parse($rolledOverTo)->setTime(10, 0),
        ]);

        $this->artisan('events:aggregate', $options)->assertExitCode(Command::INVALID);

        $this->assertSame(0, DB::table('event_daily_totals')->count());
    }

    // A-13 guard
    public function test_khoang_ngay_hop_le_van_tong_hop_du(): void
    {
        foreach (['2026-10-19', '2026-10-20'] as $day) {
            Event::create([
                'session_id' => str_pad('a', 40, '0'), 'event_type' => Event::PAGE_VIEW,
                'created_at' => Carbon::parse($day)->setTime(10, 0),
            ]);
        }

        $this->artisan('events:aggregate', ['--from' => '2026-10-19', '--to' => '2026-10-20'])->assertSuccessful();

        $this->assertSame(2, (int) DB::table('event_daily_totals')->sum('events'));
    }
}

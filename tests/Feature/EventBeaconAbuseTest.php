<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\Analytics\BehaviourReport;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The beacon is open to anyone with a page's token, so what it says has to be
 * about something a shopper can actually see, and saying it twice changes
 * nothing.
 */
class EventBeaconAbuseTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const OTHER_VISITOR = 'zyxwvutsrqZYXWVUTSRQ9876543210zyxwvutsrq';

    private ProductModel $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        $this->seedLookupTables();
        DB::table('size')->insertOrIgnore(['size_id' => 2, 'size' => '40', 'size_hidden' => 1]);
        $this->product = $this->makeProduct(slug: 'giay-beacon');
    }

    private function asVisitor(string $visitor = self::VISITOR): static
    {
        return $this->withCookie(UserEventLog::COOKIE, $visitor);
    }

    private function beacon(ProductModel $product, ?int $sizeId = 1, ?int $colorId = 1, string $type = Event::SELECT_VARIANT)
    {
        // A JSON request leaves the cookies behind unless told otherwise; a beacon
        // from the page carries them.
        return $this->asVisitor()->withCredentials()->postJson(route('events.beacon'), [
            'type' => $type, 'pro_id' => $product->pro_id, 'size_id' => $sizeId, 'color_id' => $colorId,
        ]);
    }

    // A-09
    public function test_tu_choi_san_pham_dang_an(): void
    {
        $this->product->pro_hidden = 0;
        $this->product->save();

        $this->beacon($this->product)->assertUnprocessable();

        $this->assertSame(0, Event::count());
    }

    // A-09
    public function test_tu_choi_san_pham_da_xoa_mem(): void
    {
        $this->product->delete();

        $this->beacon($this->product)->assertUnprocessable();

        $this->assertSame(0, Event::count());
    }

    // A-09
    public function test_tu_choi_san_pham_chua_mo_ban(): void
    {
        $this->product->pro_date = now()->addDay()->toDateString();
        $this->product->save();

        $this->beacon($this->product)->assertUnprocessable();

        $this->assertSame(0, Event::count());
    }

    // A-09
    public function test_tu_choi_mau_ma_san_pham_khong_co(): void
    {
        $this->beacon($this->product, colorId: 2, type: Event::STOCK_OUT_HIT)->assertUnprocessable();

        $this->assertSame(0, Event::count());
    }

    // A-09
    public function test_tu_choi_size_ma_san_pham_khong_co(): void
    {
        $this->beacon($this->product, sizeId: 2, type: Event::STOCK_OUT_HIT)->assertUnprocessable();

        $this->assertSame(0, Event::count());
    }

    // A-09 guard: this is where "Chưa có biến thể" comes from.
    public function test_mau_va_size_co_that_nhung_chua_co_bien_the_van_duoc_nhan(): void
    {
        $this->addVariant($this->product, colorId: 2, sizeId: 2);

        $this->beacon($this->product, sizeId: 2, colorId: 1, type: Event::STOCK_OUT_HIT)->assertNoContent();

        $this->assertSame(1, Event::where('event_type', Event::STOCK_OUT_HIT)->count());

        $this->artisan('events:aggregate', ['--from' => now()->toDateString()])->assertSuccessful();
        $this->travelTo(now()->addDay());
        $this->assertSame([BehaviourReport::NEVER_STOCKED], BehaviourReport::lastDays(7)->restock()->pluck('advice')->all());
    }

    // A-09 guard: track.js sends only the swatch that was tapped when the other is unset.
    public function test_chi_co_mau_hoac_chi_co_size_van_duoc_nhan(): void
    {
        $this->beacon($this->product, sizeId: null, colorId: 1, type: Event::STOCK_OUT_HIT)->assertNoContent();
        $this->beacon($this->product, sizeId: 1, colorId: null, type: Event::STOCK_OUT_HIT)->assertNoContent();

        $this->assertSame(2, Event::where('event_type', Event::STOCK_OUT_HIT)->count());
    }

    // A-09
    public function test_lap_lai_cung_loai_cung_bien_the_trong_ngay_chi_ghi_mot_dong(): void
    {
        foreach ([1, 2, 3] as $repeat) {
            $this->beacon($this->product);
            $this->beacon($this->product, type: Event::STOCK_OUT_HIT);
        }

        $this->assertSame(1, Event::where('event_type', Event::SELECT_VARIANT)->count());
        $this->assertSame(1, Event::where('event_type', Event::STOCK_OUT_HIT)->count());
    }

    // A-09
    public function test_them_gio_het_hang_lap_lai_chi_ghi_mot_dong(): void
    {
        $soldOut = $this->makeProduct(stock: 0, slug: 'giay-het');

        foreach ([1, 2, 3] as $repeat) {
            $this->asVisitor()->from('/san-pham/giay-het')->post(route('addProduct.cart', 'giay-het'), [
                'action' => 'stay', 'quantity' => 1, 'options-color' => 1, 'options-size' => 1,
            ]);
        }

        $this->assertSame(1, Event::where('event_type', Event::STOCK_OUT_HIT)->where('pro_id', $soldOut->pro_id)->count());
    }

    // A-09
    public function test_beacon_roi_them_gio_het_hang_chi_ghi_mot_dong(): void
    {
        $soldOut = $this->makeProduct(stock: 0, slug: 'giay-het');

        $this->beacon($soldOut, type: Event::STOCK_OUT_HIT)->assertNoContent();
        $this->asVisitor()->from('/san-pham/giay-het')->post(route('addProduct.cart', 'giay-het'), [
            'action' => 'stay', 'quantity' => 1, 'options-color' => 1, 'options-size' => 1,
        ]);

        $this->assertSame(1, Event::where('event_type', Event::STOCK_OUT_HIT)->count());
    }

    // A-09
    public function test_form_them_gio_cua_san_pham_an_khong_ghi_cham_het_hang(): void
    {
        $hidden = $this->makeProduct(stock: 0, slug: 'giay-an');
        $hidden->pro_hidden = 0;
        $hidden->save();

        $this->asVisitor()->from('/san-pham/giay-an')->post(route('addProduct.cart', 'giay-an'), [
            'action' => 'stay', 'quantity' => 1, 'options-color' => 1, 'options-size' => 1,
        ]);

        $this->assertSame(0, Event::where('event_type', Event::STOCK_OUT_HIT)->count());
    }

    // A-09 guard
    public function test_bien_the_khac_khach_khac_ngay_khac_van_ghi_dong_rieng(): void
    {
        $this->addVariant($this->product, colorId: 2);

        $this->beacon($this->product)->assertNoContent();
        $this->beacon($this->product, colorId: 2)->assertNoContent();
        $this->assertSame(2, Event::count());

        $this->asVisitor(self::OTHER_VISITOR)->postJson(route('events.beacon'), [
            'type' => Event::SELECT_VARIANT, 'pro_id' => $this->product->pro_id, 'size_id' => 1, 'color_id' => 1,
        ])->assertNoContent();
        $this->assertSame(3, Event::count());

        $this->travelTo(now()->addDay());
        $this->beacon($this->product)->assertNoContent();
        $this->assertSame(4, Event::count());
    }
}

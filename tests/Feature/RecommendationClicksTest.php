<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\Analytics\BehaviourReport;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\ReportFixtures;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * A click on a recommendation is a click only if the block really offered that
 * product to this visitor, and a rate nobody can compute is not a rate of zero.
 */
class RecommendationClicksTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ReportFixtures;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    private const OTHER_VISITOR = 'zyxwvutsrqZYXWVUTSRQ9876543210zyxwvutsrq';

    private ProductModel $offered;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withTrackingConsent();

        $this->seedLookupTables();
        $this->offered = $this->makeProduct(slug: 'duoc-goi-y');
    }

    private function offer(string $source, ?ProductModel $product = null, string $visitor = self::VISITOR, ?Carbon $at = null): void
    {
        Event::create([
            'session_id' => $visitor,
            'event_type' => Event::RECOMMEND,
            'pro_id' => 999,
            'meta' => ['source' => $source, 'pro_ids' => [($product ?? $this->offered)->pro_id]],
            'created_at' => $at ?? now(),
        ]);
    }

    private function open(string $tu, string $visitor = self::VISITOR): void
    {
        $this->withCookie(UserEventLog::COOKIE, $visitor)
            ->get(route('product.detail', [$this->offered->pro_slug, 'tu' => $tu]))
            ->assertOk();
    }

    /**
     * @return array{shown: int, clicks: int, ctr: ?float}
     */
    private function blockAfterRollUp(string $source): array
    {
        $this->artisan('events:aggregate', ['--from' => now()->toDateString()])->assertSuccessful();

        return collect((new BehaviourReport(Carbon::today(), Carbon::today()))->recommendations())->firstWhere('source', $source);
    }

    // C-12
    public function test_mo_link_goi_y_ma_chua_tung_duoc_goi_y_khong_tinh_la_luot_bam(): void
    {
        $this->open('goi-y');

        $this->assertSame(0, $this->blockAfterRollUp('similar')['clicks']);
        $this->assertSame(1, Event::where('event_type', Event::VIEW_PRODUCT)->count(), 'It is still a view');
        $this->assertSame(1, (int) $this->offered->fresh()->pro_views);
    }

    // C-12
    public function test_duoc_goi_y_o_khoi_khac_khong_tinh_la_luot_bam(): void
    {
        $this->offer('recent');

        $this->open('goi-y');

        $this->assertSame(0, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12
    public function test_khoi_goi_y_san_pham_khac_khong_tinh_la_luot_bam(): void
    {
        $this->offer('similar', $this->makeProduct(slug: 'san-pham-khac'));

        $this->open('goi-y');

        $this->assertSame(0, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12
    public function test_goi_y_cho_khach_khac_khong_tinh_la_luot_bam(): void
    {
        $this->offer('similar', visitor: self::OTHER_VISITOR);

        $this->open('goi-y');

        $this->assertSame(0, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12
    public function test_goi_y_qua_bay_ngay_khong_tinh_la_luot_bam(): void
    {
        $this->offer('similar', at: now()->subDays(8));

        $this->open('goi-y');

        $this->assertSame(0, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12 guard
    public function test_goi_y_trong_bay_ngay_dung_khoi_dung_khach_tinh_la_luot_bam(): void
    {
        $this->offer('similar', at: now()->subDays(6));

        $this->open('goi-y');

        $this->assertSame(1, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12 guard: the whole path, with the offer the page itself records.
    public function test_goi_y_that_tu_trang_san_pham_roi_bam_duoc_tinh(): void
    {
        $current = $this->makeProduct(slug: 'dang-xem');

        $this->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->get(route('product.recommendations', $current->pro_slug))
            ->assertOk()
            ->assertSee(route('product.detail', [$this->offered->pro_slug, 'tu' => 'goi-y']), false);

        $this->open('goi-y');

        $this->assertSame(1, $this->blockAfterRollUp('similar')['clicks']);
    }

    // C-12: a shared link, the path the verifier reached 600% by.
    public function test_link_chia_se_cho_nhieu_nguoi_khong_day_ty_le_bam_qua_100(): void
    {
        $this->offer('recent');
        $this->open('da-xem');

        for ($i = 0; $i < 12; $i++) {
            $this->open('da-xem', str_pad("nguoi$i", 40, 'x'));
        }

        $block = $this->blockAfterRollUp('recent');
        $this->assertSame([1, 1, 100.0], [$block['shown'], $block['clicks'], $block['ctr']]);
    }

    // C-13 guard: the printed "—" and "0,0%" are ApexCharts' to draw, so those go to the browser check.
    public function test_ty_le_null_va_ty_le_khong_giu_nguyen_khac_nhau_trong_du_lieu_bieu_do(): void
    {
        DB::table('recommendation_daily')->insert([
            'day' => Carbon::yesterday()->toDateString(), 'source' => 'recent',
            'shown' => 5, 'clicks' => 0, 'carts' => 0, 'purchases' => 0,
        ]);

        $html = (string) $this->behaviourPage()->getContent();

        $this->assertSame(1, preg_match("/const recommendations = JSON\\.parse\\('(.+?)'\\);/", $html, $data));
        $recent = collect(json_decode((string) json_decode('"'.$data[1].'"'), true))->firstWhere('source', 'recent');

        $this->assertSame(0.0, (float) $recent['ctr'], 'Five offers and no click is a real 0');
        $this->assertNotNull($recent['ctr']);
        $this->assertNull($recent['cartRate'], 'No click to divide by');
        $this->assertNull($recent['purchaseRate']);
    }
}

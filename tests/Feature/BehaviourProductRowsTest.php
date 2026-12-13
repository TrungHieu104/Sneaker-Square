<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\OrderDetailModel;
use App\Models\UserEventModel as Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\ReportFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The per-product rows of the behaviour page: how well a product converts, and
 * what the restock list says about one the shop has hidden.
 */
class BehaviourProductRowsTest extends TestCase
{
    use RefreshDatabase;
    use ReportFixtures;
    use ShopFixtures;

    private Carbon $day;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
        $this->day = Carbon::yesterday()->setTime(10, 0);
    }

    private function nightly(): void
    {
        $this->artisan('events:aggregate')->assertSuccessful();
    }

    // A-10: one shopper, one order, twelve variants, ten page loads.
    public function test_ty_le_mua_khong_vuot_100_khi_mot_don_co_nhieu_bien_the(): void
    {
        $product = $this->makeProduct(slug: 'nhieu-bien-the');

        for ($i = 0; $i < 10; $i++) {
            $this->event(Event::VIEW_PRODUCT, 'mot-nguoi', ['pro_id' => $product->pro_id], $this->day);
        }
        $order = $this->order($this->makeUser(), OrderStatus::Completed, array_fill(0, 12, [$product, 1, 1_000_000]));
        foreach (OrderDetailModel::where('order_id', $order->order_id)->get() as $size => $line) {
            $line->size_id = $size + 1;
            $line->save();
        }
        $this->recordSale($order, 'mot-nguoi', $this->day);

        $this->nightly();

        $this->assertLessThanOrEqual(100, $this->report()->viewedNotBought()->first()->conversion);
        $this->behaviourPage()->assertDontSee('120,0%');
    }

    // A-10 guard
    public function test_ty_le_mua_binh_thuong_khong_doi(): void
    {
        $product = $this->makeProduct(slug: 'binh-thuong');

        for ($i = 0; $i < 10; $i++) {
            $this->event(Event::VIEW_PRODUCT, "khach-$i", ['pro_id' => $product->pro_id], $this->day);
        }
        $this->event(Event::PURCHASE, 'khach-1', [
            'pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1,
            'meta' => ['quantity' => 1, 'price' => 1_000_000],
        ], $this->day);

        $this->nightly();

        $this->assertSame(10.0, $this->report()->viewedNotBought()->first()->conversion);
    }

    // A-16
    public function test_san_pham_an_van_o_danh_sach_nhap_hang_va_co_nhan_dang_an(): void
    {
        $product = $this->makeProduct(stock: 0, slug: 'da-an');
        $product->pro_hidden = 0;
        $product->save();
        $this->event(Event::STOCK_OUT_HIT, 'a', ['pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1], $this->day);

        $this->nightly();

        $this->assertCount(1, $this->report()->restock());
        $this->behaviourPage()->assertSee('Sản Phẩm Da-an')->assertSee('đang ẩn');
    }

    // A-16 guard
    public function test_san_pham_dang_ban_khong_co_nhan_dang_an(): void
    {
        $product = $this->makeProduct(stock: 0, slug: 'dang-ban');
        $this->event(Event::STOCK_OUT_HIT, 'a', ['pro_id' => $product->pro_id, 'size_id' => 1, 'color_id' => 1], $this->day);

        $this->nightly();

        $this->behaviourPage()->assertSee('Sản Phẩm Dang-ban')->assertDontSee('đang ẩn');
    }
}

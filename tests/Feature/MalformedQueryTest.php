<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * A URL someone edited by hand: a parameter sent as an array is just a useless
 * parameter, not a server error. Some rows of the table below already work and
 * guard the rest of the grid.
 */
class MalformedQueryTest extends TestCase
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
        $this->product = $this->makeProduct(slug: 'giay-mau');
        // The hot and sale listings redirect when they have nothing to show.
        $this->makeProduct(slug: 'giay-hot')->forceFill(['pro_hot' => 1])->save();
        $this->makeProduct(salePrice: 900_000, slug: 'giay-sale');
    }

    /**
     * The listing sends a search that finds nothing back where it came from;
     * nothing else here has a reason to redirect.
     *
     * @return array<string, array{0: string, 1: list<int>}>
     */
    public static function urls(): array
    {
        $grid = [];

        foreach (['/san-pham?', '/danh-muc/giay-the-thao?', '/san-pham?hot=1&', '/san-pham?giam-gia=1&', '/san-pham/giay-mau?'] as $page) {
            foreach (['keyword[]=x', 'sort[]=x', 'tu[]=x', 'page[]=x'] as $parameter) {
                $grid[$page.$parameter] = [$page.$parameter, [200]];
            }
        }

        foreach (['keyword=giay&sort[]=x', 'keyword=giay&tu[]=x', 'keyword=giay&page[]=x'] as $query) {
            $grid["/san-pham?$query"] = ["/san-pham?$query", [200, 302]];
        }

        // The old addresses only pass the query on to the listing.
        foreach (['/san-pham-hot?sort[]=x', '/san-pham-sale?page[]=x', '/tim-kiem?keyword[]=x', '/tim-kiem?keyword[a][b]=x'] as $url) {
            $grid[$url] = [$url, [301]];
        }

        $grid['/tim-kiem-bai-viet?keywords[]=x'] = ['/tim-kiem-bai-viet?keywords[]=x', [200, 302]];

        return $grid;
    }

    // A-14
    #[DataProvider('urls')]
    public function test_tham_so_dang_mang_van_ra_trang_binh_thuong(string $url, array $allowed): void
    {
        $status = $this->withCookie(UserEventLog::COOKIE, self::VISITOR)->get($url)->status();

        $this->assertContains($status, $allowed, "$url answered $status");
    }

    // A-14
    public function test_tu_dang_mang_mo_trang_binh_thuong_va_tinh_mot_luot_xem_thuong(): void
    {
        $this->withCookie(UserEventLog::COOKIE, self::VISITOR)
            ->get('/san-pham/giay-mau?tu[]=x')
            ->assertOk()
            ->assertSee('Sản Phẩm Giay-mau');

        $this->assertSame(1, (int) $this->product->fresh()->pro_views);
        $this->assertNull(Event::where('event_type', Event::VIEW_PRODUCT)->firstOrFail()->meta);
    }
}

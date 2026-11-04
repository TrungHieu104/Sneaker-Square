<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\Analytics\BehaviourReport;
use App\Services\UserEventLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ConsentsToTracking;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The search box in the header, which searches the product listing, and how
 * what was typed reaches the report.
 *
 * Keywords here keep the stored name's capitals: SQLite's LIKE only folds case
 * for ASCII, so "đá" would miss "Đá" there while MySQL's collation finds it.
 */
class HeaderSearchTest extends TestCase
{
    use ConsentsToTracking;
    use RefreshDatabase;
    use ShopFixtures;

    private const VISITOR = 'abcdefghijABCDEFGHIJ0123456789abcdefghij';

    // "Giày Đá" with its marks as separate code points, as UniKey's combining mode types it.
    private const NFD = "Gia\u{0300}y \u{0110}a\u{0301}";

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
    }

    private function asVisitor(): static
    {
        return $this->withTrackingConsent()->withCookie(UserEventLog::COOKIE, self::VISITOR);
    }

    private function named(string $name, string $slug): ProductModel
    {
        $product = $this->makeProduct(slug: $slug);
        $product->pro_name = $name;
        $product->save();

        return $product;
    }

    private function blogPost(string $title, string $slug): void
    {
        DB::table('cate_news')->insertOrIgnore([
            'cate_news_id' => 1, 'cate_news_name' => 'Tin tức', 'cate_news_slug' => 'tin-tuc', 'cate_news_sort' => 1,
        ]);
        DB::table('news')->insert([
            'news_title' => $title, 'news_slug' => $slug, 'news_summarize' => 'Tóm tắt', 'news_content' => 'Nội dung',
            'news_hidden' => 1, 'post_date' => now()->toDateString(), 'cate_news_id' => 1,
        ]);
    }

    private function searchResults(): int
    {
        return Event::where('event_type', Event::SEARCH)->latest('event_id')->firstOrFail()->meta['results'];
    }

    // A-02
    public function test_tim_kiem_khop_tu_khoa_o_giua_ten_san_pham(): void
    {
        $this->named('Nike Pegasus', 'nike-pegasus');

        $this->asVisitor()->get('/san-pham?keyword=pegasus')
            ->assertOk()
            ->assertSee('Nike Pegasus');

        $this->assertSame(1, $this->searchResults());
    }

    // A-02
    public function test_ket_qua_trong_su_kien_chi_dem_san_pham_tren_moi_trang(): void
    {
        for ($i = 1; $i <= 9; $i++) {
            $this->named("Pegasus $i", "pegasus-$i");
        }
        $this->blogPost('Pegasus đánh giá', 'pegasus-danh-gia');
        $this->blogPost('Pegasus so sánh', 'pegasus-so-sanh');

        $this->asVisitor()->get('/san-pham?keyword=pegasus')->assertOk();

        $this->assertSame(9, $this->searchResults());
    }

    // A-02
    public function test_tu_khoa_chi_ra_bai_viet_van_la_tim_truot(): void
    {
        $this->blogPost('Pegasus đánh giá', 'pegasus-danh-gia');

        $this->asVisitor()->get('/san-pham?keyword=pegasus')->assertRedirect();

        $this->assertSame(0, $this->searchResults(), 'A post does not mean the shop sells it');
    }

    // A-02: rows sharing a timestamp need an order that holds from page to page,
    // or a page shows some twice and others never. Proved on MySQL by the verifier.
    public function test_lat_het_cac_trang_moi_ket_qua_hien_dung_mot_lan(): void
    {
        foreach (range(1, 12) as $n) {
            $this->named('Nike mẫu '.$n.' ', 'nike-mau-'.$n);
        }

        DB::table('products')->update(['updated_at' => now()]);
        $seen = [];

        foreach (range(1, 2) as $page) {
            preg_match_all('/Nike mẫu \d+ /u', (string) $this->asVisitor()->get('/san-pham?keyword=Nike&page='.$page)->assertOk()->getContent(), $found);
            $seen = [...$seen, ...array_unique($found[0])];
        }

        $this->assertCount(12, $seen);
        $this->assertCount(12, array_unique($seen));
    }

    // A-07: the database's three-byte charset would store it as "?".
    public function test_emoji_bi_bo_truoc_khi_tim_va_ghi_nhat_ky(): void
    {
        $this->named('Nike Pegasus', 'nike-pegasus');

        $this->asVisitor()->get('/san-pham?keyword='.urlencode('Pegasus 👟'))->assertOk()->assertSee('Nike Pegasus');

        $this->assertSame('Pegasus', Event::where('event_type', Event::SEARCH)->firstOrFail()->meta['keyword']);
    }

    // A-07
    public function test_tu_khoa_chi_co_emoji_la_tu_khoa_rong(): void
    {
        $this->makeProduct(slug: 'con-san-pham');

        $this->asVisitor()->get('/san-pham?keyword='.urlencode('👟'))->assertOk();

        $this->assertSame(0, Event::where('event_type', Event::SEARCH)->count());
    }

    // A-07: rows logged before the clean-up were read back from MySQL with "?" in them.
    public function test_dong_tho_cu_co_dau_hoi_do_emoji_gom_ve_tu_khoa_sach(): void
    {
        foreach (['giày ?', '?'] as $keyword) {
            Event::create([
                'session_id' => self::VISITOR, 'event_type' => Event::SEARCH,
                'meta' => ['keyword' => $keyword, 'results' => 0], 'created_at' => now()->subDay(),
            ]);
        }

        $this->artisan('events:aggregate')->assertSuccessful();

        $this->assertSame(['giày'], DB::table('search_daily')->pluck('keyword')->all());
    }

    // A-07: not valid UTF-8, which the event's JSON cannot hold: no search at all,
    // and nothing for a stranger to fill the error log with.
    public function test_tham_so_loi_ma_hoa_coi_nhu_khong_co_va_khong_ghi_loi(): void
    {
        Exceptions::fake();
        $this->makeProduct(slug: 'con-san-pham');

        $this->asVisitor()->get('/san-pham?keyword=%C3%28abc')->assertOk();
        $this->asVisitor()->get('/san-pham?sort=%C3%28')->assertOk();

        $this->assertSame(0, Event::where('event_type', Event::SEARCH)->count());
        Exceptions::assertNothingReported();
    }

    public function test_san_pham_an_va_chua_ban_khong_hien_trong_tim_kiem(): void
    {
        $this->named('Pegasus Hiện', 'pegasus-hien');
        $hidden = $this->named('Nike Pegasus Ẩn', 'nike-pegasus-an');
        $hidden->pro_hidden = 0;
        $hidden->save();
        $future = $this->named('Nike Pegasus Sắp Bán', 'nike-pegasus-sap-ban');
        $future->pro_date = now()->addDay()->toDateString();
        $future->save();

        $this->asVisitor()->get('/san-pham?keyword=pegasus')
            ->assertOk()
            ->assertSee('Pegasus Hiện')
            ->assertDontSee('Nike Pegasus Ẩn')
            ->assertDontSee('Nike Pegasus Sắp Bán');

        $this->assertSame(1, $this->searchResults());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function messyKeywords(): array
    {
        return [
            'hai dấu cách, danh sách' => ['/san-pham', 'Giày  Đá'],
            'dạng NFD, danh sách' => ['/san-pham', self::NFD],
        ];
    }

    // A-07
    #[DataProvider('messyKeywords')]
    public function test_khoang_trang_kep_va_nfd_tim_ra_cung_san_pham(string $page, string $keyword): void
    {
        $this->named('Giày Đá Banh', 'giay-da-banh');

        $this->asVisitor()->get($page.'?'.http_build_query(['keyword' => $keyword]))
            ->assertOk()
            ->assertSee('Giày Đá Banh');

        $this->assertSame(1, $this->searchResults());
    }

    // A-07 guard
    public function test_tu_khoa_binh_thuong_van_tim_ra_san_pham(): void
    {
        $this->named('Giày Đá Banh', 'giay-da-banh');

        $this->asVisitor()->get('/san-pham?'.http_build_query(['keyword' => 'Giày Đá']))
            ->assertOk()
            ->assertSee('Giày Đá Banh');

        $this->assertSame(1, $this->searchResults());
    }

    // A-07
    public function test_cac_dang_cua_mot_tu_khoa_gom_thanh_mot_dong_trong_bao_cao(): void
    {
        foreach (['Giày  Đá', self::NFD, ' giày đá ', "giày   \u{0111}a\u{0301}"] as $keyword) {
            $this->asVisitor()->get('/san-pham?'.http_build_query(['keyword' => $keyword]))->assertRedirect();
            // Each one typed fresh, not the listing coming back after a miss.
            $this->flushSession();
        }

        $this->artisan('events:aggregate', ['--from' => now()->toDateString()])->assertSuccessful();

        $rows = DB::table('search_daily')->get();
        $this->assertSame(['giày đá'], $rows->pluck('keyword')->all());
        $this->assertSame(4, (int) $rows->first()->searches);
        $this->assertSame(4, (int) $rows->first()->misses);
    }

    /**
     * Rows logged before the cleanup keep what was typed; only the roll-up changes.
     *
     * @return array<string, array{0: list<string>, 1: list<string>}>
     */
    public static function oldRows(): array
    {
        return [
            'khoảng trắng và hoa thường' => [['Giày  Thể   Thao', 'giày thể thao'], ['giày thể thao']],
            'NFC và NFD' => [["gia\u{0300}y", 'giày'], ['giày']],
            'emoji cuối từ' => [['giày 👟', 'giày'], ['giày']],
            'emoji giữa từ' => [['giày 👟 đá', 'giày đá'], ['giày đá']],
            'chỉ có emoji' => [['👟', 'giày'], ['giày']],
            'trái tim có variation selector' => [["giày \u{2764}\u{FE0F}", 'giày'], ['giày']],
            'emoji nối ZWJ' => [["giày \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}", 'giày'], ['giày']],
        ];
    }

    // A-07
    #[DataProvider('oldRows')]
    public function test_dong_tho_cu_tong_hop_ra_tu_khoa_sach(array $typed, array $expected): void
    {
        $day = Carbon::yesterday()->setTime(10, 0);

        foreach ($typed as $i => $keyword) {
            Event::create([
                'session_id' => str_pad("s$i", 40, '0'), 'event_type' => Event::SEARCH,
                'meta' => ['keyword' => $keyword, 'results' => 0], 'created_at' => $day,
            ]);
        }

        $this->artisan('events:aggregate')->assertSuccessful();

        $this->assertSame($expected, DB::table('search_daily')->pluck('keyword')->all());
        $this->assertSame($expected, BehaviourReport::lastDays(7)->missedSearches()->pluck('keyword')->all());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function beyondUtf8mb3(): array
    {
        return [
            'chữ toán học' => ["\u{1D420}\u{1D422}\u{1D41A}\u{1D432}"],
            'chữ toán học kèm từ' => ["giày \u{1D420}\u{1D422}\u{1D41A}\u{1D432}"],
            'emoji nối ZWJ' => ["\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}"],
            'trái tim' => ["\u{2764}\u{FE0F}"],
        ];
    }

    // A-07: SQLite stores these as typed, so the four-byte check is what bites
    // here; MySQL's utf8mb3 would turn them into "?".
    #[DataProvider('beyondUtf8mb3')]
    public function test_tu_khoa_tong_hop_chi_con_ky_tu_utf8mb3_giu_duoc(string $typed): void
    {
        Event::create([
            'session_id' => str_pad('s', 40, '0'), 'event_type' => Event::SEARCH,
            'meta' => ['keyword' => $typed, 'results' => 0], 'created_at' => Carbon::yesterday()->setTime(10, 0),
        ]);

        $this->artisan('events:aggregate')->assertSuccessful();

        foreach (DB::table('search_daily')->pluck('keyword') as $keyword) {
            $this->assertDoesNotMatchRegularExpression('/[\x{10000}-\x{10FFFF}]/u', $keyword);
            $this->assertStringNotContainsString('?', $keyword);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Console\Commands\GenerateSitemap;
use App\Enums\PageType;
use App\Models\CateNewsModel;
use App\Models\NewsModel;
use App\Models\PageModel;
use App\Models\TagsModel;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

class SitemapCommandTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    private const SITE = 'https://shop.example.test';

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['app.url' => self::SITE]);
        url()->forceRootUrl(self::SITE);
        url()->forceScheme('https');

        // Both roots point into a scratch folder, so nothing real is written.
        $this->sandbox = storage_path('framework/testing/sitemap-'.uniqid());
        File::ensureDirectoryExists($this->sandbox.'/storage/app');
        File::ensureDirectoryExists($this->sandbox.'/public');
        $this->app->useStoragePath($this->sandbox.'/storage');
        $this->app->usePublicPath($this->sandbox.'/public');
        $this->seedLookupTables();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->sandbox);
        parent::tearDown();
    }

    public function test_sitemap_liet_ke_cac_trang_dang_hien_thi_tu_co_so_du_lieu(): void
    {
        $this->content();

        $this->artisan('app:generate-sitemap')->assertSuccessful();

        $urls = $this->urls();
        foreach ([
            '/', '/san-pham', '/ve-chung-toi', '/lien-he', '/do-co-chan', '/bang-quy-doi-size',
            '/bai-viet', '/cau-hoi-thuong-gap', '/chinh-sach/tra-hang-hoan-tien',
            '/danh-muc/nike', '/san-pham/dang-ban',
            '/bai-viet/kinh-nghiem', '/tag/chay-bo', '/chi-tiet/bai-dang.html',
            '/chinh-sach/chinh-sach-giao-hang',
        ] as $path) {
            $this->assertContains(self::SITE.rtrim($path, '/') ?: self::SITE, $this->normalise($urls), $path);
        }
    }

    public function test_sitemap_bo_qua_noi_dung_an_hen_gio_va_danh_muc_goc(): void
    {
        $this->content();

        $this->artisan('app:generate-sitemap')->assertSuccessful();

        $urls = $this->urls();
        foreach ([
            '/danh-muc/thuong-hieu', '/danh-muc/an',
            '/san-pham/dang-an', '/san-pham/sap-ban',
            '/bai-viet/danh-muc-an', '/tag/tag-an',
            '/chi-tiet/bai-an.html', '/chi-tiet/bai-hen-gio.html',
            '/chinh-sach/chinh-sach-an',
        ] as $path) {
            $this->assertNotContains(self::SITE.$path, $urls, $path);
        }
    }

    public function test_sitemap_khong_co_url_bo_loc_va_khong_trung_lap(): void
    {
        $this->content();

        $this->artisan('app:generate-sitemap')->assertSuccessful();

        $urls = $this->urls();
        $this->assertNotEmpty($urls);
        $this->assertSame([], array_values(array_filter($urls, fn (string $url) => str_contains($url, '?'))));
        $this->assertSame(count($urls), count(array_unique($urls)));
    }

    public function test_lich_tao_sitemap_khong_chay_chong_len_lan_truoc(): void
    {
        $sitemap = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'app:generate-sitemap'));

        $this->assertNotNull($sitemap);
        $this->assertTrue($sitemap->withoutOverlapping);
    }

    public function test_sitemap_ghi_vao_storage_va_khong_dung_vao_thu_muc_public(): void
    {
        $this->artisan('app:generate-sitemap')->assertSuccessful();

        $this->assertSame($this->sandbox.'/storage/app/sitemap.xml', GenerateSitemap::path());
        $this->assertFileExists(GenerateSitemap::path());
        $this->assertSame([], File::files(public_path()));
    }

    public function test_duong_dan_sitemap_xml_tra_ve_file_vua_tao(): void
    {
        $this->content();
        $this->artisan('app:generate-sitemap')->assertSuccessful();

        $response = $this->get('/sitemap.xml')->assertOk();

        $this->assertStringStartsWith('application/xml', (string) $response->headers->get('Content-Type'));
        $this->assertSame(file_get_contents(GenerateSitemap::path()), $response->getFile()->getContent());
        $this->assertStringContainsString(self::SITE.'/san-pham/dang-ban', $response->getFile()->getContent());
    }

    public function test_chua_tao_sitemap_thi_duong_dan_tra_404(): void
    {
        $this->get('/sitemap.xml')->assertNotFound();
    }

    /**
     * @return list<string>
     */
    private function urls(): array
    {
        $xml = simplexml_load_file(GenerateSitemap::path());
        $this->assertNotFalse($xml);

        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        return $urls;
    }

    /**
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function normalise(array $urls): array
    {
        return array_map(fn (string $url) => rtrim($url, '/') ?: $url, $urls);
    }

    private function content(): void
    {
        DB::table('category')->insert([
            ['cate_id' => 10, 'cate_name' => 'Thương hiệu', 'cate_slug' => 'thuong-hieu', 'cate_parent_id' => null, 'cate_sort' => 2, 'cate_hidden' => 1],
            ['cate_id' => 11, 'cate_name' => 'Nike', 'cate_slug' => 'nike', 'cate_parent_id' => 10, 'cate_sort' => 3, 'cate_hidden' => 1],
            ['cate_id' => 12, 'cate_name' => 'Ẩn', 'cate_slug' => 'an', 'cate_parent_id' => 10, 'cate_sort' => 4, 'cate_hidden' => 0],
        ]);

        $this->makeProduct(slug: 'dang-ban');
        $this->makeProduct(slug: 'dang-an')->update(['pro_hidden' => 0]);
        $this->makeProduct(slug: 'sap-ban')->update(['pro_date' => today()->addDays(3)->toDateString()]);

        $tips = $this->newsCategory('kinh-nghiem', true);
        $this->newsCategory('danh-muc-an', false);
        $this->news('bai-dang.html', $tips, true, today());
        $this->news('bai-an.html', $tips, false, today());
        $this->news('bai-hen-gio.html', $tips, true, today()->addDays(3));

        TagsModel::create(['tag_content' => 'Chạy bộ', 'tag_slug' => 'chay-bo', 'tag_hidden' => 1]);
        TagsModel::create(['tag_content' => 'Tag ẩn', 'tag_slug' => 'tag-an', 'tag_hidden' => 0]);

        PageModel::create(['page_type' => PageType::Policy, 'page_name' => 'Giao hàng', 'page_slug' => 'chinh-sach-giao-hang', 'page_description' => '', 'page_content' => 'x', 'page_hidden' => 1]);
        PageModel::create(['page_type' => PageType::Policy, 'page_name' => 'Ẩn', 'page_slug' => 'chinh-sach-an', 'page_description' => '', 'page_content' => 'x', 'page_hidden' => 0]);
    }

    private function newsCategory(string $slug, bool $visible): CateNewsModel
    {
        return CateNewsModel::create([
            'cate_news_name' => $slug,
            'cate_news_slug' => $slug,
            'cate_news_sort' => CateNewsModel::count() + 1,
            'cate_news_hidden' => $visible ? 1 : 0,
        ]);
    }

    private function news(string $slug, CateNewsModel $category, bool $visible, \DateTimeInterface $postDate): void
    {
        NewsModel::create([
            'news_title' => $slug,
            'news_slug' => $slug,
            'news_summarize' => 'Tóm tắt',
            'news_content' => '<p>Nội dung</p>',
            'news_hidden' => $visible ? 1 : 0,
            'news_SEO_title' => $slug,
            'news_meta_keywords' => 'giày',
            'news_meta_description' => 'Mô tả',
            'views' => 0,
            'post_date' => $postDate->format('Y-m-d'),
            'cate_news_id' => $category->cate_news_id,
        ]);
    }
}

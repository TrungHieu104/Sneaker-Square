<?php

namespace App\Console\Commands;

use App\Models\CategoryModel;
use App\Models\CateNewsModel;
use App\Models\NewsModel;
use App\Models\PageModel;
use App\Models\ProductModel;
use App\Models\TagsModel;
use DateTimeInterface;
use Illuminate\Console\Command;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

/**
 * Lists what the storefront shows, read from the database. Never crawl the
 * site for it: the product filters link to endless combinations of
 * themselves, so a crawl never finishes and holds every PHP worker meanwhile.
 *
 * Written under storage/, not public/: the scheduler runs as the PHP-FPM
 * user, who cannot write to the deployed checkout. SitemapController serves
 * it at /sitemap.xml.
 */
class GenerateSitemap extends Command
{
    protected $signature = 'app:generate-sitemap';

    protected $description = 'Ghi sitemap.xml từ các trang đang hiển thị trên cửa hàng';

    private const VISIBLE = 1;

    private const PAGES = [
        'home.page', 'product.page', 'about.page', 'contact.page', 'foot.measure',
        'size.chart', 'blog.page', 'faq.page', 'policy.return',
    ];

    private Sitemap $sitemap;

    public static function path(): string
    {
        return storage_path('app/sitemap.xml');
    }

    public function handle(): int
    {
        $this->sitemap = Sitemap::create();

        foreach (self::PAGES as $name) {
            $this->add(route($name));
        }

        // The parents only group the menu; products are filed under the children.
        CategoryModel::where('cate_hidden', self::VISIBLE)->whereNotNull('cate_parent_id')->orderBy('cate_sort')
            ->pluck('cate_slug')->each(fn (string $slug) => $this->add(route('product.by.cate', $slug)));

        ProductModel::released()->orderBy('pro_id')->get(['pro_slug', 'updated_at'])
            ->each(fn (ProductModel $product) => $this->add(route('product.detail', $product->pro_slug), $product->updated_at));

        CateNewsModel::where('cate_news_hidden', self::VISIBLE)->orderBy('cate_news_sort')
            ->pluck('cate_news_slug')->each(fn (string $slug) => $this->add(route('cate.news', $slug)));

        TagsModel::where('tag_hidden', self::VISIBLE)->orderBy('tag_id')
            ->pluck('tag_slug')->each(fn (string $slug) => $this->add(route('tags.news', $slug)));

        NewsModel::where('news_hidden', self::VISIBLE)->whereDate('post_date', '<=', today())->orderBy('news_id')
            ->get(['news_slug', 'updated_at'])
            ->each(fn (NewsModel $news) => $this->add(route('news.detail', $news->news_slug), $news->updated_at));

        PageModel::policies()->visible()->orderBy('page_id')
            ->pluck('page_slug')->each(fn (string $slug) => $this->add(route('policy.detail', $slug)));

        $this->sitemap->writeToFile(self::path());
        $this->info('Đã ghi '.count($this->sitemap->getTags()).' đường dẫn vào sitemap.xml.');

        return self::SUCCESS;
    }

    private function add(string $url, ?DateTimeInterface $modified = null): void
    {
        if ($this->sitemap->hasUrl($url)) {
            return;
        }

        $tag = Url::create($url)->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY);

        if ($modified !== null) {
            $tag->setLastModificationDate($modified);
        }

        $this->sitemap->add($tag);
    }
}

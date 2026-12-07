<?php

namespace App\Services;

use App\Models\CategoryModel;
use App\Models\ProductModel;
use App\Models\UserEventModel;
use Illuminate\Support\Facades\Cache;

/**
 * What the search panel offers: a few matching products and the brands they
 * belong to while the shopper types, and somewhere to start before they do.
 */
final class SearchSuggestions
{
    public const MIN_LENGTH = 2;

    private const PRODUCTS = 4;

    private const TRENDING = 6;

    private const TRENDING_DAYS = 30;

    private const TRENDING_CACHE = 'search.trending';

    private const TRENDING_TTL = 3600;

    private const BRAND_PARENT = 1;

    /**
     * @return array{total: int, all_url: string, products: list<array<string, int|string|null>>, categories: list<array{name: string, url: string, count: int}>}
     */
    public function forKeyword(string $keyword): array
    {
        $filters = new ProductListingFilters(keyword: $keyword);
        $matching = ProductModel::released();
        $filters->apply($matching);

        $products = (clone $matching)->withPriceRange()
            ->orderByDesc('pro_views')
            ->limit(self::PRODUCTS)
            ->get()
            ->map(fn (ProductModel $product) => $this->product($product))
            ->values()
            ->all();

        $perCategory = (clone $matching)->selectRaw('cate_id, count(*) as found')->groupBy('cate_id')->pluck('found', 'cate_id');
        $categories = CategoryModel::whereIn('cate_id', $perCategory->keys())->where('cate_hidden', 1)->orderBy('cate_sort')->get()
            ->map(fn (CategoryModel $category) => [
                'name' => (string) $category->cate_name,
                'url' => (new ProductListingFilters(keyword: $keyword, categories: [(string) $category->cate_slug]))->url(),
                'count' => (int) $perCategory[$category->cate_id],
            ])
            ->values()
            ->all();

        return [
            'total' => (int) $perCategory->sum(),
            'all_url' => $filters->url(),
            'products' => $products,
            'categories' => $categories,
        ];
    }

    /**
     * Before anything is typed: what other shoppers search for and the brands.
     *
     * @return array{trending: list<array{label: string, url: string}>, brands: list<array{label: string, url: string}>}
     */
    public function starters(): array
    {
        $link = fn (string $label, ProductListingFilters $filters) => ['label' => $label, 'url' => $filters->url()];

        return [
            'trending' => array_map(fn (string $keyword) => $link($keyword, new ProductListingFilters(keyword: $keyword)), $this->trending()),
            'brands' => CategoryModel::where('cate_parent_id', self::BRAND_PARENT)->where('cate_hidden', 1)->orderBy('cate_sort')->get()
                ->map(fn (CategoryModel $brand) => $link((string) $brand->cate_name, new ProductListingFilters(categories: [(string) $brand->cate_slug])))
                ->values()
                ->all(),
        ];
    }

    /**
     * The keywords most shoppers searched for lately and found something with.
     * One shopper repeating a search counts once, so a single visitor (or a
     * test run) cannot fill the list.
     *
     * @return list<string>
     */
    public function trending(): array
    {
        return Cache::remember(self::TRENDING_CACHE, self::TRENDING_TTL, fn () => UserEventModel::query()
            ->where('event_type', UserEventModel::SEARCH)
            ->where('created_at', '>=', now()->subDays(self::TRENDING_DAYS))
            ->get(['session_id', 'meta'])
            ->filter(fn (UserEventModel $event) => (int) ($event->meta['results'] ?? 0) > 0)
            ->map(fn (UserEventModel $event) => [
                'keyword' => mb_strtolower(trim((string) ($event->meta['keyword'] ?? ''))),
                'session' => (string) $event->session_id,
            ])
            ->filter(fn (array $search) => $search['keyword'] !== '')
            ->unique(fn (array $search) => $search['keyword'].'|'.$search['session'])
            ->countBy('keyword')
            ->sortDesc()
            ->take(self::TRENDING)
            ->keys()
            ->map(fn ($keyword) => (string) $keyword)
            ->values()
            ->all());
    }

    /**
     * @return array<string, int|string|null>
     */
    private function product(ProductModel $product): array
    {
        $selling = $product->priceRange()['min'];
        $list = $product->listPriceRange()['min'];
        $off = $list > 0 ? (int) round((1 - $selling / $list) * 100) : 0;

        return [
            'name' => (string) $product->pro_name,
            'url' => route('product.detail', $product->pro_slug),
            'image' => asset($product->pro_img),
            'price' => $product->displaySellingPrice().' đ',
            'list_price' => $product->isOnSale() ? $product->displayListPrice().' đ' : null,
            // A thousand off a two-million pair would read "-0%".
            'off' => $off >= 1 ? $off : null,
        ];
    }
}

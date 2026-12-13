<?php

namespace App\Services;

use App\Models\CategoryModel;
use App\Models\ProductModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What the customer narrowed the product listing down to, and the links that
 * change one filter while keeping the others.
 *
 * Every link points at /san-pham with the whole set of filters, so choosing a
 * size after a brand and a price range keeps both.
 */
final class ProductListingFilters
{
    public const KEYWORD = 'keyword';

    public const CATEGORIES = 'danh-muc';

    public const SIZE = 'size';

    public const MIN_PRICE = 'min_price';

    public const MAX_PRICE = 'max_price';

    public const PRICE = 'price';

    private const SORT = 'sort';

    /** On/off filters, keyed by their query parameter. */
    public const TOGGLES = [
        'giam-gia' => 'Đang giảm giá',
        'hot' => 'Sản phẩm hot',
        'moi' => 'Hàng mới về',
    ];

    /** How recent a release date counts as "new". */
    public const NEW_DAYS = 30;

    /** The slider moves in these steps. */
    public const PRICE_STEP = 50_000;

    /** The slider's far end is the dearest product rounded up to this. */
    private const CEILING_ROUND = 500_000;

    /** More words than this is a sentence, not a search. */
    private const MAX_WORDS = 6;

    /** Quick picks above the slider; a null end is open. */
    public const PRICE_PRESETS = [
        ['Dưới 1 triệu', null, 1_000_000],
        ['1 – 2 triệu', 1_000_000, 2_000_000],
        ['2 – 3 triệu', 2_000_000, 3_000_000],
        ['Trên 3 triệu', 3_000_000, null],
    ];

    /**
     * @param  list<string>  $categories  category slugs, any of which may match
     * @param  list<string>  $toggles  keys of {@see TOGGLES} that are on
     */
    public function __construct(
        public readonly ?string $keyword = null,
        public readonly ?int $minPrice = null,
        public readonly ?int $maxPrice = null,
        public readonly ?string $sort = null,
        public readonly array $categories = [],
        public readonly ?int $size = null,
        public readonly array $toggles = [],
    ) {}

    public static function fromRequest(Request $request): self
    {
        // Zero means "no limit", the same as leaving it out.
        $number = fn (string $key): ?int => max(0, (int) $request->input($key)) ?: null;
        $text = function (string $key) use ($request): ?string {
            $value = $request->input($key);
            $value = is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim(strip_tags($value)) : '';

            return $value === '' ? null : $value;
        };

        // /danh-muc/{slug} is the same listing with that category already ticked.
        $categories = (array) $request->input(self::CATEGORIES, []);
        $categories[] = $request->route('cate_slug');
        $categories = array_values(array_unique(array_filter($categories, fn ($slug) => is_string($slug) && $slug !== '')));

        $keyword = $request->input(self::KEYWORD);
        $keyword = is_string($keyword) && mb_check_encoding($keyword, 'UTF-8') ? SearchKeyword::clean($keyword) : '';

        return new self(
            $keyword === '' ? null : $keyword,
            $number(self::MIN_PRICE),
            $number(self::MAX_PRICE),
            $text(self::SORT),
            $categories,
            $number(self::SIZE),
            array_values(array_filter(array_keys(self::TOGGLES), fn (string $toggle) => $request->boolean($toggle))),
        );
    }

    /**
     * The keyword split into words. A name has to contain every one of them,
     * so "superstar hanami" and "hanami superstar" find the same pair.
     *
     * @return list<string>
     */
    public function words(): array
    {
        $words = preg_split('/\s+/u', (string) $this->keyword, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * Narrows a product query to these filters. Prices are compared on the list
     * price, the one the listing sorts and labels by.
     *
     * @param  Builder<ProductModel>  $products
     * @param  list<string>  $except  filters to leave out, to count what an option of that filter would leave
     */
    public function apply(Builder $products, array $except = []): void
    {
        foreach ($this->words() as $word) {
            $products->where('pro_name', 'like', '%'.$word.'%');
        }

        if (! in_array(self::PRICE, $except, true)) {
            $products->when($this->minPrice, fn (Builder $q, int $min) => $q->where('pro_price', '>=', $min))
                ->when($this->maxPrice, fn (Builder $q, int $max) => $q->where('pro_price', '<=', $max));
        }

        if ($this->categories !== [] && ! in_array(self::CATEGORIES, $except, true)) {
            $products->whereIn('cate_id', CategoryModel::select('cate_id')
                ->whereIn('cate_slug', $this->categories)
                ->where('cate_hidden', 1));
        }

        if ($this->size !== null && ! in_array(self::SIZE, $except, true)) {
            $products->whereHas('getQuantities', fn (Builder $variants) => $variants
                ->where('quantity', '>', 0)
                ->whereHas('getSize', fn (Builder $size) => $size->where('size', $this->size)));
        }

        foreach (array_diff($this->toggles, $except) as $toggle) {
            self::applyToggle($products, $toggle);
        }
    }

    /**
     * @param  Builder<ProductModel>  $products
     */
    public static function applyToggle(Builder $products, string $toggle): void
    {
        match ($toggle) {
            'giam-gia' => $products->onSale(),
            'hot' => $products->where('pro_hot', 1),
            'moi' => $products->whereDate('pro_date', '>=', now()->subDays(self::NEW_DAYS)->toDateString()),
        };
    }

    /**
     * The filters to carry, with some changed; a null value drops that key.
     *
     * @param  array<string, int|string|list<string>|null>  $changes
     * @return array<string, int|string|list<string>>
     */
    public function query(array $changes = []): array
    {
        $current = [
            self::KEYWORD => $this->keyword,
            self::CATEGORIES => $this->categories === [] ? null : $this->categories,
            self::SIZE => $this->size,
            self::MIN_PRICE => $this->minPrice,
            self::MAX_PRICE => $this->maxPrice,
        ];
        // Every toggle holds its place, on or off, so switching one on does not
        // move it behind the sort.
        foreach (array_keys(self::TOGGLES) as $toggle) {
            $current[$toggle] = $this->hasToggle($toggle) ? 1 : null;
        }
        $current[self::SORT] = $this->sort;

        return array_filter(array_replace($current, $changes), fn ($value) => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, int|string|list<string>|null>  $changes
     */
    public function url(array $changes = []): string
    {
        // "danh-muc[]=a&danh-muc[]=b" rather than "danh-muc[0]=a&danh-muc[1]=b".
        $query = preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($this->query($changes)));

        return route('product.page').($query === '' ? '' : '?'.$query);
    }

    public function categoryUrl(string $slug): string
    {
        $categories = $this->hasCategory($slug)
            ? array_values(array_diff($this->categories, [$slug]))
            : [...$this->categories, $slug];

        return $this->url([self::CATEGORIES => $categories]);
    }

    public function sizeUrl(int $size): string
    {
        return $this->url([self::SIZE => $this->size === $size ? null : $size]);
    }

    public function toggleUrl(string $toggle): string
    {
        return $this->url([$toggle => $this->hasToggle($toggle) ? null : 1]);
    }

    public function priceUrl(?int $from, ?int $to): string
    {
        return $this->url([self::MIN_PRICE => $from, self::MAX_PRICE => $to]);
    }

    public function hasCategory(string $slug): bool
    {
        return in_array($slug, $this->categories, true);
    }

    public function hasToggle(string $toggle): bool
    {
        return in_array($toggle, $this->toggles, true);
    }

    public function isPrice(?int $from, ?int $to): bool
    {
        return $this->minPrice === $from && $this->maxPrice === $to;
    }

    public function hasPrice(): bool
    {
        return $this->minPrice !== null || $this->maxPrice !== null;
    }

    /**
     * Every filter except the price, as fields for the price form to send back.
     *
     * @return list<array{string, string}>
     */
    public function fieldsBesidePrice(): array
    {
        $fields = [];
        foreach ($this->query([self::MIN_PRICE => null, self::MAX_PRICE => null]) as $key => $value) {
            foreach ((array) $value as $item) {
                $fields[] = [is_array($value) ? $key.'[]' : $key, (string) $item];
            }
        }

        return $fields;
    }

    public function priceLabel(): string
    {
        $vnd = fn (int $amount): string => number_format($amount, 0, ',', '.');

        return match (true) {
            $this->minPrice !== null && $this->maxPrice !== null => $vnd($this->minPrice).' – '.$vnd($this->maxPrice).' đ',
            $this->minPrice !== null => 'Từ '.$vnd($this->minPrice).' đ',
            default => 'Đến '.$vnd((int) $this->maxPrice).' đ',
        };
    }

    /**
     * The far end of the price slider.
     */
    public function priceCeiling(): int
    {
        $dearest = (int) ProductModel::released()->max('pro_price');

        return max(self::CEILING_ROUND, (int) ceil($dearest / self::CEILING_ROUND) * self::CEILING_ROUND);
    }

    /**
     * One tag per filter in force, each with the link that lifts it alone.
     *
     * @param  Collection<int, CategoryModel>  $categories  the visible categories, to name the chosen ones
     * @return list<array{label: string, remove: string}>
     */
    public function active(Collection $categories): array
    {
        $tags = [];
        if ($this->keyword !== null) {
            $tags[] = ['label' => '"'.$this->keyword.'"', 'remove' => $this->url([self::KEYWORD => null])];
        }
        foreach ($categories->whereIn('cate_slug', $this->categories) as $category) {
            $tags[] = ['label' => (string) $category->cate_name, 'remove' => $this->categoryUrl((string) $category->cate_slug)];
        }
        if ($this->size !== null) {
            $tags[] = ['label' => 'Size '.$this->size, 'remove' => $this->sizeUrl($this->size)];
        }
        if ($this->hasPrice()) {
            $tags[] = ['label' => $this->priceLabel(), 'remove' => $this->priceUrl(null, null)];
        }
        foreach ($this->toggles as $toggle) {
            $tags[] = ['label' => self::TOGGLES[$toggle], 'remove' => $this->toggleUrl($toggle)];
        }

        return $tags;
    }

    /**
     * @param  Collection<int, CategoryModel>  $categories
     */
    public function title(Collection $categories): string
    {
        $chosen = $categories->whereIn('cate_slug', $this->categories);

        return match (true) {
            $this->keyword !== null => 'Tìm kiếm "'.$this->keyword.'" tại Sneaker Square',
            $chosen->count() === 1 => (string) $chosen->first()?->cate_name,
            $this->toggles === ['hot'] => 'Sản phẩm nổi bật tại Sneaker Square',
            $this->toggles === ['giam-gia'] => 'Sản phẩm đang sale tại Sneaker Square',
            default => 'Tất cả sản phẩm tại Sneaker Square',
        };
    }
}

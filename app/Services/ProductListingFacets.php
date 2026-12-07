<?php

namespace App\Services;

use App\Models\ProductModel;
use App\Models\SizeModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

/**
 * How many products each option in the filter column would leave.
 *
 * Each count keeps every other filter in force and drops the one it belongs
 * to, so ticking a second brand shows what it adds rather than zero.
 */
final class ProductListingFacets
{
    public function __construct(private readonly ProductListingFilters $filters) {}

    /**
     * @param  list<string>  $except
     * @return Builder<ProductModel>
     */
    private function matching(array $except): Builder
    {
        $products = ProductModel::released();
        $this->filters->apply($products, $except);

        return $products;
    }

    /**
     * @return array<int, int> products per category id
     */
    public function categories(): array
    {
        return $this->matching([ProductListingFilters::CATEGORIES])
            ->selectRaw('cate_id, count(*) as found')
            ->groupBy('cate_id')
            ->pluck('found', 'cate_id')
            ->map(fn ($found) => (int) $found)
            ->all();
    }

    /**
     * Every size the shop lists, smallest first, with how many products have
     * it in stock.
     *
     * @return array<int, int>
     */
    public function sizes(): array
    {
        $matching = $this->matching([ProductListingFilters::SIZE])->select('products.pro_id');

        return SizeModel::query()
            ->where('size.size_hidden', 1)
            ->leftJoin('products_quantity', fn (JoinClause $stock) => $stock
                ->on('products_quantity.size_id', '=', 'size.size_id')
                ->where('products_quantity.quantity', '>', 0)
                ->whereIn('products_quantity.pro_id', $matching))
            ->selectRaw('size.size as shoe_size, count(distinct products_quantity.pro_id) as found')
            ->groupBy('size.size')
            ->pluck('found', 'shoe_size')
            ->mapWithKeys(fn ($found, $size) => [(int) $size => (int) $found])
            ->sortKeys()
            ->all();
    }

    /**
     * @return array<string, int> products per toggle, if it were switched on
     */
    public function toggles(): array
    {
        $counts = [];
        foreach (array_keys(ProductListingFilters::TOGGLES) as $toggle) {
            $products = $this->matching([$toggle]);
            ProductListingFilters::applyToggle($products, $toggle);
            $counts[$toggle] = $products->count();
        }

        return $counts;
    }
}

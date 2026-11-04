<?php

namespace App\Http\Controllers\Frontend;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\Concerns\SharesStorefrontLayout;
use App\Models\CategoryModel as Category;
use App\Models\LikeModel;
use App\Models\ProductModel as Product;
use App\Models\ProductQuantityModel as Quantity;
use App\Models\SizeModel as Size;
use App\Models\UserEventModel;
use App\Services\Analytics\Recommender;
use App\Services\ProductListingFacets;
use App\Services\ProductListingFilters;
use App\Services\ShoeSizeMemory;
use App\Services\UserEventLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;

/**
 * Product listing and the product page.
 */
class ProductController extends Controller
{
    use SharesStorefrontLayout;

    public function __construct(
        Request $request,
        private readonly UserEventLog $events,
    ) {
        $this->shareStorefrontLayout();
        View::share('keyword', $this->queryText($request, 'keyword'));
    }

    public function index(Request $request, ShoeSizeMemory $sizeMemory)
    {
        $filters = ProductListingFilters::fromRequest($request);
        $getAllProduct = Product::withRatingSummary()->withPriceRange()->released();
        $filters->apply($getAllProduct);
        $this->applySort($getAllProduct, $filters->sort);

        $found = $getAllProduct->count();
        $this->recordBrowsing($request, $filters->keyword ?? '', $filters->sort, $found);

        if ($found === 0) {
            Session::flash('iconMessage', 'info');
            $this->events->markReturning();

            return redirect()->back()->with('message', 'Không tìm thấy sản phẩm nào.');
        }
        $getAllProduct = $getAllProduct->paginate(9, total: $found)->appends($filters->query());
        if ($request->ajax()) {
            return response()->json([
                'view' => View::make('frontend.pages.product.product_filter', compact('getAllProduct'))->render(),
            ]);
        }

        $url = Route::getFacadeRoot()->current()->uri;
        $getAllCate = Category::withCount('getProductsInCate')
            ->where('cate_hidden', 1)->orderBy('cate_sort', 'asc')->get();
        $getAccessories = Category::with([
            // The accessories block on product_page.blade.php draws stars for
            // every product in these categories, so load the ratings with them.
            'getProductsInCate' => fn ($products) => $products->released()->withRatingSummary()->withPriceRange(),
        ])->where('cate_parent_id', 6)->where('cate_hidden', 1)->get();

        $facets = new ProductListingFacets($filters);

        return view('frontend.pages.product.product_page', [
            'getAllCate' => $getAllCate,
            'getAllProduct' => $getAllProduct,
            'getAccessories' => $getAccessories,
            'url' => $url,
            'filters' => $filters,
            'activeFilters' => $filters->active($getAllCate),
            'priceCeiling' => $filters->priceCeiling(),
            'categoryCounts' => $facets->categories(),
            'sizeCounts' => $facets->sizes(),
            'toggleCounts' => $facets->toggles(),
            'mySize' => $sizeMemory->remembered(),
        ]);
    }

    /**
     * The search and the sort the listing was asked for, once per listing
     * rather than once per page of it.
     */
    private function recordBrowsing(Request $request, string $keyword, ?string $sort, int $found): void
    {
        if ((int) $request->input('page', 1) > 1 || $this->events->isReturning()) {
            return;
        }

        if ($keyword !== '') {
            $this->events->record(UserEventModel::SEARCH, ['meta' => ['keyword' => $keyword, 'results' => $found]]);
        }

        if ($sort !== null && $sort !== '') {
            $this->events->record(UserEventModel::FILTER, ['meta' => [
                'sort' => $sort,
                'category' => $request->route('cate_slug'),
            ]]);
        }
    }

    /**
     * The orderings the listing's sort menu offers, by their slug in the URL.
     * An unknown slug leaves the listing in its natural order.
     */
    private function applySort($products, ?string $sort): void
    {
        match ($sort) {
            'gia-giam' => $products->orderBySellingPrice('desc'),
            'gia-tang' => $products->orderBySellingPrice('asc'),
            'moi-nhat' => $products->orderBy('created_at', 'DESC'),
            'cu-nhat' => $products->orderBy('created_at', 'ASC'),
            'a-z' => $products->orderBy('pro_name', 'ASC'),
            'z-a' => $products->orderBy('pro_name', 'DESC'),
            default => null,
        };
    }

    /**
     * One person opening the page: not a machine, and not the page they were
     * already on coming back after an add to cart.
     */
    private function countView(Request $request, Product $product): void
    {
        if ($this->events->visitorId() === null || $this->events->isReturning()) {
            return;
        }

        $product->pro_views++;
        $product->save();
        // A visit that came from a recommendation says which block, so the
        // block's clicks can be counted. A link passed on to someone who was
        // never offered it is an ordinary visit.
        $source = Recommender::URL_SOURCES[(string) $this->queryText($request, 'tu')] ?? null;
        $source = $source && $this->events->wasOffered((int) $product->pro_id, $source) ? $source : null;
        $this->events->record(UserEventModel::VIEW_PRODUCT, ['pro_id' => $product->pro_id] + ($source ? ['meta' => ['source' => $source]] : []));
    }

    public function detail(Request $request, string $proSlug = '')
    {
        $proId = Product::where('pro_slug', $proSlug)
            ->released()
            ->value('pro_id');

        if ($proId == null) {
            Session::flash('iconMessage', 'info');

            return redirect()->route('product.page')->with('message', 'Sản phẩm không tồn tại');
        }

        // The page prints the category, the gallery and every visible review with
        // its author. Loaded here in four queries rather than one per review.
        $detailProduct = Product::withRatingSummary()->withPriceRange()
            ->with([
                'getCate',
                'getImages',
                'getQuantities',
                'getComments' => fn ($comments) => $comments->where('comment_hidden', 1)->with('getUsers'),
            ])
            ->where('pro_id', $proId)
            ->first();
        $this->countView($request, $detailProduct);

        $getColor = Quantity::select('pro_id', 'products_quantity.color_id', 'color')
            ->where('pro_id', $proId)
            ->join('color', 'products_quantity.color_id', '=', 'color.color_id')
            ->groupBy('pro_id', 'products_quantity.color_id', 'color')
            ->get();

        $getSize = Quantity::select('pro_id', 'products_quantity.size_id', 'size')
            ->where('pro_id', $proId)
            ->join('size', 'products_quantity.size_id', '=', 'size.size_id')
            ->groupBy('pro_id', 'products_quantity.size_id', 'size')
            ->get();

        $hotProduct = Product::withRatingSummary()->withPriceRange()->where('pro_hot', 1)
            ->released()
            ->orderBy('pro_date', 'desc')
            ->limit(5)
            ->get();

        $hasPurchased = false;
        if (Auth::check()) {
            $hasPurchased = DB::table('order')
                ->join('order_details', 'order.order_id', '=', 'order_details.order_id')
                ->where('order.user_id', Auth::id())
                ->where('order_details.pro_id', $proId)
                ->where('order.order_status', OrderStatus::Completed)
                ->exists();
        }

        $likeStatus = LikeModel::where('pro_id', $proId)->where('user_id', Auth::id())->first();

        // Both keyed "colour-size": one for the script that swaps the displayed
        // price, one for the script that greys out the sizes a colour has run out
        // of.
        $variantPrices = [];
        $variantStock = [];
        foreach ($detailProduct->getQuantities as $variant) {
            $key = $variant->color_id.'-'.$variant->size_id;

            $variantPrices[$key] = [
                'price' => $variant->sellingPrice($detailProduct),
                'list' => $variant->listPrice($detailProduct),
            ];
            $variantStock[$key] = (int) $variant->quantity;
        }

        // Answered before the customer picks anything. Without it the only way
        // to learn the shelf is empty is to fill in the form and be turned away.
        $stockTotal = (int) $detailProduct->getQuantities->sum('quantity');

        return view('frontend.pages.product.product_detail', compact('detailProduct', 'getColor', 'getSize', 'hotProduct', 'likeStatus', 'hasPurchased', 'variantPrices', 'variantStock', 'stockTotal'));
    }
}

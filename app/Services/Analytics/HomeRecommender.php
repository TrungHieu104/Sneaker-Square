<?php

namespace App\Services\Analytics;

use App\Enums\OrderStatus;
use App\Models\CategoryModel;
use App\Models\OrderModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Services\ShoeSizeMemory;
use App\Services\UserEventLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The home page's "picked for you" block: eight products, shared out between
 * the categories this shopper has lately shown interest in, in proportion to
 * that interest. A shopper with no history gets what is popular.
 *
 * Interest is read from the event log, so it follows the shopper as it moves
 * from one brand to another. An account with no log (it never agreed to
 * tracking, or bought before the log existed) falls back on its orders.
 */
class HomeRecommender
{
    private const SLOTS = 8;

    // Fewer than this is not worth a block on the home page.
    private const MIN_TILES = 2;

    private const HISTORY_DAYS = 90;

    // An event counts half as much for every week since it happened.
    private const HALF_LIFE_DAYS = 7;

    // A category with less of the interest than this is noise, not a taste.
    private const MIN_SHARE = 0.1;

    private const POPULAR_DAYS = 30;

    private const POPULAR_CACHE_SECONDS = 3600;

    private const POPULAR_CACHE_KEY = 'home-recommender:popularity';

    // Socks run out; a pair of shoes bought once is not bought again.
    private const ACCESSORY_REPEAT_DAYS = 30;

    private const ORDER_POINTS = 5;

    private const POINTS = [
        Event::PURCHASE => self::ORDER_POINTS,
        Event::ADD_CART => 3,
        Event::WISHLIST => 3,
        Event::SELECT_VARIANT => 2,
        Event::VIEW_PRODUCT => 1,
        Event::REMOVE_CART => -3,
    ];

    private const POPULARITY = [
        Event::PURCHASE => 5,
        Event::ADD_CART => 3,
        Event::WISHLIST => 2,
        Event::VIEW_PRODUCT => 1,
    ];

    private const NOT_KEPT = [OrderStatus::Cancelled, OrderStatus::Returning, OrderStatus::Returned];

    private const RECEIVED = [OrderStatus::Delivered, OrderStatus::Completed, OrderStatus::PartiallyReturned];

    public function __construct(
        private readonly UserEventLog $events,
        private readonly ShoeSizeMemory $sizes,
    ) {}

    /**
     * @return array{source: string, products: Collection<int, ProductModel>}|null
     */
    public function forShopper(): ?array
    {
        $id = Auth::id();
        $userId = $id === null ? null : (int) $id;
        $visitor = $this->events->visitorId();

        $interest = $this->interest($visitor, $userId);
        $candidates = $this->candidates($this->alreadyBought($visitor, $userId));
        $products = $this->pick($candidates, $this->slots($interest));

        if ($products->count() < self::MIN_TILES) {
            return null;
        }

        return [
            'source' => $interest === [] ? Recommender::HOME_POPULAR : Recommender::HOME_PERSONAL,
            'products' => $products,
        ];
    }

    /**
     * Interest per category, strongest first. Only positive scores: a category
     * whose products were only taken out of the cart is not a taste.
     *
     * @return array<int, float>
     */
    private function interest(?string $visitor, ?int $userId): array
    {
        $scores = $visitor === null ? [] : $this->interestFromLog($visitor, $userId);

        if ($scores === [] && $userId !== null) {
            $scores = $this->interestFromOrders($userId);
        }

        $scores = array_filter($scores, fn (float $score) => $score > 0);
        arsort($scores);

        return $scores;
    }

    /**
     * @return array<int, float>
     */
    private function interestFromLog(string $visitor, ?int $userId): array
    {
        $events = Event::query()->mine($visitor, $userId)
            ->whereIn('event_type', array_keys(self::POINTS))
            ->whereNotNull('pro_id')
            ->where('created_at', '>=', now()->subDays(self::HISTORY_DAYS))
            // A cancelled or returned order says nothing about what they like.
            ->where(fn (Builder $query) => $query->whereNull('order_id')->orWhereNotIn('order_id', $this->notKeptOrders()))
            ->get(['event_type', 'pro_id', 'created_at']);

        $categories = $this->categoriesOf($events->pluck('pro_id')->all());
        $scores = [];

        foreach ($events as $event) {
            $category = $categories[(int) $event->pro_id] ?? null;

            if ($category !== null && $event->created_at !== null) {
                $scores[$category] = ($scores[$category] ?? 0.0) + self::POINTS[$event->event_type] * $this->decay($event->created_at);
            }
        }

        return $scores;
    }

    /**
     * @return array<int, float>
     */
    private function interestFromOrders(int $userId): array
    {
        $lines = ShoeSizeMemory::keptPurchases($userId)
            ->whereIn('order.order_status', array_map(fn (OrderStatus $status) => $status->value, self::RECEIVED))
            ->get(['order_details.pro_id', 'order.order_delivered_at', 'order.order_date']);

        $categories = $this->categoriesOf($lines->pluck('pro_id')->all());
        $scores = [];

        foreach ($lines as $line) {
            $category = $categories[(int) $line->pro_id] ?? null;

            if ($category !== null) {
                $received = Carbon::parse($line->order_delivered_at ?? $line->order_date);
                $scores[$category] = ($scores[$category] ?? 0.0) + self::ORDER_POINTS * $this->decay($received);
            }
        }

        return $scores;
    }

    private function decay(CarbonInterface $at): float
    {
        $days = max(0, $at->diffInSeconds(now())) / 86400;

        return 0.5 ** ($days / self::HALF_LIFE_DAYS);
    }

    /**
     * How many slots each category gets, by largest remainder so the counts
     * add up to exactly SLOTS.
     *
     * @param  array<int, float>  $interest
     * @return array<int, int>
     */
    private function slots(array $interest): array
    {
        $total = array_sum($interest);
        $kept = array_filter($interest, fn (float $score) => $score / $total >= self::MIN_SHARE);
        $keptTotal = array_sum($kept);
        $slots = [];
        $remainders = [];

        foreach ($kept as $category => $score) {
            $exact = self::SLOTS * $score / $keptTotal;
            $slots[$category] = (int) floor($exact);
            $remainders[$category] = $exact - $slots[$category];
        }

        arsort($remainders);

        foreach (array_slice(array_keys($remainders), 0, self::SLOTS - array_sum($slots)) as $category) {
            $slots[$category]++;
        }

        return $slots;
    }

    /**
     * Each category's share, strongest category first, then the most popular
     * of the rest for any slot a category could not fill.
     *
     * @param  Collection<int, ProductModel>  $candidates
     * @param  array<int, int>  $slots
     * @return Collection<int, ProductModel>
     */
    private function pick(Collection $candidates, array $slots): Collection
    {
        $picked = collect();

        foreach ($slots as $category => $count) {
            $picked = $picked->concat($candidates->where('cate_id', $category)->take($count));
        }

        $taken = $picked->pluck('pro_id')->all();
        $rest = $candidates->reject(fn (ProductModel $product) => in_array($product->pro_id, $taken, true));

        return $picked->concat($rest)->take(self::SLOTS)->values();
    }

    /**
     * What may be shown and is in stock: the shopper's own size first, then
     * the most popular.
     *
     * @param  array<int, int>  $excluded
     * @return Collection<int, ProductModel>
     */
    private function candidates(array $excluded): Collection
    {
        $popularity = $this->popularity();
        $sizeIds = $this->rememberedSizeIds();

        return ProductModel::withPriceRange()
            ->with('getQuantities')
            ->released()
            ->whereNotIn('pro_id', $excluded)
            ->get()
            ->filter(fn (ProductModel $product) => $product->getQuantities->where('quantity', '>', 0)->isNotEmpty())
            ->sortBy([
                fn (ProductModel $a, ProductModel $b) => $this->fits($b, $sizeIds) <=> $this->fits($a, $sizeIds),
                fn (ProductModel $a, ProductModel $b) => ($popularity[$b->pro_id] ?? 0) <=> ($popularity[$a->pro_id] ?? 0),
                fn (ProductModel $a, ProductModel $b) => $b->pro_views <=> $a->pro_views,
                fn (ProductModel $a, ProductModel $b) => $b->pro_id <=> $a->pro_id,
            ])
            ->values();
    }

    /**
     * @param  array<int, int|string>  $sizeIds
     */
    private function fits(ProductModel $product, array $sizeIds): bool
    {
        return $sizeIds !== []
            && $product->getQuantities->where('quantity', '>', 0)->whereIn('size_id', $sizeIds)->isNotEmpty();
    }

    /**
     * @return array<int, int|string>
     */
    private function rememberedSizeIds(): array
    {
        $size = $this->sizes->remembered()['size'];

        return $size === null ? [] : DB::table('size')->where('size', (string) $size)->pluck('size_id')->all();
    }

    /**
     * Weighted events per product over the last month, from the nightly
     * roll-up. The same for every shopper, so worked out once an hour.
     *
     * @return array<int, int>
     */
    private function popularity(): array
    {
        return Cache::remember(self::POPULAR_CACHE_KEY, self::POPULAR_CACHE_SECONDS, function (): array {
            $scores = [];

            DB::table('event_daily_variants')
                ->where('day', '>=', now()->subDays(self::POPULAR_DAYS)->toDateString())
                ->whereIn('event_type', array_keys(self::POPULARITY))
                ->whereNotNull('pro_id')
                ->groupBy('pro_id', 'event_type')
                ->selectRaw('pro_id, event_type, SUM(events) as events')
                ->get()
                ->each(function (object $row) use (&$scores) {
                    $scores[(int) $row->pro_id] = ($scores[(int) $row->pro_id] ?? 0) + self::POPULARITY[$row->event_type] * (int) $row->events;
                });

            return $scores;
        });
    }

    /**
     * Products the shopper already has. An accessory only for a month: by
     * then they may well want more socks.
     *
     * @return array<int, int>
     */
    private function alreadyBought(?string $visitor, ?int $userId): array
    {
        $bought = collect();

        if ($userId !== null) {
            $bought = ShoeSizeMemory::keptPurchases($userId)
                ->get(['order_details.pro_id', 'order.order_date as bought_at'])
                ->map(fn (object $line) => ['pro_id' => (int) $line->pro_id, 'at' => Carbon::parse($line->bought_at)]);
        }

        if ($visitor !== null) {
            $bought = $bought->concat(Event::query()->mine($visitor, $userId)
                ->where('event_type', Event::PURCHASE)
                ->whereNotIn('order_id', $this->notKeptOrders())
                ->get(['pro_id', 'created_at'])
                ->map(fn (Event $event) => ['pro_id' => (int) $event->pro_id, 'at' => $event->created_at ?? now()]));
        }

        $accessories = ProductModel::whereIn('pro_id', $bought->pluck('pro_id')->unique()->all())
            ->whereIn('cate_id', CategoryModel::where('cate_parent_id', CategoryModel::ACCESSORIES)->select('cate_id'))
            ->pluck('pro_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $repeatFrom = now()->subDays(self::ACCESSORY_REPEAT_DAYS);

        return $bought
            ->reject(fn (array $line) => in_array($line['pro_id'], $accessories, true) && $line['at']->lt($repeatFrom))
            ->pluck('pro_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return Builder<OrderModel>
     */
    private function notKeptOrders(): Builder
    {
        return OrderModel::whereIn('order_status', array_map(fn (OrderStatus $status) => $status->value, self::NOT_KEPT))
            ->select('order_id');
    }

    /**
     * @param  array<int, mixed>  $productIds
     * @return array<int, int>
     */
    private function categoriesOf(array $productIds): array
    {
        return ProductModel::whereIn('pro_id', array_unique($productIds))
            ->pluck('cate_id', 'pro_id')
            ->mapWithKeys(fn ($category, $id) => [(int) $id => (int) $category])
            ->all();
    }
}

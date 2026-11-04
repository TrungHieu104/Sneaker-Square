<?php

namespace App\Services\Analytics;

use App\Models\UserEventModel;
use App\Services\SearchKeyword;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Folds one day of user_events into the daily tables the behaviour
 * report reads, so the report never scans the raw log.
 *
 * A day is always rebuilt whole: its rows are deleted and written again in one
 * transaction, which makes a second run over the same day a no-op rather than
 * a double count. A purchase is counted only while it stands, so a day is built
 * again when an order bought on it is cancelled or its goods come back.
 */
class EventAggregator
{
    // Events that name a product; the variant table only holds these.
    private const PRODUCT_EVENTS = [
        UserEventModel::VIEW_PRODUCT,
        UserEventModel::SELECT_VARIANT,
        UserEventModel::STOCK_OUT_HIT,
        UserEventModel::ADD_CART,
        UserEventModel::REMOVE_CART,
        UserEventModel::WISHLIST,
        UserEventModel::PURCHASE,
        UserEventModel::REVIEW,
    ];

    private const KEYWORD_LENGTH = 191;

    public function aggregate(Carbon $day): void
    {
        $from = $day->copy()->startOfDay();
        $to = $day->copy()->endOfDay();
        $date = $from->toDateString();

        DB::transaction(function () use ($from, $to, $date) {
            DB::table('event_daily_totals')->where('day', $date)->delete();
            DB::table('event_daily_variants')->where('day', $date)->delete();
            DB::table('search_daily')->where('day', $date)->delete();
            DB::table('recommendation_daily')->where('day', $date)->delete();

            $this->totals($from, $to, $date);
            $this->variants($from, $to, $date);
            $this->searches($from, $to, $date);
            $this->recommendations($from, $to, $date);
            $this->takeOutReturnedLines($from, $to, $date);

            DB::table('event_daily_runs')->updateOrInsert(['day' => $date], ['built_at' => now()]);
        });
    }

    /**
     * Days whose figures an order has died on since they were built.
     *
     * @return list<string>
     */
    public function staleDays(): array
    {
        $built = DB::table('event_daily_runs')->pluck('built_at', 'day');

        return DB::table('user_events as e')
            ->joinSub(DeadOrders::deaths(), 'd', 'd.order_id', '=', 'e.order_id')
            ->where('e.event_type', UserEventModel::PURCHASE)
            ->selectRaw('DATE(e.created_at) as day, MAX(d.died_at) as died_at')
            ->groupByRaw('DATE(e.created_at)')
            ->orderBy('day')
            ->get()
            ->filter(fn (object $row) => ! $built->has($row->day) || Carbon::parse($row->died_at)->gte(Carbon::parse($built[$row->day])))
            ->pluck('day')
            ->values()
            ->all();
    }

    /**
     * The row is a sale unless it is a purchase on an order that has since died.
     */
    private function standing(Builder $events): Builder
    {
        return $events->where(fn (Builder $row) => $row
            ->where('event_type', '!=', UserEventModel::PURCHASE)
            ->orWhereNull('order_id')
            ->orWhereNotIn('order_id', DeadOrders::ids()));
    }

    private function totals(Carbon $from, Carbon $to, string $date): void
    {
        DB::table('event_daily_totals')->insertUsing(
            ['day', 'event_type', 'events', 'sessions'],
            $this->standing(DB::table('user_events'))
                ->whereBetween('created_at', [$from, $to])
                ->selectRaw('? as day, event_type, COUNT(*) as events, COUNT(DISTINCT session_id) as sessions', [$date])
                ->groupBy('event_type'),
        );
    }

    private function variants(Carbon $from, Carbon $to, string $date): void
    {
        // A cart or purchase row may stand for several pairs; everything else
        // is one look at one product. The log holds what it was sent, including
        // a negative quantity from a forged request, and the column is unsigned.
        $quantity = 'COALESCE('.DB::getQueryGrammar()->wrap('meta->quantity').', 1)';

        DB::table('event_daily_variants')->insertUsing(
            ['day', 'event_type', 'pro_id', 'size_id', 'color_id', 'events', 'quantity'],
            $this->standing(DB::table('user_events'))
                ->whereBetween('created_at', [$from, $to])
                ->whereIn('event_type', self::PRODUCT_EVENTS)
                ->whereNotNull('pro_id')
                ->selectRaw("? as day, event_type, pro_id, size_id, color_id, COUNT(*) as events, SUM(CASE WHEN $quantity > 0 THEN $quantity ELSE 0 END) as quantity", [$date])
                ->groupBy('event_type', 'pro_id', 'size_id', 'color_id'),
        );
    }

    /**
     * Keywords are cleaned and grouped in PHP, since SQLite's lower() leaves
     * Vietnamese capitals alone. Rows logged before the cleaning are cleaned too.
     */
    private function searches(Carbon $from, Carbon $to, string $date): void
    {
        $groups = [];

        UserEventModel::query()
            ->where('event_type', UserEventModel::SEARCH)
            ->whereBetween('created_at', [$from, $to])
            ->select(['event_id', 'meta'])
            ->lazyById(1000, 'event_id')
            ->each(function (UserEventModel $event) use (&$groups, $date) {
                $keyword = mb_substr(SearchKeyword::forReport((string) ($event->meta['keyword'] ?? '')), 0, self::KEYWORD_LENGTH);

                if ($keyword === '') {
                    return;
                }

                $groups[$keyword] ??= ['day' => $date, 'keyword' => $keyword, 'searches' => 0, 'misses' => 0];
                $groups[$keyword]['searches']++;
                $groups[$keyword]['misses'] += (int) (($event->meta['results'] ?? null) === 0);
            });

        foreach (array_chunk(array_values($groups), 500) as $chunk) {
            DB::table('search_daily')->insert($chunk);
        }
    }

    /**
     * How often each recommendation block was offered, clicked, and followed
     * by the clicked product going into the cart or being bought in the same
     * visit on the same day.
     */
    private function recommendations(Carbon $from, Carbon $to, string $date): void
    {
        $rows = [];
        $row = function (string $source) use (&$rows, $date): string {
            $rows[$source] ??= ['day' => $date, 'source' => $source, 'shown' => 0, 'clicks' => 0, 'carts' => 0, 'purchases' => 0];

            return $source;
        };

        $this->dayOf(UserEventModel::RECOMMEND, $from, $to)
            ->each(function (UserEventModel $event) use (&$rows, $row) {
                $rows[$row((string) ($event->meta['source'] ?? ''))]['shown'] += count($event->meta['pro_ids'] ?? []);
            });

        $clicks = [];
        $this->dayOf(UserEventModel::VIEW_PRODUCT, $from, $to)
            ->filter(fn (UserEventModel $event) => isset($event->meta['source']))
            ->each(function (UserEventModel $event) use (&$clicks) {
                // One click per product and block in a visit, the first one.
                $clicks[$event->session_id.'|'.$event->pro_id.'|'.$event->meta['source']] ??= $event;
            });

        $followUps = $this->followUps(array_unique(array_map(fn (UserEventModel $click) => $click->session_id, $clicks)), $from, $to);

        foreach ($clicks as $click) {
            $key = $row((string) $click->meta['source']);
            $rows[$key]['clicks']++;
            $after = $followUps[$click->session_id.'|'.$click->pro_id] ?? [];
            $rows[$key]['carts'] += (int) $this->happenedAfter($after[UserEventModel::ADD_CART] ?? [], $click->event_id);
            $rows[$key]['purchases'] += (int) $this->happenedAfter($after[UserEventModel::PURCHASE] ?? [], $click->event_id);
        }

        if ($rows !== []) {
            DB::table('recommendation_daily')->insert(array_values($rows));
        }
    }

    /**
     * Goods the shop has back, from orders the rest of which still stand.
     */
    private function takeOutReturnedLines(Carbon $from, Carbon $to, string $date): void
    {
        $bought = DB::table('user_events')
            ->where('event_type', UserEventModel::PURCHASE)
            ->whereBetween('created_at', [$from, $to])
            ->whereNotNull('order_id')
            ->select('order_id');

        foreach (DeadOrders::returnedLines($bought) as $line) {
            $row = DB::table('event_daily_variants')
                ->where('day', $date)
                ->where('event_type', UserEventModel::PURCHASE)
                ->where('pro_id', $line->pro_id)
                ->where('size_id', $line->size_id)
                ->where('color_id', $line->color_id);
            $current = (clone $row)->first();

            if ($current === null) {
                continue;
            }

            $events = (int) $current->events - ((int) $line->returned >= (int) $line->bought ? 1 : 0);

            $events > 0
                ? $row->update(['events' => $events, 'quantity' => max(0, (int) $current->quantity - (int) $line->returned)])
                : $row->delete();
        }
    }

    /**
     * @return LazyCollection<int, UserEventModel>
     */
    private function dayOf(string $type, Carbon $from, Carbon $to): LazyCollection
    {
        return UserEventModel::query()
            ->where('event_type', $type)
            ->whereBetween('created_at', [$from, $to])
            ->select(['event_id', 'session_id', 'pro_id', 'meta'])
            ->lazyById(1000, 'event_id');
    }

    /**
     * Cart and purchase event ids of the given visits, by "session|product".
     *
     * @param  array<int, string>  $sessions
     * @return array<string, array<string, list<int>>>
     */
    private function followUps(array $sessions, Carbon $from, Carbon $to): array
    {
        $found = [];

        foreach (array_chunk($sessions, 500) as $chunk) {
            $rows = UserEventModel::query()
                ->whereIn('event_type', [UserEventModel::ADD_CART, UserEventModel::PURCHASE])
                ->where(fn (EloquentBuilder $row) => $row
                    ->where('event_type', '!=', UserEventModel::PURCHASE)
                    ->orWhereNull('order_id')
                    ->orWhereNotIn('order_id', DeadOrders::ids()))
                ->whereIn('session_id', $chunk)
                ->whereBetween('created_at', [$from, $to])
                ->get(['event_id', 'session_id', 'pro_id', 'size_id', 'color_id', 'order_id', 'event_type']);
            $returned = DeadOrders::returnedLines($rows->pluck('order_id')->filter()->unique()->values()->all());

            foreach ($rows as $event) {
                $line = $returned[DeadOrders::lineKey($event->order_id, $event->pro_id, $event->size_id, $event->color_id)] ?? null;

                if ($event->event_type !== UserEventModel::PURCHASE || $line === null || (int) $line->returned < (int) $line->bought) {
                    $found[$event->session_id.'|'.$event->pro_id][$event->event_type][] = $event->event_id;
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<int>  $eventIds
     */
    private function happenedAfter(array $eventIds, int $clickId): bool
    {
        foreach ($eventIds as $id) {
            if ($id > $clickId) {
                return true;
            }
        }

        return false;
    }
}

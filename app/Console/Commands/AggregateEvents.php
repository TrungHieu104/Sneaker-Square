<?php

namespace App\Console\Commands;

use App\Services\Analytics\EventAggregator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Throwable;

class AggregateEvents extends Command
{
    protected $signature = 'events:aggregate
        {--from= : Ngày bắt đầu (Y-m-d), mặc định là hôm qua}
        {--to= : Ngày kết thúc (Y-m-d), mặc định bằng --from}';

    protected $description = 'Tổng hợp nhật ký hành vi thành số liệu theo ngày cho trang phân tích';

    public function handle(EventAggregator $aggregator): int
    {
        // The nightly run: yesterday, and any earlier day an order has since died on.
        if (! $this->option('from') && ! $this->option('to')) {
            $days = array_unique([...$aggregator->staleDays(), Carbon::yesterday()->toDateString()]);

            foreach ($days as $day) {
                $aggregator->aggregate(Carbon::parse($day));
            }

            $this->info('Đã tổng hợp '.count($days).' ngày.');

            return self::SUCCESS;
        }

        try {
            $from = $this->option('from') ? $this->day($this->option('from')) : Carbon::yesterday();
            $to = $this->option('to') ? $this->day($this->option('to')) : $from->copy();
        } catch (Throwable) {
            $this->error('Ngày phải có dạng Y-m-d, ví dụ 2026-10-19.');

            return self::INVALID;
        }

        if ($to->lt($from)) {
            $this->error('--to phải sau hoặc bằng --from.');

            return self::INVALID;
        }

        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $aggregator->aggregate($day);
        }

        $this->info('Đã tổng hợp từ '.$from->toDateString().' đến '.$to->toDateString().'.');

        return self::SUCCESS;
    }

    /**
     * Strict: PHP's date parser would read 2026-02-30 as a day in March.
     *
     * @throws InvalidArgumentException
     */
    private function day(string $value): Carbon
    {
        $day = Carbon::createFromFormat('!Y-m-d', $value);

        if ($day === null || $day->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException($value);
        }

        return $day;
    }
}

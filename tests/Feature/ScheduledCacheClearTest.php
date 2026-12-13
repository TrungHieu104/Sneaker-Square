<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ScheduledCacheClearTest extends TestCase
{
    // TC-E33-2
    public function test_lich_16_gio_hang_ngay_xoa_cache_cua_ung_dung(): void
    {
        // Running the job clears the default store, so it must be the test's in-memory one.
        $this->assertSame('array', config('cache.default'));

        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => $event->expression === '0 16 * * *');
        $this->assertCount(1, $events);

        Cache::put('trang-chu', 'ban-cu', 3600);
        $events->first()->run($this->app);

        $this->assertNull(Cache::get('trang-chu'));
    }
}

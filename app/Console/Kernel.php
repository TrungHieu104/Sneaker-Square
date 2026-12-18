<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('app:generate-sitemap')->withoutOverlapping()->daily();
        $schedule->command('orders:auto-complete')->withoutOverlapping()->hourly();
        // Every minute because the payment window is counted in minutes: an
        // hourly run would hold an abandoned order's stock for up to an hour
        // past the deadline the customer was shown.
        $schedule->command('orders:expire-unpaid')->withoutOverlapping()->everyMinute();
        $schedule->command('wallet:doi-soat')->withoutOverlapping()->dailyAt('03:00');
        $schedule->command('wallet:expire-topups')->withoutOverlapping()->hourly();
        $schedule->command('events:aggregate')->withoutOverlapping()->dailyAt('01:00');
        $schedule->command('carts:remind')->withoutOverlapping()->hourly();
        $schedule->command('customers:segment')->withoutOverlapping()->dailyAt('02:00');
        $schedule->command('orders:pay-cashback')->withoutOverlapping()->dailyAt('02:30');
        $schedule->command('assistant:close-idle')->withoutOverlapping()->hourly();
        // Ollama forgets the cached prompt when it restarts or loads another model;
        // a cold read takes longer than a customer waits. Cheap when already cached.
        $schedule->command('assistant:warm')->withoutOverlapping()->runInBackground()->everyFiveMinutes()
            ->when(fn () => filled(config('services.ollama.url')));
        $schedule->call(function () {
            Artisan::call('cache:clear');
        })->dailyAt('16:00');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

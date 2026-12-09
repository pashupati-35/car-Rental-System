<?php

namespace App\Console;

use App\Console\Commands\CheckReservationTimeout;
use App\Console\Commands\DeleteOldBookings;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        // Register your custom commands here
        CheckReservationTimeout::class,
        DeleteOldBookings::class,
    ];

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        // Automatically load all command classes in the Commands directory
        $this->load(__DIR__.'/Commands');

        // Register any additional console routes (commands) defined in routes/console.php
        require base_path('routes/console.php');
    }
}

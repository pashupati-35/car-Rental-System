<?php

namespace App\Console\Commands;

use App\Models\BookingCar;
use App\Services\Admin\AdminCountCacheService;
use Illuminate\Console\Command;

class CheckReservationTimeout extends Command
{
    protected $signature = 'reservations:check-timeout';

    protected $description = 'Release rental holds older than two hours';

    public function handle(): int
    {
        $expired = BookingCar::whereIn('status', BookingCar::HOLD_STATUSES)
            ->where('created_at', '<=', now()->subHours(2))
            ->update(['status' => 'cancelled']);

        if ($expired > 0) {
            AdminCountCacheService::clear();
        }
        $this->info("Released {$expired} expired rental holds.");

        return self::SUCCESS;
    }
}

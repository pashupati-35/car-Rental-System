<?php

namespace App\Console\Commands;

use App\Models\BookingCar;
use App\Services\Admin\AdminCountCacheService;
use Illuminate\Console\Command;

class DeleteOldBookings extends Command
{
    protected $signature = 'bookings:cleanup';

    protected $description = 'Archive canceled bookings without payment history after three days';

    public function handle(): int
    {
        $count = BookingCar::whereIn('status', BookingCar::CANCELED_STATUSES)
            ->where('updated_at', '<', now()->subDays(3))
            ->whereDoesntHave('payments', fn ($query) => $query->withTrashed())
            ->delete();

        if ($count > 0) {
            AdminCountCacheService::clear();
        }
        $this->info("Archived {$count} canceled bookings.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\BookingCar;
use App\Models\Payment;
use App\Services\Admin\AdminCountCacheService;
use App\Services\FinanceJournalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportFinanceJournal extends Command
{
    protected $signature = 'finance:import-journal';

    protected $description = 'Import existing rental invoices and verified manual payment history into the journal';

    public function handle(FinanceJournalService $journal): int
    {
        BookingCar::query()->whereIn('status', BookingCar::CONFIRMED_STATUSES)->select('id')->chunkById(200, function ($rows) use ($journal) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($journal, $row) {
                    $booking = BookingCar::withTrashed()->lockForUpdate()->find($row->id);
                    if ($booking) {
                        $journal->syncInvoice($booking);
                    }
                }, 3);
            }
        });

        Payment::withTrashed()->where('source', Payment::SOURCE_MANUAL)->select('id')->chunkById(200, function ($rows) use ($journal) {
            foreach ($rows as $row) {
                DB::transaction(function () use ($journal, $row) {
                    $payment = Payment::withTrashed()->lockForUpdate()->find($row->id);
                    if ($payment) {
                        $journal->syncReceipt($payment);
                    }
                }, 3);
            }
        });

        AdminCountCacheService::clear();
        $this->info('Rental journal import complete.');

        return self::SUCCESS;
    }
}

<?php

namespace App\Services;

use App\Models\BookingCar;
use App\Models\FinanceJournalEntry as Entry;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinanceService
{
    public function __construct(private FinanceJournalService $journal) {}

    public function invoices(): Builder
    {
        $amounts = DB::table('finance_journal')->whereNotNull('booking_id')->select('booking_id')
            ->selectRaw("SUM(CASE WHEN credit_account = 'rental_billings' THEN amount_minor WHEN debit_account = 'rental_billings' THEN -CAST(amount_minor AS DECIMAL(20,0)) ELSE 0 END) AS billed_minor")
            ->selectRaw("SUM(CASE WHEN debit_account = 'funds_received' THEN amount_minor WHEN credit_account = 'funds_received' THEN -CAST(amount_minor AS DECIMAL(20,0)) ELSE 0 END) AS received_minor")
            ->selectRaw("SUM(CASE WHEN kind IN ('invoice', 'invoice_adjustment') AND credit_account = 'rental_billings' THEN amount_minor ELSE 0 END) AS charged_minor")
            ->groupBy('booking_id');

        return BookingCar::withTrashed()->select('booking_car.*', 'amounts.billed_minor', 'amounts.received_minor', 'amounts.charged_minor')
            ->joinSub($amounts, 'amounts', 'amounts.booking_id', '=', 'booking_car.id')
            ->where('amounts.charged_minor', '>', 0)
            ->with(['customer' => fn ($query) => $query->withTrashed()->select('id', 'name', 'first_name', 'last_name'), 'car:id,car_name,car_model']);
    }

    public function payments(): Builder
    {
        return Payment::withTrashed()->with('customer:id,name')
            ->select(['id', 'customer_id', 'booking_id', 'amount', 'source', 'reference', 'created_at', 'deleted_at'])
            ->addSelect(['refunded_minor' => Entry::query()->selectRaw('COALESCE(SUM(amount_minor), 0)')
                ->whereColumn('payment_id', 'payments.id')->where('kind', 'refund')]);
    }

    public function invoiceDetails(BookingCar $booking): array
    {
        $billed = (int) $booking->billed_minor;
        $received = (int) $booking->received_minor;
        $balance = max(0, $billed - $received);
        $credit = max(0, $received - $billed);

        return [
            'id' => $booking->id,
            'number' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer' => $booking->customer?->full_name,
            'customer_id' => $booking->customer_id,
            'vehicle' => trim($booking->car?->car_name.' '.$booking->car?->car_model),
            'pickup_date' => $booking->pick_up_date?->toDateString(),
            'return_date' => $booking->last_date?->toDateString(),
            'total' => $billed / 100,
            'charges' => (int) $booking->charged_minor / 100,
            'reductions' => ((int) $booking->charged_minor - $billed) / 100,
            'received' => $received / 100,
            'balance' => $balance / 100,
            'credit' => $credit / 100,
            'status' => $billed === 0 ? 'Reversed' : ($credit > 0 ? 'Overpaid' : ($balance === 0 ? 'Paid' : ($received > 0 ? 'Partially paid' : 'Unpaid'))),
        ];
    }

    public function totals(): array
    {
        $balances = DB::table('finance_journal')->select('booking_id', 'customer_id')
            ->selectRaw("SUM(CASE WHEN debit_account = 'receivables' THEN amount_minor WHEN credit_account = 'receivables' THEN -CAST(amount_minor AS DECIMAL(20,0)) ELSE 0 END) AS balance")
            ->groupBy('booking_id', 'customer_id');
        $totals = DB::query()->fromSub($balances, 'balances')->selectRaw(
            'SUM(CASE WHEN balance > 0 THEN balance ELSE 0 END) AS outstanding, SUM(CASE WHEN balance < 0 THEN -balance ELSE 0 END) AS credits',
        )->first();

        return [
            'invoiced' => -$this->journal->balance(Entry::query(), Entry::BILLINGS) / 100,
            'outstanding' => (int) $totals->outstanding / 100,
            'recorded' => $this->journal->balance(Entry::query(), Entry::FUNDS) / 100,
            'credits' => (int) $totals->credits / 100,
        ];
    }

    public function report(array $filters): array
    {
        $account = $filters['account'] ?? Entry::RECEIVABLES;
        $base = Entry::query()
            ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('customer_id', $id))
            ->when($filters['booking_id'] ?? null, fn ($query, $id) => $query->where('booking_id', $id));
        $range = (clone $base)
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('posted_at', '>=', $date.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('posted_at', '<=', $date.' 23:59:59'));
        $openingMovements = isset($filters['from'])
            ? $this->movements((clone $base)->where('posted_at', '<', $filters['from'].' 00:00:00'))
            : collect();
        $periodMovements = $this->movements($range);
        $accounts = [];
        $openings = [];
        foreach (Entry::ACCOUNTS as $code => $label) {
            $opening = (int) $openingMovements->where('debit_account', $code)->sum('amount')
                - (int) $openingMovements->where('credit_account', $code)->sum('amount');
            $debits = (int) $periodMovements->where('debit_account', $code)->sum('amount');
            $credits = (int) $periodMovements->where('credit_account', $code)->sum('amount');
            $openings[$code] = $opening;
            $accounts[$code] = [
                'label' => $label,
                'opening' => $opening / 100,
                'debits' => $debits / 100,
                'credits' => $credits / 100,
                'closing' => ($opening + $debits - $credits) / 100,
            ];
        }

        $entries = (clone $range)->with('customer:id,name,first_name,last_name')->orderBy('posted_at')->orderBy('id')
            ->paginate(25)->withQueryString();
        $running = $openings[$account];
        if ($first = $entries->getCollection()->first()) {
            $earlier = (clone $range)->where(function (Builder $query) use ($first) {
                $query->where('posted_at', '<', $first->posted_at)
                    ->orWhere(fn ($query) => $query->where('posted_at', $first->posted_at)->where('id', '<', $first->id));
            });
            $running += $this->journal->balance($earlier, $account);
        }

        $entries->through(function (Entry $entry) use (&$running, $account) {
            $running += match ($account) {
                $entry->debit_account => $entry->amount_minor,
                $entry->credit_account => -$entry->amount_minor,
                default => 0,
            };

            return [
                'id' => $entry->id,
                'date' => $entry->posted_at->format('Y-m-d H:i:s'),
                'customer' => $entry->customer?->full_name,
                'customer_id' => $entry->customer_id,
                'booking_id' => $entry->booking_id,
                'payment_id' => $entry->payment_id,
                'kind' => Entry::KINDS[$entry->kind],
                'reference' => $entry->reference,
                'debit' => Entry::ACCOUNTS[$entry->debit_account],
                'credit' => Entry::ACCOUNTS[$entry->credit_account],
                'amount' => $entry->amount_minor / 100,
                'running_balance' => $running / 100,
            ];
        });

        return [
            'entries' => $entries,
            'statement' => $accounts[$account],
            'accountBalances' => array_values($accounts),
        ];
    }

    private function movements(Builder $query): Collection
    {
        return (clone $query)->toBase()->select('debit_account', 'credit_account')
            ->selectRaw('SUM(amount_minor) AS amount')->groupBy('debit_account', 'credit_account')->get();
    }
}

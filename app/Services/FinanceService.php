<?php

namespace App\Services;

use App\Models\BookingCar;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;

class FinanceService
{
    public function invoices(): Builder
    {
        return BookingCar::withTrashed()
            ->where(function (Builder $query) {
                $query->whereIn('status', BookingCar::CONFIRMED_STATUSES)
                    ->orWhereHas('payments', fn ($payments) => $payments->where('source', Payment::SOURCE_MANUAL));
            })
            ->whereDoesntHave('payments', fn ($payments) => $payments->withTrashed()->where('source', Payment::SOURCE_DEMO))
            ->with(['customer:id,name', 'car:id,car_name,car_model'])
            ->withSum(['payments as amount_received' => fn ($payments) => $payments
                ->whereColumn('payments.customer_id', 'booking_car.customer_id')
                ->where('source', Payment::SOURCE_MANUAL)], 'amount');
    }

    public function ledger(): Builder
    {
        return Payment::withTrashed()->with('customer:id,name')
            ->select(['id', 'customer_id', 'booking_id', 'amount', 'source', 'reference', 'created_at', 'deleted_at']);
    }

    public function invoiceDetails(BookingCar $booking): array
    {
        $total = round((float) $booking->total_price, 2);
        $received = round((float) $booking->amount_received, 2);
        $canceled = $booking->trashed() || in_array($booking->status, BookingCar::CANCELED_STATUSES, true);
        $balance = $canceled ? 0 : max(0, round($total - $received, 2));

        return [
            'id' => $booking->id,
            'number' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
            'customer' => $booking->customer?->name,
            'customer_id' => $booking->customer_id,
            'vehicle' => trim($booking->car?->car_name.' '.$booking->car?->car_model),
            'pickup_date' => $booking->pick_up_date?->toDateString(),
            'return_date' => $booking->last_date?->toDateString(),
            'total' => $total,
            'received' => $received,
            'balance' => $balance,
            'status' => $canceled ? 'Canceled' : ($balance <= 0 ? 'Paid' : ($received > 0 ? 'Partially paid' : 'Unpaid')),
        ];
    }

    public function totals(): array
    {
        $invoiced = 0;
        $outstanding = 0;
        foreach ($this->invoices()->without(['customer', 'car'])->lazyById() as $booking) {
            $invoice = $this->invoiceDetailsForTotals($booking);
            $invoiced += $invoice['total'];
            $outstanding += $invoice['balance'];
        }

        $recorded = Payment::where('source', Payment::SOURCE_MANUAL)->sum('amount');

        return [
            'invoiced' => $invoiced / 100,
            'outstanding' => $outstanding / 100,
            'recorded' => (float) $recorded,
        ];
    }

    private function invoiceDetailsForTotals(BookingCar $booking): array
    {
        if ($booking->trashed() || in_array($booking->status, BookingCar::CANCELED_STATUSES, true)) {
            return ['total' => 0, 'balance' => 0];
        }

        $total = (int) round((float) $booking->total_price * 100);
        $received = (int) round((float) $booking->amount_received * 100);

        return ['total' => $total, 'balance' => max(0, $total - $received)];
    }
}

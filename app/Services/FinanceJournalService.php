<?php

namespace App\Services;

use App\Models\BookingCar;
use App\Models\FinanceJournalEntry as Entry;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceJournalService
{
    public static function minor(int|float|string|null $amount): int
    {
        // Booking totals are stored as text. Preserve their two-decimal accounting value.
        $amount = trim((string) $amount);
        if (preg_match('/^(\d+)(?:\.(\d*))?$/D', $amount, $parts)) {
            $fraction = str_pad($parts[2] ?? '', 3, '0');

            return (int) $parts[1] * 100 + (int) substr($fraction, 0, 2) + (int) ($fraction[2] >= '5');
        }

        return 0;
    }

    public function syncInvoice(BookingCar $booking): void
    {
        // Call within the transaction that holds the booking row lock.
        $billings = Entry::where('booking_id', $booking->id);
        $previous = $this->balance($billings, Entry::BILLINGS) * -1;
        $active = ! $booking->trashed()
            && in_array($booking->status, BookingCar::CONFIRMED_STATUSES, true)
            && ! $booking->payments()->withTrashed()->where('source', Payment::SOURCE_DEMO)->exists();
        $target = $active ? self::minor($booking->getRawOriginal('total_price')) : 0;
        $delta = $target - $previous;
        if ($delta === 0) {
            return;
        }

        $kind = $target === 0 ? 'invoice_reversal' : ($previous === 0 ? 'invoice' : 'invoice_adjustment');
        $this->post([
            'kind' => $kind,
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'reference' => 'INV-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
        ], Entry::RECEIVABLES, Entry::BILLINGS, $delta);
    }

    public function syncReceipt(Payment $payment): void
    {
        // A payment and its reversal share the same source receipt and immutable amount.
        $amount = self::minor($payment->getRawOriginal('amount'));
        if ($payment->source !== Payment::SOURCE_MANUAL || $amount <= 0) {
            return;
        }

        $data = [
            'booking_id' => $payment->booking_id,
            'customer_id' => $payment->customer_id,
            'payment_id' => $payment->id,
            'reference' => $payment->reference ?: 'PAY-'.$payment->id,
        ];
        $this->post([
            ...$data,
            'kind' => 'receipt',
            'event_key' => 'receipt:'.$payment->id,
            'posted_at' => $payment->created_at ?? now(),
        ], Entry::FUNDS, Entry::RECEIVABLES, $amount);

        if ($payment->trashed()) {
            $this->post([
                ...$data,
                'kind' => 'receipt_void',
                'event_key' => 'receipt_void:'.$payment->id,
                'posted_at' => $payment->deleted_at,
            ], Entry::RECEIVABLES, Entry::FUNDS, $amount);
        }
    }

    public function recordRefund(int $paymentId, string|int|float $amount, string $reference): void
    {
        try {
            DB::transaction(function () use ($paymentId, $amount, $reference) {
                $payment = Payment::where('source', Payment::SOURCE_MANUAL)->lockForUpdate()->findOrFail($paymentId);
                $this->syncReceipt($payment);
                $allowed = self::minor($payment->getRawOriginal('amount')) - $this->refunded($paymentId);
                $minor = self::minor($amount);
                if ($minor <= 0 || $minor > $allowed) {
                    throw ValidationException::withMessages(['amount' => 'The refund must be positive and within the remaining refundable amount.']);
                }

                $eventKey = 'refund:'.hash('sha256', strtolower($reference));
                Entry::create([
                    'event_key' => $eventKey,
                    'posted_at' => now(),
                    'kind' => 'refund',
                    'debit_account' => Entry::RECEIVABLES,
                    'credit_account' => Entry::FUNDS,
                    'amount_minor' => $minor,
                    'booking_id' => $payment->booking_id,
                    'customer_id' => $payment->customer_id,
                    'payment_id' => $payment->id,
                    'reference' => $reference,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reference' => 'This refund reference has already been recorded.']);
        }
    }

    public function refunded(int $paymentId): int
    {
        return (int) Entry::where('payment_id', $paymentId)->where('kind', 'refund')->sum('amount_minor');
    }

    public function balance(Builder $query, string $account): int
    {
        return (int) (clone $query)->toBase()->selectRaw(
            'COALESCE(SUM(CASE WHEN debit_account = ? THEN amount_minor WHEN credit_account = ? THEN -CAST(amount_minor AS DECIMAL(20,0)) ELSE 0 END), 0) AS balance',
            [$account, $account],
        )->value('balance');
    }

    private function post(array $data, string $debit, string $credit, int $amount): void
    {
        $posting = [
            'posted_at' => now(),
            ...$data,
            'debit_account' => $amount > 0 ? $debit : $credit,
            'credit_account' => $amount > 0 ? $credit : $debit,
            'amount_minor' => abs($amount),
        ];

        if (isset($data['event_key'])) {
            Entry::firstOrCreate(['event_key' => $data['event_key']], $posting);

            return;
        }

        Entry::create($posting);
    }
}

<?php

namespace App\Services;

use App\Models\BookingCar;
use App\Models\Car;
use App\Models\Payment;
use App\Repositories\PaymentRepositoryInterface;
use App\Services\Admin\AdminCountCacheService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private PaymentRepositoryInterface $paymentRepository,
        private BookingService $bookings,
        private FinanceJournalService $journal,
    ) {}

    public function completeDemoCheckout(int $customerId, int $bookingId): Payment
    {
        abort_unless(config('finance.demo_checkout'), 403, 'Online checkout is unavailable.');

        $payment = DB::transaction(function () use ($customerId, $bookingId) {
            $booking = BookingCar::where('customer_id', $customerId)->lockForUpdate()->findOrFail($bookingId);
            $reference = 'demo:'.$booking->id;
            $existingPayment = Payment::where('source', Payment::SOURCE_DEMO)->where('reference', $reference)->first();
            if ($existingPayment) {
                return $existingPayment;
            }

            Car::query()->rentable()->lockForUpdate()->findOrFail($booking->car_id);
            $this->bookings->ensureOpenHold($booking);
            $this->bookings->ensureAvailable($booking);

            $payment = $this->paymentRepository->createPayment([
                'booking_id' => $booking->id,
                'customer_id' => $customerId,
                'car_id' => $booking->car_id,
                'amount' => $booking->total_price,
                'source' => Payment::SOURCE_DEMO,
                'reference' => $reference,
            ]);
            $booking->update(['status' => 'booked']);

            return $payment;
        }, 3);
        AdminCountCacheService::clear();

        return $payment;
    }

    public function getByBooking(int $bookingId): ?Payment
    {
        return $this->paymentRepository->getByBooking($bookingId);
    }

    public function getCustomerPayments(int $customerId): Collection
    {
        return $this->paymentRepository->getCustomerPayments($customerId);
    }

    public function recordCustomerPayment(int $customerId, array $data): Payment
    {
        $payment = DB::transaction(function () use ($customerId, $data) {
            if (! empty($data['booking_id'])) {
                $booking = BookingCar::where('customer_id', $customerId)
                    ->lockForUpdate()
                    ->findOrFail($data['booking_id']);
                if (! empty($data['car_id']) && (int) $data['car_id'] !== (int) $booking->car_id) {
                    throw ValidationException::withMessages(['car_id' => 'Select the vehicle assigned to this booking.']);
                }
                $data['car_id'] = $booking->car_id;
                $this->journal->syncInvoice($booking);
            }

            $payment = $this->paymentRepository->createPayment([
                ...$data,
                'customer_id' => $customerId,
                'source' => Payment::SOURCE_MANUAL,
            ]);
            $this->journal->syncReceipt($payment);

            return $payment;
        }, 3);
        AdminCountCacheService::clear();

        return $payment;
    }

    public function deleteCustomerPayment(int $customerId, int $paymentId): bool
    {
        $result = DB::transaction(function () use ($customerId, $paymentId) {
            $payment = Payment::where('customer_id', $customerId)->lockForUpdate()->findOrFail($paymentId);
            abort_if($payment->source === Payment::SOURCE_DEMO, 422, 'Demo entries remain in the payment history.');
            abort_if($this->journal->refunded($paymentId) > 0, 422, 'A payment with recorded refunds cannot be voided.');
            $result = (bool) $payment->delete();
            $this->journal->syncReceipt($payment);

            return $result;
        }, 3);
        AdminCountCacheService::clear();

        return $result;
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Requests\Booking\StoreBookingRequest;
use App\Services\BookingService;
use App\Services\PaymentService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private PaymentService $payments,
    ) {}

    public function store(StoreBookingRequest $request)
    {
        $booking = $this->bookings->reserveCar($request->toDTO());

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Reservation held for two hours.',
                'booking_id' => $booking->id,
                'redirect_url' => route('customer.bookings'),
            ]);
        }

        return redirect()->route('payment.show', ['booking' => $booking->id])
            ->with('success', 'Reservation held for two hours.');
    }

    public function downloadPdf(Request $request, $id)
    {
        $booking = $this->bookings->getCustomerBooking($request->user('customer')->id, (int) $id);

        return Pdf::loadView('customer.pdf', compact('booking'))->download('booking-details.pdf');
    }

    public function showPaymentForm(Request $request, $id)
    {
        $booking = $this->bookings->getCustomerBooking($request->user('customer')->id, (int) $id);

        return Inertia::render('customer/Payment', [
            'booking' => $booking,
            'demoCheckout' => (bool) config('finance.demo_checkout'),
        ]);
    }

    public function processPayment(Request $request)
    {
        $data = $request->validate([
            'booking_id' => 'required|integer',
            'card_number' => 'prohibited',
            'expiry_date' => 'prohibited',
            'cvv' => 'prohibited',
        ]);
        $payment = $this->payments->completeDemoCheckout($request->user('customer')->id, $data['booking_id']);

        return response()->json([
            'success' => true,
            'redirect_url' => route('payment.confirmation', ['booking' => $payment->booking_id]),
        ]);
    }

    public function confirmation(Request $request, $id)
    {
        return Inertia::render('customer/Confirmation', [
            'booking' => $this->bookings->getCustomerBooking($request->user('customer')->id, (int) $id),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\StoreBookingRequest;
use App\Models\Car;
use App\Services\BookingService;
use App\Services\PaymentService;
use Illuminate\Http\Request;

class BookingApiController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private PaymentService $payments,
    ) {}

    public function checkAvailability(Request $request)
    {
        $data = $request->validate([
            'car_id' => 'required|integer',
            'pick_up_date' => 'required|date_format:Y-m-d|after_or_equal:today',
            'last_date' => 'required|date_format:Y-m-d|after_or_equal:pick_up_date',
        ]);

        $car = Car::query()->rentable()->findOrFail($data['car_id']);
        $available = ! $this->bookings->hasDateConflict($car->id, $data['pick_up_date'], $data['last_date']);

        return response()->json([
            'status' => 'success',
            'available' => $available,
            ...$this->bookings->quote($car, $data['pick_up_date'], $data['last_date']),
            'message' => $available ? 'Selected dates are available.' : 'These dates are already booked or reserved.',
        ]);
    }

    public function store(StoreBookingRequest $request)
    {
        $booking = $this->bookings->reserveCar($request->toDTO());

        return response()->json([
            'status' => 'success',
            'data' => ['booking' => $booking, 'total_price' => $booking->total_price],
            'redirect_url' => route('payment.show', ['booking' => $booking->id]),
        ], 201);
    }

    public function processPayment(Request $request)
    {
        $data = $request->validate([
            'booking_id' => 'required|integer',
            'card_number' => 'prohibited',
            'expiry_date' => 'prohibited',
            'cvv' => 'prohibited',
        ]);
        $customerId = $request->user('customer')->id;
        $payment = $this->payments->completeDemoCheckout($customerId, $data['booking_id']);

        return response()->json([
            'status' => 'success',
            'message' => 'Demo checkout completed.',
            'data' => ['booking' => $this->bookings->getCustomerBooking($customerId, $payment->booking_id), 'payment' => $payment],
        ]);
    }

    public function myBookings(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->bookings->getCustomerBookings($request->user('customer')->id),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\BookingService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerBookingController extends Controller
{
    public function __construct(
        protected BookingService $bookingService,
    ) {}

    public function index(Request $request)
    {
        return Inertia::render('customer/Bookings', [
            'bookings' => $this->bookingService->getCustomerBookings($request->user('customer')->id),
        ]);
    }

    public function show(Request $request, $id)
    {
        $booking = $this->bookingService->getCustomerBooking($request->user('customer')->id, (int) $id);

        return Inertia::render('customer/Bookings', ['bookings' => [$booking]]);
    }

    public function cancelBooking(Request $request, $id)
    {
        $this->bookingService->cancelBookingByCustomer((int) $id, $request->user('customer')->id);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Booking canceled successfully.']);
        }

        return redirect()->route('customer.bookings')->with('success', 'Your booking has been canceled.');
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        protected BookingController $bookings,
    ) {}

    public function show(Request $request, $bookingId)
    {
        return $this->bookings->showPaymentForm($request, $bookingId);
    }

    public function process(Request $request)
    {
        return $this->bookings->processPayment($request);
    }

    public function confirmation(Request $request, $bookingId)
    {
        return $this->bookings->confirmation($request, $bookingId);
    }
}

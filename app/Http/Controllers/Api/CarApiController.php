<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Services\BookingService;
use Illuminate\Http\Request;

class CarApiController extends Controller
{
    public function __construct(private BookingService $bookings) {}

    public function index(Request $request)
    {
        $query = Car::query()->publicFleet();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($query) use ($search) {
                $query->where('car_name', 'like', "%{$search}%")->orWhere('car_model', 'like', "%{$search}%");
            });
        }

        if ($request->filled('seats')) {
            $query->where('number_of_seats', '>=', (int) $request->input('seats'));
        }

        if ($request->filled('max_price')) {
            $query->where('car_price_per_day', '<=', (float) $request->input('max_price'));
        }

        return response()->json(['status' => 'success', 'data' => $query->latest()->get()]);
    }

    public function show($id)
    {
        $car = Car::query()->publicFleet()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'car' => $car,
                'disabled_dates' => $this->bookings->getDisabledDatesForCar($car->id),
                'existing_bookings' => $this->bookings->getBookedRangesForCar($car->id),
            ],
        ]);
    }

    public function bookedDates($id)
    {
        $car = Car::query()->rentable()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => $this->bookings->getBookedAndReservedDates($car->id),
        ]);
    }
}

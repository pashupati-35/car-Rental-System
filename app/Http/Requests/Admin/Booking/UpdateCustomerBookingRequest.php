<?php

namespace App\Http\Requests\Admin\Booking;

use App\Models\BookingCar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'car_id' => 'nullable|exists:cars,id',
            'pick_up_date' => 'nullable|date',
            'last_date' => 'nullable|date',
            'pickup_location' => 'nullable|string|max:255',
            'drop_location' => 'nullable|string|max:255',
            'total_price' => 'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'status' => ['nullable', Rule::in([
                ...BookingCar::HOLD_STATUSES,
                ...BookingCar::CONFIRMED_STATUSES,
                ...BookingCar::CANCELED_STATUSES,
            ])],
            'purpose' => 'nullable|string',
        ];
    }
}

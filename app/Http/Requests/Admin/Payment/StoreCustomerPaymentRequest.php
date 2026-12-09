<?php

namespace App\Http\Requests\Admin\Payment;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'booking_id' => 'nullable|exists:booking_car,id',
            'car_id' => 'nullable|exists:cars,id',
            'amount' => 'required|numeric|decimal:0,2|gt:0|max:99999999.99',
            'reference' => 'nullable|string|max:100|not_regex:/^demo:/i|unique:payments,reference',
            'card_number' => 'prohibited',
            'expiry_date' => 'prohibited',
            'cvv' => 'prohibited',
        ];
    }
}

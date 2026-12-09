<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Admin;
use App\Models\BookingCar;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;

class RentalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_endpoints_require_the_correct_customer(): void
    {
        $customer = Customer::create(['name' => 'Renter']);
        $other = Customer::create(['name' => 'Another renter']);
        $booking = BookingCar::create(['customer_id' => $customer->id, 'status' => 'reserved', 'total_price' => 0]);

        $this->getJson('/api/customer/my-bookings?customer_id='.$customer->id)->assertUnauthorized();
        $this->postJson('/api/bookings/create', ['customer_id' => $customer->id])->assertUnauthorized();

        $this->actingAs($other, 'customer');
        $this->getJson('/api/customer/my-bookings?customer_id='.$customer->id)->assertJsonCount(0, 'data');
        $this->get('/customer/booking/'.$booking->id.'/pdf')->assertNotFound();
        $this->get('/payment/'.$booking->id)->assertNotFound();
        $this->get('/payment/confirmation/'.$booking->id)->assertNotFound();
        config(['finance.demo_checkout' => true]);
        $this->postJson('/payment/process', ['booking_id' => $booking->id])->assertNotFound();
    }

    public function test_quote_and_reservation_match_and_expired_holds_release_dates(): void
    {
        $customer = Customer::create(['name' => 'Renter']);
        $car = Car::create(['car_name' => 'Rental car', 'status' => 'verified', 'available' => 'yes', 'car_price_per_day' => 75]);
        $dates = [
            'car_id' => $car->id,
            'pick_up_date' => now()->addDay()->toDateString(),
            'last_date' => now()->addDays(2)->toDateString(),
        ];
        $details = [...$dates, 'pickup_location' => 'Terminal', 'drop_location' => 'Depot'];

        $this->postJson('/api/bookings/check-availability', $dates)
            ->assertOk()->assertJsonPath('available', true)->assertJsonPath('days', 2)->assertJsonPath('total_price', 150);

        $this->actingAs($customer, 'customer')
            ->postJson('/api/bookings/create', [...$details, 'total_price' => 1, 'distance_km' => 1])
            ->assertCreated()->assertJsonPath('data.total_price', 150);
        $this->postJson('/api/bookings/check-availability', $dates)->assertJsonPath('available', false);
        $this->postJson('/booking/store', $details)->assertUnprocessable();

        $this->travel(121)->minutes();
        $this->postJson('/api/bookings/check-availability', $dates)->assertJsonPath('available', true);
        $this->artisan('reservations:check-timeout')->assertSuccessful();
        $this->assertDatabaseHas('booking_car', ['customer_id' => $customer->id, 'status' => 'cancelled']);
        $this->postJson('/booking/store', $details)->assertOk();
    }

    public function test_public_fleet_and_calendar_exclude_private_fields(): void
    {
        $customer = Customer::create(['name' => 'Private renter', 'email' => 'renter@example.test']);
        $driver = Driver::create(['name' => 'Driver', 'phone' => '5555555555', 'license_number' => 'private-document']);
        $car = Car::create([
            'car_name' => 'Public car',
            'status' => 'verified',
            'available' => 'yes',
            'driver_id' => $driver->id,
            'blue_book_photo' => 'private-book.pdf',
        ]);
        BookingCar::create([
            'car_id' => $car->id,
            'customer_id' => $customer->id,
            'status' => 'confirmed',
            'total_price' => 75,
            'pick_up_date' => now()->toDateString(),
            'last_date' => now()->toDateString(),
        ]);

        $this->getJson('/api/cars/'.$car->id)->assertOk()
            ->assertJsonPath('data.car.driver.name', 'Driver')
            ->assertJsonMissingPath('data.car.driver.license_number')
            ->assertJsonMissingPath('data.car.driver.phone')
            ->assertJsonMissingPath('data.car.blue_book_photo');

        $this->get('/car-calendar', $this->inertiaHeaders())->assertOk()
            ->assertJsonPath('props.bookings.0.car_id', $car->id)
            ->assertJsonMissingPath('props.bookings.0.customer')
            ->assertJsonMissingPath('props.bookings.0.customer_id');
    }

    public function test_demo_checkout_is_opt_in_and_idempotent(): void
    {
        $customer = Customer::create(['name' => 'Demo renter']);
        $car = Car::create(['status' => 'verified', 'available' => 'yes']);
        $booking = BookingCar::create([
            'customer_id' => $customer->id,
            'car_id' => $car->id,
            'pick_up_date' => now()->addDay()->toDateString(),
            'last_date' => now()->addDays(2)->toDateString(),
            'status' => 'reserved',
            'total_price' => 150,
        ]);
        $data = ['booking_id' => $booking->id];

        $this->actingAs($customer, 'customer')->postJson('/payment/process', $data)->assertForbidden();

        config(['finance.demo_checkout' => true]);
        $this->postJson('/payment/process', $data)->assertOk();
        $this->postJson('/api/bookings/payment', $data)->assertOk();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['booking_id' => $booking->id, 'source' => Payment::SOURCE_DEMO]);
    }

    public function test_finance_uses_recorded_payments_and_preserves_voided_ledger_entries(): void
    {
        $customer = Customer::create(['name' => 'Invoiced renter']);
        $other = Customer::create(['name' => 'Another renter']);
        $car = Car::create(['car_name' => 'Rental vehicle']);
        $booking = BookingCar::create([
            'customer_id' => $customer->id, 'car_id' => $car->id, 'status' => 'confirmed', 'total_price' => 150,
        ]);
        Payment::create(['booking_id' => $booking->id, 'customer_id' => $customer->id, 'amount' => 15]);
        $url = '/admin/customers/'.$customer->id.'/payments';

        $this->getJson('/admin/finance')->assertUnauthorized();
        $this->actingAs(new Admin(['name' => 'Finance admin']), 'admin');
        $this->postJson('/admin/customers/'.$other->id.'/payments', ['booking_id' => $booking->id, 'amount' => 40])->assertNotFound();
        $this->postJson($url, ['booking_id' => $booking->id, 'amount' => 40, 'reference' => 'BANK-987'])
            ->assertCreated()->assertJsonPath('data.car_id', $car->id);

        $this->get('/admin/finance?tab=invoices', $this->inertiaHeaders())->assertOk()
            ->assertJsonPath('props.entries.data.0.status', 'Partially paid')
            ->assertJsonPath('props.entries.data.0.balance', 110)
            ->assertJsonPath('props.totals.recorded', 40);
        $this->get('/admin/finance/invoices/'.$booking->id)->assertOk()->assertHeader('content-type', 'application/pdf');

        $payment = Payment::where('reference', 'BANK-987')->firstOrFail();
        $this->deleteJson($url.'/'.$payment->id)->assertOk();
        $this->get('/admin/finance?tab=payments&source=manual', $this->inertiaHeaders())->assertOk()
            ->assertJsonPath('props.entries.data.0.voided', true)
            ->assertJsonPath('props.totals.outstanding', 150);
    }

    private function inertiaHeaders(): array
    {
        $version = app(HandleInertiaRequests::class)->version(Request::create('/'));

        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $version];
    }
}

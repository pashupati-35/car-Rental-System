<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Admin;
use App\Models\BookingCar;
use App\Models\Car;
use App\Models\Customer;
use App\Models\FinanceJournalEntry as Entry;
use App\Models\Payment;
use App\Services\BookingService;
use App\Services\FinanceJournalService;
use App\Services\FinanceService;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;

class FinanceJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipts_overpayments_refunds_and_reversals_reconcile(): void
    {
        $this->travelTo(now()->startOfDay()->addHour());
        $customer = Customer::create(['name' => 'Journal customer']);
        $car = Car::create(['car_name' => 'Ledger vehicle']);
        $bookings = app(BookingService::class);
        $payments = app(PaymentService::class);
        $finance = app(FinanceService::class);
        $booking = $bookings->createCustomerBooking($customer->id, [
            'car_id' => $car->id,
            'pick_up_date' => now()->addDays(2)->toDateString(),
            'last_date' => now()->addDays(3)->toDateString(),
            'status' => 'confirmed',
            'total_price' => '100.01',
        ]);
        $payment = $payments->recordCustomerPayment($customer->id, [
            'booking_id' => $booking->id,
            'amount' => '100.03',
        ]);
        $details = $finance->invoiceDetails($finance->invoices()->firstOrFail());
        $this->assertSame('Overpaid', $details['status']);
        $this->assertSame(0.02, $details['credit']);

        $this->travel(1)->days();
        $this->actingAs(new Admin(['name' => 'Ledger admin']), 'admin');
        $refundUrl = '/admin/finance/payments/'.$payment->id.'/refunds';
        $this->post($refundUrl, ['amount' => '25.01', 'reference' => 'BANK-REFUND-1'])->assertRedirect();
        $this->postJson($refundUrl, ['amount' => '25.01', 'reference' => 'bank-refund-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->postJson($refundUrl, ['amount' => '75.03', 'reference' => 'BANK-REFUND-2'])
            ->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->deleteJson('/admin/customers/'.$customer->id.'/payments/'.$payment->id)->assertUnprocessable();

        $this->get('/admin/finance?from='.now()->toDateString(), $this->inertiaHeaders())->assertOk()
            ->assertJsonPath('props.statement.opening', -0.02)
            ->assertJsonPath('props.statement.debits', 25.01)
            ->assertJsonPath('props.statement.credits', 0)
            ->assertJsonPath('props.statement.closing', 24.99)
            ->assertJsonPath('props.entries.data.0.running_balance', 24.99)
            ->assertJsonPath('props.totals.outstanding', 24.99);

        $bookings->deleteBooking($booking->id);
        $totals = $finance->totals();
        $this->assertEquals(['invoiced' => 0, 'outstanding' => 0, 'recorded' => 75.02, 'credits' => 75.02], $totals);
        $this->assertSame(0, array_sum(array_map(
            fn ($account) => app(FinanceJournalService::class)->balance(Entry::query(), $account),
            array_keys(Entry::ACCOUNTS),
        )));
        $this->assertDatabaseCount('finance_journal', 4);
    }

    public function test_historical_import_is_idempotent_and_balances_continue_across_pages(): void
    {
        $customer = Customer::create(['name' => 'Imported customer']);
        $booking = BookingCar::create(['customer_id' => $customer->id, 'status' => 'confirmed', 'total_price' => '40.01']);
        $first = Payment::create([
            'customer_id' => $customer->id, 'booking_id' => $booking->id, 'amount' => '1.01', 'source' => Payment::SOURCE_MANUAL,
        ]);
        $first->delete();
        foreach (range(1, 24) as $number) {
            Payment::create([
                'customer_id' => $customer->id, 'booking_id' => $booking->id, 'amount' => '0.01',
                'source' => Payment::SOURCE_MANUAL, 'reference' => 'CENT-'.$number,
            ]);
        }
        Payment::create(['customer_id' => $customer->id, 'amount' => '20.00']);
        $this->artisan('finance:import-journal')->assertSuccessful();
        $this->artisan('finance:import-journal')->assertSuccessful();
        $this->assertDatabaseCount('finance_journal', 27);

        $this->actingAs(new Admin(['name' => 'Ledger admin']), 'admin');
        $response = $this->get('/admin/finance?booking_id='.$booking->id.'&page=2', $this->inertiaHeaders())
            ->assertOk()->assertJsonPath('props.statement.closing', 39.77)
            ->assertJsonPath('props.statement.debits', 41.02)
            ->assertJsonPath('props.statement.credits', 1.25)
            ->assertJsonCount(2, 'props.entries.data');
        $this->assertSame(39.77, $response->json('props.entries.data.1.running_balance'));
    }

    public function test_invoice_changes_post_deltas_and_cancel_posts_only_one_reversal(): void
    {
        $customer = Customer::create(['name' => 'Adjustment customer']);
        $car = Car::create(['car_name' => 'Ledger vehicle']);
        $bookings = app(BookingService::class);
        $booking = $bookings->createCustomerBooking($customer->id, [
            'car_id' => $car->id,
            'pick_up_date' => now()->addDays(2)->toDateString(),
            'last_date' => now()->addDays(3)->toDateString(),
            'status' => 'confirmed',
            'total_price' => '200.00',
        ]);
        $bookings->updateCustomerBooking($customer->id, $booking->id, ['total_price' => '199.99']);
        $this->assertDatabaseHas('finance_journal', [
            'kind' => 'invoice_adjustment',
            'debit_account' => Entry::BILLINGS,
            'credit_account' => Entry::RECEIVABLES,
            'amount_minor' => 1,
        ]);
        $bookings->cancelAdminBookingAndNotify($booking->id);
        $bookings->cancelAdminBookingAndNotify($booking->id);
        $this->assertDatabaseCount('finance_journal', 3);

        $finance = app(FinanceService::class);
        $invoice = $finance->invoiceDetails($finance->invoices()->firstOrFail());
        $this->assertSame('Reversed', $invoice['status']);
        $this->assertEquals(200, $invoice['reductions']);
        $accounts = collect($finance->report([])['accountBalances']);
        $this->assertEquals($accounts->sum('debits'), $accounts->sum('credits'));
        $this->assertEquals(0, $accounts->sum('closing'));
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
        ];
    }
}

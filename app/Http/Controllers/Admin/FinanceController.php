<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FinanceJournalEntry;
use App\Models\Payment;
use App\Services\Admin\AdminCountCacheService;
use App\Services\FinanceJournalService;
use App\Services\FinanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function __construct(private FinanceService $finance, private FinanceJournalService $journal) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'tab' => 'nullable|in:invoices,ledger,payments',
            'source' => 'nullable|in:manual,demo,legacy',
            'account' => ['nullable', Rule::in(array_keys(FinanceJournalEntry::ACCOUNTS))],
            'customer_id' => 'nullable|integer|min:1',
            'booking_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
        ]);
        $tab = $data['tab'] ?? 'ledger';
        $source = $data['source'] ?? null;
        // Fetch report rows and balances in one database snapshot.
        $data = DB::transaction(function () use ($data, $tab, $source) {
            $report = match ($tab) {
                'ledger' => $this->finance->report($data),
                'payments' => ['entries' => $this->finance->payments()
                    ->when($source, fn ($query) => $source === 'legacy' ? $query->whereNull('source') : $query->where('source', $source))
                    ->latest('id')->paginate(25)->withQueryString()
                    ->through(fn (Payment $payment) => [
                        'id' => $payment->id,
                        'customer' => $payment->customer?->name,
                        'booking_id' => $payment->booking_id,
                        'date' => $payment->created_at?->toDateString(),
                        'amount' => (float) $payment->amount,
                        'refundable' => $payment->source === Payment::SOURCE_MANUAL && ! $payment->trashed()
                            ? max(0, FinanceJournalService::minor($payment->getRawOriginal('amount')) - (int) $payment->refunded_minor) / 100 : 0,
                        'source' => $payment->source ?? 'legacy',
                        'reference' => $payment->reference,
                        'voided' => $payment->trashed(),
                    ])],
                'invoices' => ['entries' => $this->finance->invoices()->latest('booking_car.id')->paginate(25)->withQueryString()
                    ->through($this->finance->invoiceDetails(...))],
            };

            return ['totals' => $this->finance->totals(), 'statement' => null, 'accountBalances' => [], ...$report, 'filters' => $data];
        });

        return Inertia::render('admin/finance/Index', [
            'tab' => $tab,
            'source' => $source,
            'accounts' => FinanceJournalEntry::ACCOUNTS,
            'currency' => config('finance.currency'),
            ...$data,
        ]);
    }

    public function invoice(int $id)
    {
        $invoice = $this->finance->invoiceDetails($this->finance->invoices()->where('booking_car.id', $id)->firstOrFail());

        return Pdf::loadView('admin.finance.invoice', [
            'invoice' => $invoice,
            'currency' => config('finance.currency'),
            'company' => getSiteSetting()?->company_name ?: config('app.name'),
        ])->download($invoice['number'].'.pdf');
    }

    public function refund(Request $request, int $id)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|gt:0|max:99999999.99',
            'reference' => 'required|string|max:100',
        ]);

        $this->journal->recordRefund($id, $data['amount'], $data['reference']);
        AdminCountCacheService::clear();

        return back()->with('success', 'Refund recorded.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\FinanceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FinanceController extends Controller
{
    public function __construct(private FinanceService $finance) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'tab' => 'nullable|in:invoices,ledger',
            'source' => 'nullable|in:manual,demo,legacy',
        ]);
        $tab = $data['tab'] ?? 'invoices';
        $source = $data['source'] ?? null;

        $entries = $tab === 'ledger'
            ? $this->finance->ledger()
                ->when($source, fn ($query) => $source === 'legacy' ? $query->whereNull('source') : $query->where('source', $source))
                ->latest('id')->paginate(20)->withQueryString()
                ->through(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'customer' => $payment->customer?->name,
                    'booking_id' => $payment->booking_id,
                    'date' => $payment->created_at?->toDateString(),
                    'amount' => (float) $payment->amount,
                    'source' => $payment->source ?? 'legacy',
                    'reference' => $payment->reference,
                    'voided' => $payment->trashed(),
                ])
            : $this->finance->invoices()->latest('id')->paginate(20)->withQueryString()
                ->through($this->finance->invoiceDetails(...));

        return Inertia::render('admin/finance/Index', [
            'tab' => $tab,
            'source' => $source,
            'currency' => config('finance.currency'),
            'totals' => $this->finance->totals(),
            'entries' => $entries,
        ]);
    }

    public function invoice(int $id)
    {
        $invoice = $this->finance->invoiceDetails($this->finance->invoices()->findOrFail($id));

        return Pdf::loadView('admin.finance.invoice', [
            'invoice' => $invoice,
            'currency' => config('finance.currency'),
            'company' => getSiteSetting()?->company_name ?: config('app.name'),
        ])->download($invoice['number'].'.pdf');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class FinanceJournalEntry extends Model
{
    public const RECEIVABLES = 'receivables';

    public const BILLINGS = 'rental_billings';

    public const FUNDS = 'funds_received';

    public const ACCOUNTS = [
        self::RECEIVABLES => 'Customer receivables',
        self::BILLINGS => 'Rental billings',
        self::FUNDS => 'Funds received',
    ];

    public const KINDS = [
        'invoice' => 'Invoice charge',
        'invoice_adjustment' => 'Invoice adjustment',
        'invoice_reversal' => 'Invoice reversal',
        'receipt' => 'Payment received',
        'receipt_void' => 'Payment void',
        'refund' => 'Refund recorded',
    ];

    public $timestamps = false;

    protected $table = 'finance_journal';

    protected $guarded = ['id'];

    protected $casts = ['posted_at' => 'datetime', 'amount_minor' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (self $entry) {
            if ($entry->amount_minor <= 0 || $entry->debit_account === $entry->credit_account
                || ! isset(self::ACCOUNTS[$entry->debit_account], self::ACCOUNTS[$entry->credit_account], self::KINDS[$entry->kind])) {
                throw new LogicException('Invalid journal posting.');
            }
        });
        static::updating(fn () => throw new LogicException('Journal postings are permanent. Create a reversing entry.'));
        static::deleting(fn () => throw new LogicException('Journal postings are permanent. Create a reversing entry.'));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }
}

<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceiving extends Model
{
    use HasFactory;

    protected $fillable = [
        'receiving_number',
        'purchase_order_id',
        'supplier_id',
        'sp_type',
        'invoice_number',
        'receiving_date',
        'payment_type',
        'payment_method',
        'due_date',
        'payment_status',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'grand_total',
        'paid_amount',
        'remaining_debt',
        'financial_transaction_id',
        'notes',
        'received_by',
    ];

    protected function casts(): array
    {
        return [
            'receiving_date' => 'date',
            'due_date' => 'date',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'remaining_debt' => 'decimal:2',
        ];
    }

    public static function generateReceivingNumber(): string
    {
        $dateStr = Carbon::today()->format('Ymd');
        $prefix = "RCV-{$dateStr}-";

        $last = self::where('receiving_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $seq = 1;
        if ($last) {
            $parts = explode('-', $last->receiving_number);
            $seq = ((int) end($parts)) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function financialTransaction(): BelongsTo
    {
        return $this->belongsTo(FinancialTransaction::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseReceivingItem::class);
    }

    public function debtPayments(): HasMany
    {
        return $this->hasMany(DebtPayment::class)->orderBy('payment_date', 'desc')->orderBy('id', 'desc');
    }
}

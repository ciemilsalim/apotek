<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'sp_number',
        'sp_date',
        'sp_type',
        'supplier_id',
        'status',
        'estimated_total',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'sp_date' => 'date',
            'estimated_total' => 'decimal:2',
        ];
    }

    public static function getSpTypeLabels(): array
    {
        return [
            'biasa' => 'SP Biasa (Reguler)',
            'prekursor' => 'SP Prekursor Farmasi',
            'oot' => 'SP Obat-Obat Tertentu (OOT)',
        ];
    }

    public static function generateSpNumber(string $spType = 'biasa'): string
    {
        $prefixCode = match ($spType) {
            'prekursor' => 'SP-PRK',
            'oot' => 'SP-OOT',
            default => 'SP-REG',
        };

        $dateStr = Carbon::today()->format('Ymd');
        $prefix = "{$prefixCode}-{$dateStr}-";

        $last = self::where('sp_number', 'like', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $seq = 1;
        if ($last) {
            $parts = explode('-', $last->sp_number);
            $seq = ((int) end($parts)) + 1;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function receivings(): HasMany
    {
        return $this->hasMany(PurchaseReceiving::class);
    }

    public function refreshReceiptStatus(): void
    {
        $this->load('items');
        if ($this->items->isEmpty()) {
            return;
        }

        $totalOrdered = (int) $this->items->sum('quantity_ordered');
        $totalReceived = (int) $this->items->sum('quantity_received');

        if ($totalReceived <= 0) {
            $newStatus = 'ordered';
        } elseif ($totalReceived >= $totalOrdered) {
            $newStatus = 'received';
        } else {
            $newStatus = 'partial';
        }

        if ($this->status !== 'cancelled') {
            $this->update(['status' => $newStatus]);
        }
    }
}

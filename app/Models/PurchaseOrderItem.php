<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'medicine_id',
        'unit_name',
        'conversion_quantity',
        'quantity_ordered',
        'quantity_received',
        'estimated_buy_price',
        'subtotal',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'conversion_quantity' => 'integer',
            'quantity_ordered' => 'integer',
            'quantity_received' => 'integer',
            'estimated_buy_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}

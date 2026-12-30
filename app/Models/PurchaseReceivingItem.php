<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReceivingItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_receiving_id',
        'purchase_order_item_id',
        'medicine_id',
        'batch_id',
        'batch_number',
        'expiry_date',
        'unit_name',
        'conversion_quantity',
        'quantity_received',
        'base_quantity',
        'buy_price',
        'discount_percent',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'conversion_quantity' => 'integer',
            'quantity_received' => 'integer',
            'base_quantity' => 'integer',
            'buy_price' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    public function purchaseReceiving(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceiving::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'batch_id');
    }
}

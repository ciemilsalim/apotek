<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineUnit extends Model
{
    use HasFactory;

    protected $fillable = [
        'medicine_id',
        'unit_name',
        'conversion_quantity',
        'buy_price',
        'sell_price',
        'barcode',
        'is_base',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'conversion_quantity' => 'integer',
            'buy_price' => 'decimal:2',
            'sell_price' => 'decimal:2',
            'is_base' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}

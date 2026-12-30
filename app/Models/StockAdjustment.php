<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends Model
{
    use HasFactory;

    protected $fillable = [
        'medicine_id',
        'batch_id',
        'batch_number',
        'user_id',
        'type',
        'quantity',
        'unit_used',
        'unit_quantity',
        'conversion_quantity',
        'stock_before',
        'stock_after',
        'notes',
        'source_type',
        'source_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_quantity' => 'decimal:2',
            'conversion_quantity' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(MedicineBatch::class, 'batch_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

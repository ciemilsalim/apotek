<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'npwp',
        'sia_pbf_number',
        'default_term_days',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'default_term_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public static function generateCode(): string
    {
        $last = self::orderBy('id', 'desc')->first();
        $nextNum = $last ? ($last->id + 1) : 1;

        do {
            $code = 'SUP-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            $exists = self::where('code', $code)->exists();
            $nextNum++;
        } while ($exists);

        return $code;
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function purchaseReceivings(): HasMany
    {
        return $this->hasMany(PurchaseReceiving::class);
    }
}

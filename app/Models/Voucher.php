<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory;

    public const TYPE_FIXED = 'fixed';
    public const TYPE_PERCENT = 'percent';
    public const TYPE_SET_PRICE = 'set_price';

    protected $guarded = [];

    protected $casts = [
        'discount_value' => 'decimal:2',
        'max_discount' => 'decimal:2',
        'min_purchase' => 'decimal:2',
        'usage_limit' => 'integer',
        'used_count' => 'integer',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'is_active' => 'boolean',
    ];

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Validasi voucher terhadap event, subtotal, dan jumlah tiket pesanan, lalu hitung diskonnya.
     */
    public function evaluateFor(int $eventId, float $subtotal, int $ticketCount = 1): array
    {
        if (! $this->is_active) {
            return ['valid' => false, 'message' => 'Kode voucher ini sedang tidak aktif.', 'discount' => 0.0, 'final_total' => $subtotal];
        }

        if ($this->event_id !== null && (int) $this->event_id !== $eventId) {
            return ['valid' => false, 'message' => 'Kode voucher tidak berlaku untuk event ini.', 'discount' => 0.0, 'final_total' => $subtotal];
        }

        $today = Carbon::today();
        if ($this->valid_from && $today->lt($this->valid_from->startOfDay())) {
            return ['valid' => false, 'message' => 'Masa berlaku voucher belum dimulai.', 'discount' => 0.0, 'final_total' => $subtotal];
        }

        if ($this->valid_until && $today->gt($this->valid_until->endOfDay())) {
            return ['valid' => false, 'message' => 'Kode voucher sudah kedaluwarsa.', 'discount' => 0.0, 'final_total' => $subtotal];
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return ['valid' => false, 'message' => 'Kuota pemakaian voucher ini sudah habis.', 'discount' => 0.0, 'final_total' => $subtotal];
        }

        if ((float) $this->min_purchase > 0 && $subtotal < (float) $this->min_purchase) {
            return [
                'valid' => false,
                'message' => 'Minimal pembelian untuk voucher ini adalah Rp ' . number_format((float) $this->min_purchase, 0, ',', '.'),
                'discount' => 0.0,
                'final_total' => $subtotal,
            ];
        }

        $discount = 0.0;
        if ($this->discount_type === self::TYPE_PERCENT) {
            $discount = round($subtotal * ((float) $this->discount_value / 100));
            if ($this->max_discount !== null && (float) $this->max_discount > 0) {
                $discount = min($discount, (float) $this->max_discount);
            }
        } elseif ($this->discount_type === self::TYPE_SET_PRICE) {
            $targetTotal = max(1, $ticketCount) * (float) $this->discount_value;
            $discount = max(0.0, $subtotal - $targetTotal);
        } else {
            $discount = (float) $this->discount_value;
        }

        $discount = max(0.0, min($subtotal, $discount));
        $finalTotal = max(0.0, $subtotal - $discount);

        return [
            'valid' => true,
            'message' => 'Voucher berhasil diterapkan! Potongan Rp ' . number_format($discount, 0, ',', '.'),
            'discount' => $discount,
            'final_total' => $finalTotal,
        ];
    }

    public function discountLabel(): string
    {
        if ($this->discount_type === self::TYPE_PERCENT) {
            $text = rtrim(rtrim(number_format((float) $this->discount_value, 2, '.', ''), '0'), '.') . '%';
            if ($this->max_discount) {
                $text .= ' (maks. Rp ' . number_format((float) $this->max_discount, 0, ',', '.') . ')';
            }
            return $text;
        }

        if ($this->discount_type === self::TYPE_SET_PRICE) {
            return 'Harga Jadi Rp ' . number_format((float) $this->discount_value, 0, ',', '.') . '/tiket';
        }

        return 'Rp ' . number_format((float) $this->discount_value, 0, ',', '.');
    }
}

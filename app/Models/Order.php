<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Satu pesanan = satu kali transfer, berisi satu atau banyak tiket.
 */
class Order extends Model
{
    use HasFactory;

    public const STATUS_WAITING = 'waiting_verification';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    protected $guarded = [];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'verified_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Rekening tujuan transfer. Bisa null kalau rekeningnya sudah dihapus —
     * nomornya tetap tersimpan di kolom snapshot pada pesanan ini.
     */
    public function paymentAccount()
    {
        return $this->belongsTo(EventPaymentAccount::class, 'payment_account_id');
    }

    /**
     * Rekening tujuan seperti yang dilihat pembeli saat memesan, apa pun yang
     * terjadi pada data rekening sesudahnya.
     */
    public function paymentTargetLabel(): string
    {
        if (! $this->payment_account_number) {
            return $this->payment_method ?? '—';
        }

        return trim(($this->payment_method ?? '').' '.$this->payment_account_number
            .($this->payment_account_holder ? ' a.n. '.$this->payment_account_holder : ''));
    }

    /**
     * URL bukti transfer yang aman dari bug symlink dan double path prefix.
     */
    public function proofUrl(): ?string
    {
        if (empty($this->proof_of_payment)) {
            return null;
        }

        $path = ltrim($this->proof_of_payment, '/');
        if (str_starts_with($path, 'storage/')) {
            $path = substr($path, strlen('storage/'));
        }

        return url('/storage/' . $path);
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Peserta di dalam pesanan ini, lewat tiketnya.
     */
    public function participants()
    {
        return $this->hasManyThrough(
            Participant::class,
            Ticket::class,
            'order_id',      // FK di tickets
            'id',            // PK di participants
            'id',            // PK di orders
            'participant_id' // FK di tickets menuju participants
        );
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::STATUS_PAID;
    }

    public function isWaiting(): bool
    {
        return $this->payment_status === self::STATUS_WAITING;
    }

    public function isRejected(): bool
    {
        return $this->payment_status === self::STATUS_REJECTED;
    }

    public function statusLabel(): string
    {
        return match ($this->payment_status) {
            self::STATUS_PAID => 'Lunas',
            self::STATUS_REJECTED => 'Ditolak',
            default => 'Menunggu Verifikasi',
        };
    }

    /**
     * Kode pesanan yang mudah dibaca, mis. ORD-20260729-K3XZ9A.
     */
    public static function generateCode(): string
    {
        do {
            $code = 'ORD-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (static::where('order_code', $code)->exists());

        return $code;
    }
}

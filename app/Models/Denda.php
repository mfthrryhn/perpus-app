<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Denda extends Model
{
    // Nama tabel di database. Ditulis eksplisit agar tidak bergantung pada
    // aturan otomatis Laravel (yang mungkin menebak "dendas").
    protected $table = 'dendas';

    // Kolom yang boleh diisi lewat create() dan update().
    protected $fillable = [
        'loan_id',
        'jumlah',
        'status',
        'tanggal_bayar',
    ];

    // tanggal_bayar diubah menjadi objek tanggal (Carbon) agar mudah
    // diformat di Vue.
    protected $casts = [
        'tanggal_bayar' => 'date',
    ];

    /**
     * Setiap denda berasal dari satu peminjaman (kolom loan_id).
     */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /**
     * Membantu halaman Vue: apakah denda ini sudah dibayar?
     */
    public function sudahLunas(): bool
    {
        return $this->status === 'lunas';
    }
}

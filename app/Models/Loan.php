<?php

namespace App\Models;

// Carbon: kelas bantu Laravel untuk menghitung tanggal (selisih hari, dll.)
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Loan extends Model
{
    // Mengaktifkan fitur factory (membuat data contoh) pada model ini
    use HasFactory;

    // Aturan denda perpustakaan: Rp2.000 untuk setiap hari keterlambatan
    // (latihan mandiri Pertemuan 12, sebelumnya Rp1.000).
    // Disimpan sebagai konstanta agar angkanya hanya ditulis di SATU tempat.
    // Jika aturan berubah, cukup ubah angka ini.
    public const DENDA_PER_HARI = 2000;

    // Kolom yang boleh diisi lewat create() dan update().
    // Kolom yang tidak terdaftar di sini akan ditolak oleh Laravel.
    protected $fillable = [
        'book_id',
        'member_id',
        'tanggal_pinjam',
        'tanggal_kembali_rencana',
        // Dua kolom baru dari migration Pertemuan 12:
        'tanggal_kembali',
        'status',
        'denda',
    ];

    // Tanggal diubah menjadi objek Carbon agar mudah dihitung.
    protected $casts = [
        'tanggal_pinjam' => 'date',
        'tanggal_kembali_rencana' => 'date',
        'tanggal_kembali' => 'date',
    ];

    // Atribut virtual di bawah ini ikut dikirim ke Vue setiap kali data Loan
    // diubah menjadi JSON. Tanpa baris ini, hari_terlambat dan
    // perkiraan_denda hanya bisa dipakai di PHP dan tidak sampai ke Vue.
    protected $appends = ['hari_terlambat', 'perkiraan_denda'];

    public function book(): BelongsTo
    {
        // Satu peminjaman dimiliki oleh satu buku (kolom book_id)
        return $this->belongsTo(Book::class);
    }

    public function member(): BelongsTo
    {
        // Satu peminjaman dimiliki oleh satu anggota (kolom member_id)
        return $this->belongsTo(Member::class);
    }

    /**
     * Satu peminjaman bisa punya satu catatan denda (tabel dendas).
     * Namanya bukan "denda" karena "denda" sudah dipakai sebagai nama kolom
     * angka di tabel loans, sehingga bisa tertukar.
     */
    public function tagihanDenda(): HasOne
    {
        return $this->hasOne(Denda::class);
    }

    /**
     * Atribut virtual: berapa hari peminjaman ini terlambat.
     * Dipanggil sebagai $loan->hari_terlambat (huruf kecil, garis bawah).
     */
    protected function hariTerlambat(): Attribute
    {
        // get: berisi fungsi yang dijalankan setiap kali atribut ini dibaca
        return Attribute::make(get: function () {
            // Ubah teks tanggal jatuh tempo (misal '2026-11-14') menjadi
            // objek Carbon. startOfDay() membuat jamnya 00:00 supaya selisih
            // dihitung dalam hari penuh.
            $jatuhTempo = Carbon::parse($this->tanggal_kembali_rencana)
                ->startOfDay();

            // Tanggal pembanding ($acuan):
            // - sudah dikembalikan: pakai tanggal kembali yang sebenarnya
            // - belum dikembalikan: pakai hari ini (denda masih "berjalan")
            $acuan = $this->tanggal_kembali
                ? Carbon::parse($this->tanggal_kembali)->startOfDay()
                : today();

            // Jika acuan belum melewati jatuh tempo, berarti tidak terlambat
            if ($acuan->lessThanOrEqualTo($jatuhTempo)) {
                return 0;
            }

            // Selisih hari antara jatuh tempo dan acuan. (int) membuang
            // desimal, karena Carbon 3 mengembalikan angka pecahan.
            return (int) $jatuhTempo->diffInDays($acuan);
        });
    }

    /**
     * Atribut virtual: denda (rupiah) = hari terlambat x tarif per hari.
     * Dipanggil sebagai $loan->perkiraan_denda.
     */
    protected function perkiraanDenda(): Attribute
    {
        // $this->hari_terlambat memanggil atribut virtual di atas
        return Attribute::make(
            get: fn () => $this->hari_terlambat * self::DENDA_PER_HARI
        );
    }
}

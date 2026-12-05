<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel dendas: catatan tagihan denda untuk setiap peminjaman
     * yang dikembalikan terlambat.
     *
     * Sebelumnya denda hanya berupa kolom angka di tabel loans. Sekarang
     * denda punya tabel sendiri supaya bisa dicatat status pembayarannya
     * (belum lunas / lunas) beserta tanggal bayarnya.
     */
    public function up(): void
    {
        Schema::create('dendas', function (Blueprint $table) {
            $table->id();

            // Satu peminjaman hanya punya satu catatan denda.
            // foreignId('loan_id') membuat kolom angka yang terhubung ke
            // tabel loans. unique() mencegah denda yang sama tercatat dua kali.
            // cascadeOnDelete() = jika peminjaman dihapus, dendanya ikut terhapus.
            $table->foreignId('loan_id')
                ->unique()
                ->constrained()
                ->cascadeOnDelete();

            // Jumlah denda dalam rupiah (bilangan bulat, tanpa desimal).
            $table->unsignedInteger('jumlah');

            // Status pembayaran: 'belum_lunas' atau 'lunas'.
            // Dipakai string (bukan enum) agar mudah dibaca dan diubah.
            $table->string('status')->default('belum_lunas');

            // Tanggal denda dibayar. Kosong selama belum lunas.
            $table->date('tanggal_bayar')->nullable();

            $table->timestamps();
        });

        // Pindahkan denda lama yang sudah tercatat di tabel loans ke tabel
        // dendas. Dengan begitu data yang sudah ada tidak hilang setelah
        // fitur denda terpisah ini dipasang.
        $dendaLama = DB::table('loans')
            ->where('denda', '>', 0)
            ->get(['id', 'denda']);

        foreach ($dendaLama as $loan) {
            DB::table('dendas')->insert([
                'loan_id' => $loan->id,
                'jumlah' => $loan->denda,
                'status' => 'belum_lunas',
                'tanggal_bayar' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Membatalkan migration (php artisan migrate:rollback).
     */
    public function down(): void
    {
        Schema::dropIfExists('dendas');
    }
};

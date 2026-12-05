<?php

use App\Http\Controllers\BookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Pertemuan 10: route AJAX (JSON) HARUS ditulis DI ATAS Route::resource,
    // agar /books/search tidak ditangkap oleh books/{book} (method show)
    Route::get('books/search', [BookController::class, 'search'])
        ->name('books.search');
    Route::get('members/search', [MemberController::class, 'search'])
        ->name('members.search');
    Route::get('members/cek-nis', [MemberController::class, 'cekNis'])
        ->name('members.cek-nis');

    // Langkah 3: route CRUD buku (index, create, store, show, edit, update, destroy)
    Route::resource('books', BookController::class);

    // Langkah 6: route CRUD anggota (7 route)
    Route::resource('members', MemberController::class);

    // Pertemuan 11: hanya daftar, form, dan simpan peminjaman.
    // Route edit, update, dan hapus belum dibuat (pengembalian dibahas Pertemuan 12).
    Route::resource('loans', LoanController::class)->only(['index', 'create', 'store']);

    // Pertemuan 12: pengembalian buku memakai PATCH karena mengubah data
    // yang sudah ada (bukan menambah data baru).
    Route::patch('loans/{loan}/kembalikan', [LoanController::class, 'kembalikan'])
        ->name('loans.kembalikan');

    // Pembayaran denda juga bagian dari peminjaman, jadi route-nya tetap
    // berada di bawah loans dan tidak memakai halaman terpisah.
    Route::patch('loans/{loan}/bayar-denda', [LoanController::class, 'bayarDenda'])
        ->name('loans.bayar-denda');
});

require __DIR__.'/auth.php';

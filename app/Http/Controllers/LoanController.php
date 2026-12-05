<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Denda;
use App\Models\Loan;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoanController extends Controller
{
    /**
     * Menampilkan daftar peminjaman.
     */
    public function index()
    {
        // with(['member', 'book', 'tagihanDenda']) mengambil data anggota,
        // buku, dan tagihan denda sekaligus. Karena denda menjadi bagian dari
        // peminjaman, status pembayarannya cukup ditampilkan di halaman ini.
        $loans = Loan::with(['member', 'book', 'tagihanDenda'])
            ->orderByDesc('id')
            ->paginate(10);

        // Ringkasan total denda yang belum dan sudah dibayar.
        $totalBelumLunas = (int) Denda::where('status', 'belum_lunas')->sum('jumlah');
        $totalLunas = (int) Denda::where('status', 'lunas')->sum('jumlah');

        return inertia('Loans/Index', [
            'loans' => $loans,
            'ringkasan' => [
                'total_belum_lunas' => $totalBelumLunas,
                'total_lunas' => $totalLunas,
            ],
        ]);
    }

    /**
     * Menampilkan form peminjaman.
     */
    public function create()
    {
        // Semua anggota, diurutkan berdasarkan nama
        $members = Member::orderBy('nama')->get(['id', 'nama', 'nis_nim']);

        // Hanya buku yang stoknya masih ada
        $books = Book::where('stok', '>', 0)
            ->orderBy('judul')
            ->get(['id', 'judul', 'stok']);

        return inertia('Loans/Create', [
            'members' => $members,
            'books' => $books,
        ]);
    }

    /**
     * Menyimpan transaksi peminjaman.
     */
    public function store(Request $request)
    {
        // 1. Validasi: anggota dan buku wajib dipilih dan harus ada di database
        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'book_id' => 'required|exists:books,id',
        ], [
            'member_id.required' => 'Anggota wajib dipilih.',
            'member_id.exists' => 'Anggota yang dipilih tidak ditemukan.',
            'book_id.required' => 'Buku wajib dipilih.',
            'book_id.exists' => 'Buku yang dipilih tidak ditemukan.',
        ]);

        // 2. Tugas mandiri: satu anggota maksimal meminjam 3 buku yang masih aktif.
        // Peminjaman yang sudah dikembalikan tidak dihitung.
        $sedangDipinjam = Loan::where('member_id', $validated['member_id'])
            ->where('status', 'dipinjam')
            ->count();

        if ($sedangDipinjam >= 3) {
            return back()->withErrors([
                'member_id' => 'Anggota ini sudah meminjam 3 buku. Kembalikan salah satu buku terlebih dahulu.',
            ]);
        }

        // 3. Periksa stok di server. Dropdown hanya menampilkan buku bersetok,
        // tetapi stok bisa habis sesaat setelah halaman dibuka petugas lain.
        $book = Book::findOrFail($validated['book_id']);

        if ($book->stok < 1) {
            return back()->withErrors([
                'book_id' => 'Stok buku ini sudah habis. Pilih buku lain.',
            ]);
        }

        // 4. Simpan peminjaman dan kurangi stok sebagai satu kesatuan.
        // Jika salah satu gagal, keduanya dibatalkan (tidak ada data setengah jadi).
        DB::transaction(function () use ($validated, $book) {
            Loan::create([
                'member_id' => $validated['member_id'],
                'book_id' => $validated['book_id'],
                'tanggal_pinjam' => now()->toDateString(),
                // Tugas mandiri: lama peminjaman 14 hari (sebelumnya 7 hari)
                'tanggal_kembali_rencana' => now()->addDays(14)->toDateString(),
                'status' => 'dipinjam',
            ]);

            $book->decrement('stok');
        });

        // 5. Kembali ke daftar peminjaman dengan pesan sukses
        return redirect()->route('loans.index')
            ->with('success', 'Peminjaman berhasil disimpan. Stok buku berkurang 1.');
    }

    /**
     * Memproses pengembalian buku dan menghitung denda.
     * Parameter Loan $loan diisi otomatis oleh Laravel (route model binding):
     * Laravel membaca {loan} pada URL, lalu mencari baris loans yang id-nya
     * sama dengan angka tersebut.
     */
    public function kembalikan(Loan $loan)
    {
        // 1. Tolak jika buku ini sudah dikembalikan sebelumnya. Halaman di
        // browser bisa saja sudah lama (misalnya tombol ditekan dua kali).
        if ($loan->status === 'dikembalikan') {
            // back() = kembali ke halaman sebelumnya, membawa pesan error
            // dengan kunci 'loan' (dibaca Vue sebagai errors.loan)
            return back()->withErrors([
                'loan' => 'Buku ini sudah dikembalikan sebelumnya.',
            ]);
        }

        // 2. Hitung denda SEBELUM data diubah. Selama tanggal_kembali masih
        // kosong, atribut virtual memakai hari ini sebagai pembanding.
        $hariTerlambat = $loan->hari_terlambat;
        $denda = $loan->perkiraan_denda;

        // 3. Tiga pekerjaan yang harus berhasil bersama atau gagal bersama:
        // (a) mengubah data peminjaman, (b) mencatat tagihan denda,
        // (c) menambah stok buku.
        // "use ($loan, $denda)" memasukkan variabel luar ke dalam fungsi.
        DB::transaction(function () use ($loan, $denda) {
            // (a) Tandai selesai, catat tanggal kembali (hari ini) dan denda.
            // Denda disimpan agar nilainya tetap walau tarif berubah.
            $loan->update([
                'status' => 'dikembalikan',
                'tanggal_kembali' => today()->toDateString(),
                'denda' => $denda,
            ]);

            // (b) Jika terlambat, buat catatan di tabel dendas supaya
            // denda bisa dilunasi langsung dari halaman Peminjaman.
            // Tanpa denda (tepat waktu), tidak perlu catatan apa pun.
            if ($denda > 0) {
                $loan->tagihanDenda()->create([
                    'jumlah' => $denda,
                    'status' => 'belum_lunas',
                ]);
            }

            // (c) Buku kembali ke rak, jadi stok bertambah 1
            $loan->book->increment('stok');
        });

        // 4. Susun pesan sukses. Kalimat denda hanya ditambahkan jika ada.
        $pesan = 'Buku berhasil dikembalikan. Stok buku bertambah 1.';

        if ($denda > 0) {
            // number_format(angka, jumlah desimal, pemisah desimal, ribuan)
            $pesan .= ' Terlambat '.$hariTerlambat.' Hari, denda Rp'
                .number_format($denda, 0, ',', '.').'.';
        }

        // 5. Kembali ke halaman daftar peminjaman dengan pesan sukses
        return back()->with('success', $pesan);
    }

    /**
     * Menandai denda milik satu peminjaman sebagai lunas.
     * Denda tetap dikelola dari halaman Peminjaman, bukan halaman terpisah.
     */
    public function bayarDenda(Loan $loan)
    {
        // Ambil tagihan denda yang terhubung dengan peminjaman ini.
        $denda = $loan->tagihanDenda;

        // Peminjaman yang kembali tepat waktu tidak punya tagihan denda.
        if (! $denda) {
            return back()->withErrors([
                'denda' => 'Peminjaman ini tidak memiliki tagihan denda.',
            ]);
        }

        // Tolak pembayaran ganda. Halaman di browser bisa saja sudah lama,
        // misalnya tombol ditekan dua kali.
        if ($denda->sudahLunas()) {
            return back()->withErrors([
                'denda' => 'Denda ini sudah lunas.',
            ]);
        }

        // Ubah status dan catat tanggal pembayarannya (hari ini).
        $denda->update([
            'status' => 'lunas',
            'tanggal_bayar' => today()->toDateString(),
        ]);

        $jumlah = number_format($denda->jumlah, 0, ',', '.');

        return back()->with(
            'success',
            'Denda sebesar Rp'.$jumlah.' berhasil dibayar.'
        );
    }
}

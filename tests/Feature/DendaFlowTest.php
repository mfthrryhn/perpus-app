<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Denda;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DendaFlowTest extends TestCase
{
    use RefreshDatabase;

    private function buatBuku(array $atribut = []): Book
    {
        return Book::create(array_merge([
            'kode_buku' => 'BK-'.uniqid(),
            'judul' => 'Buku Uji',
            'pengarang' => 'Penulis Uji',
            'penerbit' => 'Penerbit Uji',
            'tahun' => '2026',
            'stok' => 5,
        ], $atribut));
    }

    private function buatAnggota(array $atribut = []): Member
    {
        return Member::create(array_merge([
            'nama' => 'Anggota Uji',
            'nis_nim' => 'NIS-'.uniqid(),
            'no_hp' => '08123456789',
        ], $atribut));
    }

    private function buatPeminjaman(array $atribut = []): Loan
    {
        return Loan::create(array_merge([
            'member_id' => $this->buatAnggota()->id,
            'book_id' => $this->buatBuku()->id,
            'tanggal_pinjam' => Carbon::today()->subDays(10),
            'tanggal_kembali_rencana' => Carbon::today()->subDays(3),
            'status' => 'dipinjam',
        ], $atribut));
    }

    public function test_pengembalian_terlambat_membuat_catatan_denda(): void
    {
        $user = User::factory()->create();
        $loan = $this->buatPeminjaman();

        $this->actingAs($user)
            ->patch(route('loans.kembalikan', $loan))
            ->assertSessionHas('success');

        // Tepat 3 hari terlambat x Rp2.000 = Rp6.000
        $denda = Denda::firstOrFail();

        $this->assertSame($loan->id, $denda->loan_id);
        $this->assertSame(6000, $denda->jumlah);
        $this->assertSame('belum_lunas', $denda->status);
        $this->assertNull($denda->tanggal_bayar);
        $this->assertSame(6000, $loan->fresh()->denda);
    }

    public function test_pengembalian_tepat_waktu_tidak_membuat_catatan_denda(): void
    {
        $user = User::factory()->create();

        $loan = $this->buatPeminjaman([
            'tanggal_pinjam' => Carbon::today()->subDays(5),
            'tanggal_kembali_rencana' => Carbon::today(),
        ]);

        $this->actingAs($user)
            ->patch(route('loans.kembalikan', $loan))
            ->assertSessionHas('success');

        $this->assertSame(0, Denda::count());
        $this->assertSame(0, $loan->fresh()->denda);
    }

    public function test_denda_ditampilkan_di_halaman_peminjaman(): void
    {
        $user = User::factory()->create();
        $loan = $this->buatPeminjaman();

        Denda::create([
            'loan_id' => $loan->id,
            'jumlah' => 6000,
            'status' => 'belum_lunas',
        ]);

        // Tidak ada halaman denda terpisah: semuanya ada di /loans.
        $this->actingAs($user)
            ->get('/loans')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Loans/Index')
                ->has('loans.data', 1)
                ->where('loans.data.0.tagihan_denda.jumlah', 6000)
                ->where('loans.data.0.tagihan_denda.status', 'belum_lunas'));
    }

    public function test_denda_dapat_dibayar_dan_tanggal_bayar_tercatat(): void
    {
        $user = User::factory()->create();
        $loan = $this->buatPeminjaman();

        $denda = Denda::create([
            'loan_id' => $loan->id,
            'jumlah' => 6000,
            'status' => 'belum_lunas',
        ]);

        $this->actingAs($user)
            ->patch(route('loans.bayar-denda', $loan))
            ->assertSessionHas('success');

        $denda->refresh();

        $this->assertSame('lunas', $denda->status);
        $this->assertSame(Carbon::today()->toDateString(), $denda->tanggal_bayar->toDateString());
    }

    public function test_denda_yang_sudah_lunas_tidak_bisa_dibayar_dua_kali(): void
    {
        $user = User::factory()->create();
        $loan = $this->buatPeminjaman();

        $denda = Denda::create([
            'loan_id' => $loan->id,
            'jumlah' => 6000,
            'status' => 'lunas',
            'tanggal_bayar' => Carbon::today()->subDay(),
        ]);

        $this->actingAs($user)
            ->patch(route('loans.bayar-denda', $loan))
            ->assertSessionHasErrors('denda');

        $denda->refresh();

        $this->assertSame('lunas', $denda->status);
        // Tanggal bayar lama tidak boleh berubah menjadi hari ini
        $this->assertSame(
            Carbon::today()->subDay()->toDateString(),
            $denda->tanggal_bayar->toDateString()
        );
    }
}

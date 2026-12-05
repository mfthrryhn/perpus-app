<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Loan;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LoanFlowTest extends TestCase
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

    public function test_halaman_buku_dan_peminjaman_dapat_dibuka(): void
    {
        $user = User::factory()->create();
        $this->buatAnggota();
        $this->buatBuku();

        $this->actingAs($user)->get('/books')->assertOk();
        $this->actingAs($user)->get('/loans')->assertOk();
        $this->actingAs($user)->get('/loans/create')->assertOk();
    }

    public function test_peminjaman_tersimpan_dengan_jatuh_tempo_14_hari_dan_stok_berkurang(): void
    {
        $user = User::factory()->create();
        $anggota = $this->buatAnggota();
        $buku = $this->buatBuku(['stok' => 5]);

        $this->actingAs($user)->post('/loans', [
            'member_id' => $anggota->id,
            'book_id' => $buku->id,
        ])->assertRedirect(route('loans.index'));

        $loan = Loan::firstOrFail();

        $this->assertSame('dipinjam', $loan->status);
        $this->assertSame(Carbon::today()->toDateString(), $loan->tanggal_pinjam->toDateString());
        $this->assertSame(Carbon::today()->addDays(14)->toDateString(), $loan->tanggal_kembali_rencana->toDateString());
        $this->assertSame(4, $buku->fresh()->stok);
    }

    public function test_isian_kosong_ditolak(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/loans', [])
            ->assertSessionHasErrors(['member_id', 'book_id']);

        $this->assertSame(0, Loan::count());
    }

    public function test_buku_berstok_nol_ditolak_server(): void
    {
        $user = User::factory()->create();
        $anggota = $this->buatAnggota();
        $buku = $this->buatBuku(['stok' => 0]);

        $this->actingAs($user)->post('/loans', [
            'member_id' => $anggota->id,
            'book_id' => $buku->id,
        ])->assertSessionHasErrors('book_id');

        $this->assertSame(0, Loan::count());
    }

    public function test_anggota_dengan_tiga_peminjaman_aktif_ditolak(): void
    {
        $user = User::factory()->create();
        $anggota = $this->buatAnggota();
        $bukuBaru = $this->buatBuku(['stok' => 5]);

        foreach (range(1, 3) as $i) {
            Loan::create([
                'member_id' => $anggota->id,
                'book_id' => $this->buatBuku()->id,
                'tanggal_pinjam' => Carbon::today(),
                'tanggal_kembali_rencana' => Carbon::today()->addDays(14),
                'status' => 'dipinjam',
            ]);
        }

        $this->actingAs($user)->post('/loans', [
            'member_id' => $anggota->id,
            'book_id' => $bukuBaru->id,
        ])->assertSessionHasErrors('member_id');

        $this->assertSame(3, Loan::count());
        $this->assertSame(5, $bukuBaru->fresh()->stok);
    }
}

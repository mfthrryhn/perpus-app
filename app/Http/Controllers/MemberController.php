<?php

namespace App\Http\Controllers;

use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->search;

        $members = Member::when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('nama', 'like', "%{$search}%")
                      ->orWhere('nis_nim', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return inertia('Members/Index', [
            'members' => $members,
            'search'  => $search,
        ]);
    }

    /**
     * Langkah 8 - Endpoint JSON untuk live search anggota (dipanggil oleh Axios).
     */
    public function search(Request $request)
    {
        // Kata kunci dibaca dari alamat, misalnya /members/search?q=budi
        $kataKunci = $request->query('q', '');

        // nama ATAU nis_nim yang cocok, maksimal 10 baris
        $members = Member::where(function ($query) use ($kataKunci) {
                $query->where('nama', 'like', "%{$kataKunci}%")
                      ->orWhere('nis_nim', 'like', "%{$kataKunci}%");
            })
            ->latest()
            ->limit(10)
            ->get(['id', 'nama', 'nis_nim', 'no_hp', 'foto']);

        // Membalas dengan JSON, bukan halaman Inertia
        return response()->json($members);
    }

    /**
     * Langkah 12 - Endpoint JSON untuk validasi realtime: apakah NIS/NIM masih tersedia?
     */
    public function cekNis(Request $request)
    {
        // NIS/NIM yang sedang diketik, misalnya /members/cek-nis?nis_nim=2024001
        $nisNim = $request->query('nis_nim', '');

        // abaikan = id anggota yang sedang diedit (kosong pada form tambah)
        $abaikanId = $request->query('abaikan');

        // Apakah ada anggota LAIN yang sudah memakai NIS/NIM ini?
        $sudahDipakai = Member::where('nis_nim', $nisNim)
            ->when($abaikanId, function ($query, $id) {
                // Jika ada id yang diabaikan, jangan hitung anggota itu sendiri
                $query->where('id', '!=', $id);
            })
            ->exists();

        // Contoh balasan: {"tersedia":true}
        return response()->json([
            'tersedia' => ! $sudahDipakai,
        ]);
    }

    public function create()
    {
        return inertia('Members/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama'    => 'required|max:255',
            'nis_nim' => 'required|max:50|unique:members,nis_nim',
            'no_hp'   => 'nullable|max:20',
            'foto'    => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('foto')) {
            $validated['foto'] = $request->file('foto')->store('members', 'public');
        }

        Member::create($validated);

        return redirect()->route('members.index')
            ->with('success', 'Anggota berhasil ditambahkan');
    }

    public function show(Member $member)
    {
        return inertia('Members/Show', [
            'member' => $member,
        ]);
    }

    public function edit(Member $member)
    {
        return inertia('Members/Edit', [
            'member' => $member,
        ]);
    }

    public function update(Request $request, Member $member)
    {
        $validated = $request->validate([
            'nama'    => 'required|max:255',
            'nis_nim' => 'required|max:50|unique:members,nis_nim,' . $member->id,
            'no_hp'   => 'nullable|max:20',
            'foto'    => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        if ($request->hasFile('foto')) {
            // Hapus foto lama agar tidak menjadi berkas yatim
            if ($member->foto) {
                Storage::disk('public')->delete($member->foto);
            }
            $validated['foto'] = $request->file('foto')->store('members', 'public');
        } else {
            // Tanpa foto baru, buang kunci 'foto' agar foto lama tidak tertimpa
            unset($validated['foto']);
        }

        $member->update($validated);

        return redirect()->route('members.index')
            ->with('success', 'Anggota berhasil diperbarui');
    }

    public function destroy(Member $member)
    {
        // Hapus berkas foto dulu, baru barisnya
        if ($member->foto) {
            Storage::disk('public')->delete($member->foto);
        }

        $member->delete();

        return redirect()->route('members.index')
            ->with('success', 'Anggota berhasil dihapus');
    }
}
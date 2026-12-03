<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::when($request->search, function ($query, $search) {
            // Dikelompokkan agar aman jika nanti ditambah kondisi where lain
            $query->where(function ($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhere('pengarang', 'like', "%{$search}%");
            });
        })->latest()->paginate(10)->withQueryString();

        return inertia('Books/Index', [
            'books'  => $books,
            'search' => $request->search,
        ]);
    }

    /**
     * Endpoint JSON untuk live search buku (dipanggil oleh Axios).
     */
    public function search(Request $request)
    {
        // Kata kunci dibaca dari alamat, misalnya /books/search?q=laravel
        $kataKunci = $request->query('q', '');

        // judul ATAU pengarang yang cocok, maksimal 10 baris, kolom seperlunya
        $books = Book::where(function ($query) use ($kataKunci) {
                $query->where('judul', 'like', "%{$kataKunci}%")
                      ->orWhere('pengarang', 'like', "%{$kataKunci}%");
            })
            ->latest()
            ->limit(10)
            ->get(['id', 'kode_buku', 'judul', 'pengarang', 'stok']);

        // Membalas dengan JSON, bukan halaman Inertia
        return response()->json($books);
    }

    public function create()
    {
        return inertia('Books/Create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'kode_buku' => 'required|unique:books',
            'judul'     => 'required|max:255',
            'pengarang' => 'required|max:255',
            'penerbit'  => 'nullable|max:255',
            'tahun'     => 'nullable|digits:4',
            'stok'      => 'required|integer|min:0',
        ]);

        Book::create($validated);

        return redirect()->route('books.index')->with('success', 'Buku berhasil ditambahkan');
    }

    public function show(Book $book)
    {
        //
    }

    public function edit(Book $book)
    {
        return inertia('Books/Edit', [
            'book' => $book,
        ]);
    }

    public function update(Request $request, Book $book)
    {
        $validated = $request->validate([
            'kode_buku' => 'required|unique:books,kode_buku,' . $book->id,
            'judul'     => 'required|max:255',
            'pengarang' => 'required|max:255',
            'penerbit'  => 'nullable|max:255',
            'tahun'     => 'nullable|digits:4',
            'stok'      => 'required|integer|min:0',
        ]);

        $book->update($validated);

        return redirect()->route('books.index')->with('success', 'Buku berhasil diperbarui');
    }

    public function destroy(Book $book)
    {
        $book->delete();

        return redirect()->route('books.index')->with('success', 'Buku berhasil dihapus');
    }
}
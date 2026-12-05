<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <aside class="w-64 bg-gray-800 text-white min-h-screen p-4 flex-shrink-0">
        <h2 class="text-lg font-bold mb-4">Perpustakaan Mini</h2>
        <nav class="space-y-2">
            <Link href="/dashboard" class="block hover:text-gray-300">Dashboard</Link>
            <Link href="/" class="block hover:text-gray-300">Beranda</Link>
            <Link href="/books" class="block hover:text-gray-300">Data Buku</Link>
            <Link href="/members" class="block hover:text-gray-300">Data Anggota</Link>
            <!-- Menu menuju daftar peminjaman, href sama dengan Route::resource('loans', ...) -->
            <Link href="/loans" class="block hover:text-gray-300">Peminjaman</Link>
        </nav>
    </aside>
</template>
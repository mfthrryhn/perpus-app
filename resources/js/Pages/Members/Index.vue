<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, computed, watch, onBeforeUnmount } from 'vue';
// Baris baru: computed, watch, onBeforeUnmount dipakai mulai Pertemuan 10
import axios from 'axios';
// Baris baru: Axios untuk mengirim permintaan AJAX

const props = defineProps({
    members: Object,
    search: String,
});

// Isi kotak pencarian; ?? '' agar tidak pernah bernilai null
const keyword = ref(props.search ?? '');

// null = belum ada pencarian, tabel menampilkan daftar bawaan
const hasilCari = ref(null);
const sedangMencari = ref(false);
const pesanError = ref('');

// timer = hitungan mundur debounce; permintaan = pembatal permintaan Axios
let timer = null;
let permintaan = null;

// Hasil pencarian jika ada, jika tidak daftar bawaan dari MemberController@index
const daftarAnggota = computed(() => hasilCari.value ?? props.members.data);

// Mengirim permintaan AJAX ke /members/search
async function ambilHasil() {
    // Batalkan permintaan lama agar jawaban basi tidak menimpa jawaban baru
    if (permintaan) {
        permintaan.abort();
    }
    permintaan = new AbortController();
    sedangMencari.value = true;
    pesanError.value = '';

    try {
        const respons = await axios.get(route('members.search'), {
            params: { q: keyword.value.trim() },
            signal: permintaan.signal,
        });
        hasilCari.value = respons.data;
        sedangMencari.value = false;
    } catch (error) {
        // Pembatalan sengaja bukan kesalahan
        if (axios.isCancel(error)) {
            return;
        }
        console.error(error); // membantu melihat penyebab di tab Console
        sedangMencari.value = false;
        pesanError.value = 'Pencarian gagal. Muat ulang halaman, lalu coba lagi.';
    }
}

// Dijalankan setiap kali isi kotak pencarian berubah
watch(keyword, (nilai) => {
    // Debounce: hentikan hitungan mundur lama
    clearTimeout(timer);

    // Kotak dikosongkan: kembali ke daftar bawaan
    if (nilai.trim() === '') {
        if (permintaan) {
            permintaan.abort();
        }
        hasilCari.value = null;
        sedangMencari.value = false;
        pesanError.value = '';
        return;
    }

    // Kirim permintaan 300 ms setelah ketikan terakhir
    timer = setTimeout(ambilHasil, 300);
});

// Dari Pertemuan 9, ditambah onSuccess agar hasil pencarian ikut diperbarui
function hapus(id) {
    if (confirm('Yakin ingin menghapus anggota ini?')) {
        router.delete(route('members.destroy', id), {
            onSuccess: () => {
                if (keyword.value.trim() !== '') {
                    ambilHasil();
                }
            },
        });
    }
}

// Saat halaman ditinggalkan, hentikan timer dan permintaan
onBeforeUnmount(() => {
    clearTimeout(timer);
    if (permintaan) {
        permintaan.abort();
    }
});
</script>

<template>
    <AuthenticatedLayout>
        <div class="p-4">
            <h1 class="text-xl font-bold">Data Anggota</h1>

            <div v-if="$page.props.flash.success" class="my-2 text-green-700">
                {{ $page.props.flash.success }}
            </div>

            <div class="my-3 flex items-center gap-3">
                <Link href="/members/create">+ Tambah Anggota</Link>

                <!-- Tidak ada lagi @keyup.enter: pencarian berjalan otomatis lewat watch -->
                <input
                    v-model="keyword"
                    type="text"
                    placeholder="Ketik nama atau NIS/NIM..."
                    class="border rounded px-2 py-1"
                >

                <span v-if="sedangMencari" class="text-gray-500">Mencari...</span>
            </div>

            <div v-if="pesanError" class="my-2 text-red-600">{{ pesanError }}</div>

            <table class="border-collapse">
                <thead>
                    <tr>
                        <th class="border px-3 py-2">Foto</th>
                        <th class="border px-3 py-2">NIS/NIM</th>
                        <th class="border px-3 py-2">Nama</th>
                        <th class="border px-3 py-2">No. HP</th>
                        <th class="border px-3 py-2">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- v-for membaca daftarAnggota, bukan members.data -->
                    <tr v-for="member in daftarAnggota" :key="member.id">
                        <td class="border px-3 py-2">
                            <img
                                v-if="member.foto"
                                :src="`/storage/${member.foto}`"
                                alt="Foto anggota"
                                class="h-16 w-16 object-cover"
                            >
                            <span v-else>-</span>
                        </td>
                        <td class="border px-3 py-2">{{ member.nis_nim }}</td>
                        <td class="border px-3 py-2">{{ member.nama }}</td>
                        <td class="border px-3 py-2">{{ member.no_hp }}</td>
                        <td class="border px-3 py-2">
                            <Link :href="`/members/${member.id}/edit`" class="mr-3">Edit</Link>
                            <button @click="hapus(member.id)">Hapus</button>
                        </td>
                    </tr>

                    <!-- Pesan berbeda: sedang mencari atau data memang kosong -->
                    <tr v-if="daftarAnggota.length === 0">
                        <td colspan="5" class="border px-3 py-2">
                            {{ keyword.trim() !== '' ? 'Tidak ada anggota yang ditemukan.' : 'Belum ada data anggota.' }}
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Paginasi hanya untuk daftar bawaan, disembunyikan saat menampilkan hasil pencarian -->
            <div v-if="hasilCari === null && members.links" class="mt-3 flex gap-3">
                <template v-for="link in members.links" :key="link.label">
                    <Link v-if="link.url" :href="link.url" v-html="link.label" />
                    <span v-else v-html="link.label" class="text-gray-400" />
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
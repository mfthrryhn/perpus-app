<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useForm } from '@inertiajs/vue3';
import { ref, watch, onBeforeUnmount } from 'vue';
// Diubah: ditambah watch untuk validasi realtime
import axios from 'axios';
// Baris baru: Axios untuk AJAX

const props = defineProps({
    member: Object,
});

const form = useForm({
    nama: props.member.nama ?? '',
    nis_nim: props.member.nis_nim ?? '',
    no_hp: props.member.no_hp ?? '',
    foto: null,
});

const fotoLama = props.member.foto ? `/storage/${props.member.foto}` : null;
const pratinjau = ref(null);
const inputFoto = ref(null);

function pilihFoto(event) {
    const berkas = event.target.files[0] ?? null;

    form.clearErrors('foto');
    form.foto = berkas;

    if (pratinjau.value) URL.revokeObjectURL(pratinjau.value);
    pratinjau.value = berkas ? URL.createObjectURL(berkas) : null;
}

// ---------- Validasi realtime NIS/NIM (Pertemuan 10) ----------
// statusNis: '' (belum diperiksa) | 'memeriksa' | 'tersedia' | 'terpakai' | 'gagal'
const statusNis = ref('');

// timerNis = hitungan mundur debounce; permintaanNis = pembatal permintaan Axios
let timerNis = null;
let permintaanNis = null;

// Bertanya ke server: apakah NIS/NIM ini sudah dipakai anggota LAIN?
async function periksaNis() {
    // Batalkan permintaan sebelumnya yang belum selesai
    if (permintaanNis) {
        permintaanNis.abort();
    }
    permintaanNis = new AbortController();
    statusNis.value = 'memeriksa';

    try {
        const respons = await axios.get(route('members.cek-nis'), {
            params: {
                nis_nim: form.nis_nim.trim(),
                // abaikan = id anggota ini sendiri, agar NIS/NIM miliknya
                // tidak dianggap "sudah dipakai"
                abaikan: props.member.id,
            },
            signal: permintaanNis.signal,
        });
        // Server membalas {"tersedia": true} atau {"tersedia": false}
        statusNis.value = respons.data.tersedia ? 'tersedia' : 'terpakai';
    } catch (error) {
        // Pembatalan sengaja bukan kesalahan
        if (axios.isCancel(error)) {
            return;
        }
        statusNis.value = 'gagal';
    }
}

// Dijalankan setiap kali isi kolom NIS/NIM berubah
watch(() => form.nis_nim, (nilai) => {
    clearTimeout(timerNis);

    // Kolom dikosongkan: hapus pesan
    if (!nilai || nilai.trim() === '') {
        if (permintaanNis) {
            permintaanNis.abort();
        }
        statusNis.value = '';
        return;
    }

    // Tunggu 500 ms setelah ketikan terakhir, baru bertanya ke server
    timerNis = setTimeout(periksaNis, 500);
});

function submit() {
    form.transform((data) => ({ ...data, _method: 'put' }))
        .post(route('members.update', props.member.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                if (pratinjau.value) URL.revokeObjectURL(pratinjau.value);
                pratinjau.value = null;
                form.foto = null;
                if (inputFoto.value) inputFoto.value.value = '';
            },
        });
}

// Saat halaman ditinggalkan: bersihkan pratinjau, timer, dan permintaan
onBeforeUnmount(() => {
    if (pratinjau.value) URL.revokeObjectURL(pratinjau.value);
    clearTimeout(timerNis);
    if (permintaanNis) {
        permintaanNis.abort();
    }
});
</script>

<template>
    <AuthenticatedLayout>
        <div class="p-4">
            <h1 class="text-xl font-bold">Edit Anggota</h1>

            <form @submit.prevent="submit" class="mt-3 space-y-3">
                <div>
                    <label class="block">Nama</label>
                    <input v-model="form.nama" type="text" required class="border rounded px-2 py-1">
                    <div v-if="form.errors.nama" class="text-red-600">{{ form.errors.nama }}</div>
                </div>

                <div>
                    <label class="block">NIS/NIM</label>
                    <input v-model="form.nis_nim" type="text" required class="border rounded px-2 py-1">

                    <!-- Pesan hasil pemeriksaan realtime; hanya satu yang tampil -->
                    <div v-if="statusNis === 'memeriksa'" class="text-gray-500">
                        Memeriksa NIS/NIM...
                    </div>
                    <div v-else-if="statusNis === 'tersedia'" class="text-green-700">
                        NIS/NIM ini tersedia.
                    </div>
                    <div v-else-if="statusNis === 'terpakai'" class="text-red-600">
                        NIS/NIM ini sudah terdaftar. Gunakan nomor lain.
                    </div>
                    <div v-else-if="statusNis === 'gagal'" class="text-yellow-700">
                        Pemeriksaan otomatis gagal. Anda tetap dapat menyimpan; server akan memeriksa ulang.
                    </div>

                    <!-- Pesan dari validasi server (unique) -->
                    <div v-if="form.errors.nis_nim" class="text-red-600">{{ form.errors.nis_nim }}</div>
                </div>

                <div>
                    <label class="block">No. HP</label>
                    <input v-model="form.no_hp" type="text" class="border rounded px-2 py-1">
                    <div v-if="form.errors.no_hp" class="text-red-600">{{ form.errors.no_hp }}</div>
                </div>

                <div>
                    <label class="block">Foto (JPG/PNG, maksimal 2 MB)</label>

                    <img
                        v-if="!pratinjau && fotoLama"
                        :src="fotoLama"
                        alt="Foto saat ini"
                        class="mb-2 h-32 w-32 object-cover"
                    >

                    <input
                        ref="inputFoto"
                        type="file"
                        accept="image/png, image/jpeg"
                        @change="pilihFoto"
                    >
                    <div v-if="form.errors.foto" class="text-red-600">{{ form.errors.foto }}</div>

                    <img
                        v-if="pratinjau"
                        :src="pratinjau"
                        alt="Pratinjau foto baru"
                        class="mt-2 h-32 w-32 object-cover"
                    >
                </div>

                <!-- Diubah: nonaktif juga jika NIS/NIM terdeteksi sudah terdaftar -->
                <button
                    type="submit"
                    :disabled="form.processing || statusNis === 'terpakai'"
                    class="border rounded px-3 py-1 disabled:opacity-50"
                >
                    {{ form.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                </button>
            </form>
        </div>
    </AuthenticatedLayout>
</template>
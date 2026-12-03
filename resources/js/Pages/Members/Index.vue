<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    members: Object,
    search: String,
});

const cari = ref(props.search ?? '');

function cariData() {
    router.get(route('members.index'), { search: cari.value }, {
        preserveState: true,
        replace: true,
    });
}

function hapus(member) {
    if (confirm(`Hapus anggota ${member.nama}?`)) {
        router.delete(route('members.destroy', member.id));
    }
}
</script>

<template>
    <AuthenticatedLayout>
        <div class="p-4">
            <div class="flex justify-between items-center">
                <h1 class="text-xl font-bold">Data Anggota</h1>
                <Link :href="route('members.create')" class="border rounded px-3 py-1">Tambah</Link>
            </div>

            <form @submit.prevent="cariData" class="mt-3 flex gap-2">
                <input v-model="cari" type="text" placeholder="Cari nama atau NIS/NIM" class="border rounded px-2 py-1">
                <button type="submit" class="border rounded px-3 py-1">Cari</button>
            </form>

            <table class="mt-4 w-full border-collapse">
                <thead>
                    <tr class="text-left border-b">
                        <th class="p-2">Foto</th>
                        <th class="p-2">Nama</th>
                        <th class="p-2">NIS/NIM</th>
                        <th class="p-2">No. HP</th>
                        <th class="p-2">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="member in members.data" :key="member.id" class="border-b">
                        <td class="p-2">
                            <img
                                v-if="member.foto"
                                :src="`/storage/${member.foto}`"
                                :alt="`Foto ${member.nama}`"
                                class="h-16 w-16 object-cover"
                            >
                            <span v-else class="text-gray-500">Tidak ada</span>
                        </td>
                        <td class="p-2">{{ member.nama }}</td>
                        <td class="p-2">{{ member.nis_nim }}</td>
                        <td class="p-2">{{ member.no_hp }}</td>
                        <td class="p-2 flex gap-2">
                            <Link :href="route('members.edit', member.id)" class="border rounded px-2 py-1">Edit</Link>
                            <button type="button" @click="hapus(member)" class="border rounded px-2 py-1 text-red-600">Hapus</button>
                        </td>
                    </tr>
                    <tr v-if="members.data.length === 0">
                        <td colspan="5" class="p-2 text-center text-gray-500">Belum ada data.</td>
                    </tr>
                </tbody>
            </table>

            <div class="mt-4 flex gap-1">
                <template v-for="link in members.links" :key="link.label">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        v-html="link.label"
                        class="border rounded px-2 py-1"
                        :class="{ 'font-bold bg-gray-200': link.active }"
                    />
                    <span v-else v-html="link.label" class="px-2 py-1 text-gray-400"></span>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
<template>
    <AdminLayout>
        <Head :title="`Denah ${ruangan.nama}`" />

        <div class="max-w-4xl mx-auto px-4 py-6 space-y-4">
            <div class="no-print flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <Link :href="route('admin.smart-education.ujian.index')"
                        class="text-xs text-gray-400 hover:text-gray-600">← Kembali ke Ujian Sekolah</Link>
                    <h1 class="text-xl font-bold text-gray-800 mt-1">Denah {{ ruangan.nama }}</h1>
                    <p class="text-sm text-gray-500">
                        {{ ruangan.ujian }} · {{ peserta.length }} dari {{ ruangan.kapasitas }} kursi terisi
                        <span v-if="ruangan.lokasi"> · {{ ruangan.lokasi }}</span>
                    </p>
                </div>
                <button @click="cetak"
                    class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shrink-0">
                    Cetak Denah
                </button>
            </div>

            <!-- ══ Lembar yang dicetak ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 p-6 lembar">
                <div class="text-center mb-5">
                    <p class="text-sm text-gray-500">{{ ruangan.ujian }}</p>
                    <h2 class="text-2xl font-bold text-gray-900">{{ ruangan.nama }}</h2>
                    <p v-if="ruangan.lokasi" class="text-sm text-gray-500">{{ ruangan.lokasi }}</p>
                </div>

                <!-- Jadwal sesi di ruang ini -->
                <div v-if="sesi.length" class="mb-5 rounded-xl border border-gray-200 overflow-hidden">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-xs text-gray-500">
                            <tr>
                                <th class="text-left px-3 py-1.5 font-semibold">Tanggal</th>
                                <th class="text-left px-3 py-1.5 font-semibold">Jam</th>
                                <th class="text-left px-3 py-1.5 font-semibold">Mata Ujian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr v-for="(s, i) in sesi" :key="i">
                                <td class="px-3 py-1.5">{{ s.tanggal }}</td>
                                <td class="px-3 py-1.5">{{ s.jam }}</td>
                                <td class="px-3 py-1.5">{{ s.mapel }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Kursi: dua kolom supaya muat satu halaman -->
                <div v-if="peserta.length" class="grid grid-cols-2 gap-x-6 gap-y-0">
                    <div v-for="p in peserta" :key="p.kursi"
                        class="flex items-baseline gap-2 py-1.5 border-b border-gray-100">
                        <span class="w-7 shrink-0 text-right font-mono text-sm font-bold text-gray-500">{{ p.kursi }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-900 truncate">{{ p.nama }}</span>
                            <span class="block text-[11px] text-gray-400">{{ p.kelas }} · {{ p.nisn || '—' }}</span>
                        </span>
                    </div>
                </div>

                <p v-else class="py-10 text-center text-sm text-gray-400">
                    Belum ada santri ditempatkan di ruang ini. Jalankan Sebar Peserta terlebih dahulu.
                </p>

                <p class="mt-6 text-[11px] text-gray-400 text-center">
                    Tempelkan di pintu ruang. Santri duduk sesuai nomor kursi dan tidak berpindah selama ujian.
                </p>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { Head, Link } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'

defineProps({
    ruangan: { type: Object, required: true },
    peserta: { type: Array, default: () => [] },
    sesi:    { type: Array, default: () => [] },
})

const cetak = () => window.print()
</script>

<style scoped>
@media print {
    .no-print { display: none !important; }
    /* Kartu kehilangan bingkai dan bayangan di atas kertas — keduanya hanya
       menghabiskan tinta dan tidak menambah apa pun pada lembar tempel. */
    .lembar {
        border: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
    }
}
</style>

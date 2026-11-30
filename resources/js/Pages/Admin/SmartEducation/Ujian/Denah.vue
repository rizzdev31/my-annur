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
                <div class="flex items-center gap-2 shrink-0">
                    <button @click="ubah = !ubah"
                        :class="['px-4 py-2.5 rounded-xl text-sm font-semibold border transition-colors',
                            ubah ? 'bg-amber-50 border-amber-300 text-amber-800'
                                 : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50']">
                        {{ ubah ? 'Selesai Edit' : 'Edit Tempat Duduk' }}
                    </button>
                    <button @click="cetak"
                        class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">
                        Cetak Denah
                    </button>
                </div>
            </div>

            <!-- Mode edit: baris kursi tumbuh menjadi baris kerja. Sengaja
                 dimatikan secara bawaan — layar ini paling sering dibuka untuk
                 DICETAK, dan tombol pindah/keluarkan di sebelah tiap nama
                 mengundang klik yang tidak disengaja. -->
            <div v-if="ubah" class="no-print rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-900 leading-relaxed">
                <b>Mode edit.</b> Pindahkan santri ke ruang lain, atau keluarkan yang batal ikut.
                Nomor kursi kedua ruang langsung dirapatkan dari 1, jadi denahnya tidak pernah berlubang —
                <b>cetak ulang</b> setelah selesai.
                <span v-if="!ruangLain.length" class="block mt-1">
                    Paket ini baru punya satu ruang, jadi belum ada tujuan pindah.
                </span>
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
                <div v-if="peserta.length" :class="ubah ? 'grid grid-cols-1 gap-y-0' : 'grid grid-cols-2 gap-x-6 gap-y-0'">
                    <div v-for="p in peserta" :key="p.id"
                        class="flex items-center gap-2 py-1.5 border-b border-gray-100">
                        <span class="w-7 shrink-0 text-right font-mono text-sm font-bold text-gray-500">{{ p.kursi }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-900 truncate">{{ p.nama }}</span>
                            <span class="block text-[11px] text-gray-400">{{ p.kelas }} · {{ p.nisn || '—' }}</span>
                        </span>

                        <span v-if="ubah" class="no-print flex items-center gap-1.5 shrink-0">
                            <select :value="''" @change="pindah(p, $event)" :disabled="!ruangLain.length || sibuk"
                                class="px-2 py-1.5 rounded-lg border border-gray-200 text-xs bg-white
                                       disabled:bg-gray-50 disabled:text-gray-300">
                                <option value="">Pindah ke…</option>
                                <option v-for="r in ruangLain" :key="r.id" :value="r.id" :disabled="!r.sisa">
                                    {{ r.label }}
                                </option>
                            </select>
                            <button @click="keluarkan(p)" :disabled="sibuk" title="Keluarkan dari ruang ini"
                                class="px-2 py-1.5 rounded-lg text-xs font-semibold text-gray-400
                                       hover:text-red-600 hover:bg-red-50 disabled:opacity-40">
                                Keluarkan
                            </button>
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
import { ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

defineProps({
    ruangan:   { type: Object, required: true },
    peserta:   { type: Array, default: () => [] },
    sesi:      { type: Array, default: () => [] },
    ruangLain: { type: Array, default: () => [] },
})

const cetak = () => window.print()

const ubah  = ref(false)
const sibuk = ref(false)

function pindah(p, ev) {
    const id = Number(ev.target.value)
    // Pilihan dikembalikan ke "Pindah ke…" apa pun hasilnya: setelah
    // halaman dimuat ulang baris ini sudah bukan milik ruang ini lagi,
    // dan select yang menyangkut nama ruang lama hanya membingungkan.
    ev.target.value = ''
    if (!id) return

    sibuk.value = true
    router.post(route('admin.smart-education.ujian.peserta.pindah', p.id),
        { ujian_ruangan_id: id },
        { preserveScroll: true, onFinish: () => { sibuk.value = false } })
}

async function keluarkan(p) {
    if (!(await confirm({
        title: `Keluarkan ${p.nama} dari ruang ini?`,
        message: 'Ia kehilangan kursinya dan tidak akan muncul di daftar hadir ruang ini. '
               + 'Namanya tetap ada di layar Sebar Peserta dan bisa dimasukkan lagi.',
        variant: 'danger', confirmLabel: 'Ya, keluarkan',
    }))) return

    sibuk.value = true
    router.delete(route('admin.smart-education.ujian.peserta.keluarkan', p.id),
        { preserveScroll: true, onFinish: () => { sibuk.value = false } })
}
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

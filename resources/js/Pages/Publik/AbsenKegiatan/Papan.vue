<template>
    <div class="min-h-screen bg-slate-50 pb-10">
        <Head title="Absen Kegiatan Santri" />

        <!-- Kepala: petugas wajib tahu ia sedang memegang lingkup yang mana.
             HP asrama berpindah tangan; salah lingkup berarti salah 88 nama. -->
        <header class="bg-white border-b border-slate-200 px-4 py-3 sticky top-0 z-10">
            <div class="flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-slate-800 truncate">{{ petugas.nama }}</p>
                    <p class="text-xs text-slate-400">{{ tanggalLabel }}</p>
                </div>
                <span :class="['text-[11px] px-2 py-1 rounded-lg font-semibold shrink-0', warnaLingkup]">
                    {{ petugas.label }}
                </span>
            </div>
        </header>

        <div class="px-4 pt-4 space-y-3">
            <div v-if="pesan" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
                {{ pesan }}
            </div>

            <!-- Daftar kosong harus punya sebab yang terbaca, bukan menyangka
                 aplikasinya rusak -->
            <div v-if="libur" class="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <b>{{ libur.nama }}</b> — hari ini santri pulang, tidak ada absen kegiatan.
            </div>

            <div v-for="s in sesi" :key="s.jadwal_id"
                class="bg-white rounded-2xl border border-slate-200 p-4">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <p class="font-semibold text-slate-800">{{ s.kegiatan }}</p>
                        <p class="text-xs text-slate-400">
                            {{ s.jam_mulai }}–{{ s.jam_selesai }}<span v-if="s.tempat"> · {{ s.tempat }}</span>
                        </p>
                    </div>
                    <span :class="['text-[11px] px-2 py-1 rounded-lg font-semibold shrink-0', warnaStatus[s.status]]">
                        {{ labelStatus[s.status] }}
                    </span>
                </div>

                <!-- Kemajuan: angka yang menempel, supaya "sudah selesai belum"
                     tidak pernah jadi tebakan -->
                <div v-if="s.sesi_id" class="mt-3">
                    <div class="flex items-center justify-between text-xs text-slate-500 mb-1">
                        <span>Ditandai {{ s.ditandai }} / {{ s.jumlah_peserta }}</span>
                        <span v-if="s.belum" class="text-amber-600 font-semibold">{{ s.belum }} belum</span>
                    </div>
                    <div class="h-1.5 rounded-full bg-slate-100 overflow-hidden">
                        <div class="h-full bg-indigo-500 transition-all"
                            :style="{ width: persen(s) + '%' }"></div>
                    </div>
                </div>

                <p v-else class="mt-2 text-xs text-slate-400">{{ s.jumlah_peserta }} santri peserta</p>

                <p v-if="s.status === 'ditiadakan' && s.alasan_ditiadakan" class="mt-2 text-xs text-slate-500 italic">
                    {{ s.alasan_ditiadakan }}
                </p>
                <p v-if="s.tidak_lengkap" class="mt-2 text-xs text-amber-700">
                    Ditutup dengan {{ s.belum }} peserta belum ditandai.
                </p>

                <!-- Tombol -->
                <div class="mt-3">
                    <button v-if="s.status === 'berjalan'" @click="masuk(s.sesi_id)"
                        class="w-full py-2.5 rounded-xl bg-indigo-600 active:bg-indigo-700 text-white text-sm font-semibold">
                        Lanjutkan mengabsen
                    </button>

                    <button v-else-if="s.boleh_dibuka" :disabled="sibuk === s.jadwal_id" @click="buka(s)"
                        class="w-full py-2.5 rounded-xl bg-emerald-600 active:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold">
                        {{ sibuk === s.jadwal_id ? 'Membuka…' : 'Buka sesi & mulai absen' }}
                    </button>

                    <button v-else-if="s.sesi_id" @click="masuk(s.sesi_id)"
                        class="w-full py-2.5 rounded-xl border border-slate-200 text-slate-600 text-sm font-semibold">
                        Lihat hasilnya
                    </button>

                    <p v-else-if="s.fase === 'belum_waktunya'" class="text-center text-xs text-slate-400 py-2">
                        Dapat dibuka mulai {{ s.buka_dari }}
                    </p>
                    <p v-else class="text-center text-xs text-slate-400 py-2">
                        Batas waktunya ({{ s.tutup_sampai }}) sudah lewat — hubungi admin bila perlu dicatat.
                    </p>
                </div>
            </div>

            <p v-if="!sesi.length && !libur" class="text-center text-sm text-slate-400 py-10">
                Tidak ada kegiatan terjadwal untuk lingkup Anda hari ini.
            </p>

            <button @click="muatUlang" class="w-full py-2 text-xs text-slate-400">Muat ulang</button>
        </div>

        <ConfirmHost />
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ConfirmHost from '@/Components/ConfirmHost.vue'

const props = defineProps({
    petugas: { type: Object, required: true },
    tanggal: { type: String, required: true },
    tanggalLabel: { type: String, default: '' },
    sesi: { type: Array, default: () => [] },
    libur: { type: Object, default: null },
})

const sibuk = ref(null)
const pesan = ref('')

const labelStatus = {
    terjadwal: 'Belum dibuka', berjalan: 'Berjalan', selesai: 'Selesai',
    tidak_terlaksana: 'Tidak terlaksana', ditiadakan: 'Ditiadakan',
}
const warnaStatus = {
    terjadwal: 'bg-slate-100 text-slate-500',
    berjalan: 'bg-indigo-100 text-indigo-700',
    selesai: 'bg-emerald-100 text-emerald-700',
    tidak_terlaksana: 'bg-red-100 text-red-700',
    ditiadakan: 'bg-amber-100 text-amber-800',
}
const warnaLingkup = computed(() => ({
    putra: 'bg-blue-100 text-blue-700', putri: 'bg-pink-100 text-pink-700',
}[props.petugas.lingkup] ?? 'bg-amber-100 text-amber-800'))

const persen = (s) => s.jumlah_peserta ? Math.round(s.ditandai / s.jumlah_peserta * 100) : 0
const masuk = (id) => router.visit(route('absen-kegiatan.form', id))
const muatUlang = () => router.reload()

async function buka(s) {
    pesan.value = ''
    sibuk.value = s.jadwal_id
    try {
        const { data } = await window.axios.post(route('absen-kegiatan.buka'), { jadwal_id: s.jadwal_id })
        masuk(data.sesi_id)
    } catch (e) {
        pesan.value = e?.response?.data?.message ?? 'Gagal membuka sesi. Coba lagi.'
    } finally {
        sibuk.value = null
    }
}
</script>

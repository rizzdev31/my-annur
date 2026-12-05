<script setup>
import { ref, computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import api from '../api'
import PageHeader from '../components/PageHeader.vue'

const tanggal = ref('')
const jadwal = ref([])
const inval = ref([])   // kelas tahfidz yang Anda gantikan hari ini
const loading = ref(true)
const error = ref('')

async function load() {
    loading.value = true; error.value = ''
    try {
        const res = await api.get('/education/tahfidz/jadwal-hari-ini')
        const d = res.data.data ?? res.data
        tanggal.value = d.tanggal
        jadwal.value = d.jadwal ?? []
        inval.value = d.inval ?? []
    } catch (e) {
        error.value = e.response?.data?.message || 'Gagal memuat kelas tahfidz.'
    } finally { loading.value = false }
}
onMounted(load)

// Satu kelas bisa punya BEBERAPA sesi dalam sehari (mis. 05:00 dan 18:00 di
// kelas yang sama). Status kartu wajib diambil dari sesi yang relevan SEKARANG,
// bukan di-OR-kan dari semua sesi hari ini: dulu satu sesi pagi yang dialihkan
// ke inval membuat kartunya tertulis "Diinval" sampai malam, padahal sesi
// malamnya tetap diajar guru itu sendiri — dan tautannya pun membuka sesi pagi
// yang sudah berlalu, sehingga sesi malam tak terjangkau dari halaman ini.
const tuntas = (j) => !!(j.sudah_absen || j.diinval_oleh || j.libur_kegiatan)
const jamLabel = (j) => `${(j.jam_mulai || '').slice(0, 5)}–${(j.jam_selesai || '').slice(0, 5)}`

const groups = computed(() => {
    const byKelas = new Map()
    for (const j of jadwal.value) {
        const key = j.kelas_id ?? `x${j.jadwal_id}`
        if (!byKelas.has(key)) byKelas.set(key, [])
        byKelas.get(key).push(j)
    }
    const out = []
    for (const list of byKelas.values()) {
        const today = list.filter((j) => j.is_today)
        // Urutan pilih: sesi berjalan yang belum tuntas → sesi berjalan →
        // sesi berikutnya yang belum tuntas → sesi lewat yang belum tuntas →
        // sesi terakhir hari ini.
        const chosen =
            today.find((j) => j.dalam_jam && !tuntas(j)) ||
            today.find((j) => j.dalam_jam) ||
            today.find((j) => !j.lewat && !tuntas(j)) ||
            today.find((j) => !tuntas(j)) ||
            today[today.length - 1] || list[0]
        out.push({
            kelasId: chosen.kelas_id ?? chosen.jadwal_id,
            jadwalId: chosen.jadwal_id,
            kelas: list[0].kelas,
            mapel: chosen.mata_pelajaran,
            jumlahSantri: list[0].jumlah_santri,
            totalSesi: list.length,
            adaHariIni: today.length > 0,
            sesiHariIni: today.length,
            jamSesi: chosen.is_today ? jamLabel(chosen) : null,
            // Semua status di bawah milik SESI TERPILIH, bukan gabungan sehari.
            sudahAbsenHariIni: !!(chosen.is_today && chosen.sudah_absen),
            diinvalOleh: chosen.is_today ? (chosen.diinval_oleh ?? null) : null,
            liburKegiatan: !!(chosen.is_today && chosen.libur_kegiatan),
            namaKegiatan: chosen.nama_kegiatan ?? null,
            wajibAbsen: !!(chosen.is_today && chosen.wajib_absen),
            dalamJam: !!chosen.dalam_jam,
            // Sesi LAIN hari ini yang dialihkan ke inval — ditulis terpisah supaya
            // tetap terlihat tanpa mengubah status sesi yang sedang relevan.
            invalLain: today
                .filter((j) => j.diinval_oleh && j.jadwal_id !== chosen.jadwal_id)
                .map((j) => `${(j.jam_mulai || '').slice(0, 5)} → ${j.diinval_oleh}`),
        })
    }
    // yang ada hari ini di atas
    return out.sort((a, b) => (a.adaHariIni === b.adaHariIni ? 0 : a.adaHariIni ? -1 : 1))
})
</script>

<template>
    <div>
        <PageHeader title="Kelas Tahfidz" />

        <div v-if="loading" class="pt-10 flex justify-center">
            <div class="w-8 h-8 border-2 border-[#0C78FF] border-t-transparent rounded-full animate-spin"></div>
        </div>
        <div v-else-if="error" class="pt-8 text-center">
            <p class="text-sm text-gray-500">{{ error }}</p>
            <button @click="load" class="mt-3 px-4 py-2 rounded-xl bg-[#0C78FF] text-white text-sm font-semibold">Coba lagi</button>
        </div>

        <template v-else>
            <p class="text-xs text-gray-400 mb-1">{{ tanggal }}</p>
            <p class="text-[11px] text-gray-400 mb-3">Setoran/jurnal bisa kapan saja · absen saat jam mengajar.</p>

            <!-- Kelas yang Anda INVAL hari ini -->
            <template v-if="inval.length">
                <h2 class="text-sm font-bold text-gray-800 mb-2">Kelas Inval Hari Ini</h2>
                <ul class="space-y-2 mb-5">
                    <RouterLink v-for="k in inval" :key="k.absensi_mengajar_id" :to="{ name: 'tahfidz-roster', params: { jadwalId: k.jadwal_id } }"
                        class="block rounded-2xl bg-sky-50 border border-sky-100 p-3.5">
                        <p class="text-sm font-bold text-gray-800">{{ k.kelas }} <span class="font-normal text-gray-500">· {{ k.jam }}</span></p>
                        <p class="text-[11px] text-sky-700">Gantikan {{ k.guru_asli }}</p>
                        <span v-if="k.status === 'tidak_terlaksana'" class="inline-block mt-1.5 text-[10px] font-bold text-red-600 bg-red-50 px-2 py-0.5 rounded-full">✕ Tidak terlaksana</span>
                        <span v-else-if="k.sudah_diisi" class="inline-block mt-1.5 text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full">✓ Sudah diabsen</span>
                        <span v-else-if="k.dalam_jam" class="inline-block mt-1.5 text-[10px] font-bold text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full">Berlangsung — isi sekarang</span>
                        <span v-else class="inline-block mt-1.5 text-[10px] font-bold text-gray-500 bg-white px-2 py-0.5 rounded-full">Hanya bisa diisi saat jam kelas</span>
                    </RouterLink>
                </ul>
            </template>

            <div v-if="!groups.length && !inval.length" class="pt-16 text-center text-sm text-gray-400">Anda belum memegang kelas tahfidz.</div>

            <ul v-else class="space-y-3">
                <RouterLink v-for="g in groups" :key="g.kelasId" :to="{ name: 'tahfidz-roster', params: { jadwalId: g.jadwalId } }"
                    class="block rounded-2xl bg-white border border-gray-100 p-4 active:scale-[0.99] transition"
                    :class="g.adaHariIni ? '' : 'opacity-80'">
                    <div class="flex items-start gap-3">
                        <div class="w-11 h-11 rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 grid place-items-center shrink-0">
                            <svg class="w-6 h-6 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-bold text-gray-800 truncate">{{ g.kelas }}</p>
                            <p class="text-[11px] text-gray-400">{{ g.mapel }} · {{ g.jumlahSantri }} santri · {{ g.totalSesi }} sesi/minggu</p>
                            <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                <!-- Jam sesi yang statusnya sedang ditampilkan — wajib ada
                                     bila kelas ini punya >1 sesi hari ini, supaya jelas
                                     lencana di sebelahnya milik sesi yang mana. -->
                                <span v-if="g.adaHariIni && g.sesiHariIni > 1"
                                    class="text-[10px] font-bold text-gray-600 bg-gray-100 px-2 py-0.5 rounded-full">{{ g.jamSesi }}</span>
                                <span v-if="!g.adaHariIni" class="text-[10px] font-bold text-gray-400 bg-gray-100 px-2 py-0.5 rounded-full">Tak ada sesi hari ini</span>
                                <span v-else-if="g.liburKegiatan" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full">📚 Libur kegiatan{{ g.namaKegiatan ? ': ' + g.namaKegiatan : '' }}</span>
                                <span v-else-if="g.diinvalOleh" class="text-[10px] font-bold text-sky-700 bg-sky-50 px-2 py-0.5 rounded-full">Diinval {{ g.diinvalOleh }}</span>
                                <span v-else-if="g.sudahAbsenHariIni" class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full">✓ Sudah absen</span>
                                <span v-else-if="g.wajibAbsen" class="text-[10px] font-bold text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full">Perlu absen</span>
                                <span v-else-if="g.dalamJam" class="text-[10px] font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-full">Berlangsung</span>
                                <span v-else class="text-[10px] font-bold text-blue-600 bg-blue-50 px-2 py-0.5 rounded-full">Ada sesi hari ini</span>
                            </div>
                            <p v-if="g.invalLain.length" class="text-[10px] text-sky-700 mt-1 leading-snug">
                                Sesi lain hari ini diinval: {{ g.invalLain.join(', ') }}
                            </p>
                        </div>
                        <svg class="w-5 h-5 text-gray-300 mt-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </div>
                </RouterLink>
            </ul>
        </template>
    </div>
</template>

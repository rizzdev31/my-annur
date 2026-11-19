<template>
    <AdminLayout>
        <Head :title="agenda.judul" />

        <div class="max-w-6xl mx-auto px-4 py-6 space-y-5">
            <!-- ══ Kepala ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 p-5">
                <div class="flex items-start justify-between gap-4 flex-wrap">
                    <div class="min-w-0">
                        <Link :href="route('admin.agenda.index')" class="text-xs text-gray-400 hover:text-gray-600">← Semua agenda</Link>
                        <div class="flex items-center gap-2 flex-wrap mt-1 mb-1">
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                :class="agenda.jenis === 'penjengukan' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-indigo-50 text-indigo-700'">
                                {{ agenda.jenis === 'penjengukan' ? 'PENJENGUKAN' : 'UNDANGAN' }}
                            </span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="warnaStatus">
                                {{ labelStatus }}
                            </span>
                        </div>
                        <h1 class="text-xl font-bold text-gray-800">{{ agenda.judul }}</h1>
                        <p class="text-sm text-gray-500 mt-0.5">
                            {{ agenda.tanggal_teks }}
                            <span v-if="agenda.jam_mulai"> · {{ agenda.jam_mulai }}<span v-if="agenda.jam_selesai">–{{ agenda.jam_selesai }}</span></span>
                            <span v-if="agenda.lokasi"> · {{ agenda.lokasi }}</span>
                        </p>
                        <p v-if="agenda.jenis === 'penjengukan' && agenda.batas_kembali" class="text-sm text-amber-700 mt-1">
                            Batas kembali <b>{{ agenda.batas_kembali }}</b> — pengembalian setelah jam ini dicatat terlambat.
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <button v-if="agenda.status === 'draf'" @click="terbitkan" :disabled="sibuk"
                            class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-60">
                            Terbitkan &amp; Undang Wali
                        </button>
                        <button v-else-if="agenda.status === 'terbit'" @click="terbitkan" :disabled="sibuk"
                            class="px-3 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-sm font-semibold text-gray-700">
                            Segarkan Peserta
                        </button>
                        <button v-if="agenda.status === 'terbit'" @click="tutup" :disabled="sibuk"
                            class="px-4 py-2.5 rounded-xl bg-slate-700 hover:bg-slate-800 text-white text-sm font-semibold disabled:opacity-60">
                            Tutup Agenda
                        </button>
                        <button v-if="agenda.status === 'selesai'" @click="bukaLagi" :disabled="sibuk"
                            class="px-4 py-2.5 rounded-xl bg-gray-100 hover:bg-gray-200 text-sm font-semibold text-gray-700">
                            Buka Kembali
                        </button>
                    </div>
                </div>

                <!-- ══ Rekap ══ -->
                <div v-if="agenda.status !== 'draf'" class="grid grid-cols-2 sm:grid-cols-5 gap-2 mt-4 pt-4 border-t border-gray-100">
                    <div v-for="k in kartuRekap" :key="k.label" class="rounded-xl px-3 py-2.5" :class="k.kelas">
                        <p class="text-lg font-bold leading-none">{{ k.nilai }}</p>
                        <p class="text-[11px] mt-1 opacity-80">{{ k.label }}</p>
                    </div>
                </div>
                <p v-else class="text-sm text-gray-500 mt-4 pt-4 border-t border-gray-100">
                    Masih draf — <b>{{ agenda.jumlah_sasaran }}</b> wali akan diundang saat diterbitkan.
                    QR baru muncul di akun wali setelah agenda terbit.
                </p>
            </div>

            <!-- ══ Pemindai ══ -->
            <div v-if="agenda.status === 'terbit'" class="bg-white rounded-2xl border border-gray-200 p-5 space-y-4">
                <div>
                    <h2 class="font-bold text-gray-800">Pindai Kehadiran</h2>
                    <p class="text-sm text-gray-500">
                        <template v-if="agenda.jenis === 'penjengukan'">
                            Pindai <b>sekali saat menjemput</b> dan <b>sekali lagi saat mengembalikan</b>.
                        </template>
                        <template v-else>Pindai QR di akun wali saat tiba.</template>
                        Bisa juga ketik NISN santri bila HP wali bermasalah.
                    </p>
                </div>

                <!-- Hasil: besar dan jelas, dibaca sambil berdiri di meja. -->
                <div v-if="hasil" class="rounded-xl px-4 py-3 border" :class="warnaHasil">
                    <p class="font-bold">{{ hasil.peserta?.santri || 'Tidak dikenali' }}</p>
                    <p class="text-sm mt-0.5">{{ hasil.pesan }}</p>
                </div>

                <div class="grid md:grid-cols-2 gap-4">
                    <!-- Kamera -->
                    <div>
                        <div class="relative rounded-xl overflow-hidden bg-gray-900 aspect-[4/3]">
                            <video ref="videoEl" class="absolute inset-0 w-full h-full object-cover" playsinline muted></video>
                            <canvas ref="canvasEl" class="hidden"></canvas>
                            <div v-if="!kameraAktif" class="absolute inset-0 grid place-items-center text-center px-4">
                                <div>
                                    <p class="text-gray-300 text-sm mb-3">Kamera belum aktif</p>
                                    <button v-if="bisaKamera" @click="mulaiKamera"
                                        class="px-4 py-2 rounded-lg bg-white/90 text-sm font-semibold text-gray-800">
                                        Nyalakan Kamera
                                    </button>
                                    <p v-else class="text-xs text-gray-400">
                                        Peramban ini tidak mendukung kamera. Gunakan isian manual di samping.
                                    </p>
                                </div>
                            </div>
                        </div>
                        <button v-if="kameraAktif" @click="hentikanKamera"
                            class="mt-2 text-xs font-semibold text-gray-500 hover:text-gray-700">Matikan kamera</button>
                    </div>

                    <!-- Manual -->
                    <div class="space-y-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Kode QR atau NISN</label>
                            <input v-model="kode" @keyup.enter="kirim" type="text" placeholder="AGD:… atau NISN"
                                class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm" />
                        </div>

                        <!-- Hanya relevan saat menjemput; disembunyikan agar meja
                             pemindaian tidak penuh isian yang tidak dipakai. -->
                        <template v-if="agenda.jenis === 'penjengukan'">
                            <div class="grid grid-cols-2 gap-2">
                                <input v-model="penjemputNama" type="text" placeholder="Nama penjemput"
                                    class="px-3 py-2 rounded-lg border border-gray-200 text-sm" />
                                <input v-model="penjemputHubungan" type="text" placeholder="Hubungan (Ayah/Ibu…)"
                                    class="px-3 py-2 rounded-lg border border-gray-200 text-sm" />
                            </div>
                        </template>

                        <button @click="kirim" :disabled="sibuk || !kode.trim()"
                            class="w-full px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-50">
                            {{ sibuk ? 'Memproses…' : 'Catat Kehadiran' }}
                        </button>

                        <div v-if="riwayat.length" class="pt-2 border-t border-gray-100">
                            <p class="text-xs font-semibold text-gray-500 mb-1.5">Pemindaian sesi ini</p>
                            <ul class="space-y-1 max-h-32 overflow-y-auto">
                                <li v-for="(r, i) in riwayat" :key="i" class="text-xs flex items-center gap-2">
                                    <span :class="r.ok ? 'text-emerald-600' : 'text-red-500'">{{ r.ok ? '✓' : '✕' }}</span>
                                    <span class="truncate">{{ r.nama }} — {{ r.pesan }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ══ Peserta ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between gap-3 flex-wrap">
                    <h2 class="font-bold text-gray-800">Peserta ({{ peserta.length }})</h2>
                    <input v-model="cari" type="search" placeholder="Cari nama / NISN…"
                        class="px-3 py-1.5 rounded-lg border border-gray-200 text-sm" />
                </div>

                <div v-if="pesertaTampil.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-500 text-xs">
                            <tr>
                                <th class="text-left px-5 py-2 font-semibold">Santri</th>
                                <th class="text-left px-3 py-2 font-semibold">Status</th>
                                <th v-if="agenda.jenis === 'penjengukan'" class="text-left px-3 py-2 font-semibold">Jemput</th>
                                <th v-if="agenda.jenis === 'penjengukan'" class="text-left px-3 py-2 font-semibold">Kembali</th>
                                <th v-else class="text-left px-3 py-2 font-semibold">Hadir</th>
                                <th class="text-left px-3 py-2 font-semibold">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr v-for="p in pesertaTampil" :key="p.id" class="hover:bg-gray-50">
                                <td class="px-5 py-2.5">
                                    <p class="font-medium text-gray-800">{{ p.santri }}</p>
                                    <p class="text-[11px] text-gray-400">{{ p.nisn || '—' }}</p>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="warnaPeserta(p.status)">
                                        {{ labelPeserta(p.status) }}
                                    </span>
                                </td>
                                <td v-if="agenda.jenis === 'penjengukan'" class="px-3 py-2.5 text-gray-600">{{ p.jemput || '—' }}</td>
                                <td v-if="agenda.jenis === 'penjengukan'" class="px-3 py-2.5">
                                    <span :class="p.terlambat > 0 ? 'text-red-600 font-semibold' : 'text-gray-600'">
                                        {{ p.kembali || '—' }}
                                    </span>
                                </td>
                                <td v-else class="px-3 py-2.5 text-gray-600">{{ p.hadir || '—' }}</td>
                                <td class="px-3 py-2.5 text-xs text-gray-500">
                                    <span v-if="p.telat_teks" class="text-red-600 font-semibold">Terlambat {{ p.telat_teks }}</span>
                                    <span v-else-if="p.penjemput">{{ p.penjemput }}<span v-if="p.hubungan"> ({{ p.hubungan }})</span></span>
                                    <span v-else>{{ p.catatan || '—' }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="px-5 py-10 text-center text-sm text-gray-400">
                    {{ peserta.length ? 'Tidak ada yang cocok dengan pencarian.' : 'Belum ada peserta — terbitkan agenda terlebih dahulu.' }}
                </p>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { ref, computed, onBeforeUnmount } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import axios from 'axios'

const props = defineProps({
    agenda:  { type: Object, required: true },
    peserta: { type: Array, default: () => [] },
    rekap:   { type: Object, default: () => ({}) },
})

const sibuk = ref(false)
const kode = ref('')
const penjemputNama = ref('')
const penjemputHubungan = ref('')
const hasil = ref(null)
const riwayat = ref([])
const cari = ref('')

// ── Kamera ───────────────────────────────────────────────────────────────
// BarcodeDetector bila tersedia (Android/Chrome), jsQR sebagai cadangan
// (iOS/Firefox) — dimuat lazy supaya halaman tidak menanggung bebannya
// kalau kameranya tidak pernah dinyalakan.
const bisaKamera = typeof navigator !== 'undefined' && !!navigator.mediaDevices?.getUserMedia
const videoEl = ref(null)
const canvasEl = ref(null)
const kameraAktif = ref(false)
let aliran = null
let pewaktu = null
let detektor = null
let jsQR = null
let kodeTerakhir = ''
let waktuTerakhir = 0

async function mulaiKamera() {
    try {
        aliran = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: 'environment' }, audio: false,
        })
        videoEl.value.srcObject = aliran
        await videoEl.value.play()
        kameraAktif.value = true

        if ('BarcodeDetector' in window) {
            detektor = new window.BarcodeDetector({ formats: ['qr_code'] })
        } else {
            jsQR = (await import('jsqr')).default
        }
        pewaktu = setInterval(baca, 400)
    } catch (e) {
        hasil.value = { ok: false, pesan: 'Kamera tidak bisa dibuka: ' + (e?.message || 'izin ditolak'), peserta: null }
    }
}

function hentikanKamera() {
    if (pewaktu) { clearInterval(pewaktu); pewaktu = null }
    aliran?.getTracks().forEach((t) => t.stop())
    aliran = null
    kameraAktif.value = false
}
onBeforeUnmount(hentikanKamera)

async function baca() {
    const v = videoEl.value
    if (!v || v.readyState < 2 || sibuk.value) return

    let teks = null
    try {
        if (detektor) {
            const r = await detektor.detect(v)
            teks = r[0]?.rawValue ?? null
        } else if (jsQR) {
            const c = canvasEl.value
            c.width = v.videoWidth; c.height = v.videoHeight
            const ctx = c.getContext('2d', { willReadFrequently: true })
            ctx.drawImage(v, 0, 0, c.width, c.height)
            const d = ctx.getImageData(0, 0, c.width, c.height)
            teks = jsQR(d.data, c.width, c.height)?.data ?? null
        }
    } catch (_) { return }

    if (!teks) return

    // Kamera membaca kode yang sama berkali-kali per detik. Tanpa jeda ini,
    // satu QR yang terus terlihat akan memicu pemindaian kedua — dan pada
    // penjengukan itu berarti santri langsung tercatat "kembali" di detik
    // yang sama dengan saat ia dijemput.
    const sekarang = Date.now()
    if (teks === kodeTerakhir && sekarang - waktuTerakhir < 4000) return
    kodeTerakhir = teks
    waktuTerakhir = sekarang

    kode.value = teks
    await kirim()
}

// ── Kirim ────────────────────────────────────────────────────────────────
async function kirim() {
    const k = kode.value.trim()
    if (!k || sibuk.value) return
    sibuk.value = true
    try {
        const r = (await axios.post(route('admin.agenda.pindai', props.agenda.id), {
            kode: k,
            penjemput_nama: penjemputNama.value || null,
            penjemput_hubungan: penjemputHubungan.value || null,
        })).data

        hasil.value = r
        riwayat.value.unshift({ ok: r.ok, nama: r.peserta?.santri || k, pesan: r.pesan })
        kode.value = ''
        if (r.ok) {
            penjemputNama.value = ''
            penjemputHubungan.value = ''
            // Tabel & rekap ikut berubah — ambil ulang tanpa memuat halaman
            // supaya kamera tidak mati di tengah antrean.
            router.reload({ only: ['peserta', 'rekap', 'agenda'], preserveScroll: true })
        }
    } catch (e) {
        hasil.value = { ok: false, pesan: e.response?.data?.pesan || 'Gagal menghubungi peladen.', peserta: null }
    } finally {
        sibuk.value = false
    }
}

// ── Tindakan agenda ──────────────────────────────────────────────────────
const aksi = (nama) => {
    sibuk.value = true
    router.post(route(`admin.agenda.${nama}`, props.agenda.id), {}, {
        preserveScroll: true, onFinish: () => { sibuk.value = false },
    })
}
const terbitkan = () => aksi('terbitkan')
const tutup = () => aksi('tutup')
const bukaLagi = () => aksi('buka')

// ── Tampilan ─────────────────────────────────────────────────────────────
const pesertaTampil = computed(() => {
    const q = cari.value.trim().toLowerCase()
    if (!q) return props.peserta
    return props.peserta.filter((p) =>
        p.santri.toLowerCase().includes(q) || String(p.nisn || '').includes(q))
})

const kartuRekap = computed(() => {
    const r = props.rekap
    const dasar = [
        { label: 'Diundang', nilai: r.total ?? 0, kelas: 'bg-gray-100 text-gray-700' },
        { label: 'Datang', nilai: r.datang ?? 0, kelas: 'bg-emerald-50 text-emerald-700' },
        { label: 'Belum', nilai: r.belum ?? 0, kelas: 'bg-amber-50 text-amber-700' },
        { label: 'Tidak hadir', nilai: r.tidak_hadir ?? 0, kelas: 'bg-slate-100 text-slate-600' },
    ]
    return props.agenda.jenis === 'penjengukan'
        ? [...dasar, { label: 'Terlambat kembali', nilai: r.terlambat ?? 0, kelas: 'bg-red-50 text-red-700' }]
        : [...dasar, { label: 'Kehadiran', nilai: (r.persen ?? 0) + '%', kelas: 'bg-indigo-50 text-indigo-700' }]
})

const warnaHasil = computed(() => {
    if (!hasil.value) return ''
    if (!hasil.value.ok) return 'bg-red-50 border-red-200 text-red-800'
    return hasil.value.kode === 'KEMBALI_TELAT'
        ? 'bg-amber-50 border-amber-300 text-amber-900'
        : 'bg-emerald-50 border-emerald-200 text-emerald-800'
})

const labelStatus = computed(() => ({ draf: 'DRAF', terbit: 'BERJALAN', selesai: 'SELESAI', batal: 'DIBATALKAN' }[props.agenda.status] || props.agenda.status))
const warnaStatus = computed(() => ({
    draf: 'bg-gray-100 text-gray-600',
    terbit: 'bg-emerald-500 text-white',
    selesai: 'bg-slate-200 text-slate-700',
    batal: 'bg-red-50 text-red-600 border border-red-200',
}[props.agenda.status] || 'bg-gray-100 text-gray-600'))

const labelPeserta = (s) => ({
    diundang: 'BELUM', hadir: 'HADIR', dijemput: 'DIJEMPUT',
    kembali: 'KEMBALI', tidak_hadir: 'TIDAK HADIR',
}[s] || s)
const warnaPeserta = (s) => ({
    diundang: 'bg-gray-100 text-gray-600',
    hadir: 'bg-emerald-50 text-emerald-700',
    dijemput: 'bg-amber-100 text-amber-800',
    kembali: 'bg-emerald-50 text-emerald-700',
    tidak_hadir: 'bg-slate-100 text-slate-500',
}[s] || 'bg-gray-100 text-gray-600')
</script>

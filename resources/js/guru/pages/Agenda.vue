<script setup>
/**
 * Agenda Santri — pemindai untuk guru yang DITUGASKAN.
 *
 * Dipakai berdiri di gerbang saat penjengukan atau di pintu aula saat
 * wisuda, jadi urutannya dibuat untuk satu tangan: pilih agenda → kamera
 * langsung menyala → pindai beruntun tanpa menekan apa pun lagi.
 *
 * Tidak ada keputusan yang dihitung di sini. Peladen memakai
 * AgendaSantriService::pindai() yang SAMA PERSIS dengan layar admin, jadi
 * satu QR tidak mungkin berarti lain di HP dan lain di komputer.
 */
import { ref, computed, onBeforeUnmount } from 'vue'
import api from '../api'
import { toast } from '../store/toast'
import PageHeader from '../components/PageHeader.vue'

const memuat = ref(true)
const daftar = ref([])
const dipilih = ref(null)
const sibuk = ref(false)

const kode = ref('')
const penjemputNama = ref('')
const penjemputHubungan = ref('')
const hasil = ref(null)
const riwayat = ref([])

async function muat() {
    memuat.value = true
    try {
        daftar.value = (await api.get('/agenda')).data.data ?? []
    } catch (_) {
        toast.error('Gagal memuat agenda.')
    } finally {
        memuat.value = false
    }
}
muat()

async function pilih(a) {
    dipilih.value = a
    hasil.value = null
    riwayat.value = []
    if (a.bisa_pindai && bisaKamera) await mulaiKamera()
}

function kembali() {
    hentikanKamera()
    dipilih.value = null
    muat()
}

// ── Kamera ───────────────────────────────────────────────────────────────
const bisaKamera = typeof navigator !== 'undefined' && !!navigator.mediaDevices?.getUserMedia
const videoEl = ref(null)
const canvasEl = ref(null)
const kameraAktif = ref(false)
let aliran = null, pewaktu = null, detektor = null, jsQR = null
let kodeTerakhir = '', waktuTerakhir = 0

async function mulaiKamera() {
    if (kameraAktif.value) return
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
        toast.error('Kamera tidak bisa dibuka: ' + (e?.message || 'izin ditolak'))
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
            teks = (await detektor.detect(v))[0]?.rawValue ?? null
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

    // Kamera membaca kode yang sama belasan kali per detik. Tanpa jeda ini,
    // QR yang masih terpampang di tangan wali langsung memicu pemindaian
    // kedua — dan pada penjengukan itu berarti santri tercatat "kembali"
    // di detik yang sama dengan saat ia baru dijemput.
    const kini = Date.now()
    if (teks === kodeTerakhir && kini - waktuTerakhir < 4000) return
    kodeTerakhir = teks
    waktuTerakhir = kini

    kode.value = teks
    await kirim()
}

// ── Kirim ────────────────────────────────────────────────────────────────
async function kirim() {
    const k = kode.value.trim()
    if (!k || sibuk.value || !dipilih.value) return
    sibuk.value = true
    try {
        const r = (await api.post(`/agenda/${dipilih.value.id}/pindai`, {
            kode: k,
            penjemput_nama: penjemputNama.value || null,
            penjemput_hubungan: penjemputHubungan.value || null,
        })).data

        hasil.value = r
        riwayat.value.unshift({ ok: r.ok, nama: r.peserta?.santri || k, pesan: r.pesan })
        if (r.rekap) dipilih.value.rekap = r.rekap
        kode.value = ''
        if (r.ok) { penjemputNama.value = ''; penjemputHubungan.value = '' }

        // Getar pendek sebagai penanda kedua selain warna — di bawah
        // matahari, layar HP sering tidak terbaca warnanya.
        navigator.vibrate?.(r.ok ? 60 : [60, 60, 60])
    } catch (e) {
        hasil.value = {
            ok: false,
            pesan: e.response?.data?.pesan || 'Gagal menghubungi peladen.',
            peserta: null,
        }
    } finally {
        sibuk.value = false
    }
}

const warnaHasil = computed(() => {
    if (!hasil.value) return ''
    if (!hasil.value.ok) return 'bg-red-50 border-red-200 text-red-800'
    return hasil.value.kode === 'KEMBALI_TELAT'
        ? 'bg-amber-50 border-amber-300 text-amber-900'
        : 'bg-emerald-50 border-emerald-200 text-emerald-800'
})
</script>

<template>
    <div>
        <!-- PageHeader selalu memanggil router.back(). Saat sebuah agenda
             sedang dibuka, "kembali" yang dimaksud guru adalah kembali ke
             DAFTAR agenda, bukan keluar dari halaman — jadi tombolnya
             disediakan sendiri di bawah judul. -->
        <PageHeader title="Agenda Santri" />

        <div class="px-4 pb-24 pt-3">
            <div v-if="memuat" class="pt-16 flex justify-center">
                <div class="w-8 h-8 border-2 border-[#0C78FF] border-t-transparent rounded-full animate-spin"></div>
            </div>

            <!-- ══ Pilih agenda ══ -->
            <template v-else-if="!dipilih">
                <p class="text-[12px] text-gray-400 mb-3">
                    Agenda tempat Anda ditugaskan memindai kehadiran wali santri.
                </p>

                <div v-if="daftar.length" class="space-y-2.5">
                    <button v-for="a in daftar" :key="a.id" type="button" @click="pilih(a)"
                        class="w-full text-left rounded-2xl bg-white border border-gray-100 p-4 active:scale-[.99] transition">
                        <div class="flex items-center gap-2 flex-wrap mb-1">
                            <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full"
                                :class="a.penjengukan ? 'bg-amber-50 text-amber-700' : 'bg-blue-50 text-[#0C78FF]'">
                                {{ a.penjengukan ? 'PENJENGUKAN' : 'UNDANGAN' }}
                            </span>
                            <span v-if="!a.bisa_pindai" class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-gray-100 text-gray-500">
                                SELESAI
                            </span>
                        </div>
                        <h2 class="text-[15px] font-extrabold text-gray-900 leading-tight">{{ a.judul }}</h2>
                        <p class="text-[12px] text-gray-400 mt-1">
                            {{ a.tanggal_teks }}
                            <span v-if="a.jam_mulai"> · {{ a.jam_mulai }}<span v-if="a.jam_selesai">–{{ a.jam_selesai }}</span></span>
                        </p>
                        <p v-if="a.lokasi" class="text-[12px] text-gray-400">{{ a.lokasi }}</p>
                        <p class="text-[12px] text-gray-500 mt-2">
                            <b>{{ a.rekap.datang }}</b>/{{ a.rekap.total }} wali datang
                            <span v-if="a.rekap.dijemput" class="text-amber-700 font-semibold">
                                · {{ a.rekap.dijemput }} belum dikembalikan
                            </span>
                        </p>
                    </button>
                </div>

                <div v-else class="rounded-2xl bg-white border border-gray-100 py-14 text-center">
                    <p class="text-[13px] text-gray-400">Belum ada agenda yang ditugaskan kepada Anda.</p>
                </div>
            </template>

            <!-- ══ Pemindai ══ -->
            <template v-else>
                <button type="button" @click="kembali"
                    class="text-[12px] font-bold text-gray-500 mb-2 active:scale-95 transition">
                    ← Semua agenda
                </button>
                <h2 class="text-[16px] font-extrabold text-gray-900 leading-tight mb-2">{{ dipilih.judul }}</h2>

                <div class="rounded-2xl bg-white border border-gray-100 p-4 mb-3">
                    <p class="text-[12px] text-gray-500">
                        <template v-if="dipilih.penjengukan">
                            Pindai <b>sekali saat menjemput</b>, lalu <b>sekali lagi saat mengembalikan</b>.
                            <span v-if="dipilih.batas_kembali">Batas kembali <b>{{ dipilih.batas_kembali }}</b>.</span>
                        </template>
                        <template v-else>Pindai QR di akun wali saat tiba.</template>
                    </p>
                    <div class="flex items-center gap-3 mt-2 text-[12px]">
                        <span class="text-gray-500"><b class="text-gray-900">{{ dipilih.rekap.datang }}</b>/{{ dipilih.rekap.total }} datang</span>
                        <span v-if="dipilih.rekap.dijemput" class="text-amber-700 font-semibold">{{ dipilih.rekap.dijemput }} di luar</span>
                        <span v-if="dipilih.rekap.terlambat" class="text-red-600 font-semibold">{{ dipilih.rekap.terlambat }} telat</span>
                    </div>
                </div>

                <div v-if="!dipilih.bisa_pindai"
                    class="rounded-2xl bg-gray-50 border border-gray-200 p-4 text-center mb-3">
                    <p class="text-[13px] text-gray-500">Agenda ini sudah ditutup — pemindaian tidak lagi dibuka.</p>
                </div>

                <template v-else>
                    <!-- Hasil: dibaca sambil berdiri, jadi dibuat besar. -->
                    <div v-if="hasil" class="rounded-2xl border px-4 py-3 mb-3" :class="warnaHasil">
                        <p class="font-extrabold text-[15px]">{{ hasil.peserta?.santri || 'Tidak dikenali' }}</p>
                        <p class="text-[13px] mt-0.5">{{ hasil.pesan }}</p>
                    </div>

                    <div class="relative rounded-2xl overflow-hidden bg-gray-900 aspect-[3/4] mb-3">
                        <video ref="videoEl" class="absolute inset-0 w-full h-full object-cover" playsinline muted></video>
                        <canvas ref="canvasEl" class="hidden"></canvas>

                        <!-- Bingkai bidik — membantu wali mengarahkan HP-nya. -->
                        <div v-if="kameraAktif" class="absolute inset-0 grid place-items-center pointer-events-none">
                            <div class="w-52 h-52 border-2 border-white/80 rounded-2xl"></div>
                        </div>

                        <div v-else class="absolute inset-0 grid place-items-center text-center px-6">
                            <div>
                                <p class="text-gray-300 text-[13px] mb-3">Kamera belum aktif</p>
                                <button v-if="bisaKamera" @click="mulaiKamera"
                                    class="px-4 py-2 rounded-xl bg-white/90 text-[13px] font-bold text-gray-800">
                                    Nyalakan Kamera
                                </button>
                                <p v-else class="text-[12px] text-gray-400">
                                    Peramban ini tidak mendukung kamera. Ketik NISN di bawah.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="rounded-2xl bg-white border border-gray-100 p-4 space-y-2.5">
                        <input v-model="kode" @keyup.enter="kirim" type="text" placeholder="AGD:… atau NISN santri"
                            class="w-full px-3.5 py-2.5 rounded-xl border border-gray-200 text-[13px]" />

                        <div v-if="dipilih.penjengukan" class="grid grid-cols-2 gap-2">
                            <input v-model="penjemputNama" type="text" placeholder="Nama penjemput"
                                class="px-3 py-2 rounded-xl border border-gray-200 text-[13px]" />
                            <input v-model="penjemputHubungan" type="text" placeholder="Hubungan"
                                class="px-3 py-2 rounded-xl border border-gray-200 text-[13px]" />
                        </div>

                        <button @click="kirim" :disabled="sibuk || !kode.trim()"
                            class="w-full py-3 rounded-xl bg-[#0C78FF] text-white text-[13px] font-bold disabled:opacity-50">
                            {{ sibuk ? 'Memproses…' : 'Catat Kehadiran' }}
                        </button>
                    </div>

                    <div v-if="riwayat.length" class="rounded-2xl bg-white border border-gray-100 p-4 mt-3">
                        <p class="text-[11px] font-bold text-gray-400 mb-2">PEMINDAIAN SESI INI</p>
                        <ul class="space-y-1.5">
                            <li v-for="(r, i) in riwayat" :key="i" class="text-[12px] flex gap-2">
                                <span :class="r.ok ? 'text-emerald-600' : 'text-red-500'">{{ r.ok ? '✓' : '✕' }}</span>
                                <span class="text-gray-600 min-w-0">
                                    <b class="text-gray-900">{{ r.nama }}</b> — {{ r.pesan }}
                                </span>
                            </li>
                        </ul>
                    </div>
                </template>
            </template>
        </div>
    </div>
</template>

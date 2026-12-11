<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { tanggalLokal } from '../tanggal'
import api from '../api'
import { toast } from '../store/toast'
import PageHeader from '../components/PageHeader.vue'
import BottomSheet from '../components/BottomSheet.vue'

const isPetugas = ref(null)     // null = belum tahu
const list = ref([])
const loading = ref(true)
const error = ref('')
const busy = ref(false)
const filter = ref('diajukan')

const FILTERS = [['diajukan', 'Menunggu'], ['disetujui', 'Disetujui'], ['ditolak', 'Ditolak'], ['', 'Semua']]
/**
 * Jenis izin datang dari Setting Perizinan, sama seperti layar wali.
 * Dulu layar ini mengirim 'syari' mentah — artinya izin yang dilaporkan
 * guru tidak berjenis, dan kuota apa pun TIDAK berlaku untuknya. Wali yang
 * kena batas tinggal menelepon seorang guru, dan kebijakannya hangus.
 */
const jenisList = ref([])
const bolehLampaui = ref(false)
const statusClass = (s) => ({ disetujui: 'text-emerald-600 bg-emerald-50', diajukan: 'text-amber-600 bg-amber-50', ditolak: 'text-red-600 bg-red-50' }[s] || 'text-gray-500 bg-gray-100')
const statusLabel = (s) => ({ diajukan: 'Menunggu', disetujui: 'Disetujui', ditolak: 'Ditolak' }[s] || s)
const filtered = computed(() => filter.value ? list.value.filter((z) => z.status === filter.value) : list.value)
const jumlahMenunggu = computed(() => list.value.filter((z) => z.status === 'diajukan').length)

async function load() {
    loading.value = true; error.value = ''
    try {
        const [st, dt, jn] = await Promise.all([
            api.get('/perizinan/status'),
            api.get('/perizinan'), // petugas: semua; guru lain: laporan sendiri
            api.get('/perizinan/jenis'),
        ])
        isPetugas.value = !!(st.data.data?.is_petugas)
        list.value = dt.data.data ?? []
        jenisList.value = jn.data.data?.jenis ?? []
        bolehLampaui.value = !!jn.data.data?.boleh_lampaui_kuota
    } catch (e) {
        error.value = e.response?.data?.message || 'Gagal memuat perizinan.'
    } finally { loading.value = false }
}
onMounted(load)

// ── Ajukan izin (petugas atas nama santri) ───────────────────────────────────
const ajukanSheet = ref(false)
/**
 * Formulir dibagi dua langkah: pilih santri, lalu isi izinnya.
 *
 * Sejak daftar jenis masuk, satu lembar memuat pencarian santri + tujuh
 * baris jenis + dua tanggal + alasan + sakelar pengecualian. Di lembar
 * bawah yang tingginya 90vh, guru harus menggulir melewati hasil pencarian
 * yang sudah dipakainya untuk sampai ke tanggal.
 *
 * Jenis TIDAK dipisah dari tanggal, meski itu memungkinkan tiga langkah:
 * keputusan melampaui batas bergantung pada kuota jenis DAN durasinya
 * sekaligus. Memisahkan keduanya menyembunyikan separuh alasannya.
 */
const langkah = ref(1)
const today = tanggalLokal()
const f = reactive({
    santri: null, jenis_izin_santri_id: null, alasan: '',
    tanggal_mulai: today, tanggal_selesai: today,
    di_luar_kuota: false, kuota_catatan: '',
})

const jenisDipilih = computed(() =>
    jenisList.value.find((j) => j.id === f.jenis_izin_santri_id) || null)

/** Lama izin yang sedang diisi, dalam hari. */
const durasiHari = computed(() => {
    const a = new Date(f.tanggal_mulai), b = new Date(f.tanggal_selesai)
    if (isNaN(a) || isNaN(b) || b < a) return null
    return Math.round((b - a) / 86400000) + 1
})

/**
 * Kapan sakelar pengecualian perlu muncul: kuota habis, ATAU durasinya
 * melewati batas jenis. Keduanya jalan buntu yang sama bagi petugas, dan
 * ditutup pengecualian yang sama.
 */
const lewatDurasi = computed(() => !!(
    jenisDipilih.value?.maks_hari && durasiHari.value
    && durasiHari.value > jenisDipilih.value.maks_hari))
const perluLampaui = computed(() => !!jenisDipilih.value?.habis || lewatDurasi.value)
const cari = ref('')
const hasilSantri = ref([])
const cariBusy = ref(false)
let cariTimer = null

function bukaAjukan() {
    Object.assign(f, {
        santri: null, jenis_izin_santri_id: jenisList.value[0]?.id ?? null, alasan: '',
        tanggal_mulai: today, tanggal_selesai: today,
        di_luar_kuota: false, kuota_catatan: '',
    })
    cari.value = ''; hasilSantri.value = []
    langkah.value = 1
    ajukanSheet.value = true
    // Sisa kuota di daftar masih milik santri yang dipilih sebelumnya;
    // dibiarkan, ia akan terbaca sebagai kuota santri yang salah.
    api.get('/perizinan/jenis')
        .then((r) => { jenisList.value = r.data.data?.jenis ?? jenisList.value })
        .catch(() => {})
}
/** Mundur untuk mengganti santri; isian izinnya dibiarkan. */
function gantiSantri() {
    f.santri = null
    langkah.value = 1
    cari.value = ''; hasilSantri.value = []
}

function onCari() {
    clearTimeout(cariTimer)
    const q = cari.value.trim()
    if (q.length < 2) { hasilSantri.value = []; return }
    cariTimer = setTimeout(async () => {
        cariBusy.value = true
        try { hasilSantri.value = (await api.get('/perizinan/santri', { params: { q } })).data.data ?? [] }
        catch (_) { hasilSantri.value = [] }
        finally { cariBusy.value = false }
    }, 300)
}
async function pilihSantri(s) {
    f.santri = s; cari.value = ''; hasilSantri.value = []
    langkah.value = 2
    // Sisa kuota baru bisa dihitung setelah santrinya diketahui. Petugas
    // perlu melihatnya SEBELUM memutuskan, bukan setelah ditolak.
    try {
        const r = await api.get('/perizinan/jenis', { params: { santri_id: s.id } })
        jenisList.value = r.data.data?.jenis ?? jenisList.value
    } catch (_) {
        // Gagal memuat: angka kuota yang ada di daftar milik santri
        // SEBELUMNYA. Dibiarkan, ia terbaca sebagai kuota santri ini —
        // angka yang salah lebih buruk daripada tidak ada angka.
        jenisList.value = jenisList.value.map((j) => ({
            ...j, terpakai: null, sisa: null, habis: false,
        }))
    }
}

async function kirimAjukan() {
    if (!f.santri) return toast.warning('Pilih santri dulu.')
    if (!f.jenis_izin_santri_id) return toast.warning('Pilih jenis izinnya dulu.')
    if (f.di_luar_kuota && f.kuota_catatan.trim().length < 3)
        return toast.warning('Tulis alasan pengecualian kuotanya.')
    if (f.alasan.trim().length < 3) return toast.warning('Alasan minimal 3 huruf.')
    if (f.tanggal_selesai < f.tanggal_mulai) return toast.warning('Tanggal selesai tidak boleh sebelum tanggal mulai.')
    busy.value = true
    try {
        const r = await api.post('/perizinan', {
            santri_id: f.santri.id,
            jenis_izin_santri_id: f.jenis_izin_santri_id,
            alasan: f.alasan.trim(),
            tanggal_mulai: f.tanggal_mulai, tanggal_selesai: f.tanggal_selesai,
            di_luar_kuota: f.di_luar_kuota || undefined,
            kuota_catatan: f.di_luar_kuota ? f.kuota_catatan.trim() : undefined,
        })
        ajukanSheet.value = false
        toast.success(r.data?.message || 'Izin diajukan. Menunggu persetujuan.')
        await load()
    } catch (e) {
        toast.error(e.response?.data?.errors ? Object.values(e.response.data.errors)[0][0] : (e.response?.data?.message || 'Gagal mengajukan izin.'))
    } finally { busy.value = false }
}

// ── Setujui / Tolak ──────────────────────────────────────────────────────────
const aksi = ref(null)          // { izin, tipe: 'setujui'|'tolak' }
const catatan = ref('')
function bukaAksi(izin, tipe) { aksi.value = { izin, tipe }; catatan.value = '' }
async function kirimAksi() {
    const { izin, tipe } = aksi.value
    if (tipe === 'tolak' && catatan.value.trim().length < 3) return toast.warning('Alasan penolakan wajib (min 3 huruf).')
    busy.value = true
    try {
        if (tipe === 'setujui') await api.post(`/perizinan/${izin.id}/setujui`, { catatan: catatan.value.trim() || undefined })
        else await api.post(`/perizinan/${izin.id}/tolak`, { alasan: catatan.value.trim() })
        aksi.value = null
        toast.success(tipe === 'setujui' ? 'Izin disetujui & wali diberi tahu.' : 'Izin ditolak.')
        await load()
    } catch (e) { toast.error(e.response?.data?.message || 'Gagal memproses.') }
    finally { busy.value = false }
}
</script>

<template>
    <div>
        <PageHeader title="Perizinan Santri" />

        <div v-if="loading" class="pt-16 flex justify-center"><div class="w-8 h-8 border-2 border-[#0C78FF] border-t-transparent rounded-full animate-spin"></div></div>
        <div v-else-if="error" class="pt-8 text-center">
            <p class="text-sm text-gray-500">{{ error }}</p>
            <button @click="load" class="mt-3 px-4 py-2 rounded-xl bg-[#0C78FF] text-white text-sm font-semibold">Coba lagi</button>
        </div>

        <template v-else>
            <!-- Info peran -->
            <p class="text-[11px] text-gray-400 mb-3 leading-snug">
                <template v-if="isPetugas">Anda <b>Petugas Perizinan</b> — verifikasi izin & boleh melaporkan.</template>
                <template v-else>Anda dapat <b>melaporkan izin santri</b>. Persetujuan dilakukan oleh Petugas Perizinan. Daftar di bawah adalah laporan Anda.</template>
            </p>

            <!-- Filter -->
            <div class="flex gap-1 bg-gray-100 rounded-2xl p-1 mb-4">
                <button v-for="[v, t] in FILTERS" :key="v" @click="filter = v"
                    class="flex-1 py-2 rounded-xl text-[12px] font-bold transition relative" :class="filter === v ? 'bg-white text-[#0C78FF] shadow-sm' : 'text-gray-400'">
                    {{ t }}
                    <span v-if="v === 'diajukan' && jumlahMenunggu" class="absolute -top-1 -right-0.5 min-w-4 h-4 px-1 rounded-full bg-amber-500 text-white text-[9px] grid place-items-center">{{ jumlahMenunggu }}</span>
                </button>
            </div>

            <div v-if="!filtered.length" class="pt-12 text-center text-sm text-gray-400">
                {{ !list.length ? (isPetugas ? 'Belum ada pengajuan izin.' : 'Anda belum melaporkan izin. Ketuk tombol untuk melapor.') : (filter === 'diajukan' ? 'Tidak ada izin menunggu.' : 'Belum ada data.') }}
            </div>

            <ul v-else class="space-y-3">
                <li v-for="z in filtered" :key="z.id" class="rounded-2xl bg-white border border-gray-100 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-bold text-gray-800 truncate">{{ z.santri }}</p>
                        <span class="text-[10px] font-bold px-2.5 py-1 rounded-full shrink-0" :class="statusClass(z.status)">{{ statusLabel(z.status) }}</span>
                    </div>
                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="z.jenis === 'syari' ? 'text-violet-600 bg-violet-50' : 'text-sky-600 bg-sky-50'">{{ z.jenis_label || z.jenis }}</span>
                        <span class="text-[11px] text-gray-400">{{ z.tanggal_mulai }}<span v-if="z.tanggal_selesai && z.tanggal_selesai !== z.tanggal_mulai"> — {{ z.tanggal_selesai }}</span></span>
                    </div>
                    <p v-if="z.alasan" class="text-xs text-gray-600 mt-1.5">{{ z.alasan }}</p>
                    <p v-if="z.diajukan" class="text-[10px] text-gray-300 mt-1">Diajukan oleh: {{ z.diajukan }}</p>

                    <div v-if="z.status === 'diajukan' && isPetugas" class="flex gap-2 mt-3">
                        <button @click="bukaAksi(z, 'setujui')" class="flex-1 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold active:scale-[0.98] transition">Setujui</button>
                        <button @click="bukaAksi(z, 'tolak')" class="flex-1 py-2 rounded-xl bg-red-50 text-red-600 text-xs font-bold active:scale-[0.98] transition">Tolak</button>
                    </div>
                    <p v-else-if="z.status === 'diajukan' && !isPetugas" class="text-[11px] text-amber-600 mt-2">Menunggu persetujuan petugas.</p>
                    <p v-else-if="z.catatan" class="text-[11px] text-gray-400 mt-2 italic">Catatan petugas: {{ z.catatan }}</p>
                </li>
            </ul>

            <!-- FAB Ajukan -->
            <button @click="bukaAjukan"
                class="fixed bottom-24 right-5 z-30 h-13 pl-4 pr-5 py-3 rounded-2xl bg-[#0C78FF] text-white font-bold text-sm shadow-lg shadow-blue-500/30 flex items-center gap-2 active:scale-95 transition">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                {{ isPetugas ? 'Ajukan Izin' : 'Lapor Izin' }}
            </button>
        </template>

        <!-- Sheet ajukan -->
        <BottomSheet v-model="ajukanSheet"
            :title="langkah === 1 ? 'Pilih santri' : 'Lapor izin'"
            :subtitle="langkah === 1
                ? 'Cari nama atau NIS santri yang izin'
                : 'Keputusannya tetap di tangan Petugas Perizinan'">

            <!-- ══ Langkah 1: cari & pilih santri ══════════════════════════ -->
            <template v-if="langkah === 1">
                <input v-model="cari" @input="onCari" type="text" placeholder="Cari nama / NIS santri…"
                    class="w-full px-3 py-3 rounded-xl border border-gray-200 text-base outline-none focus:border-[#0C78FF] mb-2" />

                <div v-if="cariBusy" class="text-[11px] text-gray-400 py-2">Mencari…</div>
                <ul v-else-if="hasilSantri.length" class="rounded-xl border border-gray-100 divide-y divide-gray-50 overflow-hidden">
                    <li v-for="s in hasilSantri" :key="s.id" @click="pilihSantri(s)"
                        class="flex items-center justify-between gap-2 px-3 py-3 active:bg-gray-50 cursor-pointer">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-800 truncate">{{ s.nama }}</span>
                            <span v-if="s.nip" class="block text-[10px] text-gray-400">NIS {{ s.nip }}</span>
                        </span>
                        <span class="text-gray-300 shrink-0">›</span>
                    </li>
                </ul>
                <p v-else-if="cari.trim().length >= 2" class="text-[11px] text-gray-400 py-2">Tidak ditemukan.</p>
                <p v-else class="text-[11px] text-gray-400 py-2 leading-snug">
                    Ketik minimal dua huruf. Sisa kuota izin santri ikut muncul
                    setelah namanya dipilih.
                </p>
            </template>

            <!-- ══ Langkah 2: jenis, tanggal, alasan ══════════════════════ -->
            <template v-else>
            <!-- Santri terpilih tetap di atas: tanpa ini guru mengisi tanggal
                 tanpa kepastian nama siapa yang sedang dilaporkan. -->
            <div class="flex items-center justify-between gap-2 rounded-xl bg-[#0C78FF]/5 border border-[#0C78FF]/20 px-3 py-2.5 mb-3">
                <div class="min-w-0">
                    <p class="text-sm font-bold text-gray-800 truncate">{{ f.santri?.nama }}</p>
                    <p v-if="f.santri?.nip" class="text-[10px] text-gray-400">NIS {{ f.santri.nip }}</p>
                </div>
                <button @click="gantiSantri" class="shrink-0 text-[11px] font-bold text-[#0C78FF] px-2 py-1">Ganti</button>
            </div>

            <!-- Jenis: dari Setting Perizinan, beserta sisa kuota santri ini.
                 Baris rapat, keterangan satu baris: tujuh jenis dengan
                 deskripsi penuh membuat lembar ini setinggi layar lagi. -->
            <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-1.5">Jenis Izin</label>
            <p v-if="!jenisList.length" class="text-[11px] text-amber-600 mb-3 leading-snug">
                Belum ada jenis izin yang dibuka untuk guru. Minta superadmin mengaturnya
                di menu Perizinan Santri.
            </p>
            <div v-else class="space-y-1.5 mb-3">
                <button v-for="j in jenisList" :key="j.id" @click="f.jenis_izin_santri_id = j.id"
                    class="w-full flex items-center gap-2 text-left px-3 py-2.5 rounded-xl border transition"
                    :class="f.jenis_izin_santri_id === j.id
                        ? 'bg-[#0C78FF]/5 border-[#0C78FF] ring-1 ring-[#0C78FF]'
                        : 'bg-white border-gray-200'">
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-bold text-gray-800 truncate">{{ j.nama }}</span>
                        <span v-if="j.deskripsi" class="block text-[10px] text-gray-400 truncate">{{ j.deskripsi }}</span>
                    </span>
                    <!-- Kuota habis TIDAK mematikan pilihan di sini: petugas
                         memang berhak melampauinya, dan menyembunyikannya
                         hanya memindahkan masalah ke telepon. -->
                    <span v-if="j.berkuota && j.sisa !== null"
                          class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-extrabold"
                          :class="j.habis ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-700'">
                        {{ j.habis ? `habis ${j.terpakai}/${j.maks}` : `sisa ${j.sisa}/${j.maks}` }}
                    </span>
                    <span v-else-if="j.berkuota" class="shrink-0 text-[10px] text-gray-400">{{ j.label_kuota }}</span>
                    <span v-else class="shrink-0 text-[10px] text-gray-300">bebas</span>
                </button>
            </div>

            <!-- Aturan jenis terpilih -->
            <p v-if="jenisDipilih && (jenisDipilih.maks_hari || jenisDipilih.butuh_lampiran)"
               class="text-[10px] text-gray-400 leading-snug mb-3">
                <template v-if="jenisDipilih.maks_hari">Maksimal {{ jenisDipilih.maks_hari }} hari sekali ajukan. </template>
                <template v-if="jenisDipilih.butuh_lampiran">Wali wajib melampirkan bukti untuk jenis ini.</template>
            </p>

            <!-- Tanggal. 16px, bukan 14px: di bawah itu iOS memperbesar
                 layar sendiri begitu ruas disentuh. -->
            <div class="grid grid-cols-2 gap-3 mb-1">
                <div>
                    <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-1.5">Mulai</label>
                    <input v-model="f.tanggal_mulai" type="date"
                        class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-base outline-none focus:border-[#0C78FF]" />
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-1.5">
                        Selesai
                        <span v-if="durasiHari" class="ml-1 px-1.5 py-0.5 rounded-full normal-case tracking-normal text-[10px] font-extrabold"
                              :class="lewatDurasi ? 'bg-red-50 text-red-600' : 'bg-sky-50 text-sky-700'">
                            {{ durasiHari }} hari
                        </span>
                    </label>
                    <input v-model="f.tanggal_selesai" type="date" :min="f.tanggal_mulai"
                        class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-base outline-none focus:border-[#0C78FF]" />
                </div>
            </div>
            <p class="text-[10px] text-gray-400 mb-3">Izin sehari: isi tanggal yang sama di keduanya.</p>

            <!-- Alasan -->
            <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-1.5">Alasan <span class="text-red-500">*</span></label>
            <textarea v-model="f.alasan" rows="2" maxlength="255" placeholder="mis. kontrol gigi di puskesmas, dijemput ayahnya pagi"
                class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-base outline-none focus:border-[#0C78FF] mb-3"></textarea>

            <!-- Klep kuota, hanya untuk Petugas Perizinan.
                 DI BAWAH ruas tanggal, bukan di atasnya: pelanggaran yang
                 ditawarkan di sini salah satunya adalah durasi, dan durasi
                 baru diketahui setelah tanggalnya diisi. Di posisi lama
                 petugas menyetujui pelanggaran yang belum terjadi. -->
            <template v-if="bolehLampaui && perluLampaui">
                <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 mb-4">
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input v-model="f.di_luar_kuota" type="checkbox" class="mt-0.5 w-4 h-4 rounded text-amber-600 shrink-0" />
                        <span class="text-[11px] text-amber-900 leading-snug">
                            <b>Lampaui batas {{ jenisDipilih.nama }}</b> —
                            <template v-if="jenisDipilih.habis">kuota santri ini sudah habis ({{ jenisDipilih.terpakai }}/{{ jenisDipilih.maks }}). </template>
                            <template v-if="lewatDurasi">{{ durasiHari }} hari, melewati batas {{ jenisDipilih.maks_hari }} hari. </template>
                            Pakai hanya untuk keadaan darurat; alasannya tersimpan bersama izin.
                        </span>
                    </label>
                    <textarea v-if="f.di_luar_kuota" v-model="f.kuota_catatan" rows="2" maxlength="255"
                        placeholder="Alasan pengecualian — mis. nenek wafat, dijemput malam ini"
                        class="w-full mt-2 px-3 py-2.5 rounded-xl border border-amber-300 bg-white text-base outline-none focus:border-amber-500"></textarea>
                </div>
            </template>

            <button @click="kirimAjukan" :disabled="busy" class="w-full py-3.5 rounded-xl bg-[#0C78FF] text-white font-bold text-sm disabled:opacity-60">{{ busy ? 'Mengirim…' : 'Ajukan Izin' }}</button>
            </template>
        </BottomSheet>

        <!-- Sheet setujui/tolak -->
        <BottomSheet :model-value="!!aksi" @update:model-value="aksi = null" :title="aksi?.tipe === 'setujui' ? 'Setujui Izin' : 'Tolak Izin'" :subtitle="aksi?.izin?.santri">
            <template v-if="aksi">
                <label class="block text-[11px] font-medium text-gray-600 mb-1">
                    {{ aksi.tipe === 'setujui' ? 'Catatan (opsional)' : 'Alasan penolakan' }}<span v-if="aksi.tipe === 'tolak'" class="text-red-500"> *</span>
                </label>
                <textarea v-model="catatan" rows="2" :placeholder="aksi.tipe === 'setujui' ? 'Catatan untuk wali…' : 'Wajib diisi…'" class="w-full px-3 py-2.5 rounded-xl border border-gray-200 text-sm outline-none mb-4" :class="aksi.tipe === 'setujui' ? 'focus:border-emerald-500' : 'focus:border-red-400'"></textarea>
                <div class="flex gap-2">
                    <button @click="aksi = null" class="flex-1 py-3 rounded-xl bg-gray-100 text-gray-600 font-bold text-sm">Batal</button>
                    <button @click="kirimAksi" :disabled="busy" class="flex-1 py-3 rounded-xl text-white font-bold text-sm disabled:opacity-60" :class="aksi.tipe === 'setujui' ? 'bg-emerald-600' : 'bg-red-600'">
                        {{ busy ? 'Memproses…' : (aksi.tipe === 'setujui' ? 'Setujui & WA Wali' : 'Tolak') }}
                    </button>
                </div>
            </template>
        </BottomSheet>
    </div>
</template>

<template>
    <AdminLayout>
        <Head title="Akun Wali Santri" />

        <div class="max-w-6xl mx-auto px-4 py-6 space-y-5 no-print">
            <div>
                <h1 class="text-xl font-bold text-gray-800">Akun Wali Santri</h1>
                <p class="text-sm text-gray-500 mt-0.5 max-w-3xl">
                    Wali santri hanya bisa mengaktifkan akun dengan <b>kode dari admin</b>.
                    Kode berlaku {{ hariBerlaku }} hari, sekali pakai, dan
                    <b>hanya bisa dibaca satu kali</b> saat diterbitkan — setelah itu tersimpan
                    ter-enkripsi dan tidak bisa dilihat siapa pun, termasuk superadmin.
                </p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div v-for="k in kartu" :key="k.label" class="rounded-xl px-4 py-3" :class="k.kelas">
                    <p class="text-xl font-bold leading-none">{{ k.nilai }}</p>
                    <p class="text-[11px] mt-1 opacity-80">{{ k.label }}</p>
                </div>
            </div>

            <!-- ══ Kode baru terbit ══ -->
            <div v-if="kodeTampil.length"
                class="rounded-2xl border-2 border-amber-300 bg-amber-50 p-5 space-y-3">
                <div class="flex items-start justify-between gap-3 flex-wrap">
                    <div>
                        <p class="font-bold text-amber-900">
                            {{ kodeTampil.length }} kode baru — catat atau cetak sekarang
                        </p>
                        <p class="text-xs text-amber-800 mt-0.5">
                            Ini satu-satunya kesempatan membacanya. Setelah halaman ditutup,
                            kode tidak bisa ditampilkan lagi — hanya bisa diterbitkan ulang.
                        </p>
                    </div>
                    <div class="flex gap-2 shrink-0">
                        <button @click="salinSemua" class="px-3 py-2 rounded-lg bg-white border border-amber-300 text-xs font-semibold text-amber-900">
                            {{ tersalin ? 'Tersalin ✓' : 'Salin semua' }}
                        </button>
                        <button @click="cetak" class="px-3 py-2 rounded-lg bg-amber-500 text-white text-xs font-semibold">
                            Cetak slip
                        </button>
                        <button @click="kodeTampil = []" class="px-3 py-2 rounded-lg text-xs font-semibold text-amber-800 hover:bg-amber-100">
                            Tutup
                        </button>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 gap-2 max-h-72 overflow-y-auto">
                    <div v-for="k in kodeTampil" :key="k.nisn"
                        class="bg-white rounded-xl border border-amber-200 px-4 py-3">
                        <p class="text-sm font-semibold text-gray-800">{{ k.nama }}</p>
                        <p class="text-[11px] text-gray-400">NISN {{ k.nisn }}</p>
                        <p class="mt-1.5 font-mono text-xl font-bold tracking-widest text-amber-900">{{ k.kode }}</p>
                        <p class="text-[11px] text-gray-500">
                            {{ k.tipe === 'reset' ? 'Kode reset password' : 'Kode aktivasi' }} ·
                            berlaku s/d {{ k.sampai }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- ══ Saringan ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 p-3 flex gap-2 flex-wrap items-center">
                <input v-model="f.cari" @keyup.enter="saring" type="search" placeholder="Cari nama atau NISN…"
                    class="flex-1 min-w-[200px] px-3 py-2 rounded-lg border border-gray-200 text-sm" />
                <select v-model="f.kelas" @change="saring" class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
                    <option value="">Semua kelas</option>
                    <option v-for="k in opsiKelas" :key="k.id" :value="k.id">{{ k.nama }}</option>
                </select>
                <button v-if="f.cari || f.kelas" @click="bersihkan" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Bersihkan</button>

                <button v-if="belumAktifTampil.length" @click="terbitkanMassal" :disabled="sibuk"
                    class="ml-auto px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-60">
                    Terbitkan untuk {{ belumAktifTampil.length }} yang belum aktif
                </button>
            </div>

            <!-- ══ Daftar ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                <div v-if="santri.length" class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-gray-500 text-xs">
                            <tr>
                                <th class="text-left px-5 py-2 font-semibold">Santri</th>
                                <th class="text-left px-3 py-2 font-semibold">Kelas</th>
                                <th class="text-left px-3 py-2 font-semibold">Akun</th>
                                <th class="text-left px-3 py-2 font-semibold">Kode terakhir</th>
                                <th class="text-right px-5 py-2 font-semibold">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <tr v-for="s in santri" :key="s.id" class="hover:bg-gray-50">
                                <td class="px-5 py-2.5">
                                    <p class="font-medium text-gray-800">{{ s.nama }}</p>
                                    <p class="text-[11px] text-gray-400">{{ s.nisn || '—' }}</p>
                                </td>
                                <td class="px-3 py-2.5 text-gray-600">{{ s.kelas || '—' }}</td>
                                <td class="px-3 py-2.5">
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                        :class="s.aktif ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'">
                                        {{ s.aktif ? 'AKTIF' : 'BELUM AKTIF' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 text-xs">
                                    <template v-if="s.kode">
                                        <span class="font-semibold" :class="warnaKode(s.kode.keadaan)">
                                            {{ labelKode(s.kode.keadaan) }}
                                        </span>
                                        <span v-if="s.kode.petunjuk" class="text-gray-400 font-mono"> {{ s.kode.petunjuk }}…</span>
                                        <p v-if="s.kode.sampai" class="text-[11px] text-gray-400">s/d {{ s.kode.sampai }}</p>
                                        <p v-else-if="s.kode.dipakai" class="text-[11px] text-gray-400">dipakai {{ s.kode.dipakai }}</p>
                                    </template>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                                <td class="px-5 py-2.5 text-right whitespace-nowrap">
                                    <button @click="terbitkan(s)" :disabled="sibuk"
                                        class="text-xs font-semibold text-indigo-600 hover:underline disabled:opacity-50">
                                        {{ s.aktif ? 'Kode reset' : 'Terbitkan kode' }}
                                    </button>
                                    <button v-if="s.kode?.keadaan === 'berlaku'" @click="cabut(s)"
                                        class="ml-3 text-xs font-semibold text-gray-500 hover:text-amber-600">Cabut</button>
                                    <button v-if="s.aktif" @click="nonaktifkan(s)"
                                        class="ml-3 text-xs font-semibold text-gray-400 hover:text-red-500">Nonaktifkan</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="px-5 py-12 text-center text-sm text-gray-400">Tidak ada santri yang cocok.</p>
            </div>
        </div>

        <!-- ══ Lembar cetak ══ -->
        <div v-if="kodeTampil.length" class="hanya-cetak">
            <div v-for="k in kodeTampil" :key="'c' + k.nisn" class="slip">
                <p class="slip-kop">Portal Wali Santri — PP An-Nur Sidoarjo</p>
                <p class="slip-nama">{{ k.nama }}</p>
                <table class="slip-data">
                    <tr><td>NISN</td><td><b>{{ k.nisn }}</b></td></tr>
                    <tr><td>Kode {{ k.tipe === 'reset' ? 'reset' : 'aktivasi' }}</td><td class="slip-kode">{{ k.kode }}</td></tr>
                    <tr><td>Berlaku sampai</td><td>{{ k.sampai }}</td></tr>
                </table>
                <p class="slip-cara">
                    Buka <b>myannur.id/santri</b> → <b>Aktivasi akun</b> → masukkan NISN dan kode di atas,
                    lalu buat password sendiri. Kode hanya bisa dipakai sekali.
                    Jangan berikan kode ini kepada siapa pun selain wali santri yang bersangkutan.
                </p>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    santri:      { type: Array, default: () => [] },
    ringkas:     { type: Object, default: () => ({}) },
    opsiKelas:   { type: Array, default: () => [] },
    filter:      { type: Object, default: () => ({}) },
    hariBerlaku: { type: Number, default: 14 },
})

const page = usePage()
const sibuk = ref(false)
const tersalin = ref(false)
const kodeTampil = ref([])
const f = ref({ cari: props.filter.cari || '', kelas: props.filter.kelas || '' })

/* Kode datang lewat flash session, dan hanya ada di sana SATU KALI.
   Disalin ke state lokal supaya tidak hilang saat daftar disegarkan. */
watch(() => page.props.flash, (flash) => {
    if (flash?.kodeBaru) kodeTampil.value = [flash.kodeBaru]
    else if (flash?.kodeMassal?.length) kodeTampil.value = flash.kodeMassal
}, { immediate: true, deep: true })

const belumAktifTampil = computed(() => props.santri.filter((s) => !s.aktif))

const kartu = computed(() => [
    { label: 'Santri aktif', nilai: props.ringkas.total ?? 0, kelas: 'bg-gray-100 text-gray-700' },
    { label: 'Akun wali aktif', nilai: props.ringkas.aktif ?? 0, kelas: 'bg-emerald-50 text-emerald-700' },
    { label: 'Belum aktif', nilai: props.ringkas.belum ?? 0, kelas: 'bg-amber-50 text-amber-700' },
    { label: 'Kode masih berlaku', nilai: props.ringkas.kode_hidup ?? 0, kelas: 'bg-indigo-50 text-indigo-700' },
])

function terbitkan(s) {
    sibuk.value = true
    router.post(route('admin.smart-education.akun-wali.terbitkan', s.id),
        { tipe: s.aktif ? 'reset' : 'aktivasi' },
        { preserveScroll: true, onFinish: () => { sibuk.value = false } })
}

async function terbitkanMassal() {
    const n = belumAktifTampil.value.length
    if (!(await confirm({
        title: `Terbitkan ${n} kode aktivasi?`,
        body: 'Kode hanya bisa dibaca sekali. Pastikan Anda siap mencetak atau menyalinnya sekarang.',
        confirmLabel: 'Ya, terbitkan',
    }))) return

    sibuk.value = true
    router.post(route('admin.smart-education.akun-wali.massal'),
        { santri: belumAktifTampil.value.map((s) => s.id) },
        { preserveScroll: true, onFinish: () => { sibuk.value = false } })
}

async function cabut(s) {
    if (!(await confirm({ title: `Cabut kode milik ${s.nama}?`,
        body: 'Slip yang sudah dibagikan tidak bisa dipakai lagi.', confirmLabel: 'Ya, cabut' }))) return
    router.post(route('admin.smart-education.akun-wali.cabut', s.id), {}, { preserveScroll: true })
}

async function nonaktifkan(s) {
    if (!(await confirm({
        title: `Nonaktifkan akun wali ${s.nama}?`,
        body: 'Password dihapus dan wali langsung keluar dari semua perangkat. Untuk membukanya lagi perlu kode aktivasi baru.',
        variant: 'danger', confirmLabel: 'Ya, nonaktifkan',
    }))) return
    router.post(route('admin.smart-education.akun-wali.nonaktif', s.id), {}, { preserveScroll: true })
}

function salinSemua() {
    const teks = kodeTampil.value
        .map((k) => `${k.nama}\tNISN ${k.nisn}\t${k.kode}\tberlaku s/d ${k.sampai}`).join('\n')
    navigator.clipboard?.writeText(teks).then(() => {
        tersalin.value = true
        setTimeout(() => { tersalin.value = false }, 2500)
    })
}

const cetak = () => window.print()

function saring() {
    router.get(route('admin.smart-education.akun-wali.index'), f.value,
        { preserveState: true, preserveScroll: true, replace: true })
}
function bersihkan() { f.value = { cari: '', kelas: '' }; saring() }

const labelKode = (k) => ({ berlaku: 'Berlaku', terpakai: 'Terpakai', dicabut: 'Dicabut', kedaluwarsa: 'Kedaluwarsa' }[k] || k)
const warnaKode = (k) => ({
    berlaku: 'text-indigo-600', terpakai: 'text-emerald-600',
    dicabut: 'text-gray-400', kedaluwarsa: 'text-amber-600',
}[k] || 'text-gray-500')
</script>

<style scoped>
/* Slip hanya ada di atas kertas: di layar ia tersembunyi, dan saat mencetak
   justru seluruh antarmuka admin yang disembunyikan. */
.hanya-cetak { display: none; }

@media print {
    .no-print { display: none !important; }
    .hanya-cetak { display: block; }

    .slip {
        border: 1px dashed #999;
        padding: 14mm 12mm;
        margin-bottom: 6mm;
        /* Satu slip tidak boleh terbelah dua halaman — yang terpotong justru
           kodenya, dan slip setengah tidak ada gunanya. */
        break-inside: avoid;
        page-break-inside: avoid;
        font-family: system-ui, sans-serif;
    }
    .slip-kop { font-size: 10pt; color: #444; margin: 0 0 6mm; }
    .slip-nama { font-size: 14pt; font-weight: 700; margin: 0 0 4mm; }
    .slip-data { font-size: 11pt; border-collapse: collapse; margin-bottom: 5mm; }
    .slip-data td { padding: 1mm 6mm 1mm 0; vertical-align: top; }
    .slip-kode { font-family: ui-monospace, monospace; font-size: 18pt; font-weight: 700; letter-spacing: .12em; }
    .slip-cara { font-size: 9.5pt; line-height: 1.5; color: #333; margin: 0; max-width: 150mm; }
}
</style>

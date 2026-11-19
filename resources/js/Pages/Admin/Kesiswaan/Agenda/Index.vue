<template>
    <AdminLayout>
        <Head title="Agenda Santri" />

        <div class="max-w-6xl mx-auto px-4 py-6 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h1 class="text-xl font-bold text-gray-800">Agenda Santri</h1>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Kegiatan yang mengundang kehadiran <b>wali santri</b>. Kehadiran dicatat dengan
                        memindai QR di akun wali — sekali untuk undangan, dua kali untuk penjengukan
                        (menjemput dan mengembalikan).
                    </p>
                </div>
                <button @click="buka()"
                    class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shrink-0">
                    Buat Agenda
                </button>
            </div>

            <div v-if="agenda.length" class="grid gap-3">
                <div v-for="a in agenda" :key="a.id"
                    class="bg-white rounded-2xl border p-4 flex flex-col gap-3"
                    :class="a.status === 'terbit' ? 'border-indigo-300 ring-2 ring-indigo-100' : 'border-gray-200'">

                    <div class="flex items-start justify-between gap-3 flex-wrap">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                    :class="a.jenis === 'penjengukan' ? 'bg-amber-50 text-amber-700 border border-amber-200'
                                                                       : 'bg-indigo-50 text-indigo-700'">
                                    {{ a.jenis === 'penjengukan' ? 'PENJENGUKAN' : 'UNDANGAN' }}
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="warnaStatus(a.status)">
                                    {{ labelStatus(a.status) }}
                                </span>
                            </div>
                            <p class="font-semibold text-gray-800">{{ a.judul }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">
                                {{ a.tanggal_teks }}
                                <span v-if="a.jam_mulai"> · {{ a.jam_mulai }}<span v-if="a.jam_selesai">–{{ a.jam_selesai }}</span></span>
                                <span v-if="a.lokasi"> · {{ a.lokasi }}</span>
                            </p>
                            <p v-if="a.jenis === 'penjengukan' && a.batas_kembali" class="text-xs text-amber-700 mt-0.5">
                                Batas kembali {{ a.batas_kembali }} — lewat dari itu dihitung terlambat.
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <Link :href="route('admin.agenda.show', a.id)"
                                class="px-3 py-2 rounded-lg bg-gray-100 hover:bg-gray-200 text-xs font-semibold text-gray-700">
                                Buka &amp; Pindai
                            </Link>
                            <button @click="buka(a)" class="px-3 py-2 rounded-lg text-xs font-semibold text-gray-500 hover:bg-gray-100">
                                Edit
                            </button>
                        </div>
                    </div>

                    <!-- Draf memperlihatkan PERKIRAAN; setelah terbit angkanya nyata. -->
                    <div class="flex items-center gap-4 flex-wrap text-xs text-gray-600 border-t border-gray-100 pt-3">
                        <span v-if="a.status === 'draf'" class="text-gray-500">
                            Akan mengundang <b>{{ a.jumlah_sasaran }}</b> wali santri
                        </span>
                        <template v-else>
                            <span><b>{{ a.rekap.datang }}</b>/{{ a.rekap.total }} wali datang</span>
                            <span v-if="a.rekap.dijemput" class="text-amber-700 font-semibold">
                                {{ a.rekap.dijemput }} belum dikembalikan
                            </span>
                            <span v-if="a.rekap.terlambat" class="text-red-600 font-semibold">
                                {{ a.rekap.terlambat }} terlambat
                            </span>
                            <span v-if="a.rekap.tidak_hadir">{{ a.rekap.tidak_hadir }} tidak hadir</span>
                        </template>
                        <span v-if="a.petugas_nama.length" class="text-gray-400">
                            Petugas: {{ a.petugas_nama.join(', ') }}
                        </span>
                    </div>
                </div>
            </div>

            <div v-else class="bg-white rounded-2xl border border-gray-200 py-16 text-center">
                <p class="text-sm text-gray-400">Belum ada agenda. Klik "Buat Agenda" untuk memulai.</p>
            </div>
        </div>

        <!-- ══ Modal formulir ══ -->
        <Transition name="modal">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4">
                <div class="absolute inset-0 bg-black/40" @click="showModal = false"></div>
                <div class="relative bg-white w-full sm:max-w-2xl rounded-t-3xl sm:rounded-2xl max-h-[92vh] overflow-y-auto">
                    <div class="px-6 py-4 border-b border-gray-100 sticky top-0 bg-white z-10">
                        <h2 class="font-bold text-gray-800">{{ form.id ? 'Edit Agenda' : 'Buat Agenda' }}</h2>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Jenis Agenda</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button v-for="j in JENIS" :key="j.nilai" type="button" @click="form.jenis = j.nilai"
                                    :class="['px-3 py-3 rounded-xl border text-left transition-colors',
                                        form.jenis === j.nilai ? 'border-indigo-400 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50']">
                                    <span class="block text-sm font-semibold text-gray-800">{{ j.label }}</span>
                                    <span class="block text-[11px] text-gray-500 leading-snug mt-0.5">{{ j.ket }}</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Judul</label>
                            <input v-model="form.judul" type="text" placeholder="mis. Penjengukan Wali November"
                                :class="inp(form.errors.judul)" />
                            <p v-if="form.errors.judul" class="text-xs text-red-600 mt-1">{{ form.errors.judul }}</p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal</label>
                                <input v-model="form.tanggal" type="date" :class="inp(form.errors.tanggal)" />
                                <p v-if="form.errors.tanggal" class="text-xs text-red-600 mt-1">{{ form.errors.tanggal }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Lokasi</label>
                                <input v-model="form.lokasi" type="text" placeholder="Aula / Masjid" :class="inp()" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Jam mulai</label>
                                <input v-model="form.jam_mulai" type="time" :class="inp()" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Jam selesai</label>
                                <input v-model="form.jam_selesai" type="time" :class="inp()" />
                            </div>
                        </div>

                        <!-- Batas kembali hanya berarti bagi penjengukan. -->
                        <div v-if="form.jenis === 'penjengukan'"
                            class="rounded-xl border border-amber-200 bg-amber-50 p-3 space-y-3">
                            <label class="flex items-start gap-2.5 cursor-pointer">
                                <input type="checkbox" v-model="form.wajib_kembali" class="mt-0.5 w-4 h-4 rounded text-amber-600" />
                                <span>
                                    <span class="block text-sm font-medium text-gray-800">Santri harus dikembalikan hari ini</span>
                                    <span class="block text-[11px] text-gray-600">
                                        Dipindai dua kali: saat menjemput dan saat mengembalikan.
                                        Lepas centang bila santri dibawa pulang lebih dari sehari.
                                    </span>
                                </span>
                            </label>

                            <div v-if="form.wajib_kembali">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Batas jam kembali</label>
                                <input v-model="form.batas_kembali" type="time" class="w-40 px-3 py-2 rounded-lg border border-amber-300 text-sm" />
                                <p class="text-[11px] text-gray-600 mt-1">
                                    Pengembalian setelah jam ini dicatat terlambat beserta selisih menitnya.
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Keterangan</label>
                            <textarea v-model="form.deskripsi" rows="3"
                                placeholder="Informasi yang perlu dibaca wali santri…" :class="inp()"></textarea>
                        </div>

                        <!-- ══ Sasaran ══ -->
                        <div class="rounded-xl border border-gray-200 overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 border-b border-gray-100">
                                <p class="text-sm font-semibold text-gray-700">Diundang</p>
                                <p class="text-[11px] text-gray-400">Boleh dicampur: kelas, jenjang, dan santri tertentu sekaligus.</p>
                            </div>

                            <div class="p-3 space-y-3">
                                <label class="flex items-center gap-2.5 px-3 py-2 rounded-lg border cursor-pointer"
                                    :class="form.sasaran_semua ? 'border-indigo-300 bg-indigo-50' : 'border-gray-200'">
                                    <input type="checkbox" v-model="form.sasaran_semua" class="w-4 h-4 rounded text-indigo-600" />
                                    <span class="text-sm text-gray-800">Semua santri aktif</span>
                                </label>

                                <template v-if="!form.sasaran_semua">
                                    <div>
                                        <p class="text-xs font-semibold text-gray-600 mb-1.5">Jenjang</p>
                                        <div class="flex flex-wrap gap-1.5">
                                            <button v-for="j in JENJANG" :key="j.nilai" type="button"
                                                @click="pilihan(form.sasaran_jenjang, j.nilai)" :class="pil(form.sasaran_jenjang.includes(j.nilai))">
                                                {{ j.label }}
                                            </button>
                                        </div>
                                    </div>

                                    <div>
                                        <p class="text-xs font-semibold text-gray-600 mb-1.5">Kelas</p>
                                        <div class="flex flex-wrap gap-1.5">
                                            <button v-for="k in opsiKelas" :key="k.id" type="button"
                                                @click="pilihan(form.sasaran_kelas, k.id)" :class="pil(form.sasaran_kelas.includes(k.id))">
                                                {{ k.nama }} <span class="opacity-60">· {{ k.jenis }}</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div>
                                        <div class="flex items-center justify-between mb-1.5">
                                            <p class="text-xs font-semibold text-gray-600">Santri tertentu</p>
                                            <span v-if="form.sasaran_santri.length" class="text-[11px] font-semibold text-indigo-600">
                                                {{ form.sasaran_santri.length }} dipilih
                                            </span>
                                        </div>
                                        <input v-model="cariSantri" type="search" placeholder="Cari nama atau NISN…"
                                            class="w-full px-3 py-2 rounded-lg border border-gray-200 text-sm mb-2" />
                                        <div class="max-h-44 overflow-y-auto rounded-lg border border-gray-100 divide-y divide-gray-50">
                                            <label v-for="x in santriTampil" :key="x.id"
                                                class="flex items-center gap-2.5 px-3 py-2 cursor-pointer hover:bg-gray-50">
                                                <input type="checkbox" :checked="form.sasaran_santri.includes(x.id)"
                                                    @change="pilihan(form.sasaran_santri, x.id)" class="w-4 h-4 rounded text-indigo-600" />
                                                <span class="min-w-0 flex-1">
                                                    <span class="block text-sm text-gray-800 truncate">{{ x.nama }}</span>
                                                    <span class="block text-[11px] text-gray-400">{{ x.nisn || '—' }}</span>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </template>

                                <p v-if="!adaSasaran" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                                    Belum ada yang diundang — agenda tidak bisa diterbitkan sebelum sasarannya diisi.
                                </p>
                            </div>
                        </div>

                        <!-- ══ Petugas ══ -->
                        <div class="rounded-xl border border-gray-200 p-3">
                            <p class="text-sm font-semibold text-gray-700">Guru petugas pemindai</p>
                            <p class="text-[11px] text-gray-400 mb-2">
                                Guru yang dipilih bisa memindai agenda ini dari HP lewat PWA guru.
                                Haknya hanya berlaku untuk agenda ini.
                            </p>
                            <input v-model="cariPetugas" type="search" placeholder="Cari nama guru…"
                                class="w-full px-3 py-2 rounded-lg border border-gray-200 text-sm mb-2" />
                            <div class="max-h-36 overflow-y-auto rounded-lg border border-gray-100 divide-y divide-gray-50">
                                <label v-for="g in petugasTampil" :key="g.id"
                                    class="flex items-center gap-2.5 px-3 py-2 cursor-pointer hover:bg-gray-50">
                                    <input type="checkbox" :checked="form.petugas.includes(g.id)"
                                        @change="pilihan(form.petugas, g.id)" class="w-4 h-4 rounded text-indigo-600" />
                                    <span class="text-sm text-gray-800 truncate">{{ g.nama }}</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-between gap-3 sticky bottom-0">
                        <button v-if="form.id" @click="hapus" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-red-600 hover:bg-red-50">
                            Hapus
                        </button>
                        <div class="flex gap-3 ml-auto">
                            <button @click="showModal = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-100">Batal</button>
                            <button @click="simpan" :disabled="form.processing"
                                class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-60">
                                {{ form.processing ? 'Menyimpan…' : 'Simpan' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>
    </AdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, Link, useForm, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    agenda:      { type: Array, default: () => [] },
    opsiKelas:   { type: Array, default: () => [] },
    opsiSantri:  { type: Array, default: () => [] },
    opsiPetugas: { type: Array, default: () => [] },
})

const JENIS = [
    { nilai: 'undangan',    label: 'Undangan',    ket: 'Wali datang, dipindai sekali. Wisuda, rapat wali, pengajian.' },
    { nilai: 'penjengukan', label: 'Penjengukan', ket: 'Wali menjemput lalu mengembalikan. Dipindai dua kali.' },
]
const JENJANG = [{ nilai: 'smp', label: 'SMP' }, { nilai: 'ma', label: 'MA / SMA' }]

const showModal = ref(false)
const cariSantri = ref('')
const cariPetugas = ref('')

const form = useForm({
    id: null, judul: '', jenis: 'undangan', deskripsi: '', lokasi: '',
    tanggal: new Date().toISOString().slice(0, 10),
    jam_mulai: '', jam_selesai: '', batas_kembali: '', wajib_kembali: true,
    sasaran_semua: false, sasaran_santri: [], sasaran_kelas: [], sasaran_jenjang: [],
    petugas: [],
})

/** Yang sudah dipilih SELALU ikut tampil — kalau tidak, pilihan seolah hilang
 *  begitu kotak cari diketik. */
const saring = (daftar, q, terpilih, kunci) => {
    const cari = q.trim().toLowerCase()
    const cocok = cari
        ? daftar.filter((x) => x.nama.toLowerCase().includes(cari) || String(x.nisn || '').includes(cari))
        : daftar
    const dipilih = daftar.filter((x) => terpilih.includes(x[kunci]))
    return [...dipilih, ...cocok.filter((x) => !terpilih.includes(x[kunci]))].slice(0, 60)
}
const santriTampil  = computed(() => saring(props.opsiSantri, cariSantri.value, form.sasaran_santri, 'id'))
const petugasTampil = computed(() => saring(props.opsiPetugas, cariPetugas.value, form.petugas, 'id'))

const adaSasaran = computed(() => form.sasaran_semua
    || form.sasaran_santri.length || form.sasaran_kelas.length || form.sasaran_jenjang.length)

function pilihan(daftar, nilai) {
    const i = daftar.indexOf(nilai)
    i === -1 ? daftar.push(nilai) : daftar.splice(i, 1)
}

function buka(a = null) {
    if (a) {
        form.id = a.id; form.judul = a.judul; form.jenis = a.jenis
        form.deskripsi = a.deskripsi || ''; form.lokasi = a.lokasi || ''
        form.tanggal = a.tanggal; form.jam_mulai = a.jam_mulai || ''
        form.jam_selesai = a.jam_selesai || ''; form.batas_kembali = a.batas_kembali || ''
        form.wajib_kembali = a.wajib_kembali
        form.sasaran_semua = a.sasaran.semua
        // Disalin, bukan dirujuk: tanpa ini centang langsung mengubah daftar
        // di belakangnya walau admin menekan Batal.
        form.sasaran_santri = [...a.sasaran.santri]
        form.sasaran_kelas = [...a.sasaran.kelas]
        form.sasaran_jenjang = [...a.sasaran.jenjang]
        form.petugas = [...a.petugas]
    } else {
        form.reset(); form.id = null
    }
    form.clearErrors()
    cariSantri.value = ''; cariPetugas.value = ''
    showModal.value = true
}

function simpan() {
    const opts = { preserveScroll: true, onSuccess: () => { showModal.value = false } }
    form.id ? form.put(route('admin.agenda.update', form.id), opts)
            : form.post(route('admin.agenda.store'), opts)
}

async function hapus() {
    if (!(await confirm({ title: `Hapus agenda "${form.judul}"?`, variant: 'danger', irreversible: true, confirmLabel: 'Ya, Hapus' }))) return
    router.delete(route('admin.agenda.destroy', form.id), { onSuccess: () => { showModal.value = false } })
}

const labelStatus = (s) => ({ draf: 'DRAF', terbit: 'BERJALAN', selesai: 'SELESAI', batal: 'DIBATALKAN' }[s] || s)
const warnaStatus = (s) => ({
    draf: 'bg-gray-100 text-gray-600',
    terbit: 'bg-emerald-500 text-white',
    selesai: 'bg-slate-200 text-slate-700',
    batal: 'bg-red-50 text-red-600 border border-red-200',
}[s] || 'bg-gray-100 text-gray-600')

const inp = (e) => [
    'w-full px-4 py-2.5 rounded-xl border text-sm focus:outline-none focus:ring-2 transition-all bg-white',
    e ? 'border-red-300 focus:ring-red-100' : 'border-gray-200 focus:border-indigo-500 focus:ring-indigo-100',
]
const pil = (aktif) => ['px-3 py-1.5 rounded-lg text-xs font-semibold border transition-colors',
    aktif ? 'bg-indigo-600 border-indigo-600 text-white' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50']
</script>

<style scoped>
.modal-enter-active, .modal-leave-active { transition: opacity .2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>

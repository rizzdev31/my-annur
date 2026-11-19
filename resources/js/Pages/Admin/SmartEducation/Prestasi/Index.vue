<template>
    <AdminLayout>
        <Head title="Prestasi Santri" />

        <div class="max-w-6xl mx-auto px-4 py-6 space-y-5">
            <div class="flex items-start justify-between gap-4 flex-wrap">
                <div>
                    <h1 class="text-xl font-bold text-gray-800">Prestasi Santri</h1>
                    <p class="text-sm text-gray-500 mt-0.5">
                        Penghargaan yang diraih santri. Satu prestasi bisa diisi <b>satu santri</b>
                        (perorangan) atau <b>beberapa sekaligus</b> (tim) — fotonya cukup diunggah sekali
                        dan muncul di PWA seluruh anggotanya.
                    </p>
                </div>
                <button @click="buka()"
                    class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shrink-0">
                    Catat Prestasi
                </button>
            </div>

            <!-- ══ Ringkasan ══ -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                <div v-for="k in kartuRingkas" :key="k.label" class="rounded-xl px-4 py-3" :class="k.kelas">
                    <p class="text-xl font-bold leading-none">{{ k.nilai }}</p>
                    <p class="text-[11px] mt-1 opacity-80">{{ k.label }}</p>
                </div>
            </div>

            <!-- ══ Saringan ══ -->
            <div class="bg-white rounded-2xl border border-gray-200 p-3 flex gap-2 flex-wrap items-center">
                <input v-model="f.cari" @keyup.enter="saring" type="search" placeholder="Cari judul, penyelenggara, atau nama santri…"
                    class="flex-1 min-w-[200px] px-3 py-2 rounded-lg border border-gray-200 text-sm" />
                <select v-model="f.kategori" @change="saring" class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
                    <option value="">Semua kategori</option>
                    <option v-for="(l, v) in opsi.kategori" :key="v" :value="v">{{ l }}</option>
                </select>
                <select v-model="f.tingkat" @change="saring" class="px-3 py-2 rounded-lg border border-gray-200 text-sm">
                    <option value="">Semua tingkat</option>
                    <option v-for="(l, v) in opsi.tingkat" :key="v" :value="v">{{ l }}</option>
                </select>
                <button v-if="adaSaringan" @click="bersihkan" class="px-3 py-2 text-sm text-gray-500 hover:text-gray-700">Bersihkan</button>
            </div>

            <!-- ══ Daftar ══ -->
            <div v-if="prestasi.length" class="grid gap-3">
                <div v-for="p in prestasi" :key="p.id" class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
                    <div class="flex gap-4 p-4">
                        <img v-if="p.foto.length" :src="p.foto[0].url" :alt="p.judul"
                            class="w-24 h-24 rounded-xl object-cover shrink-0 bg-gray-100" />
                        <div v-else class="w-24 h-24 rounded-xl bg-gray-50 border border-dashed border-gray-200 grid place-items-center shrink-0">
                            <span class="text-[10px] text-gray-400">tanpa foto</span>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 flex-wrap mb-1">
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                    :class="juara(p) ? 'bg-amber-400 text-amber-950' : 'bg-emerald-50 text-emerald-700'">
                                    {{ p.peringkat_label }}
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700">{{ p.tingkat_label }}</span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">{{ p.kategori_label }}</span>
                                <span v-if="p.tim" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-sky-50 text-sky-700">
                                    TIM · {{ p.santri.length }} santri
                                </span>
                                <span v-if="p.sumber === 'guru'" class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">
                                    dari guru
                                </span>
                            </div>

                            <p class="font-semibold text-gray-800">{{ p.judul }}</p>
                            <p class="text-xs text-gray-500 mt-0.5">
                                {{ p.tanggal_teks }}
                                <span v-if="p.penyelenggara"> · {{ p.penyelenggara }}</span>
                                <span v-if="p.tempat"> · {{ p.tempat }}</span>
                            </p>
                            <p class="text-xs text-gray-600 mt-1.5">
                                {{ p.santri.map(s => s.nama + (s.peran ? ` (${s.peran})` : '')).join(', ') }}
                            </p>

                            <div class="flex items-center gap-3 mt-2 text-[11px]">
                                <span v-if="p.foto.length" class="text-gray-400">{{ p.foto.length }} foto</span>
                                <a v-if="p.sertifikat_url" :href="p.sertifikat_url" target="_blank" rel="noopener"
                                    class="text-indigo-600 font-semibold hover:underline">Sertifikat</a>
                                <span v-if="p.dicatat_oleh" class="text-gray-400">dicatat {{ p.dicatat_oleh }}</span>
                                <button @click="buka(p)" class="ml-auto text-gray-500 hover:text-amber-600 font-semibold">Edit</button>
                                <button @click="hapus(p)" class="text-gray-400 hover:text-red-500 font-semibold">Hapus</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else class="bg-white rounded-2xl border border-gray-200 py-16 text-center">
                <p class="text-sm text-gray-400">
                    {{ adaSaringan ? 'Tidak ada prestasi yang cocok dengan saringan.' : 'Belum ada prestasi tercatat. Klik "Catat Prestasi" untuk memulai.' }}
                </p>
            </div>
        </div>

        <!-- ══ Modal ══ -->
        <Transition name="modal">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center">
                <div class="absolute inset-0 bg-black/40" @click="showModal = false"></div>
                <div class="relative bg-white w-full sm:max-w-2xl sm:rounded-2xl rounded-t-3xl max-h-[92vh] overflow-y-auto">
                    <div class="px-6 py-4 border-b border-gray-100 sticky top-0 bg-white z-10">
                        <h2 class="font-bold text-gray-800">{{ form.id ? 'Edit Prestasi' : 'Catat Prestasi' }}</h2>
                    </div>

                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Judul prestasi</label>
                            <input v-model="form.judul" type="text" placeholder="mis. Juara 1 MTQ Tingkat Kabupaten"
                                :class="inp(form.errors.judul)" />
                            <p v-if="form.errors.judul" class="text-xs text-red-600 mt-1">{{ form.errors.judul }}</p>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Peringkat</label>
                                <select v-model="form.peringkat" :class="inp(form.errors.peringkat)">
                                    <option v-for="(l, v) in opsi.peringkat" :key="v" :value="v">{{ l }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tingkat</label>
                                <select v-model="form.tingkat" :class="inp(form.errors.tingkat)">
                                    <option v-for="(l, v) in opsi.tingkat" :key="v" :value="v">{{ l }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Kategori</label>
                                <select v-model="form.kategori" :class="inp(form.errors.kategori)">
                                    <option v-for="(l, v) in opsi.kategori" :key="v" :value="v">{{ l }}</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal</label>
                                <input v-model="form.tanggal" type="date" :class="inp(form.errors.tanggal)" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Penyelenggara</label>
                                <input v-model="form.penyelenggara" type="text" placeholder="Kemenag / Dispora…" :class="inp()" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tempat</label>
                                <input v-model="form.tempat" type="text" placeholder="Islamic Center" :class="inp()" />
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">
                                Deskripsi <span class="text-gray-400">(dibaca wali santri)</span>
                            </label>
                            <textarea v-model="form.deskripsi" rows="3"
                                placeholder="Ceritakan lombanya: cabang apa, melawan berapa peserta, pencapaian khususnya…"
                                :class="inp()"></textarea>
                        </div>

                        <!-- ══ Santri penerima ══ -->
                        <div class="rounded-xl border border-gray-200 overflow-hidden">
                            <div class="px-3 py-2 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                                <div>
                                    <p class="text-sm font-semibold text-gray-700">Santri penerima</p>
                                    <p class="text-[11px] text-gray-400">
                                        Pilih satu untuk perorangan, atau beberapa untuk prestasi tim.
                                    </p>
                                </div>
                                <span v-if="form.santri.length" class="text-[11px] font-semibold text-indigo-600 shrink-0">
                                    {{ form.santri.length }} dipilih
                                </span>
                            </div>

                            <!-- Yang sudah dipilih ditampilkan terpisah supaya tim besar
                                 tidak perlu dicari ulang di dalam daftar panjang. -->
                            <div v-if="form.santri.length" class="px-3 pt-3 space-y-1.5">
                                <div v-for="id in form.santri" :key="id"
                                    class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg bg-indigo-50">
                                    <span class="text-sm text-gray-800 truncate flex-1">{{ namaSantri(id) }}</span>
                                    <input v-model="form.peran[id]" type="text" placeholder="peran (opsional)"
                                        class="w-36 px-2 py-1 rounded border border-indigo-200 text-xs bg-white" />
                                    <button type="button" @click="pilihan(form.santri, id)"
                                        class="text-gray-400 hover:text-red-500 text-xs font-bold px-1">✕</button>
                                </div>
                            </div>

                            <div class="p-3">
                                <input v-model="cariSantri" type="search" placeholder="Cari nama atau NISN…"
                                    class="w-full px-3 py-2 rounded-lg border border-gray-200 text-sm mb-2" />
                                <div class="max-h-44 overflow-y-auto rounded-lg border border-gray-100 divide-y divide-gray-50">
                                    <label v-for="x in santriTampil" :key="x.id"
                                        class="flex items-center gap-2.5 px-3 py-2 cursor-pointer hover:bg-gray-50">
                                        <input type="checkbox" :checked="form.santri.includes(x.id)"
                                            @change="pilihan(form.santri, x.id)" class="w-4 h-4 rounded text-indigo-600" />
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-sm text-gray-800 truncate">{{ x.nama }}</span>
                                            <span class="block text-[11px] text-gray-400">{{ x.nisn || '—' }}</span>
                                        </span>
                                    </label>
                                    <p v-if="!santriTampil.length" class="px-3 py-4 text-xs text-gray-400 text-center">
                                        Tidak ada santri yang cocok.
                                    </p>
                                </div>
                            </div>

                            <p v-if="form.errors.santri" class="px-3 pb-3 text-xs text-red-600">{{ form.errors.santri }}</p>
                        </div>

                        <!-- ══ Foto & sertifikat ══ -->
                        <div class="rounded-xl border border-gray-200 p-3 space-y-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-700">Foto dokumentasi</p>
                                <p class="text-[11px] text-gray-400 mb-2">
                                    Maksimum {{ opsi.maks_foto }} foto. Otomatis dikecilkan ke lebar 1280px
                                    supaya ringan dibuka wali lewat data seluler.
                                </p>

                                <div v-if="fotoLama.length" class="flex gap-2 flex-wrap mb-2">
                                    <div v-for="f in fotoLama" :key="f.id" class="relative">
                                        <img :src="f.url" alt="" class="w-20 h-20 rounded-lg object-cover"
                                            :class="form.hapus_foto.includes(f.id) ? 'opacity-30' : ''" />
                                        <button type="button" @click="pilihan(form.hapus_foto, f.id)"
                                            class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-white border border-gray-200 text-[10px] font-bold grid place-items-center"
                                            :class="form.hapus_foto.includes(f.id) ? 'text-emerald-600' : 'text-red-500'">
                                            {{ form.hapus_foto.includes(f.id) ? '↺' : '✕' }}
                                        </button>
                                    </div>
                                </div>

                                <input type="file" accept="image/*" multiple @change="pilihFoto"
                                    class="block w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700" />
                                <p v-if="form.foto.length" class="text-[11px] text-gray-500 mt-1">
                                    {{ form.foto.length }} foto baru siap diunggah
                                </p>
                            </div>

                            <div class="border-t border-gray-100 pt-3">
                                <p class="text-sm font-semibold text-gray-700">Sertifikat <span class="text-gray-400 font-normal">(opsional)</span></p>
                                <p class="text-[11px] text-gray-400 mb-2">Gambar atau PDF. Wali bisa membukanya dari PWA.</p>
                                <input type="file" accept="image/*,application/pdf" @change="form.sertifikat = $event.target.files?.[0] || null"
                                    class="block w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-gray-100 file:text-gray-700" />
                                <p v-if="sertifikatLama" class="text-[11px] text-gray-500 mt-1">Saat ini: {{ sertifikatLama }}</p>
                            </div>
                        </div>

                        <p class="text-[11px] text-gray-500">
                            Begitu disimpan, prestasi langsung tampil di PWA wali dan
                            <b>wali santri yang baru ditambahkan</b> menerima notifikasi.
                            Menyunting judul atau menambah foto tidak mengirim notifikasi ulang.
                        </p>
                    </div>

                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex justify-end gap-3 sticky bottom-0">
                        <button @click="showModal = false" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-gray-600 hover:bg-gray-100">Batal</button>
                        <button @click="simpan" :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-60">
                            {{ form.processing ? 'Menyimpan…' : 'Simpan' }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </AdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, useForm, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    prestasi:   { type: Array, default: () => [] },
    ringkas:    { type: Object, default: () => ({}) },
    opsi:       { type: Object, required: true },
    opsiSantri: { type: Array, default: () => [] },
    filter:     { type: Object, default: () => ({}) },
})

const showModal = ref(false)
const cariSantri = ref('')
const fotoLama = ref([])
const sertifikatLama = ref(null)

const f = ref({
    cari: props.filter.cari || '',
    kategori: props.filter.kategori || '',
    tingkat: props.filter.tingkat || '',
})
const adaSaringan = computed(() => !!(f.value.cari || f.value.kategori || f.value.tingkat))

const form = useForm({
    id: null, judul: '', deskripsi: '', kategori: 'akademik',
    tingkat: 'pesantren', peringkat: 'juara_1',
    penyelenggara: '', tempat: '', tanggal: new Date().toISOString().slice(0, 10),
    santri: [], peran: {}, foto: [], sertifikat: null, hapus_foto: [],
})

const santriTampil = computed(() => {
    const q = cariSantri.value.trim().toLowerCase()
    const cocok = q
        ? props.opsiSantri.filter((x) => x.nama.toLowerCase().includes(q) || String(x.nisn || '').includes(q))
        : props.opsiSantri
    // Yang sudah dipilih punya daftarnya sendiri di atas, jadi di sini
    // disembunyikan agar tidak muncul dua kali.
    return cocok.filter((x) => !form.santri.includes(x.id)).slice(0, 60)
})

const namaSantri = (id) => props.opsiSantri.find((x) => x.id === id)?.nama || `#${id}`
const juara = (p) => ['juara_1', 'juara_2', 'juara_3'].includes(p.peringkat)

function pilihan(daftar, nilai) {
    const i = daftar.indexOf(nilai)
    i === -1 ? daftar.push(nilai) : daftar.splice(i, 1)
}

function pilihFoto(e) {
    form.foto = Array.from(e.target.files || [])
}

function buka(p = null) {
    if (p) {
        form.id = p.id; form.judul = p.judul; form.deskripsi = p.deskripsi || ''
        form.kategori = p.kategori; form.tingkat = p.tingkat; form.peringkat = p.peringkat
        form.penyelenggara = p.penyelenggara || ''; form.tempat = p.tempat || ''
        form.tanggal = p.tanggal
        // Disalin, bukan dirujuk: tanpa ini centang langsung mengubah daftar
        // di belakangnya walau admin menekan Batal.
        form.santri = p.santri.map((s) => s.id)
        form.peran = Object.fromEntries(p.santri.map((s) => [s.id, s.peran || '']))
        fotoLama.value = [...p.foto]
        sertifikatLama.value = p.sertifikat_nama
    } else {
        form.reset(); form.id = null
        fotoLama.value = []
        sertifikatLama.value = null
    }
    form.foto = []; form.sertifikat = null; form.hapus_foto = []
    form.clearErrors()
    cariSantri.value = ''
    showModal.value = true
}

function simpan() {
    const opts = {
        preserveScroll: true, forceFormData: true,
        onSuccess: () => { showModal.value = false },
    }
    // POST untuk keduanya — PUT tidak membawa unggahan berkas.
    form.id ? form.post(route('admin.smart-education.prestasi.update', form.id), opts)
            : form.post(route('admin.smart-education.prestasi.store'), opts)
}

async function hapus(p) {
    if (!(await confirm({
        title: `Hapus prestasi "${p.judul}"?`,
        body: 'Foto dan sertifikatnya ikut terhapus, dan prestasi ini hilang dari PWA seluruh santri penerimanya.',
        variant: 'danger', irreversible: true, confirmLabel: 'Ya, Hapus',
    }))) return
    router.delete(route('admin.smart-education.prestasi.destroy', p.id), { preserveScroll: true })
}

function saring() {
    router.get(route('admin.smart-education.prestasi.index'), f.value,
        { preserveState: true, preserveScroll: true, replace: true })
}
function bersihkan() {
    f.value = { cari: '', kategori: '', tingkat: '' }
    saring()
}

const kartuRingkas = computed(() => [
    { label: 'Total prestasi', nilai: props.ringkas.total ?? 0, kelas: 'bg-indigo-50 text-indigo-700' },
    { label: 'Juara 1–3', nilai: props.ringkas.juara ?? 0, kelas: 'bg-amber-50 text-amber-700' },
    { label: 'Nasional / internasional', nilai: props.ringkas.nasional ?? 0, kelas: 'bg-emerald-50 text-emerald-700' },
    { label: 'Santri berprestasi', nilai: props.ringkas.santri ?? 0, kelas: 'bg-sky-50 text-sky-700' },
])

const inp = (e) => [
    'w-full px-4 py-2.5 rounded-xl border text-sm focus:outline-none focus:ring-2 transition-all bg-white',
    e ? 'border-red-300 focus:ring-red-100' : 'border-gray-200 focus:border-indigo-500 focus:ring-indigo-100',
]
</script>

<style scoped>
.modal-enter-active, .modal-leave-active { transition: opacity .2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>

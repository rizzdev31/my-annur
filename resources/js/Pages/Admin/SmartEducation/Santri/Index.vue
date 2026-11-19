<template>
    <AdminLayout title="Santri" subtitle="Smart Education">

        <Head title="Santri" />

        <div class="flex items-center justify-between mb-6">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Data Santri</h2>
                <p class="text-sm text-gray-400 mt-0.5">
                    {{ summary.aktif }} aktif dari {{ summary.total }} santri · {{ summary.putra }} putra · {{ summary.putri }} putri
                </p>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <ImportExcel :template-url="route('admin.smart-education.santri.template-import')"
                    :import-url="route('admin.smart-education.santri.import')" label="Import Santri" />
                <button @click="openCreate"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl transition-colors shadow-sm shadow-indigo-200">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    Tambah Santri
                </button>
            </div>
        </div>

        <!-- Pencarian -->
        <div class="mb-4">
            <input v-model="q" type="text" placeholder="Cari nama / NISN..."
                class="w-full sm:w-72 px-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 transition-all bg-white" />
        </div>

        <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
            <table class="w-full">
                <thead>
                    <tr class="bg-gray-50/50 border-b border-gray-100">
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Santri</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide hidden md:table-cell">Kelas</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide hidden lg:table-cell">WhatsApp</th>
                        <th class="px-5 py-3.5 text-left text-xs font-semibold text-gray-400 uppercase tracking-wide">Status</th>
                        <th class="px-5 py-3.5 text-right text-xs font-semibold text-gray-400 uppercase tracking-wide">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <tr v-for="s in filtered" :key="s.id"
                        :class="['hover:bg-gray-50/40 transition-colors', !s.is_aktif ? 'opacity-60' : '']">
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-3">
                                <div :class="[
                                    'w-9 h-9 rounded-full flex items-center justify-center text-xs font-bold shrink-0',
                                    s.jenis_kelamin === 'P' ? 'bg-pink-100 text-pink-600' : 'bg-sky-100 text-sky-600'
                                ]">{{ initial(s.nama_lengkap) }}</div>
                                <div>
                                    <p class="text-sm font-medium text-gray-800">{{ s.nama_lengkap }}</p>
                                    <p class="text-xs text-gray-400 font-mono">{{ s.nip }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-3.5 hidden md:table-cell">
                            <div v-if="s.kelas.length" class="flex flex-wrap gap-1">
                                <span v-for="k in s.kelas" :key="k.id"
                                    :class="['px-2 py-0.5 rounded-lg text-xs font-medium', warnaJenis(k.jenis)]">{{ k.nama }}</span>
                            </div>
                            <span v-else class="text-xs text-gray-400">Belum ada kelas</span>
                        </td>
                        <td class="px-5 py-3.5 hidden lg:table-cell">
                            <span class="text-sm text-gray-600">{{ s.no_whatsapp || '—' }}</span>
                        </td>
                        <td class="px-5 py-3.5">
                            <span :class="[
                                'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium',
                                s.is_aktif ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'
                            ]">
                                <span :class="['w-1.5 h-1.5 rounded-full', s.is_aktif ? 'bg-emerald-500' : 'bg-gray-400']"></span>
                                {{ s.is_aktif ? 'Aktif' : 'Nonaktif' }}
                            </span>
                            <span :class="['ml-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-medium', s.punya_password ? 'bg-teal-50 text-teal-700' : 'bg-amber-50 text-amber-600']" title="Status Portal Santri">
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                                {{ s.punya_password ? 'Portal aktif' : 'Belum aktivasi' }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="flex justify-end gap-1">
                                <button @click="openPassword(s)" title="Password Portal Santri"
                                    class="p-2 rounded-lg text-gray-400 hover:text-teal-600 hover:bg-teal-50 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg>
                                </button>
                                <button @click="openEdit(s)"
                                    class="p-2 rounded-lg text-gray-400 hover:text-amber-600 hover:bg-amber-50 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                </button>
                                <button v-if="s.is_aktif" @click="hapus(s)" title="Nonaktifkan"
                                    class="p-2 rounded-lg text-gray-400 hover:text-red-500 hover:bg-red-50 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
                                    </svg>
                                </button>
                                <button v-else @click="aktifkan(s)" title="Aktifkan kembali"
                                    class="p-2 rounded-lg text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 transition-colors">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!filtered.length">
                        <td colspan="5" class="py-14 text-center text-sm text-gray-400">
                            {{ q ? 'Santri tidak ditemukan.' : 'Belum ada santri. Tambahkan sekarang.' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Modal -->
        <Transition name="modal">
            <div v-if="showForm" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" @click="closeForm" />
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto">
                    <h3 class="text-base font-semibold text-gray-900 mb-5">{{ editTarget ? 'Edit Santri' : 'Tambah Santri' }}</h3>
                    <div class="space-y-4">
                        <!-- Pasfoto. Rasio 3:4 seperti pasfoto resmi, dan sama
                             dengan yang dipakai kartu identitas di Portal Santri
                             — jadi yang diunggah di sini langsung pas di sana. -->
                        <div class="flex items-start gap-4">
                            <div class="shrink-0">
                                <div class="w-[72px] h-24 rounded-xl overflow-hidden bg-gray-100 ring-1 ring-gray-200 grid place-items-center">
                                    <img v-if="form.fotoPratinjau || form.fotoLama"
                                         :src="form.fotoPratinjau || form.fotoLama"
                                         alt="Pratinjau pasfoto" class="w-full h-full object-cover" />
                                    <svg v-else class="w-7 h-7 text-gray-300" fill="none" viewBox="0 0 24 24"
                                         stroke="currentColor" stroke-width="1.6">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                              d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.5 20.25a7.5 7.5 0 1115 0v.75h-15v-.75z" />
                                    </svg>
                                </div>
                            </div>
                            <div class="min-w-0 flex-1">
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Pasfoto</label>
                                <input type="file" accept="image/jpeg,image/png,image/webp" @change="pilihFoto"
                                       class="block w-full text-xs text-gray-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg
                                              file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700
                                              hover:file:bg-blue-100 cursor-pointer" />
                                <p class="mt-1 text-xs text-gray-400">JPG, PNG, atau WebP. Maksimal 2 MB.</p>
                                <p v-if="form.errors?.foto" class="mt-1 text-xs text-red-500">{{ form.errors.foto }}</p>
                                <div class="mt-2 flex flex-wrap gap-3">
                                    <button v-if="form.fotoPratinjau" type="button" @click="batalFoto"
                                            class="text-xs font-semibold text-gray-500 hover:text-gray-700">
                                        Batalkan pilihan
                                    </button>
                                    <button v-if="!form.fotoPratinjau && form.fotoLama && editTarget" type="button"
                                            @click="hapusFotoTersimpan(editTarget)"
                                            class="text-xs font-semibold text-red-600 hover:text-red-700">
                                        Hapus pasfoto
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">NISN <span class="text-red-500">*</span></label>
                                <input v-model="form.nip" type="text" placeholder="cth: 2024001" :class="inputCls(form.errors?.nip)" />
                                <p v-if="form.errors?.nip" class="mt-1 text-xs text-red-500">{{ form.errors.nip }}</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Jenis Kelamin <span class="text-red-500">*</span></label>
                                <select v-model="form.jenis_kelamin" :class="inputCls(form.errors?.jenis_kelamin)">
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Lengkap <span class="text-red-500">*</span></label>
                            <input v-model="form.nama_lengkap" type="text" placeholder="Nama lengkap santri" :class="inputCls(form.errors?.nama_lengkap)" />
                            <p v-if="form.errors?.nama_lengkap" class="mt-1 text-xs text-red-500">{{ form.errors.nama_lengkap }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Nama Panggilan</label>
                                <input v-model="form.nama_panggilan" type="text" :class="inputCls()" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">No. WhatsApp (Ortu)</label>
                                <input v-model="form.no_whatsapp" type="text" placeholder="08xxxx" :class="inputCls()" />
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tempat Lahir</label>
                                <input v-model="form.tempat_lahir" type="text" :class="inputCls()" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal Lahir</label>
                                <input v-model="form.tanggal_lahir" type="date" :class="inputCls()" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Email</label>
                            <input v-model="form.email" type="email" :class="inputCls(form.errors?.email)" />
                            <p v-if="form.errors?.email" class="mt-1 text-xs text-red-500">{{ form.errors.email }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Program Qur'an</label>
                                <select v-model="form.program_quran" :class="inputCls()">
                                    <option :value="null">— belum ditentukan</option>
                                    <option value="tahsin">Tahsin</option>
                                    <option value="tahfidz">Tahfidz</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Level Tahsin</label>
                                <select v-model="form.tahsin_level" :class="inputCls()" :disabled="form.program_quran !== 'tahsin'">
                                    <option :value="null">—</option>
                                    <option v-for="lv in [1,2,3,4,5]" :key="lv" :value="lv">Level {{ lv }}</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Kelas</label>
                            <p class="text-[11px] text-gray-400 mb-1.5">
                                Boleh satu kelas tiap kelompok: sekolah, pesantren, dan tahfidz/tahsin.
                            </p>
                            <div v-if="kelas.length" class="flex flex-wrap gap-2 p-3 rounded-xl border border-gray-200 bg-gray-50/50 max-h-40 overflow-y-auto">
                                <label v-for="k in kelas" :key="k.id" :class="[
                                    'cursor-pointer px-3 py-1.5 rounded-lg text-xs font-medium border transition-colors',
                                    form.kelas_ids.includes(k.id) ? warnaJenisTerpilih(k.jenis)
                                        : 'bg-white text-gray-600 border-gray-200 hover:border-indigo-300'
                                ]">
                                    <input type="checkbox" :value="k.id" v-model="form.kelas_ids" class="hidden" />
                                    {{ k.nama }} <span class="opacity-60">· {{ labelJenis(k.jenis) }}</span>
                                </label>
                            </div>
                            <p v-else class="text-xs text-gray-400">Belum ada kelas. Tambahkan di menu Kelas dulu.</p>

                            <!-- PERINGATAN: mengganti kelas di sini bisa berarti NAIK/TURUN.
                                 Formulir ini sengaja tidak menolaknya (penetapan satu-satu
                                 tetap boleh), tapi admin harus sadar bedanya. -->
                            <div v-if="peringatanSifat.length"
                                class="mt-2 rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5">
                                <p class="text-xs font-bold text-amber-900">⚠ Ini bukan pindah kelas</p>
                                <ul class="mt-1 space-y-1 text-[11px] text-amber-800 leading-snug">
                                    <li v-for="(w, i) in peringatanSifat" :key="i">
                                        <b>{{ w.sifat === 'naik' ? 'NAIK' : 'TURUN' }}</b>
                                        dari {{ w.dari }} ke {{ w.ke }}
                                        <span class="text-amber-700">({{ w.sebab }})</span>
                                    </li>
                                </ul>
                                <p class="mt-1.5 text-[11px] text-amber-700">
                                    Kenaikan sebaiknya lewat tombol <b>Naik Kelas</b> di menu Kelas, supaya
                                    seluruh santri kelas itu diproses sekaligus. Dari sini pun boleh —
                                    riwayatnya tetap tercatat sebagai kenaikan — tapi hanya santri ini yang berubah.
                                </p>
                                <label class="mt-2 flex items-start gap-2 cursor-pointer">
                                    <input type="checkbox" v-model="akuiSifat"
                                        class="mt-0.5 rounded border-amber-300 text-amber-600 focus:ring-amber-200" />
                                    <span class="text-[11px] font-semibold text-amber-900">
                                        Saya mengerti ini kenaikan/penurunan kelas, bukan pindah kelas.
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="flex gap-3 mt-6">
                        <button @click="closeForm" class="flex-1 py-2.5 rounded-xl border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">Batal</button>
                        <button @click="submit" :disabled="saving || (peringatanSifat.length && !akuiSifat)"
                            class="flex-1 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-60 transition-colors">
                            {{ saving ? 'Menyimpan...' : (editTarget ? 'Simpan' : 'Tambah') }}
                        </button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- Modal Password Portal Santri -->
        <Transition name="modal">
            <div v-if="pwTarget" class="fixed inset-0 z-50 flex items-center justify-center p-4" @click.self="pwTarget = null">
                <div class="absolute inset-0 bg-black/40"></div>
                <div class="relative bg-white rounded-2xl w-full max-w-sm p-6 shadow-xl">
                    <h3 class="text-base font-semibold text-gray-900">Password Portal Santri</h3>
                    <p class="text-sm text-gray-500 mt-0.5">{{ pwTarget.nama_lengkap }} · NISN {{ pwTarget.nip }}</p>
                    <p class="mt-3 text-xs px-3 py-2 rounded-lg" :class="pwTarget.punya_password ? 'bg-teal-50 text-teal-700' : 'bg-amber-50 text-amber-700'">
                        Status: <b>{{ pwTarget.punya_password ? 'Portal aktif (wali sudah punya password)' : 'Belum aktivasi' }}</b>
                    </p>

                    <label class="block text-xs font-medium text-gray-600 mt-4 mb-1">Set password langsung (min 6)</label>
                    <input v-model="pwBaru" type="text" placeholder="Password untuk diserahkan ke wali"
                        class="w-full px-4 py-2.5 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100" />
                    <button @click="setPw" :disabled="pwBaru.length < 6" class="w-full mt-2 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold disabled:opacity-50">Simpan Password</button>

                    <div class="border-t border-gray-100 my-4"></div>
                    <button @click="resetPw" class="w-full py-2.5 rounded-xl bg-red-50 text-red-600 text-sm font-semibold hover:bg-red-100">Reset (kosongkan) password</button>
                    <p class="text-[11px] text-gray-400 mt-1.5">Reset → wali aktivasi ulang via tanggal lahir / OTP WhatsApp.</p>

                    <button @click="pwTarget = null" class="w-full mt-4 py-2 text-sm text-gray-500 font-medium">Tutup</button>
                </div>
            </div>
        </Transition>
    </AdminLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'
import ImportExcel from '@/Components/ImportExcel.vue'

const props = defineProps({
    santri: { type: Array, default: () => [] },
    kelas: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
})

// Label & warna jenis kelas — pesantren berbeda dari sekolah karena boleh
// berbarengan dengannya, jadi harus terbaca berbeda juga.
const LABEL_JENIS = { sekolah: 'Sekolah', pesantren: 'Pesantren', tahfidz: 'Tahfidz', tahsin: 'Tahsin' }
const labelJenis = (j) => LABEL_JENIS[j] ?? j
const warnaJenis = (j) => ({
    tahfidz: 'bg-violet-50 text-violet-700',
    tahsin: 'bg-amber-50 text-amber-700',
    pesantren: 'bg-emerald-50 text-emerald-700',
}[j] ?? 'bg-sky-50 text-sky-700')
const warnaJenisTerpilih = (j) => ({
    tahfidz: 'bg-violet-600 text-white border-violet-600',
    tahsin: 'bg-amber-600 text-white border-amber-600',
    pesantren: 'bg-emerald-600 text-white border-emerald-600',
}[j] ?? 'bg-indigo-600 text-white border-indigo-600')

const q = ref('')
const filtered = computed(() => {
    const t = q.value.trim().toLowerCase()
    if (!t) return props.santri
    return props.santri.filter(s =>
        s.nama_lengkap.toLowerCase().includes(t) || (s.nip ?? '').toLowerCase().includes(t)
    )
})

const showForm = ref(false)
const editTarget = ref(null)
const saving = ref(false)
const blank = () => ({
    nip: '', nama_lengkap: '', nama_panggilan: '', email: '', jenis_kelamin: 'L',
    tempat_lahir: '', tanggal_lahir: '', no_whatsapp: '', program_quran: null, tahsin_level: null,
    kelas_ids: [],
    // `foto` = berkas baru yang dipilih; `fotoLama` = URL yang sudah tersimpan.
    // Dipisah supaya pratinjau tahu mana yang sedang ditampilkan, dan supaya
    // membatalkan pilihan mengembalikan foto lama, bukan mengosongkannya.
    foto: null, fotoLama: null, fotoPratinjau: null,
    errors: {},
})
const form = reactive(blank())

function openCreate() {
    editTarget.value = null
    Object.assign(form, blank())
    showForm.value = true
}
function openEdit(s) {
    editTarget.value = s
    akuiSifat.value = false
    Object.assign(form, {
        nip: s.nip, nama_lengkap: s.nama_lengkap, nama_panggilan: s.nama_panggilan ?? '',
        email: s.email ?? '', jenis_kelamin: s.jenis_kelamin, tempat_lahir: s.tempat_lahir ?? '',
        tanggal_lahir: s.tanggal_lahir ?? '', no_whatsapp: s.no_whatsapp ?? '',
        program_quran: s.program_quran ?? null, tahsin_level: s.tahsin_level ?? null,
        kelas_ids: [...(s.kelas_ids ?? [])],
        foto: null, fotoLama: s.foto ?? null, fotoPratinjau: null,
        errors: {},
    })
    showForm.value = true
}
// Tingkat sebagai angka; cermin KenaikanKelasService::angkaTingkat().
const angkaTingkat = (t) => (t != null && /^\d+$/.test(String(t).trim()) ? Number(t) : null)
const slotDari = (jenis) => ({ sekolah: 'sekolah', pesantren: 'pesantren' }[jenis] ?? 'quran')

const akuiSifat = ref(false)

// Kelas yang DIPILIH tapi berarti kenaikan/penurunan dibanding kelas santri
// sekarang — dibandingkan per slot, karena satu santri boleh punya kelas
// sekolah dan kelas Quran sekaligus.
const peringatanSifat = computed(() => {
    const s = editTarget.value
    if (!s) return []        // santri baru = penempatan, bukan naik/turun

    const hasil = []
    for (const id of form.kelas_ids) {
        const baru = props.kelas.find((k) => k.id === id)
        if (!baru) continue
        const lama = (s.kelas ?? []).find((k) => slotDari(k.jenis) === slotDari(baru.jenis))
        if (!lama || lama.id === baru.id) continue

        if (lama.jenis !== baru.jenis) {
            if (lama.jenis === 'tahsin' && baru.jenis === 'tahfidz') {
                hasil.push({ sifat: 'naik', dari: lama.nama, ke: baru.nama,
                    sebab: 'ganti program tahsin → tahfidz' })
            } else if (lama.jenis === 'tahfidz' && baru.jenis === 'tahsin') {
                hasil.push({ sifat: 'turun', dari: lama.nama, ke: baru.nama,
                    sebab: 'kembali ke program tahsin' })
            }
            continue
        }
        if (baru.jenis === 'sekolah') {
            const a = angkaTingkat(lama.tingkat)
            const b = angkaTingkat(baru.tingkat)
            if (a !== null && b !== null && a !== b) {
                hasil.push({ sifat: b > a ? 'naik' : 'turun', dari: lama.nama, ke: baru.nama,
                    sebab: `tingkat ${lama.tingkat} → ${baru.tingkat}` })
            }
        }
    }
    return hasil
})

function pilihFoto(e) {
    const berkas = e.target.files?.[0]
    if (!berkas) return
    // Dibatasi di sini JUGA, bukan hanya di server: menunggu unggahan 5 MB
    // selesai hanya untuk ditolak adalah umpan balik yang terlambat.
    if (berkas.size > 2 * 1024 * 1024) {
        form.errors = { ...form.errors, foto: 'Ukuran maksimal 2 MB.' }
        e.target.value = ''
        return
    }
    form.errors = { ...form.errors, foto: null }
    form.foto = berkas
    form.fotoPratinjau = URL.createObjectURL(berkas)
}
function batalFoto() {
    if (form.fotoPratinjau) URL.revokeObjectURL(form.fotoPratinjau)
    form.foto = null
    form.fotoPratinjau = null
}
async function hapusFotoTersimpan(s) {
    if (!(await confirm({ title: `Hapus pasfoto "${s.nama_lengkap}"?`, variant: 'danger', confirmLabel: 'Ya, Hapus' }))) return
    router.delete(route('admin.smart-education.santri.hapus-foto', s.id), {
        preserveScroll: true,
        onSuccess: () => { form.fotoLama = null },
    })
}

function closeForm() {
    showForm.value = false
    editTarget.value = null
    akuiSifat.value = false
    if (form.fotoPratinjau) URL.revokeObjectURL(form.fotoPratinjau)
    Object.assign(form, blank())
}
function submit() {
    saving.value = true
    const payload = {
        nip: form.nip, nama_lengkap: form.nama_lengkap, nama_panggilan: form.nama_panggilan,
        email: form.email, jenis_kelamin: form.jenis_kelamin, tempat_lahir: form.tempat_lahir,
        tanggal_lahir: form.tanggal_lahir || null, no_whatsapp: form.no_whatsapp,
        program_quran: form.program_quran || null, tahsin_level: form.tahsin_level || null, kelas_ids: form.kelas_ids,
    }
    const opts = {
        preserveScroll: true,
        onSuccess: () => closeForm(),
        onError: (e) => { form.errors = e },
        onFinish: () => saving.value = false,
    }
    // Berkas tidak bisa dikirim lewat PUT biasa — harus POST + FormData
    // dengan penyamaran method. `forceFormData` dipasang hanya kalau memang
    // ada berkas, supaya permintaan tanpa foto tetap ringan.
    if (form.foto) payload.foto = form.foto

    if (editTarget.value) {
        router.post(
            route('admin.smart-education.santri.update', editTarget.value.id),
            { ...payload, _method: 'put' },
            { ...opts, forceFormData: !!form.foto },
        )
    } else {
        router.post(route('admin.smart-education.santri.store'), payload,
            { ...opts, forceFormData: !!form.foto })
    }
}
async function hapus(s) {
    if (!(await confirm({ title: `Nonaktifkan santri "${s.nama_lengkap}"?`, variant: 'danger', confirmLabel: 'Ya, Nonaktifkan' }))) return
    router.delete(route('admin.smart-education.santri.destroy', s.id), { preserveScroll: true })
}
async function aktifkan(s) {
    if (!(await confirm({ title: `Aktifkan kembali santri "${s.nama_lengkap}"?`, variant: 'success', confirmLabel: 'Ya, Aktifkan' }))) return
    router.patch(route('admin.smart-education.santri.aktifkan', s.id), {}, { preserveScroll: true })
}
function initial(nama) {
    return (nama ?? '?').trim().charAt(0).toUpperCase()
}

// ── Password Portal Santri ──────────────────────────────────────────────────
const pwTarget = ref(null)
const pwBaru = ref('')
function openPassword(s) { pwTarget.value = s; pwBaru.value = '' }
async function resetPw() {
    const s = pwTarget.value
    if (!(await confirm({ title: `Reset password Portal "${s.nama_lengkap}"?`, message: 'Password dikosongkan & sesi login dicabut. Wali harus aktivasi ulang (via tanggal lahir / OTP).', variant: 'danger', confirmLabel: 'Ya, Reset' }))) return
    router.patch(route('admin.smart-education.santri.reset-password-portal', s.id), {}, { preserveScroll: true, onSuccess: () => { pwTarget.value = null } })
}
function setPw() {
    if (pwBaru.value.length < 6) return
    router.patch(route('admin.smart-education.santri.set-password-portal', pwTarget.value.id), { password: pwBaru.value }, { preserveScroll: true, onSuccess: () => { pwTarget.value = null } })
}
function inputCls(e) {
    const b = 'w-full px-4 py-2.5 rounded-xl border text-sm focus:outline-none focus:ring-2 transition-all bg-white'
    return e ? `${b} border-red-300 focus:ring-red-100` : `${b} border-gray-200 focus:border-indigo-500 focus:ring-indigo-100`
}
</script>

<style scoped>
.modal-enter-active { transition: all 0.2s ease; }
.modal-leave-active { transition: all 0.15s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
</style>

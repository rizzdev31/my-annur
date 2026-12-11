<template>
    <AdminLayout title="Perizinan Santri" subtitle="Kesiswaan">
        <Head title="Perizinan Santri" />

        <div class="mb-5">
            <h2 class="text-xl font-semibold text-gray-900">Perizinan Santri</h2>
            <p class="text-sm text-gray-400 mt-0.5">Tentukan jenis izin yang boleh dipilih wali beserta kuotanya, tunjuk Petugas Perizinan, dan pantau izin yang masuk.</p>
        </div>

        <!-- Ringkasan -->
        <div class="grid grid-cols-4 gap-3 mb-5">
            <div class="rounded-xl border border-gray-100 bg-white px-4 py-3">
                <p class="text-2xl font-bold text-gray-800">{{ jenisAktif.length }}</p>
                <p class="text-xs text-gray-400">Jenis Izin Aktif</p>
            </div>
            <div class="rounded-xl border border-gray-100 bg-white px-4 py-3">
                <p class="text-2xl font-bold text-gray-800">{{ ringkasan.petugas }}</p>
                <p class="text-xs text-gray-400">Petugas Perizinan</p>
            </div>
            <div class="rounded-xl border border-amber-100 bg-amber-50 px-4 py-3">
                <p class="text-2xl font-bold text-amber-600">{{ ringkasan.diajukan }}</p>
                <p class="text-xs text-amber-500">Menunggu Persetujuan</p>
            </div>
            <div class="rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3">
                <p class="text-2xl font-bold text-emerald-600">{{ ringkasan.disetujui }}</p>
                <p class="text-xs text-emerald-500">Disetujui</p>
            </div>
        </div>

        <!-- Setting jenis izin -->
        <div class="bg-white border border-gray-200 rounded-2xl p-5 mb-5">
            <div class="flex items-start justify-between gap-3 mb-1 flex-wrap">
                <h3 class="text-sm font-bold text-gray-800">📋 Jenis Izin & Kuota</h3>
                <button @click="bukaJenis(null)"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                    + Tambah Jenis
                </button>
            </div>
            <p class="text-xs text-gray-400 mb-3">
                Wali hanya bisa memilih jenis yang aktif dan dibuka untuk wali. Kuota dihitung sejak
                <b>tanggal berlaku</b> masing-masing jenis — izin yang tanggalnya lebih awal tidak ikut dihitung.
            </p>

            <div v-if="!jenis.length" class="p-6 text-center text-sm text-gray-400">
                Belum ada jenis izin. Selama daftar ini kosong, wali tidak bisa mengajukan izin apa pun.
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-gray-400 text-xs">
                        <tr>
                            <th class="text-left px-4 py-2 font-medium">Jenis</th>
                            <th class="text-left px-3 py-2 font-medium">Kuota</th>
                            <th class="text-left px-3 py-2 font-medium">Batas sekali ajukan</th>
                            <th class="text-left px-3 py-2 font-medium">Pengaju</th>
                            <th class="text-left px-3 py-2 font-medium">Dipakai</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="j in jenis" :key="j.id"
                            :class="['border-t border-gray-50', j.is_aktif ? 'hover:bg-gray-50/60' : 'bg-gray-50/60 text-gray-400']">
                            <td class="px-4 py-2.5">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-medium" :class="j.is_aktif ? 'text-gray-800' : 'text-gray-400'">{{ j.nama }}</span>
                                    <span :class="['px-1.5 py-0.5 rounded text-[10px] font-semibold',
                                        j.sifat === 'syari' ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-blue-600']">
                                        {{ j.sifat === 'syari' ? "Syar'i" : 'Non-Syar’i' }}
                                    </span>
                                    <span v-if="j.is_lainnya" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-600">
                                        pintu darurat
                                    </span>
                                    <span v-if="!j.is_aktif" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-gray-200 text-gray-500">
                                        nonaktif
                                    </span>
                                </div>
                                <p class="text-[11px] text-gray-400 mt-0.5">{{ j.kode }}<template v-if="j.deskripsi"> · {{ j.deskripsi }}</template></p>
                            </td>
                            <td class="px-3 py-2.5 text-xs">
                                <span v-if="j.maks_per_periode" class="font-semibold text-gray-700">{{ j.label_kuota }}</span>
                                <span v-else class="text-gray-400">Tanpa batas</span>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-gray-600">
                                <span v-if="j.maks_hari_per_izin">maks {{ j.maks_hari_per_izin }} hari</span>
                                <span v-else class="text-gray-400">—</span>
                                <template v-if="j.min_hari_sebelumnya"> · H-{{ j.min_hari_sebelumnya }}</template>
                                <template v-if="j.butuh_lampiran"> · wajib lampiran</template>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-gray-600">
                                <span v-if="j.boleh_wali && j.boleh_guru">wali &amp; guru</span>
                                <span v-else-if="j.boleh_wali">wali saja</span>
                                <span v-else-if="j.boleh_guru">guru saja</span>
                                <!-- Bukan kesalahan: jenis seperti Penjengukan dan
                                     Sakit (Poskestren) diterbitkan sistem, tidak
                                     diajukan siapa pun. -->
                                <span v-else class="text-gray-400">sistem</span>
                            </td>
                            <td class="px-3 py-2.5 text-xs text-gray-500">{{ j.dipakai }}×</td>
                            <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                <button @click="bukaJenis(j)" class="text-xs text-indigo-600 font-semibold hover:underline">Ubah</button>
                                <button v-if="j.is_aktif" @click="nonaktifkan(j)"
                                    class="ml-3 text-xs text-gray-400 hover:text-red-500">Nonaktifkan</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Petugas -->
        <div class="bg-white border border-gray-200 rounded-2xl p-5 mb-5">
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-sm font-bold text-gray-800">👮 Petugas Perizinan</h3>
                <button @click="simpanPetugas"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                    Simpan Petugas
                </button>
            </div>
            <p class="text-xs text-gray-400 mb-3">Centang guru yang diberi akses menyetujui izin santri (bisa lebih dari satu — salah satu menyetujui sudah sah).</p>
            <div class="flex flex-wrap gap-2">
                <label v-for="g in guru" :key="g.id"
                    :class="['flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs cursor-pointer transition-colors',
                        ids.includes(g.id) ? 'border-indigo-300 bg-indigo-50 text-indigo-700' : 'border-gray-200 text-gray-600 hover:border-gray-300']">
                    <input type="checkbox" :value="g.id" v-model="ids" class="w-3.5 h-3.5 rounded text-indigo-600" />
                    {{ g.nama }}
                </label>
            </div>
        </div>

        <!-- Monitor izin -->
        <div class="bg-white border border-gray-200 rounded-2xl overflow-hidden">
            <div class="px-5 py-3 border-b border-gray-100 flex items-center justify-between flex-wrap gap-2">
                <h3 class="text-sm font-bold text-gray-800">Monitor Izin</h3>
                <div class="flex gap-1">
                    <button v-for="s in tabs" :key="s.v" @click="setStatus(s.v)"
                        :class="['px-3 py-1.5 rounded-lg text-xs font-semibold',
                            filterStatus === s.v ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-500 hover:bg-gray-200']">
                        {{ s.label }}
                    </button>
                </div>
            </div>
            <div v-if="!izin.length" class="p-8 text-center text-sm text-gray-400">Tidak ada data.</div>
            <table v-else class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-400 text-xs">
                    <tr>
                        <th class="text-left px-5 py-2 font-medium">Santri</th>
                        <th class="text-left px-3 py-2 font-medium">Jenis</th>
                        <th class="text-left px-3 py-2 font-medium">Alasan</th>
                        <th class="text-left px-3 py-2 font-medium">Tanggal</th>
                        <th class="text-left px-3 py-2 font-medium">Status</th>
                        <th class="text-left px-5 py-2 font-medium">Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="i in izin" :key="i.id" class="border-t border-gray-50 hover:bg-gray-50/60">
                        <td class="px-5 py-2.5 font-medium text-gray-800">{{ i.santri }}</td>
                        <td class="px-3 py-2.5">
                            <span :class="['px-2 py-0.5 rounded-full text-xs font-semibold', i.jenis === 'syari' ? 'bg-emerald-50 text-emerald-600' : 'bg-blue-50 text-blue-600']">{{ i.jenis_label }}</span>
                            <!-- Izin sebelum Setting Perizinan ada: tanpa jenis, dan
                                 memang di luar semua kuota. Dikatakan terang-terangan
                                 supaya tidak terlihat seperti data yang hilang. -->
                            <p v-if="!i.jenis_nama" class="text-[10px] text-gray-400 mt-0.5">sebelum pengaturan</p>
                            <p v-else-if="i.di_luar_kuota" class="text-[10px] text-amber-600 mt-0.5" :title="i.kuota_catatan">
                                di luar kuota
                            </p>
                        </td>
                        <td class="px-3 py-2.5 text-gray-500 text-xs max-w-[200px] truncate">{{ i.alasan }}</td>
                        <td class="px-3 py-2.5 text-gray-600 text-xs">{{ i.tanggal }}</td>
                        <td class="px-3 py-2.5">
                            <span :class="['px-2 py-0.5 rounded-full text-xs font-semibold', badge(i.status)]">{{ label(i.status) }}</span>
                        </td>
                        <td class="px-5 py-2.5 text-gray-500 text-xs">
                            <span v-if="i.oleh_wali"
                                  class="inline-block px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 font-semibold">dari wali</span>
                            <span v-else-if="i.diajukan">diajukan {{ i.diajukan }}</span>
                            <span v-else>—</span>
                            <template v-if="i.petugas"> · {{ i.petugas }}</template>
                            <a v-if="i.lampiran" :href="i.lampiran" target="_blank" rel="noopener"
                               class="ml-1 text-sky-600 underline">lampiran</a>
                            <button v-if="i.jenis_nama" @click="ubahKuota(i)"
                                class="block mt-1 text-[11px] font-semibold"
                                :class="i.di_luar_kuota ? 'text-gray-400 hover:text-gray-600' : 'text-amber-600 hover:underline'">
                                {{ i.di_luar_kuota ? 'hitung lagi dalam kuota' : 'kecualikan dari kuota' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Form jenis izin -->
        <div v-if="form" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/40 p-0 sm:p-4"
             @click.self="form = null">
            <div class="bg-white w-full sm:max-w-2xl rounded-t-2xl sm:rounded-2xl max-h-[92vh] overflow-y-auto">
                <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between sticky top-0 bg-white">
                    <h3 class="text-sm font-bold text-gray-800">{{ form.id ? 'Ubah Jenis Izin' : 'Tambah Jenis Izin' }}</h3>
                    <button @click="form = null" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
                </div>

                <div class="p-5 space-y-4">
                    <div v-if="Object.keys(errors).length"
                         class="rounded-xl bg-red-50 border border-red-100 px-4 py-3 text-xs text-red-600">
                        <p v-for="(e, k) in errors" :key="k">{{ e }}</p>
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Nama izin</span>
                            <input v-model="form.nama" type="text" maxlength="100" class="masukan"
                                   placeholder="Izin Pulang" />
                            <span class="ket">Nama inilah yang dibaca wali di aplikasi.</span>
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Kode</span>
                            <input v-model="form.kode" type="text" maxlength="40" class="masukan font-mono"
                                   placeholder="IZIN_PULANG" @input="form.kode = form.kode.toUpperCase()" />
                            <span class="ket">Huruf kapital, angka, garis bawah. Dipakai sistem, jangan diubah setelah dipakai.</span>
                        </label>
                    </div>

                    <label class="block">
                        <span class="text-xs font-semibold text-gray-600">Keterangan untuk wali <span class="text-gray-400 font-normal">(opsional)</span></span>
                        <input v-model="form.deskripsi" type="text" maxlength="255" class="masukan"
                               placeholder="Pulang ke rumah tanpa alasan syar’i. Dibatasi kuota." />
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold text-gray-600">Sifat</span>
                        <select v-model="form.sifat" class="masukan">
                            <option value="syari">Syar’i</option>
                            <option value="non_syari">Non-Syar’i</option>
                        </select>
                        <span class="ket">Menentukan nilai kolom lama yang dibaca roster absensi, WA, dan laporan kehadiran.</span>
                    </label>

                    <!-- Kuota -->
                    <div class="rounded-xl border border-gray-100 bg-gray-50/70 p-4 space-y-3">
                        <p class="text-xs font-bold text-gray-700">Kuota</p>
                        <div class="grid sm:grid-cols-3 gap-3">
                            <label class="block">
                                <span class="text-xs font-semibold text-gray-600">Maksimal</span>
                                <input v-model="form.maks_per_periode" type="number" min="1" max="365" class="masukan"
                                       placeholder="kosong = tanpa batas" />
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold text-gray-600">Satuan</span>
                                <select v-model="form.satuan_kuota" class="masukan">
                                    <option value="pengajuan">kali pengajuan</option>
                                    <option value="hari">hari</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold text-gray-600">Dihitung per</span>
                                <select v-model="form.basis_kuota" class="masukan">
                                    <option value="sejak_berlaku">sejak tanggal berlaku (tidak pernah reset)</option>
                                    <option value="semester">semester</option>
                                    <option value="tahun_ajaran">tahun ajaran</option>
                                    <option value="bulan">bulan</option>
                                </select>
                            </label>
                        </div>
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Berlaku mulai</span>
                            <input v-model="form.berlaku_mulai" type="date" class="masukan sm:max-w-[200px]" />
                            <span class="ket">
                                Titik nol hitungan. Izin yang tanggalnya sebelum ini tidak pernah ikut dihitung —
                                memundurkannya akan menarik izin lama ke dalam kuota.
                            </span>
                        </label>
                        <p v-if="!form.maks_per_periode" class="text-[11px] text-gray-400">
                            Dibiarkan kosong: jenis ini tanpa batas. Pantas untuk kematian keluarga atau rujukan dokter.
                        </p>
                    </div>

                    <!-- Aturan sekali ajukan -->
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Maks hari per pengajuan</span>
                            <input v-model="form.maks_hari_per_izin" type="number" min="1" max="365" class="masukan"
                                   placeholder="kosong = tanpa batas" />
                        </label>
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Harus diajukan H-</span>
                            <input v-model="form.min_hari_sebelumnya" type="number" min="0" max="90" class="masukan" />
                            <span class="ket">0 = boleh mendadak. Izin karena musibah tidak bisa menunggu H-3.</span>
                        </label>
                    </div>

                    <label class="flex items-start gap-2 cursor-pointer">
                        <input v-model="form.butuh_lampiran" type="checkbox" class="mt-0.5 w-4 h-4 rounded text-indigo-600" />
                        <span class="text-xs text-gray-600">
                            <b>Wajib lampiran</b> — pengajuan wali ditolak bila tidak menyertakan bukti.
                        </span>
                    </label>
                    <label v-if="form.butuh_lampiran" class="block pl-6">
                        <span class="text-xs font-semibold text-gray-600">Bukti apa</span>
                        <input v-model="form.keterangan_lampiran" type="text" maxlength="150" class="masukan"
                               placeholder="Surat/kartu kontrol, resep, atau foto rujukan" />
                    </label>

                    <div class="grid sm:grid-cols-2 gap-3 pt-1">
                        <label class="flex items-start gap-2 cursor-pointer">
                            <input v-model="form.boleh_wali" type="checkbox" class="mt-0.5 w-4 h-4 rounded text-indigo-600" />
                            <span class="text-xs text-gray-600"><b>Tampil untuk wali</b> di PWA santri.</span>
                        </label>
                        <label class="flex items-start gap-2 cursor-pointer">
                            <input v-model="form.boleh_guru" type="checkbox" class="mt-0.5 w-4 h-4 rounded text-indigo-600" />
                            <span class="text-xs text-gray-600"><b>Tampil untuk guru</b> di aplikasi guru.</span>
                        </label>
                    </div>

                    <label class="flex items-start gap-2 cursor-pointer">
                        <input v-model="form.is_lainnya" type="checkbox" class="mt-0.5 w-4 h-4 rounded text-amber-600" />
                        <span class="text-xs text-gray-600">
                            <b>Pintu darurat («Izin Lainnya»)</b> — untuk keadaan mendadak yang belum ada namanya di daftar.
                            Wali diminta menulis keterangan lebih panjang, dan pemakaiannya dipantau di sini supaya
                            yang sering muncul bisa diangkat jadi jenis sendiri.
                        </span>
                    </label>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block">
                            <span class="text-xs font-semibold text-gray-600">Urutan tampil</span>
                            <input v-model="form.urutan" type="number" min="0" max="999" class="masukan" />
                        </label>
                        <label class="flex items-end gap-2 cursor-pointer pb-2">
                            <input v-model="form.is_aktif" type="checkbox" class="w-4 h-4 rounded text-indigo-600" />
                            <span class="text-xs text-gray-600"><b>Aktif</b></span>
                        </label>
                    </div>
                </div>

                <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 sticky bottom-0 bg-white">
                    <button @click="form = null" class="px-4 py-2 rounded-xl text-xs font-semibold text-gray-500 hover:bg-gray-100">Batal</button>
                    <button @click="simpanJenis" :disabled="mengirim"
                        class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white text-xs font-semibold">
                        {{ mengirim ? 'Menyimpan…' : 'Simpan' }}
                    </button>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { ref, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'

const props = defineProps({
    guru:         { type: Array, default: () => [] },
    izin:         { type: Array, default: () => [] },
    jenis:        { type: Array, default: () => [] },
    filterStatus: { type: String, default: 'all' },
    ringkasan:    { type: Object, default: () => ({}) },
})

const jenisAktif = computed(() => props.jenis.filter(j => j.is_aktif))

// ── Setting jenis izin ──────────────────────────────────────────────────
const form = ref(null)
const errors = ref({})
const mengirim = ref(false)

const kosong = () => ({
    id: null, nama: '', kode: '', deskripsi: '', sifat: 'syari',
    maks_per_periode: '', satuan_kuota: 'pengajuan', basis_kuota: 'sejak_berlaku',
    berlaku_mulai: new Date().toISOString().slice(0, 10),
    maks_hari_per_izin: '', min_hari_sebelumnya: 0,
    butuh_lampiran: false, keterangan_lampiran: '',
    boleh_wali: true, boleh_guru: true, is_lainnya: false,
    urutan: 0, is_aktif: true,
})

function bukaJenis(j) {
    errors.value = {}
    form.value = j ? { ...kosong(), ...j, maks_per_periode: j.maks_per_periode ?? '', maks_hari_per_izin: j.maks_hari_per_izin ?? '' } : kosong()
}

function simpanJenis() {
    const f = form.value
    // Kosong berarti "tanpa batas", bukan nol: string kosong dikirim sebagai
    // null supaya validasi min:1 di server tidak menolaknya.
    const muatan = {
        ...f,
        maks_per_periode:   f.maks_per_periode === '' || f.maks_per_periode === null ? null : Number(f.maks_per_periode),
        maks_hari_per_izin: f.maks_hari_per_izin === '' || f.maks_hari_per_izin === null ? null : Number(f.maks_hari_per_izin),
        min_hari_sebelumnya: Number(f.min_hari_sebelumnya || 0),
        urutan: Number(f.urutan || 0),
    }

    mengirim.value = true
    const opsi = {
        preserveScroll: true,
        onSuccess: () => { form.value = null; errors.value = {} },
        onError: (e) => { errors.value = e },
        onFinish: () => { mengirim.value = false },
    }

    f.id
        ? router.put(route('admin.perizinan.jenis.update', f.id), muatan, opsi)
        : router.post(route('admin.perizinan.jenis.store'), muatan, opsi)
}

function nonaktifkan(j) {
    if (!confirm(`Nonaktifkan "${j.nama}"? Jenis ini hilang dari pilihan wali, tapi riwayat izinnya tetap tersimpan.`)) return
    router.delete(route('admin.perizinan.jenis.destroy', j.id), { preserveScroll: true })
}

// ── Klep kuota ──────────────────────────────────────────────────────────
function ubahKuota(i) {
    if (i.di_luar_kuota) {
        if (!confirm(`Hitung kembali izin ${i.santri} ini ke dalam kuota?`)) return
        router.post(route('admin.perizinan.kuota', i.id), { di_luar_kuota: false }, { preserveScroll: true })
        return
    }

    // Pengecualian harus bisa dijelaskan belakangan: siapa yang memberi dan
    // kenapa ikut tersimpan bersama izinnya.
    const catatan = prompt(`Kecualikan izin ${i.santri} (${i.jenis_label}) dari kuota.\n\nAlasannya:`)
    if (catatan === null || !catatan.trim()) return
    router.post(route('admin.perizinan.kuota', i.id),
        { di_luar_kuota: true, catatan: catatan.trim() }, { preserveScroll: true })
}

const ids = ref(props.guru.filter(g => g.is_petugas).map(g => g.id))
const tabs = [
    { v: 'diajukan', label: 'Menunggu' },
    { v: 'disetujui', label: 'Disetujui' },
    { v: 'ditolak', label: 'Ditolak' },
    { v: 'selesai', label: 'Selesai' },
    { v: 'all', label: 'Semua' },
]

function simpanPetugas() {
    router.post(route('admin.perizinan.petugas'), { petugas_ids: ids.value }, { preserveScroll: true })
}
function setStatus(v) { router.get(route('admin.perizinan.index'), { status: v }, { preserveState: false }) }

function label(s) { return { diajukan: 'Menunggu', disetujui: 'Disetujui', ditolak: 'Ditolak', selesai: 'Selesai', dibatalkan: 'Dibatalkan' }[s] ?? s }
function badge(s) {
    return { diajukan: 'bg-amber-50 text-amber-600', disetujui: 'bg-emerald-50 text-emerald-600',
             ditolak: 'bg-red-50 text-red-500', selesai: 'bg-indigo-50 text-indigo-600',
             dibatalkan: 'bg-gray-100 text-gray-500' }[s] ?? 'bg-gray-100 text-gray-500'
}
</script>

<style scoped>
.masukan {
    @apply mt-1 w-full rounded-xl border border-gray-200 px-3 py-2 text-sm text-gray-800
           focus:border-indigo-400 focus:ring-0 focus:outline-none;
}
.ket { @apply block mt-1 text-[11px] text-gray-400 leading-snug; }
</style>

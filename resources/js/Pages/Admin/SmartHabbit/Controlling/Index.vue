<template>
    <AdminLayout title="Smart Controlling" subtitle="Smart Habbit">

        <Head title="Smart Controlling — Pengaturan" />

        <div class="mb-5">
            <h2 class="text-xl font-semibold text-gray-900">Smart Controlling — Pengaturan</h2>
            <p class="text-sm text-gray-400 mt-0.5">
                Susun periode (1 bulan), kegiatan, jadwal, dan petugasnya. Absen diisi petugas lewat
                <b>form</b> di HP asrama — kartu barcode belum dipakai. Sesi dibuka &amp; ditutup petugas saat
                kegiatan benar-benar mulai, dan kegiatan yang tidak pernah dibuka <b>tidak</b> mengalpha santri.
            </p>
            <Link :href="route('admin.smart-habbit.controlling.sesi.index')"
                class="inline-block mt-2 text-xs font-semibold text-indigo-600 hover:underline">
                → Papan sesi hari ini
            </Link>
        </div>

        <!-- Spanduk karantina: periode uji TIDAK mengirim apa pun ke wali/RamahAnak -->
        <div v-if="periodeUji" class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-100 px-4 py-3">
            <span class="text-amber-600 text-lg leading-none mt-0.5">🧪</span>
            <div class="text-sm text-amber-900">
                <b>{{ periodeUji.bulan_label }} adalah periode UJI COBA.</b>
                Absensinya tidak dikirim ke wali maupun RamahAnak, tidak terbaca di PWA wali, dan tidak ikut dihitung di dashboard.
                Rekapnya dilihat dengan menambahkan <code class="px-1 rounded bg-amber-200">?uji=1</code> pada URL halaman Rekap.
                Semua datanya dapat dibuang dengan <code class="px-1 rounded bg-amber-200">php artisan controlling:bersihkan-uji</code>.
            </div>
        </div>

        <!-- Peringatan pergantian bulan: sistem otomatis pakai periode bulan berjalan -->
        <div v-if="bulanIni && !bulanIni.ada" class="mb-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
            <span class="text-amber-500 text-lg leading-none mt-0.5">⚠</span>
            <div class="text-sm text-amber-800">
                <b>Belum ada periode untuk {{ bulanIni.label }}.</b> Sistem scan otomatis memakai periode bulan berjalan. Buat periode {{ bulanIni.label }} (atau klik <b>Duplikat ⧉</b> pada bulan sebelumnya) agar absensi tercatat di bulan yang benar.
            </div>
        </div>

        <div class="grid lg:grid-cols-3 gap-5">
            <!-- PERIODE -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <h3 class="text-sm font-bold text-gray-800 mb-3">Periode</h3>
                <div class="space-y-2 mb-4 max-h-56 overflow-y-auto">
                    <div v-for="p in periodeList" :key="p.id"
                        :class="['flex items-center justify-between px-3 py-2 rounded-xl border', p.id === periodeId ? 'border-indigo-300 bg-indigo-50/50' : 'border-gray-200']">
                        <button @click="lihatPeriode(p.id)" class="text-left flex-1">
                            <p class="text-sm font-semibold text-gray-800">{{ p.bulan_label }}
                                <span v-if="p.is_aktif" class="ml-1 text-[10px] bg-emerald-100 text-emerald-700 px-1.5 py-0.5 rounded">AKTIF</span>
                                <span v-if="p.is_uji" class="ml-1 text-[10px] bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded">UJI COBA</span>
                            </p>
                            <p class="text-xs text-gray-400">
                                {{ p.jumlah_jadwal }} jadwal<span v-if="p.jumlah_uji"> · {{ p.jumlah_uji }} baris uji</span>
                            </p>
                        </button>
                        <div class="flex items-center gap-1">
                            <button v-if="!p.is_aktif" @click="aktifkan(p)" class="text-[11px] text-indigo-600 hover:underline">Aktifkan</button>
                            <button @click="toggleUji(p)"
                                :class="['text-[11px] hover:underline', p.is_uji ? 'text-emerald-600' : 'text-amber-600']">
                                {{ p.is_uji ? 'Mulai sungguhan' : 'Jadikan uji' }}
                            </button>
                            <button @click="duplikatPeriode(p)" class="p-1 text-gray-400 hover:text-indigo-600" title="Duplikat ke bulan berikutnya">⧉</button>
                            <button @click="hapusPeriode(p)" class="p-1 text-gray-400 hover:text-red-500" title="Hapus">✕</button>
                        </div>
                    </div>
                    <p v-if="!periodeList.length" class="text-xs text-gray-400 text-center py-4">Belum ada periode.</p>
                </div>
                <div class="border-t border-gray-100 pt-3 space-y-2">
                    <div class="grid grid-cols-2 gap-2">
                        <select v-model.number="fPeriode.bulan" :class="inp">
                            <option v-for="b in bulanOpsi" :key="b.v" :value="b.v">{{ b.label }}</option>
                        </select>
                        <input v-model.number="fPeriode.tahun" type="number" min="2024" max="2100" placeholder="Tahun" :class="inp" />
                    </div>
                    <select v-model.number="fPeriode.salin_dari" :class="inp">
                        <option :value="null">Tanpa salinan (jadwal kosong)</option>
                        <option v-for="p in periodeList" :key="p.id" :value="p.id">Salin jadwal dari {{ p.bulan_label }} ({{ p.jumlah_jadwal }})</option>
                    </select>
                    <label class="flex items-start gap-2 px-3 py-2 rounded-xl border border-amber-200 bg-amber-50 cursor-pointer">
                        <input v-model="fPeriode.is_uji" type="checkbox" class="mt-0.5 rounded border-amber-300 text-amber-600 focus:ring-amber-200" />
                        <span class="text-[11px] text-amber-900 leading-snug">
                            <b>Periode uji coba (karantina).</b> Absensinya tidak dikirim ke wali/RamahAnak, tidak terbaca laporan, dan bisa dibuang kapan saja. Pakai ini selama fitur absensi kegiatan masih diuji.
                        </span>
                    </label>
                    <button @click="tambahPeriode" class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">+ Periode</button>
                    <p class="text-[11px] text-gray-400 leading-snug">Pilih "Salin jadwal dari" agar kegiatan bulan sebelumnya otomatis berjalan di bulan ini — lalu tinggal tambah/kurangi.</p>
                </div>
            </div>

            <!-- KEGIATAN -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <h3 class="text-sm font-bold text-gray-800 mb-3">Kegiatan (master)</h3>
                <div class="space-y-2 mb-4 max-h-56 overflow-y-auto">
                    <div v-for="k in kegiatanList" :key="k.id"
                        :class="['flex items-start justify-between gap-2 px-3 py-2 rounded-xl border', k.id === editId ? 'border-indigo-300 bg-indigo-50/50' : 'border-gray-200']">
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-gray-800 truncate">{{ k.nama }}</p>
                            <div class="flex flex-wrap items-center gap-1 mt-0.5">
                                <span :class="['text-[10px] px-1.5 py-0.5 rounded', k.jenis === 'kajian' ? 'bg-violet-100 text-violet-700' : 'bg-sky-100 text-sky-700']">{{ k.jenis }}</span>
                                <span :class="['text-[10px] px-1.5 py-0.5 rounded font-semibold', lingkupWarna[k.lingkup]]">{{ lingkupLabel[k.lingkup] }}</span>
                                <!-- Kegiatan tanpa peserta hampir selalu lingkup/sasaran yang salah ketik -->
                                <span :class="['text-[10px] px-1.5 py-0.5 rounded', k.jumlah_peserta ? 'bg-gray-100 text-gray-600' : 'bg-red-100 text-red-700 font-semibold']">
                                    {{ k.jumlah_peserta }} santri
                                </span>
                            </div>
                            <p class="text-[11px] text-gray-400 mt-0.5 truncate">{{ k.ringkas }}</p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            <button @click="mulaiEdit(k)" class="p-1 text-gray-400 hover:text-indigo-600" title="Ubah">✎</button>
                            <button @click="hapusKegiatan(k)" class="p-1 text-gray-400 hover:text-red-500" title="Hapus">✕</button>
                        </div>
                    </div>
                    <p v-if="!kegiatanList.length" class="text-xs text-gray-400 text-center py-4">Belum ada kegiatan.</p>
                </div>
                <div class="border-t border-gray-100 pt-3 space-y-2">
                    <input v-model="fKegiatan.nama" placeholder="Nama (mis. Sholat Subuh)" :class="inp" />
                    <select v-model="fKegiatan.jenis" :class="inp">
                        <option value="harian">Harian (hadir/telat/alpha)</option>
                        <option value="kajian">Kajian (fleksibel dalam window)</option>
                    </select>

                    <!-- LINGKUP: pagar luar peserta, diturunkan dari jenis kelamin santri -->
                    <div>
                        <label class="text-xs font-medium text-gray-500">Lingkup (siapa pesertanya)</label>
                        <select v-model="fKegiatan.lingkup" :class="inp">
                            <option v-for="l in lingkupOpsi" :key="l.v" :value="l.v">{{ l.label }}</option>
                        </select>
                        <p class="text-[11px] text-gray-400 mt-1 leading-snug">
                            Diambil dari jenis kelamin santri, bukan dari kelas — kelas X/XI/XII campur putra &amp; putri.
                        </p>
                    </div>

                    <input v-model="fKegiatan.tempat" placeholder="Tempat (mis. Masjid Putri)" :class="inp" />

                    <!-- SASARAN: penyempit DI DALAM lingkup -->
                    <div>
                        <label class="text-xs font-medium text-gray-500">Penyempit di dalam lingkup</label>
                        <select v-model="fKegiatan.sasaran" @change="fKegiatan.sasaran_nilai = []" :class="inp">
                            <option v-for="o in sasaranOpsi" :key="o.v" :value="o.v">{{ o.label }}</option>
                        </select>
                    </div>

                    <div v-if="fKegiatan.sasaran === 'jenjang'" class="flex flex-wrap gap-1.5">
                        <button type="button" v-for="j in jenjangOpsi" :key="j.v" @click="toggleNilai(j.v)" :class="chip(fKegiatan.sasaran_nilai.includes(j.v))">{{ j.label }}</button>
                    </div>
                    <div v-if="fKegiatan.sasaran === 'program'" class="flex flex-wrap gap-1.5">
                        <button type="button" v-for="pr in programOpsi" :key="pr" @click="toggleNilai(pr)" :class="chip(fKegiatan.sasaran_nilai.includes(pr))">{{ pr }}</button>
                    </div>
                    <div v-if="fKegiatan.sasaran === 'kelas'" class="flex flex-wrap gap-1.5 max-h-28 overflow-y-auto">
                        <button type="button" v-for="kl in kelasOpsi" :key="kl.id" @click="toggleNilai(kl.id)" :class="chip(fKegiatan.sasaran_nilai.includes(kl.id))">{{ kl.nama }}</button>
                        <p v-if="!kelasOpsi.length" class="text-[11px] text-gray-400">Belum ada kelas aktif.</p>
                    </div>

                    <div class="flex gap-2">
                        <button @click="simpanKegiatan" class="flex-1 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">
                            {{ editId ? 'Simpan perubahan' : '+ Kegiatan' }}
                        </button>
                        <button v-if="editId" @click="batalEdit" class="px-3 py-2 rounded-xl border border-gray-200 text-sm text-gray-500 hover:bg-gray-50">Batal</button>
                    </div>
                </div>
            </div>

            <!-- JADWAL -->
            <div class="bg-white rounded-2xl border border-gray-200 p-4">
                <h3 class="text-sm font-bold text-gray-800 mb-1">Jadwal Periode</h3>
                <p class="text-xs text-gray-400 mb-3">{{ periodeNama || 'Pilih/aktifkan periode dulu' }}</p>
                <div class="space-y-1.5 mb-4 max-h-56 overflow-y-auto">
                    <div v-for="j in jadwalList" :key="j.id" class="flex items-center justify-between px-3 py-1.5 rounded-lg border border-gray-100 text-sm">
                        <div class="min-w-0">
                            <span class="capitalize font-semibold text-gray-700">{{ j.hari }}</span>
                            <span class="text-gray-500"> · {{ j.kegiatan }}</span>
                            <span :class="['ml-1 text-[10px] px-1.5 py-0.5 rounded font-semibold', lingkupWarna[j.lingkup]]">{{ lingkupLabel[j.lingkup] }}</span>
                            <span class="text-gray-400 text-xs"> {{ j.jam_mulai }}–{{ j.jam_selesai }}<span v-if="j.jenis !== 'kajian'"> · telat &gt;{{ j.ambang_telat_menit }}m</span></span>
                            <span v-if="j.berlaku_dari || j.berlaku_sampai"
                                class="ml-1 text-[10px] px-1.5 py-0.5 rounded bg-violet-100 text-violet-700 font-semibold">
                                {{ j.berlaku_dari || '…' }} → {{ j.berlaku_sampai || '…' }}
                            </span>
                        </div>
                        <button @click="hapusJadwal(j)" class="p-1 text-gray-400 hover:text-red-500" title="Hapus">✕</button>
                    </div>
                    <p v-if="!jadwalList.length" class="text-xs text-gray-400 text-center py-4">Belum ada jadwal.</p>
                </div>
                <div v-if="periodeId" class="border-t border-gray-100 pt-3 space-y-2">
                    <select v-model.number="fJadwal.kegiatan_id" :class="inp">
                        <option :value="null">Pilih kegiatan...</option>
                        <option v-for="k in kegiatanList" :key="k.id" :value="k.id">{{ k.nama }} — {{ lingkupLabel[k.lingkup] }} ({{ k.jumlah_peserta }} santri)</option>
                    </select>
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="text-xs font-medium text-gray-500">Hari (boleh pilih banyak)</span>
                            <button type="button" @click="pilihSemuaHari" class="text-[11px] text-indigo-600 hover:underline">
                                {{ fJadwal.hari.length === hariOpsi.length ? 'Kosongkan' : 'Setiap hari' }}
                            </button>
                        </div>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" v-for="h in hariOpsi" :key="h" @click="toggleHari(h)"
                                :class="['px-2.5 py-1 rounded-lg text-xs font-semibold capitalize border transition', fJadwal.hari.includes(h) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-500 border-gray-200 hover:border-indigo-300']">{{ h }}</button>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <input v-model="fJadwal.jam_mulai" type="time" :class="inp" />
                        <input v-model="fJadwal.jam_selesai" type="time" :class="inp" />
                        <input v-model.number="fJadwal.ambang_telat_menit" type="number" min="0" placeholder="telat(m)" :class="inp" />
                    </div>
                    <!-- Masa berlaku: untuk jam yang bergeser sebagian bulan
                         (Ramadhan, pekan ujian). Kosong = berlaku terus. -->
                    <div>
                        <span class="text-xs font-medium text-gray-500">Masa berlaku (opsional — kosongkan bila berlaku terus)</span>
                        <div class="grid grid-cols-2 gap-2 mt-1">
                            <input v-model="fJadwal.berlaku_dari" type="date" :class="inp" />
                            <input v-model="fJadwal.berlaku_sampai" type="date" :class="inp" />
                        </div>
                    </div>
                    <button @click="tambahJadwal" class="w-full py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">
                        + Jadwal<span v-if="fJadwal.hari.length"> ({{ fJadwal.hari.length }} hari)</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Kunci baru: SEKALI tampil. Tidak ada cara membacanya lagi setelah
             halaman disegarkan — yang tersimpan di server hanya sha256-nya. -->
        <div v-if="kunciBaru" class="mt-5 rounded-2xl border-2 border-emerald-300 bg-emerald-50 p-4">
            <p class="text-sm font-bold text-emerald-900">
                Kunci untuk {{ kunciBaru.nama }} ({{ kunciBaru.lingkup }}) — tampil sekali saja
            </p>
            <p class="text-xs text-emerald-800 mt-1 leading-snug">
                Buka tautan ini SATU KALI di HP petugas. Kuncinya lalu disimpan di HP itu dan hilang dari
                alamatnya, jadi tautan ini tidak perlu disimpan di grup WhatsApp.
            </p>
            <div class="mt-2 flex items-center gap-2">
                <input :value="kunciBaru.tautan" readonly
                    class="flex-1 px-3 py-2 rounded-xl border border-emerald-300 bg-white text-xs font-mono" />
                <button @click="salin(kunciBaru.tautan)"
                    class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                    {{ tersalin ? 'Tersalin ✓' : 'Salin' }}
                </button>
            </div>
        </div>

        <!-- PETUGAS ABSEN -->
        <div class="mt-5 bg-white rounded-2xl border border-gray-200 p-4">
            <h3 class="text-sm font-bold text-gray-800">Petugas Absen Kegiatan</h3>
            <p class="text-xs text-gray-400 mt-0.5 mb-3 leading-snug">
                Bukan akun — satu baris = satu HP yang dipercaya untuk satu lingkup. Petugas putri hanya
                dapat membuka kegiatan putri. Kunci hilang? Terbitkan yang baru; yang lama mati seketika.
            </p>

            <div class="grid md:grid-cols-2 gap-2 mb-4">
                <div v-for="p in petugasList" :key="p.id"
                    class="flex items-start justify-between gap-2 px-3 py-2 rounded-xl border border-gray-200">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">
                            {{ p.nama }}
                            <span v-if="!p.is_aktif" class="ml-1 text-[10px] bg-gray-100 text-gray-500 px-1.5 py-0.5 rounded">NONAKTIF</span>
                        </p>
                        <div class="flex flex-wrap items-center gap-1 mt-0.5">
                            <span :class="['text-[10px] px-1.5 py-0.5 rounded font-semibold', lingkupWarna[p.lingkup]]">{{ lingkupLabel[p.lingkup] }}</span>
                            <span class="text-[11px] text-gray-400">
                                {{ p.terakhir_dipakai ? 'terakhir dipakai ' + p.terakhir_dipakai : 'belum pernah dipakai' }}
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button @click="gantiKunci(p)" class="text-[11px] text-indigo-600 hover:underline">Kunci baru</button>
                        <button @click="togglePetugas(p)" class="p-1 text-gray-400 hover:text-amber-600" :title="p.is_aktif ? 'Nonaktifkan' : 'Aktifkan'">⏻</button>
                        <button @click="hapusPetugas(p)" class="p-1 text-gray-400 hover:text-red-500" title="Hapus">✕</button>
                    </div>
                </div>
                <p v-if="!petugasList.length" class="text-xs text-gray-400 py-3">Belum ada petugas.</p>
            </div>

            <div class="border-t border-gray-100 pt-3 grid md:grid-cols-4 gap-2">
                <input v-model="fPetugas.nama" placeholder="Nama/penanda HP (mis. HP Pengurus Putri)" :class="inp" />
                <select v-model="fPetugas.lingkup" :class="inp">
                    <option value="putra">Putra saja</option>
                    <option value="putri">Putri saja</option>
                    <option value="semua">Putra &amp; Putri</option>
                </select>
                <input v-model="fPetugas.keterangan" placeholder="Keterangan (opsional)" :class="inp" />
                <button @click="tambahPetugas" class="py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold">
                    + Petugas &amp; terbitkan kunci
                </button>
            </div>
        </div>
    </AdminLayout>
</template>

<script setup>
import { reactive, computed, ref } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    periodeList: { type: Array, default: () => [] },
    periodeAktif: { type: Object, default: null },
    periodeId: { type: Number, default: null },
    bulanOpsi: { type: Array, default: () => [] },
    bulanIni: { type: Object, default: null },
    kegiatanList: { type: Array, default: () => [] },
    jadwalList: { type: Array, default: () => [] },
    hariOpsi: { type: Array, default: () => [] },
    kelasOpsi: { type: Array, default: () => [] },
    petugasList: { type: Array, default: () => [] },
    kunciBaru: { type: Object, default: null },
    lingkupOpsi: { type: Array, default: () => [] },
    sasaranOpsi: { type: Array, default: () => [] },
})

const periodeNama = computed(() => props.periodeList.find(p => p.id === props.periodeId)?.nama ?? '')

const fPeriode = reactive({ bulan: new Date().getMonth() + 1, tahun: new Date().getFullYear(), salin_dari: null, is_uji: false })

// Periode yang sedang dilihat, bila ia periode uji coba → spanduk karantina.
const periodeUji = computed(() => props.periodeList.find(p => p.id === props.periodeId && p.is_uji) ?? null)
const lingkupLabel = { putra: 'Putra', putri: 'Putri', semua: 'Putra & Putri' }
const lingkupWarna = {
    putra: 'bg-blue-100 text-blue-700',
    putri: 'bg-pink-100 text-pink-700',
    semua: 'bg-amber-100 text-amber-800',
}
const jenjangOpsi = [{ v: 'smp', label: 'SMP (7–9)' }, { v: 'ma', label: 'SMA/MA (10–12)' }]
const programOpsi = ['tahsin', 'tahfidz']

const kegiatanKosong = () => ({ nama: '', jenis: 'harian', lingkup: 'putra', tempat: '', sasaran: 'semua', sasaran_nilai: [] })
const fKegiatan = reactive(kegiatanKosong())
const editId = ref(null)
const fJadwal = reactive({ periode_id: props.periodeId, kegiatan_id: null, hari: [], jam_mulai: '', jam_selesai: '', ambang_telat_menit: 0, berlaku_dari: '', berlaku_sampai: '' })

const opt = { preserveScroll: true }
const lihatPeriode = (id) => router.get(route('admin.smart-habbit.controlling.index'), { periode_id: id }, { preserveScroll: true, preserveState: true })

function tambahPeriode() {
    if (!fPeriode.bulan || !fPeriode.tahun) return
    router.post(route('admin.smart-habbit.controlling.periode.store'), { ...fPeriode }, { ...opt, onSuccess: () => { fPeriode.salin_dari = null } })
}
const aktifkan = (p) => router.post(route('admin.smart-habbit.controlling.periode.activate', p.id), {}, opt)

// Sakelar "mulai sungguhan". Yang berubah hanya baris BARU — stempel uji pada
// baris lama tetap, jadi latihan petugas tidak tiba-tiba terbaca wali.
const toggleUji = async (p) => {
    const pesan = p.is_uji
        ? `Absensi BARU di ${p.bulan_label} akan terbaca laporan admin & PWA wali.`
            + (p.jumlah_uji ? ` ${p.jumlah_uji} baris latihan yang sudah ada TETAP bertanda uji dan tidak akan muncul — buang dengan controlling:bersihkan-uji.` : '')
            + ' Pengiriman WA wali/RamahAnak TIDAK ikut menyala.'
        : `Absensi BARU di ${p.bulan_label} tidak akan terbaca laporan & tidak dikirim ke mana pun. Baris yang sudah ada tidak berubah.`
    if (await confirm({
        title: p.is_uji ? `Akhiri masa uji ${p.bulan_label}?` : `Jadikan ${p.bulan_label} periode uji coba?`,
        message: pesan,
        variant: p.is_uji ? 'primary' : 'danger',
        confirmLabel: p.is_uji ? 'Ya, Mulai Sungguhan' : 'Ya, Jadikan Uji',
    })) router.post(route('admin.smart-habbit.controlling.periode.uji', p.id), {}, opt)
}
const duplikatPeriode = async (p) => { if (await confirm({ title: `Duplikat ke bulan berikutnya?`, message: `Membuat periode bulan setelah ${p.nama} dengan menyalin ${p.jumlah_jadwal} jadwal. Bisa ditambah/dikurangi setelahnya.`, confirmLabel: 'Ya, Duplikat' })) router.post(route('admin.smart-habbit.controlling.periode.duplikat', p.id), {}, opt) }
const hapusPeriode = async (p) => { if (await confirm({ title: `Hapus periode ${p.nama}?`, message: 'Jadwal & absensi periode ini ikut terhapus.', variant: 'danger', irreversible: true, confirmLabel: 'Ya, Hapus' })) router.delete(route('admin.smart-habbit.controlling.periode.destroy', p.id), opt) }

// Multi-hari untuk jadwal
function toggleHari(h) { const i = fJadwal.hari.indexOf(h); i >= 0 ? fJadwal.hari.splice(i, 1) : fJadwal.hari.push(h) }
function pilihSemuaHari() { fJadwal.hari = fJadwal.hari.length === props.hariOpsi.length ? [] : [...props.hariOpsi] }

function toggleNilai(v) {
    const i = fKegiatan.sasaran_nilai.indexOf(v)
    i >= 0 ? fKegiatan.sasaran_nilai.splice(i, 1) : fKegiatan.sasaran_nilai.push(v)
}

function mulaiEdit(k) {
    editId.value = k.id
    Object.assign(fKegiatan, {
        nama: k.nama, jenis: k.jenis, lingkup: k.lingkup, tempat: k.tempat ?? '',
        sasaran: k.sasaran, sasaran_nilai: [...(k.sasaran_nilai ?? [])],
    })
}

function batalEdit() {
    editId.value = null
    Object.assign(fKegiatan, kegiatanKosong())
}

function simpanKegiatan() {
    if (!fKegiatan.nama) return
    const payload = { ...fKegiatan, tempat: fKegiatan.tempat || null }
    if (editId.value) {
        router.put(route('admin.smart-habbit.controlling.kegiatan.update', editId.value), payload,
            { ...opt, onSuccess: batalEdit })
    } else {
        router.post(route('admin.smart-habbit.controlling.kegiatan.store'), payload,
            { ...opt, onSuccess: () => Object.assign(fKegiatan, kegiatanKosong()) })
    }
}
const hapusKegiatan = async (k) => { if (await confirm({ title: `Hapus kegiatan ${k.nama}?`, message: 'Jadwal kegiatan ini ikut terhapus.', variant: 'danger', confirmLabel: 'Ya, Hapus' })) router.delete(route('admin.smart-habbit.controlling.kegiatan.destroy', k.id), { ...opt, onSuccess: batalEdit }) }

function tambahJadwal() {
    if (!fJadwal.kegiatan_id || !fJadwal.hari.length || !fJadwal.jam_mulai || !fJadwal.jam_selesai) return
    router.post(route('admin.smart-habbit.controlling.jadwal.store'),
        { ...fJadwal, periode_id: props.periodeId,
          berlaku_dari: fJadwal.berlaku_dari || null, berlaku_sampai: fJadwal.berlaku_sampai || null },
        { ...opt, onSuccess: () => { fJadwal.kegiatan_id = null; fJadwal.hari = []; fJadwal.jam_mulai = ''; fJadwal.jam_selesai = ''; fJadwal.ambang_telat_menit = 0; fJadwal.berlaku_dari = ''; fJadwal.berlaku_sampai = '' } })
}
const hapusJadwal = (j) => router.delete(route('admin.smart-habbit.controlling.jadwal.destroy', j.id), opt)

// ── Petugas absen ────────────────────────────────────────────────────────
const fPetugas = reactive({ nama: '', lingkup: 'putra', keterangan: '' })
const tersalin = ref(false)

function tambahPetugas() {
    if (!fPetugas.nama) return
    router.post(route('admin.smart-habbit.controlling.petugas.store'), { ...fPetugas },
        { ...opt, onSuccess: () => { fPetugas.nama = ''; fPetugas.keterangan = '' } })
}
const togglePetugas = (p) => router.put(route('admin.smart-habbit.controlling.petugas.update', p.id),
    { nama: p.nama, lingkup: p.lingkup, keterangan: p.keterangan, is_aktif: !p.is_aktif }, opt)
const gantiKunci = async (p) => {
    if (await confirm({
        title: `Terbitkan kunci baru untuk ${p.nama}?`,
        message: 'Kunci yang sekarang langsung tidak berlaku — HP yang memakainya harus dibukakan tautan baru.',
        confirmLabel: 'Ya, Terbitkan',
    })) router.post(route('admin.smart-habbit.controlling.petugas.kunci', p.id), {}, opt)
}
const hapusPetugas = async (p) => {
    if (await confirm({
        title: `Hapus petugas ${p.nama}?`,
        message: 'Sesi yang pernah dibukanya tetap tercatat. Kuncinya berhenti berlaku.',
        variant: 'danger', confirmLabel: 'Ya, Hapus',
    })) router.delete(route('admin.smart-habbit.controlling.petugas.destroy', p.id), opt)
}
async function salin(teks) {
    try { await navigator.clipboard.writeText(teks); tersalin.value = true; setTimeout(() => tersalin.value = false, 2000) } catch (e) { /* peramban lama: biarkan disalin manual */ }
}

const inp = 'w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 bg-white'
const chip = (aktif) => ['px-2.5 py-1 rounded-lg text-xs font-semibold border transition',
    aktif ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-500 border-gray-200 hover:border-indigo-300']
</script>

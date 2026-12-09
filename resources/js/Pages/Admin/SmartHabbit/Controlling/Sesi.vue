<template>
    <AdminLayout title="Papan Sesi Kegiatan" subtitle="Smart Controlling">
        <Head title="Papan Sesi Kegiatan Santri" />

        <div class="mb-5">
            <h2 class="text-xl font-semibold text-gray-900">Papan Sesi Kegiatan Santri</h2>
            <p class="text-sm text-gray-400 mt-0.5">
                Yang dibaca di sini bukan kehadiran santri, melainkan apakah kegiatannya tercatat.
                Sesi yang tidak pernah dibuka <b>tidak</b> mengalpha siapa pun — ia tercatat sebagai
                tidak terlaksana, dan itu catatan tentang pengurusnya.
            </p>
        </div>

        <!-- Saringan -->
        <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-4 flex flex-wrap items-end gap-3">
            <div>
                <label class="text-xs font-medium text-gray-500">Tanggal</label>
                <input v-model="f.tanggal" type="date" :class="inp" @change="muat" />
            </div>
            <div>
                <label class="text-xs font-medium text-gray-500">Lingkup</label>
                <select v-model="f.lingkup" :class="inp" @change="muat">
                    <option :value="null">Putra &amp; Putri</option>
                    <option value="putra">Putra</option>
                    <option value="putri">Putri</option>
                </select>
            </div>
            <p class="text-sm text-gray-500 pb-2">{{ tanggalLabel }}</p>
        </div>

        <div v-if="adaUji" class="mb-4 rounded-2xl border border-amber-300 bg-amber-100 px-4 py-3 text-sm text-amber-900">
            🧪 Sebagian sesi pada tanggal ini bagian dari periode <b>UJI COBA</b> — tidak terbaca PWA wali, tidak
            dikirim ke mana pun, dan bisa dibuang. Masa ujinya diakhiri dari halaman Setting ("Mulai sungguhan").
        </div>

        <div v-if="libur" class="mb-4 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <b>{{ libur.nama }}</b> ditandai <b>santri pulang</b> ({{ libur.sumber }}), jadi tidak ada sesi kegiatan
            pada tanggal ini — dan tidak ada yang dicatat tidak terlaksana. Bila santri sebenarnya tetap di pesantren,
            matikan tanda "santri pulang" pada hari libur itu.
        </div>

        <!-- Ringkasan -->
        <div class="grid grid-cols-2 md:grid-cols-6 gap-2 mb-4">
            <div v-for="k in kartu" :key="k.label"
                :class="['rounded-2xl border p-3', k.nilai ? k.warna : 'border-gray-200 bg-white']">
                <p class="text-xl font-bold text-gray-800">{{ k.nilai }}</p>
                <p class="text-[11px] text-gray-500 leading-tight">{{ k.label }}</p>
            </div>
        </div>

        <div v-if="$page.props.errors?.sesi" class="mb-4 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            {{ $page.props.errors.sesi }}
        </div>

        <!-- Daftar sesi -->
        <div class="space-y-2">
            <div v-for="s in papan" :key="s.jadwal_id" class="bg-white rounded-2xl border border-gray-200 p-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold text-gray-800">
                            {{ s.kegiatan }}
                            <span :class="['ml-1 text-[10px] px-1.5 py-0.5 rounded font-semibold', lingkupWarna[s.lingkup]]">{{ lingkupLabel[s.lingkup] }}</span>
                            <span :class="['ml-1 text-[10px] px-1.5 py-0.5 rounded font-semibold', warnaStatus[s.status]]">{{ labelStatus[s.status] }}</span>
                            <span v-if="s.tidak_lengkap" class="ml-1 text-[10px] px-1.5 py-0.5 rounded font-semibold bg-amber-100 text-amber-800">TIDAK LENGKAP</span>
                            <span v-if="s.is_uji" class="ml-1 text-[10px] px-1.5 py-0.5 rounded font-semibold bg-amber-100 text-amber-800">UJI</span>
                        </p>
                        <p class="text-xs text-gray-400 mt-0.5">
                            {{ s.jam_mulai }}–{{ s.jam_selesai }}<span v-if="s.tempat"> · {{ s.tempat }}</span>
                            · boleh dibuka {{ s.buka_dari }}–{{ s.tutup_sampai }}
                        </p>
                        <p class="text-xs text-gray-500 mt-1">
                            Ditandai <b>{{ s.ditandai }}</b> / {{ s.jumlah_peserta }}
                            <span v-if="s.belum" class="text-amber-600"> · {{ s.belum }} belum</span>
                            <span class="text-gray-400">
                                · H {{ s.rincian.hadir }} · T {{ s.rincian.telat }} · I {{ s.rincian.izin }}
                                · S {{ s.rincian.sakit }} · A {{ s.rincian.alpha }}
                            </span>
                        </p>
                        <p v-if="s.dibuka_oleh || s.ditutup_oleh" class="text-[11px] text-gray-400 mt-0.5">
                            <span v-if="s.dibuka_oleh">dibuka {{ s.dibuka_pada }} oleh {{ s.dibuka_oleh }}</span>
                            <span v-if="s.ditutup_oleh"> · ditutup {{ s.ditutup_pada }} oleh {{ s.ditutup_oleh }}</span>
                        </p>
                        <p v-if="s.alasan_ditiadakan" class="text-[11px] text-gray-500 italic mt-0.5">{{ s.alasan_ditiadakan }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <Link v-if="s.sesi_id" :href="route('admin.smart-habbit.controlling.sesi.detail', s.sesi_id)"
                            class="px-3 py-1.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-600 hover:bg-gray-50">
                            Lihat / koreksi
                        </Link>
                        <button v-if="!s.sesi_id || ['terjadwal', 'tidak_terlaksana'].includes(s.status)" @click="buka(s)"
                            class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
                            Buka sesi
                        </button>
                        <button v-if="s.status === 'berjalan'" @click="tutup(s, false)"
                            class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold">
                            Tutup
                        </button>
                        <button v-if="s.status === 'berjalan' && s.belum" @click="tutup(s, true)"
                            class="px-3 py-1.5 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold">
                            Tutup paksa ({{ s.belum }} → alpha)
                        </button>
                        <button v-if="['selesai', 'ditiadakan', 'tidak_terlaksana'].includes(s.status) && s.sesi_id"
                            @click="bukaUlang(s)"
                            class="px-3 py-1.5 rounded-xl border border-indigo-200 text-xs font-semibold text-indigo-600 hover:bg-indigo-50">
                            Buka ulang
                        </button>
                        <button v-if="!['selesai', 'ditiadakan'].includes(s.status)" @click="mulaiTiadakan(s)"
                            class="px-3 py-1.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-500 hover:bg-gray-50">
                            Tiadakan
                        </button>
                    </div>
                </div>

                <!-- Alasan ditiadakan: wajib, karena "tidak berjalan" tanpa sebab
                     tidak bisa dibedakan dari kelalaian saat dibaca bulan depan -->
                <div v-if="tiadakanId === s.jadwal_id" class="mt-3 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-3">
                    <input v-model="alasan" placeholder="Alasan (mis. jamnya bergeser karena kegiatan sekolah)"
                        class="flex-1 min-w-60 px-3 py-2 rounded-xl border border-gray-200 text-sm" />
                    <button @click="tiadakan(s)" class="px-3 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold">Simpan</button>
                    <button @click="tiadakanId = null" class="px-3 py-2 rounded-xl border border-gray-200 text-xs text-gray-500">Batal</button>
                </div>
            </div>

            <p v-if="!papan.length" class="text-center text-sm text-gray-400 py-10 bg-white rounded-2xl border border-gray-200">
                Tidak ada jadwal kegiatan pada tanggal ini.
            </p>
        </div>
    </AdminLayout>
</template>

<script setup>
import { reactive, ref, computed } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import AdminLayout from '@/Layouts/AdminLayout.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    tanggal: { type: String, required: true },
    tanggalLabel: { type: String, default: '' },
    lingkup: { type: String, default: null },
    hariIni: { type: String, default: '' },
    papan: { type: Array, default: () => [] },
    libur: { type: Object, default: null },
    ringkasan: { type: Object, default: () => ({}) },
})

const f = reactive({ tanggal: props.tanggal, lingkup: props.lingkup })
const tiadakanId = ref(null)
const alasan = ref('')
const opt = { preserveScroll: true }

const labelStatus = {
    terjadwal: 'Belum dibuka', berjalan: 'Berjalan', selesai: 'Selesai',
    tidak_terlaksana: 'Tidak terlaksana', ditiadakan: 'Ditiadakan',
}
const warnaStatus = {
    terjadwal: 'bg-gray-100 text-gray-500', berjalan: 'bg-indigo-100 text-indigo-700',
    selesai: 'bg-emerald-100 text-emerald-700', tidak_terlaksana: 'bg-red-100 text-red-700',
    ditiadakan: 'bg-amber-100 text-amber-800',
}
const lingkupLabel = { putra: 'Putra', putri: 'Putri', semua: 'Putra & Putri' }
const lingkupWarna = {
    putra: 'bg-blue-100 text-blue-700', putri: 'bg-pink-100 text-pink-700',
    semua: 'bg-amber-100 text-amber-800',
}

const adaUji = computed(() => props.papan.some(s => s.is_uji))

const kartu = computed(() => [
    { label: 'Jadwal hari ini', nilai: props.ringkasan.jadwal ?? 0, warna: 'border-gray-200 bg-white' },
    { label: 'Berjalan', nilai: props.ringkasan.berjalan ?? 0, warna: 'border-indigo-200 bg-indigo-50' },
    { label: 'Selesai', nilai: props.ringkasan.selesai ?? 0, warna: 'border-emerald-200 bg-emerald-50' },
    { label: 'Tidak lengkap', nilai: props.ringkasan.tidak_lengkap ?? 0, warna: 'border-amber-200 bg-amber-50' },
    { label: 'Tidak terlaksana', nilai: props.ringkasan.tidak_terlaksana ?? 0, warna: 'border-red-200 bg-red-50' },
    { label: 'Ditiadakan', nilai: props.ringkasan.ditiadakan ?? 0, warna: 'border-amber-200 bg-amber-50' },
])

const muat = () => router.get(route('admin.smart-habbit.controlling.sesi.index'),
    { tanggal: f.tanggal, lingkup: f.lingkup }, { preserveState: true, preserveScroll: true })

const R = (n, ...a) => route(`admin.smart-habbit.controlling.sesi.${n}`, ...a)

async function buka(s) {
    const lewat = s.fase === 'lewat'
    if (!(await confirm({
        title: `Buka sesi ${s.kegiatan}?`,
        message: lewat
            ? 'Batas waktunya sudah lewat, jadi sesi ini dibuka atas nama Anda. Roster peserta dibekukan sekarang dan petugas/Anda dapat menandainya.'
            : `Roster ${s.jumlah_peserta} peserta dibekukan sekarang. Petugas dapat langsung mengabsen.`,
        variant: 'primary', confirmLabel: 'Ya, Buka',
    }))) return
    router.post(R('buka'), { jadwal_id: s.jadwal_id, tanggal: f.tanggal }, opt)
}

async function tutup(s, paksa) {
    if (!(await confirm({
        title: paksa ? `Tutup paksa & alpha ${s.belum} santri?` : 'Tutup sesi ini?',
        message: paksa
            ? `${s.belum} peserta yang belum ditandai akan dicatat ALPHA atas nama Anda, dengan jejak. Ini satu-satunya cara alpha lahir tanpa petugas menandainya.`
            : (s.belum
                ? `Masih ada ${s.belum} peserta belum ditandai. Sesi akan tercatat TIDAK LENGKAP — tidak ada yang dialpha.`
                : 'Semua peserta sudah ditandai.'),
        variant: paksa ? 'danger' : 'primary',
        confirmLabel: paksa ? 'Ya, Tutup Paksa' : 'Ya, Tutup',
    }))) return
    router.post(R('tutup', s.sesi_id), { paksa }, opt)
}

async function bukaUlang(s) {
    if (!(await confirm({
        title: 'Buka ulang sesi ini?',
        message: 'Petugas dapat menandai lagi. Tanda yang sudah ada dipertahankan.',
        variant: 'primary', confirmLabel: 'Ya, Buka Ulang',
    }))) return
    router.post(R('buka-ulang', s.sesi_id), {}, opt)
}

function mulaiTiadakan(s) {
    tiadakanId.value = s.jadwal_id
    alasan.value = ''
}

function tiadakan(s) {
    if (!alasan.value.trim()) return
    router.post(R('tiadakan'), { jadwal_id: s.jadwal_id, tanggal: f.tanggal, alasan: alasan.value.trim() },
        { ...opt, onSuccess: () => { tiadakanId.value = null; alasan.value = '' } })
}

const inp = 'px-3 py-2 rounded-xl border border-gray-200 text-sm focus:outline-none focus:border-indigo-500 bg-white'
</script>

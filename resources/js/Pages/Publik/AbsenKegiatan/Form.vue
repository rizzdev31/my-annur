<template>
    <div class="min-h-screen bg-slate-50 pb-28">
        <Head :title="`Absen ${sesi.kegiatan}`" />

        <!-- Kepala + bilah kemajuan: menempel, karena sesi tidak boleh ditutup
             tanpa petugas melihat angkanya (lihat tombol Tutup di bawah). -->
        <header class="bg-white border-b border-slate-200 px-4 py-3 sticky top-0 z-20">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <button @click="kembali" class="text-xs text-slate-400 mb-0.5">← Semua kegiatan</button>
                    <p class="font-bold text-slate-800 truncate">{{ sesi.kegiatan }}</p>
                    <p class="text-[11px] text-slate-400">
                        {{ sesi.jam_mulai }}–{{ sesi.jam_selesai }}<span v-if="sesi.tempat"> · {{ sesi.tempat }}</span>
                        · batas {{ sesi.tutup_sampai }}
                    </p>
                </div>
                <span :class="['text-[11px] px-2 py-1 rounded-lg font-semibold shrink-0',
                    sesi.berjalan ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-500']">
                    {{ sesi.status_label }}
                </span>
            </div>

            <div class="mt-2.5">
                <div class="flex items-center justify-between text-xs mb-1">
                    <span class="font-semibold text-slate-600">Ditandai {{ ditandai }} / {{ total }}</span>
                    <span v-if="belum" class="text-amber-600 font-semibold">{{ belum }} belum</span>
                    <span v-else class="text-emerald-600 font-semibold">lengkap</span>
                </div>
                <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full rounded-full transition-all"
                        :class="belum ? 'bg-indigo-500' : 'bg-emerald-500'"
                        :style="{ width: persen + '%' }"></div>
                </div>
            </div>
        </header>

        <div v-if="sesi.is_uji" class="mx-4 mt-3 rounded-xl border border-amber-300 bg-amber-100 px-3 py-2 text-xs text-amber-900">
            🧪 Ini sesi <b>UJI COBA</b>. Hasilnya tidak dikirim ke wali dan boleh dihapus kapan saja.
        </div>

        <div v-if="galat" class="mx-4 mt-3 rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
            {{ galat }}
        </div>

        <!-- Pencarian & saringan: 88 nama dalam satu daftar tidak terbaca di HP -->
        <div class="px-4 pt-3 space-y-2">
            <input v-model="cari" type="search" placeholder="Cari nama…"
                class="w-full px-3 py-2.5 rounded-xl border border-slate-200 text-sm bg-white focus:outline-none focus:border-indigo-400" />
            <div class="flex gap-1.5 overflow-x-auto pb-1">
                <button v-for="f in saringan" :key="f.v" @click="filter = f.v"
                    :class="['px-2.5 py-1 rounded-lg text-xs font-semibold border whitespace-nowrap',
                        filter === f.v ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-500 border-slate-200']">
                    {{ f.label }}<span v-if="hitung[f.v] !== undefined"> · {{ hitung[f.v] }}</span>
                </button>
            </div>
        </div>

        <!-- Daftar per kelas -->
        <div class="px-4 pt-2 space-y-4">
            <div v-for="g in kelompok" :key="g.kelas">
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wide mb-1.5 px-1">{{ g.kelas }}</p>
                <div class="bg-white rounded-2xl border border-slate-200 divide-y divide-slate-100">
                    <div v-for="r in g.rows" :key="r.santri_id" class="px-3 py-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-slate-800 truncate">{{ r.nama }}</p>
                                <p class="text-[11px] text-slate-400">
                                    <span v-if="r.terkunci_fakta && r.keterangan">{{ r.keterangan }}</span>
                                    <span v-else-if="r.jam">ditandai {{ r.jam }}</span>
                                    <span v-else>belum ditandai</span>
                                </p>
                            </div>
                            <span v-if="!sesi.berjalan"
                                :class="['text-[11px] px-2 py-1 rounded-lg font-bold shrink-0', warna[r.status]]">
                                {{ singkat[r.status] }}
                            </span>
                        </div>

                        <div v-if="sesi.berjalan" class="flex gap-1.5 mt-2">
                            <button v-for="s in pilihan" :key="s.v" @click="tandai(r, s.v)"
                                :disabled="kirim.has(r.santri_id)"
                                :class="['flex-1 py-2 rounded-lg text-xs font-bold border transition disabled:opacity-40',
                                    r.status === s.v ? s.aktif : 'bg-white text-slate-400 border-slate-200']">
                                {{ s.label }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p v-if="!kelompok.length" class="text-center text-sm text-slate-400 py-8">
                Tidak ada nama yang cocok.
            </p>
        </div>

        <!-- Penutup: tombol massal ada di AKHIR, bukan nilai awal di depan.
             Tidak ada yang terisi otomatis — yang ada hanya penutup yang disengaja. -->
        <div v-if="sesi.berjalan"
            class="fixed bottom-0 left-0 right-0 bg-white border-t border-slate-200 px-4 py-3 space-y-2">
            <button v-if="belum" @click="tandaiSisanya" :disabled="sibuk"
                class="w-full py-2.5 rounded-xl bg-emerald-600 active:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold">
                Tandai sisanya HADIR ({{ belum }})
            </button>
            <button @click="tutup" :disabled="sibuk"
                class="w-full py-2.5 rounded-xl text-sm font-semibold disabled:opacity-50"
                :class="belum ? 'border border-slate-200 text-slate-600' : 'bg-indigo-600 active:bg-indigo-700 text-white'">
                Tutup sesi
            </button>
        </div>

        <ConfirmHost />
    </div>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import ConfirmHost from '@/Components/ConfirmHost.vue'
import { confirm } from '@/composables/useConfirm'

const props = defineProps({
    petugas: { type: Object, required: true },
    sesi: { type: Object, required: true },
    peserta: { type: Array, default: () => [] },
    ringkas: { type: Object, default: () => ({}) },
})

// Salinan lokal: satu ketukan mengubah layar seketika, lalu dikirim. Bila
// kirimannya gagal, baris itu DIKEMBALIKAN ke status sebelumnya — petugas
// tidak boleh percaya pada tanda yang sebenarnya tak tersimpan.
const rows = reactive(props.peserta.map(p => ({ ...p })))
const kirim = reactive(new Set())
const cari = ref('')
const filter = ref('semua')
const galat = ref('')
const sibuk = ref(false)

const pilihan = [
    { v: 'hadir', label: 'H', aktif: 'bg-emerald-600 text-white border-emerald-600' },
    { v: 'telat', label: 'T', aktif: 'bg-amber-500 text-white border-amber-500' },
    { v: 'izin',  label: 'I', aktif: 'bg-sky-600 text-white border-sky-600' },
    { v: 'sakit', label: 'S', aktif: 'bg-violet-600 text-white border-violet-600' },
    { v: 'alpha', label: 'A', aktif: 'bg-red-600 text-white border-red-600' },
]
const singkat = { belum: '—', hadir: 'Hadir', telat: 'Telat', izin: 'Izin', sakit: 'Sakit', alpha: 'Alpha' }
const warna = {
    belum: 'bg-slate-100 text-slate-400', hadir: 'bg-emerald-100 text-emerald-700',
    telat: 'bg-amber-100 text-amber-700', izin: 'bg-sky-100 text-sky-700',
    sakit: 'bg-violet-100 text-violet-700', alpha: 'bg-red-100 text-red-700',
}
const saringan = [
    { v: 'semua', label: 'Semua' }, { v: 'belum', label: 'Belum' },
    { v: 'hadir', label: 'Hadir' }, { v: 'telat', label: 'Telat' },
    { v: 'izin', label: 'Izin' }, { v: 'sakit', label: 'Sakit' }, { v: 'alpha', label: 'Alpha' },
]

const total = computed(() => rows.length)
const belum = computed(() => rows.filter(r => r.status === 'belum').length)
const ditandai = computed(() => total.value - belum.value)
const persen = computed(() => total.value ? Math.round(ditandai.value / total.value * 100) : 0)
const hitung = computed(() => {
    const h = { semua: rows.length }
    for (const r of rows) h[r.status] = (h[r.status] ?? 0) + 1
    return h
})

const kelompok = computed(() => {
    const q = cari.value.trim().toLowerCase()
    const hasil = []
    for (const r of rows) {
        if (filter.value !== 'semua' && r.status !== filter.value) continue
        if (q && !r.nama.toLowerCase().includes(q)) continue
        let g = hasil.find(x => x.kelas === r.kelas)
        if (!g) hasil.push(g = { kelas: r.kelas, rows: [] })
        g.rows.push(r)
    }
    return hasil
})

const kembali = () => router.visit(route('absen-kegiatan.papan'))

async function tandai(row, status) {
    if (row.status === status) return
    const sebelum = row.status
    const jamSebelum = row.jam
    row.status = status
    kirim.add(row.santri_id)
    galat.value = ''
    try {
        const { data } = await window.axios.post(
            route('absen-kegiatan.tandai', props.sesi.id),
            { santri_id: row.santri_id, status })
        row.jam = data.jam
        row.terkunci_fakta = false
        row.keterangan = null
    } catch (e) {
        row.status = sebelum
        row.jam = jamSebelum
        galat.value = `${row.nama}: ${e?.response?.data?.message ?? 'gagal tersimpan, coba lagi.'}`
    } finally {
        kirim.delete(row.santri_id)
    }
}

async function tandaiSisanya() {
    const n = belum.value
    const ok = await confirm({
        title: `Tandai ${n} santri sisanya HADIR?`,
        message: 'Yang sudah Anda tandai (izin/sakit/telat/alpha) tidak berubah. Pastikan sisanya memang hadir.',
        variant: 'success', confirmLabel: `Ya, ${n} orang HADIR`,
    })
    if (!ok) return

    sibuk.value = true
    galat.value = ''
    try {
        const { data } = await window.axios.post(
            route('absen-kegiatan.sisanya', props.sesi.id), { status: 'hadir' })
        for (const baru of data.roster.peserta) {
            const r = rows.find(x => x.santri_id === baru.santri_id)
            if (r) Object.assign(r, baru)
        }
    } catch (e) {
        galat.value = e?.response?.data?.message ?? 'Gagal menandai sisanya.'
    } finally {
        sibuk.value = false
    }
}

async function tutup() {
    const ok = await confirm({
        title: 'Tutup sesi ini?',
        message: belum.value
            ? `Masih ada ${belum.value} dari ${total.value} peserta yang belum ditandai. Sesi akan tercatat TIDAK LENGKAP — mereka tidak dialpha, tetapi kelalaian pencatatannya tercatat.`
            : `Semua ${total.value} peserta sudah ditandai. Setelah ditutup, perubahan hanya bisa lewat admin.`,
        variant: belum.value ? 'danger' : 'primary',
        confirmLabel: 'Ya, Tutup Sesi',
    })
    if (!ok) return

    sibuk.value = true
    try {
        await window.axios.post(route('absen-kegiatan.tutup', props.sesi.id))
        kembali()
    } catch (e) {
        galat.value = e?.response?.data?.message ?? 'Gagal menutup sesi.'
        sibuk.value = false
    }
}
</script>

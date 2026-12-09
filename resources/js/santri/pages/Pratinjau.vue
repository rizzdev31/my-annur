<script setup>
/**
 * HALAMAN PRATINJAU DESAIN (hanya untuk pengembangan lokal).
 *
 * Menampilkan seluruh komponen portal santri dengan data CONTOH — tanpa login,
 * tanpa API, tanpa database. Gunanya supaya arah visualnya bisa dinilai dan
 * diperbaiki lebih dulu, sebelum menyentuh sembilan halaman sungguhan.
 *
 * Datanya sengaja TIDAK rapi: nama panjang yang terpotong, nilai dua digit dan
 * tiga digit, keterangan kosong, angka nol. Pratinjau dengan data cantik
 * menyembunyikan justru masalah yang paling sering muncul di layar nyata.
 */
import { ref, onMounted } from 'vue'
import PageHeader from '../components/PageHeader.vue'
import StatCard from '../components/StatCard.vue'
import StatusBadge from '../components/StatusBadge.vue'
import Baris from '../components/Baris.vue'
import KeadaanKosong from '../components/KeadaanKosong.vue'
import KeadaanGalat from '../components/KeadaanGalat.vue'
import Skeleton from '../components/Skeleton.vue'
import RingkasanKehadiran from '../components/RingkasanKehadiran.vue'
import PanelPengumuman from '../components/PanelPengumuman.vue'
import GulirBerita from '../components/GulirBerita.vue'
import KartuPrestasi from '../components/KartuPrestasi.vue'
import PanelCapaianQuran from '../components/PanelCapaianQuran.vue'

const tema = ref('sistem')

function setTema(t) {
    tema.value = t
    const el = document.documentElement
    if (t === 'sistem') el.removeAttribute('data-tema')
    else el.setAttribute('data-tema', t)
}
onMounted(() => setTema('sistem'))

const absen = [
    { mapel: 'Bahasa Arab', info: '12 Nov 2026 · Ust. Irfandi Amiruddin, Lc., M.Pd.', status: 'hadir' },
    { mapel: 'Matematika', info: '12 Nov 2026 · Ustadzah Dianita Wahyu Ningsih', status: 'telat' },
    { mapel: 'Al-Qur\'an Hadits', info: '11 Nov 2026 · Ust. M. Lutfi Syaifuddin Umar', status: 'izin' },
    { mapel: 'Pendidikan Kewarganegaraan dan Sejarah', info: '11 Nov 2026', status: 'alpha' },
]

/* Panel kehadiran beranda. Tiga keadaan ini yang menentukan apakah
   rancangannya bertahan: bulan sehat, bulan bermasalah, dan bulan yang
   belum punya satu sesi pun. Yang terakhir paling sering lupa diuji. */
const trenContoh = [
    { bulan: 'Jul', hadir: 0, telat: 0, alpha: 0, total: 0, persen: 0 },
    { bulan: 'Agu', hadir: 13, telat: 2, alpha: 3, total: 18, persen: 72 },
    { bulan: 'Sep', hadir: 19, telat: 1, alpha: 2, total: 22, persen: 86 },
    { bulan: 'Okt', hadir: 22, telat: 1, alpha: 1, total: 24, persen: 91 },
    { bulan: 'Nov', hadir: 20, telat: 2, alpha: 1, total: 23, persen: 88 },
    { bulan: 'Des', hadir: 22, telat: 1, alpha: 0, total: 23, persen: 96 },
]

const kehadiranContoh = [
    {
        nama: 'Bulan sehat',
        kbm: { hadir: 22, telat: 1, izin: 0, sakit: 0, alpha: 0, total: 23, persen_hadir: 96 },
        controlling: { hadir: 48, telat: 3, alpha: 1, total: 52, persen_hadir: 92 },
        tren: trenContoh,
    },
    {
        nama: 'Bulan bermasalah',
        kbm: { hadir: 17, telat: 3, izin: 1, sakit: 2, alpha: 2, total: 25, persen_hadir: 68 },
        controlling: { hadir: 30, telat: 2, alpha: 8, total: 40, persen_hadir: 75 },
        tren: trenContoh,
    },
    {
        nama: 'Belum ada sesi',
        kbm: { hadir: 0, telat: 0, izin: 0, sakit: 0, alpha: 0, total: 0, persen_hadir: 0 },
        controlling: { hadir: 0, telat: 0, alpha: 0, total: 0, persen_hadir: 0 },
        tren: trenContoh.map((m) => ({ ...m, hadir: 0, telat: 0, alpha: 0, total: 0, persen: 0 })),
    },
]

/* Pengumuman: satu bergambar, satu bertautan, satu berjudul panjang —
   tiga bentuk yang benar-benar dikirim admin. */
const pengumumanContoh = [
    { id: 1, judul: 'Panggilan Wali Santri Kelas 9 — Persiapan Ujian Akhir Semester Gasal', tanggal: '8 Desember 2026', gambar: null, link: null },
    { id: 2, judul: 'Jadwal Libur Akhir Semester', tanggal: '5 Desember 2026', gambar: null, link: 'https://ppmannursidoarjo.com' },
    { id: 3, judul: 'Pembayaran SPP Desember', tanggal: '1 Desember 2026', gambar: null, link: null },
    { id: 4, judul: 'Pengumuman keempat yang tidak ikut tampil di beranda', tanggal: '28 November 2026', gambar: null, link: null },
]

/* Berita CMS: satu tanpa gambar, supaya petak gradien penggantinya ikut
   dinilai — bukan hanya kasus yang semua fotonya ada. */
const beritaCmsContoh = [
    { judul: 'Haflah Akhirussanah dan Wisuda Tahfidz Angkatan XII', ringkasan: '', gambar: '/aset-santri/banner-1.webp', link: 'https://ppmannursidoarjo.com', tanggal: '6 Des 2026' },
    { judul: 'Santri An-Nur Raih Juara MTQ Tingkat Provinsi', ringkasan: '', gambar: null, link: 'https://ppmannursidoarjo.com', tanggal: '2 Des 2026' },
    { judul: 'Pembangunan Asrama Putri Tahap Dua Dimulai', ringkasan: '', gambar: '/aset-santri/banner-2.webp', link: 'https://ppmannursidoarjo.com', tanggal: '27 Nov 2026' },
]

const prestasiContoh = [
    {
        nama: 'Juara 1–3 (beraura emas)',
        data: {
            total: 6, juara: 2,
            sorot: { peringkat: 'juara_1', peringkat_label: 'Juara 1', tingkat_label: 'Provinsi', judul: 'Musabaqah Hifzhil Qur\'an 10 Juz Tingkat Provinsi Jawa Timur', tanggal_teks: '21 November 2026', foto: null },
        },
    },
    {
        nama: 'Ikut serta (tanpa aura)',
        data: {
            total: 2, juara: 0,
            sorot: { peringkat: 'peserta', peringkat_label: 'Peserta', tingkat_label: 'Kabupaten', judul: 'Olimpiade Sains Madrasah', tanggal_teks: '3 Oktober 2026', foto: null },
        },
    },
    { nama: 'Belum ada prestasi', data: { total: 0, juara: 0, sorot: null } },
]

const capaianContoh = [
    {
        nama: 'Sudah berjalan',
        tahfidz: { persen: 34, juz_selesai: 4, total_ayat: 1250, tasmi_lulus: 3 },
        tahsin: { level: 2, label: 'Mutawassith', materi_lulus: 7, materi_total: 12, persen: 58, tasnif_lulus: 1 },
    },
    {
        nama: 'Santri baru (nol) & materi tahsin belum disetel',
        tahfidz: { persen: 0, juz_selesai: 0, total_ayat: 0, tasmi_lulus: 0 },
        tahsin: { level: 1, label: 'Mubtadi', materi_lulus: 0, materi_total: 0, persen: 0, tasnif_lulus: 0 },
    },
]

const setoran = [
    { jenis: 'Setoran baru', info: '12 Nov 2026 · 18 ayat · lancar, perbaiki mad', nilai: 88, lulus: true },
    { jenis: 'Murojaah', info: '11 Nov 2026 · 40 ayat', nilai: 76, lulus: true },
    { jenis: 'Setoran baru', info: '10 Nov 2026 · 7 ayat · belum lancar', nilai: 58, lulus: false },
]
</script>

<template>
    <div>
        <PageHeader judul="Pratinjau Desain"
            keterangan="Komponen portal santri dengan data contoh — tidak terhubung ke database." />

        <!-- Pemilih tema: mode gelap harus bisa dinilai di sini juga, bukan
             hanya dengan mengubah setelan HP. -->
        <div class="s-kartu p-3 mb-5">
            <p class="s-label mb-2" style="color: var(--s-text-muted)">Tema</p>
            <div class="flex gap-2">
                <button v-for="t in ['sistem', 'terang', 'gelap']" :key="t" @click="setTema(t)"
                    class="s-tap flex-1 rounded-xl s-kecil capitalize transition"
                    :style="tema === t
                        ? { background: 'var(--s-primary)', color: 'var(--s-primary-ink)', fontWeight: 700 }
                        : { background: 'var(--s-surface-2)', color: 'var(--s-text-muted)', border: '1px solid var(--s-border)' }">
                    {{ t }}
                </button>
            </div>
        </div>

        <!-- ══ Panel kehadiran (beranda) ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Panel Kehadiran — Beranda</p>
        <div class="mb-6 space-y-3">
            <template v-for="k in kehadiranContoh" :key="k.nama">
                <p class="s-kecil" style="color: var(--s-text-muted)">{{ k.nama }}</p>
                <RingkasanKehadiran :kbm="k.kbm" :controlling="k.controlling" :tren="k.tren" />
            </template>
            <p class="s-kecil" style="color: var(--s-text-muted)">Sedang memuat</p>
            <RingkasanKehadiran memuat />
        </div>

        <!-- ══ Panel pengumuman ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Panel Pengumuman — Beranda</p>
        <div class="mb-6 space-y-3">
            <PanelPengumuman :item="pengumumanContoh" ada-semua />
            <p class="s-kecil" style="color: var(--s-text-muted)">Sedang memuat</p>
            <PanelPengumuman memuat />
        </div>

        <!-- ══ Berita pesantren ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Berita Pesantren — Beranda</p>
        <div class="mb-3"><GulirBerita :item="beritaCmsContoh" sumber="https://ppmannursidoarjo.com" /></div>
        <p class="s-kecil mb-2" style="color: var(--s-text-muted)">Cache CMS kosong</p>
        <div class="mb-6"><GulirBerita :item="[]" sumber="https://ppmannursidoarjo.com" /></div>

        <!-- ══ Prestasi ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Kartu Prestasi — Beranda</p>
        <div class="mb-6 space-y-3">
            <template v-for="k in prestasiContoh" :key="k.nama">
                <p class="s-kecil" style="color: var(--s-text-muted)">{{ k.nama }}</p>
                <KartuPrestasi :prestasi="k.data" />
            </template>
        </div>

        <!-- ══ Capaian Qur'an ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Capaian Qur'an — Beranda</p>
        <div class="mb-6 space-y-3">
            <template v-for="k in capaianContoh" :key="k.nama">
                <p class="s-kecil" style="color: var(--s-text-muted)">{{ k.nama }}</p>
                <PanelCapaianQuran :tahfidz="k.tahfidz" :tahsin="k.tahsin" />
            </template>
        </div>

        <!-- ══ Kartu angka ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Kartu Angka</p>
        <div class="grid grid-cols-3 gap-3 mb-5">
            <StatCard :nilai="62" satuan="%" label="Hafal" nada="primer" />
            <StatCard :nilai="4" label="Juz selesai" nada="aksen" />
            <StatCard :nilai="1250" label="Total ayat" />
        </div>
        <div class="grid grid-cols-4 gap-2 mb-6">
            <StatCard :nilai="18" label="Hadir" nada="ok" />
            <StatCard :nilai="2" label="Telat" nada="warn" />
            <StatCard :nilai="1" label="Alpha" nada="danger" />
            <StatCard :nilai="21" label="Total" />
        </div>

        <!-- ══ Lencana status ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Lencana Status</p>
        <div class="s-kartu p-3.5 mb-6 flex flex-wrap gap-2">
            <StatusBadge v-for="s in ['hadir', 'telat', 'izin', 'sakit', 'alpha', 'lulus', 'belum']" :key="s" :status="s" />
        </div>

        <!-- ══ Baris riwayat ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Baris Riwayat — Absen</p>
        <div class="space-y-2.5 mb-6">
            <Baris v-for="(a, i) in absen" :key="i" :judul="a.mapel" :keterangan="a.info">
                <template #kanan><StatusBadge :status="a.status" /></template>
            </Baris>
        </div>

        <p class="s-label mb-2" style="color: var(--s-text-muted)">Baris Riwayat — Setoran</p>
        <div class="space-y-2.5 mb-6">
            <Baris v-for="(r, i) in setoran" :key="i" :judul="r.jenis" :keterangan="r.info">
                <template #kanan>
                    <div class="flex items-center gap-2">
                        <span class="s-angka s-h2"
                            :style="{ color: r.lulus ? 'var(--s-ok)' : 'var(--s-text-muted)' }">{{ r.nilai }}</span>
                        <StatusBadge :status="r.lulus ? 'lulus' : 'belum'" />
                    </div>
                </template>
            </Baris>
        </div>

        <!-- ══ Kartu pencapaian beraksen emas ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Kartu Pencapaian (aksen emas)</p>
        <div class="rounded-[22px] p-4 mb-6 relative overflow-hidden"
            :style="{ background: 'var(--s-primary)', color: 'var(--s-primary-ink)' }">
            <div class="absolute -right-8 -top-8 w-28 h-28 rounded-full"
                :style="{ background: 'var(--s-accent-dekor)', opacity: .18 }"></div>
            <p class="s-label" style="opacity: .75">Tasmi' lulus</p>
            <p class="s-display mt-1">Juz 29</p>
            <p class="s-kecil mt-1" style="opacity: .85">12 Nov 2026 · penguji Ust. Miqdad Muhammad</p>
            <button class="s-tap mt-3 w-full rounded-xl s-body-kuat active:scale-95 transition"
                :style="{ background: 'var(--s-accent-dekor)', color: '#1A1304' }">
                Lihat Sertifikat
            </button>
        </div>

        <!-- ══ Tiga keadaan halaman ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Keadaan Memuat</p>
        <div class="mb-6"><Skeleton :kartu-angka="3" :baris="3" /></div>

        <p class="s-label mb-2" style="color: var(--s-text-muted)">Keadaan Kosong</p>
        <div class="mb-6">
            <KeadaanKosong judul="Belum ada setoran bulan ini"
                keterangan="Setoran hafalan akan muncul di sini setelah pengampu mencatatnya." />
        </div>

        <p class="s-label mb-2" style="color: var(--s-text-muted)">Keadaan Galat</p>
        <div class="mb-6"><KeadaanGalat @ulangi="() => {}" /></div>

        <!-- ══ Skala tipografi ══ -->
        <p class="s-label mb-2" style="color: var(--s-text-muted)">Skala Tipografi</p>
        <div class="s-kartu p-4 mb-10 space-y-2">
            <p class="s-display" style="color: var(--s-text)">Display 28</p>
            <p class="s-h1" style="color: var(--s-text)">Judul 20</p>
            <p class="s-h2" style="color: var(--s-text)">Subjudul 16</p>
            <p class="s-body" style="color: var(--s-text)">Body 15 — ukuran baca utama portal ini.</p>
            <p class="s-kecil" style="color: var(--s-text-muted)">Kecil 13 — keterangan & tanggal.</p>
            <p class="s-label" style="color: var(--s-text-muted)">Label 11 — terkecil di sistem</p>
        </div>
    </div>
</template>

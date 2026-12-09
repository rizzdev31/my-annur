<script setup>
/**
 * Laporan Pembelajaran Sekolah.
 *
 * Dulu halaman ini bernama "Absensi" dan hanya menampilkan daftar
 * tanggal + kata "hadir". Padahal tiap barisnya adalah satu sesi KBM yang
 * punya materi dan catatan guru — itulah laporan yang dicari wali.
 * Strukturnya dipakai bersama dengan laporan pesantren.
 */
import LaporanBelajar from '../components/LaporanBelajar.vue'
</script>

<template>
    <LaporanBelajar
        endpoint="/absensi"
        sumbu="mapel"
        kunci="per_mapel"
        judul="Kehadiran Pembelajaran"
        ikon="graduation-cap"
        label-sumbu="Mata Pelajaran"
        materi
        pengantar="Pilih tanggal untuk melihat jadwal hari itu beserta hasilnya. Rekap sebulan ada di bawah."
    />
</template>

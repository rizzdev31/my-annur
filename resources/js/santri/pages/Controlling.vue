<script setup>
/**
 * Laporan Kegiatan Pesantren (controlling).
 *
 * Bentuknya sama dengan laporan sekolah, hanya sumbunya kegiatan
 * (sholat berjamaah, kajian, dsb.) dan tidak ada materi — yang dicatat
 * petugas adalah jam scan dan keterangan.
 */
import LaporanBelajar from '../components/LaporanBelajar.vue'
</script>

<template>
    <LaporanBelajar
        endpoint="/controlling"
        sumbu="kegiatan"
        kunci="per_kegiatan"
        judul="Kehadiran Kegiatan"
        ikon="moon-star"
        label-sumbu="Kegiatan"
        pengantar="Kehadiran kegiatan pesantren: sholat berjamaah, kajian, dan pembinaan harian. Pilih tanggal untuk melihat catatan hari itu."
    />
</template>

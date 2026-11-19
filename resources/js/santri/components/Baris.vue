<script setup>
/**
 * Satu baris riwayat: judul, keterangan, dan nilai/lencana di kanan.
 *
 * Bentuk ini berulang di SEMUA halaman santri (absen, setoran, kegiatan,
 * izin, kesehatan) dan sebelumnya ditulis ulang di tiap berkas dengan kelas
 * yang sedikit berbeda — itulah sebabnya halaman-halaman itu tidak pernah
 * terasa satu keluarga.
 */
defineProps({
    judul: { type: String, required: true },
    keterangan: { type: String, default: '' },
})
</script>

<template>
    <div class="s-kartu px-3.5 py-3 flex items-center gap-3">
        <div class="min-w-0 flex-1">
            <p class="s-body-kuat truncate" style="color: var(--s-text)">{{ judul }}</p>
            <p v-if="keterangan" class="s-kecil truncate mt-0.5" style="color: var(--s-text-muted)">
                {{ keterangan }}
            </p>
        </div>
        <div class="shrink-0"><slot name="kanan" /></div>
    </div>
</template>

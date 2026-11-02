<script setup>
/**
 * Keadaan KOSONG yang dirancang.
 *
 * Sebelumnya kosong hanya teks abu kecil ("Belum ada setoran.") yang mudah
 * terbaca sebagai halaman rusak. Keadaan kosong harus menjelaskan APA yang
 * belum ada dan APAKAH itu wajar — wali yang melihat layar kosong tanpa
 * penjelasan akan menyimpulkan datanya hilang.
 */
defineProps({
    judul: { type: String, required: true },
    keterangan: { type: String, default: '' },
})
</script>

<template>
    <div class="s-kartu-datar px-5 py-8 text-center">
        <div class="w-12 h-12 mx-auto rounded-2xl grid place-items-center mb-3"
            :style="{ background: 'var(--s-primary-soft)' }">
            <svg class="w-6 h-6" :style="{ color: 'var(--s-primary-soft-ink)' }" fill="none"
                viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z" />
            </svg>
        </div>
        <p class="s-body-kuat" style="color: var(--s-text)">{{ judul }}</p>
        <p v-if="keterangan" class="s-kecil mt-1 max-w-[260px] mx-auto" style="color: var(--s-text-muted)">
            {{ keterangan }}
        </p>
    </div>
</template>

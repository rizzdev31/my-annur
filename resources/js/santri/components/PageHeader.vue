<script setup>
/**
 * Judul halaman + konteks di bawahnya.
 *
 * App guru punya PageHeader, portal santri tidak — jadi judul hanya ada di
 * topbar tanpa konteks ("Tahfidz" saja, tanpa nama santri atau periodenya).
 * Konteks itu yang dicari wali: dia ingin tahu ini data anak yang mana dan
 * bulan apa, sebelum membaca angkanya.
 */
defineProps({
    judul: { type: String, required: true },
    keterangan: { type: String, default: '' },
})
</script>

<template>
    <header class="mb-4">
        <h2 class="s-h1" style="color: var(--s-text)">{{ judul }}</h2>
        <p v-if="keterangan" class="s-kecil mt-0.5" style="color: var(--s-text-muted)">
            {{ keterangan }}
        </p>
        <slot />
    </header>
</template>

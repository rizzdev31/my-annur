<script setup>
/** Satu ikon dari sprite. Ukuran & warna diwarisi dari induk lewat CSS. */
defineProps({ nama: { type: String, required: true } })
</script>

<template>
    <svg class="ikon" aria-hidden="true"><use :href="`#i-${nama}`" /></svg>
</template>

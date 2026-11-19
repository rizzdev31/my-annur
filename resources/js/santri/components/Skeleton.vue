<script setup>
/**
 * Kerangka saat memuat, bukan spinner.
 *
 * Spinner bulat membuat layar berkedip kosong lalu penuh — tinggi kontennya
 * berubah mendadak (layout shift). Kerangka menahan ruangnya sejak awal
 * sehingga halaman tidak melompat, dan pengguna melihat BENTUK yang akan
 * datang, bukan sekadar "tunggu".
 */
defineProps({
    baris: { type: Number, default: 4 },
    kartuAngka: { type: Number, default: 0 },
})
</script>

<template>
    <div class="animate-pulse">
        <div v-if="kartuAngka" class="grid gap-3 mb-4" :style="{ gridTemplateColumns: `repeat(${kartuAngka}, minmax(0, 1fr))` }">
            <div v-for="i in kartuAngka" :key="'a' + i" class="rounded-2xl h-[74px]"
                :style="{ background: 'var(--s-surface-2)' }"></div>
        </div>
        <div class="space-y-2.5">
            <div v-for="i in baris" :key="'b' + i" class="rounded-2xl h-[60px]"
                :style="{ background: 'var(--s-surface-2)' }"></div>
        </div>
    </div>
</template>

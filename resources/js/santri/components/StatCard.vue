<script setup>
/**
 * Satu angka pencapaian.
 *
 * `nada` menentukan warnanya dari token, bukan kelas warna mentah — sebelum
 * ini setiap halaman menulis text-emerald-600 / #0C78FF sendiri, sehingga
 * angka penting dan baris riwayat berakhir dengan bobot visual yang sama.
 */
const props = defineProps({
    nilai: { type: [String, Number], required: true },
    label: { type: String, required: true },
    satuan: { type: String, default: '' },
    nada: { type: String, default: 'netral' },   // netral | primer | aksen | ok | warn | danger
})

const warna = {
    netral: 'var(--s-text)',
    primer: 'var(--s-primary)',
    aksen: 'var(--s-accent)',
    ok: 'var(--s-ok)',
    warn: 'var(--s-warn)',
    danger: 'var(--s-danger)',
}
</script>

<template>
    <div class="s-kartu px-3 py-3.5 text-center">
        <p class="s-angka" :style="{ color: warna[props.nada] ?? warna.netral, fontSize: '22px', lineHeight: '1.1', fontWeight: 800 }">
            {{ nilai }}<span v-if="satuan" style="font-size: 13px; font-weight: 700">{{ satuan }}</span>
        </p>
        <p class="s-kecil mt-1" style="color: var(--s-text-muted)">{{ label }}</p>
    </div>
</template>

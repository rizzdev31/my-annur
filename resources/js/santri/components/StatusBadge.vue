<script setup>
/**
 * Lencana status dengan IKON, bukan hanya warna.
 *
 * Status sebelumnya dibedakan warna saja (hijau/kuning/merah) — itu gagal bagi
 * pembaca buta warna, dan `✓` sebagai karakter teks tidak sejajar serta tidak
 * terbaca pembaca layar. Di sini bentuk ikonnya ikut membedakan.
 */
const props = defineProps({
    status: { type: String, required: true },
})

const peta = {
    hadir:   { label: 'Hadir',   nada: 'ok',     d: 'M5 13l4 4L19 7' },
    lulus:   { label: 'Lulus',   nada: 'ok',     d: 'M5 13l4 4L19 7' },
    izin:    { label: 'Izin',    nada: 'info',   d: 'M12 8h.01M11 12h1v4h1' },
    sakit:   { label: 'Sakit',   nada: 'info',   d: 'M12 8v8m-4-4h8' },
    telat:   { label: 'Telat',   nada: 'warn',   d: 'M12 7v5l3 2M12 3a9 9 0 110 18 9 9 0 010-18z' },
    alpha:   { label: 'Alpha',   nada: 'danger', d: 'M6 6l12 12M18 6L6 18' },
    alfa:    { label: 'Alfa',    nada: 'danger', d: 'M6 6l12 12M18 6L6 18' },
    belum:   { label: 'Belum',   nada: 'netral', d: 'M5 12h14' },
}

const gaya = {
    ok:      { bg: 'var(--s-ok-soft)',      fg: 'var(--s-ok-ink)' },
    warn:    { bg: 'var(--s-warn-soft)',    fg: 'var(--s-warn-ink)' },
    danger:  { bg: 'var(--s-danger-soft)',  fg: 'var(--s-danger-ink)' },
    info:    { bg: 'var(--s-info-soft)',    fg: 'var(--s-info-ink)' },
    netral:  { bg: 'var(--s-surface-2)',    fg: 'var(--s-text-muted)' },
}

const info = () => peta[String(props.status).toLowerCase()]
    ?? { label: props.status, nada: 'netral', d: 'M5 12h14' }
</script>

<template>
    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-full s-kecil"
        :style="{ background: gaya[info().nada].bg, color: gaya[info().nada].fg, fontWeight: 700 }">
        <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" :d="info().d" />
        </svg>
        {{ info().label }}
    </span>
</template>

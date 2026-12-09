<script setup>
/**
 * Cincin persen — elemen tanda tangan portal santri.
 *
 * Dipakai bersama oleh panel kehadiran dan panel capaian Qur'an. Sengaja satu
 * komponen, bukan disalin dua kali, karena tiga hal di dalamnya mudah salah
 * dan diam-diam berbeda kalau ditulis ulang:
 *
 *   1. `stroke-dasharray` harus PERSIS sepanjang lingkaran. Angka yang
 *      dibulatkan sendiri membuat busur 100% tidak pernah menutup.
 *   2. Id gradien SVG bersifat global di dokumen. Tanpa awalan unik, cincin
 *      kedua di halaman yang sama mengacu pada gradien cincin pertama.
 *   3. Sapuan masuknya memakai `stroke-dashoffset` dengan ANGKA TETAP
 *      (2π·26 = 163,36) di kedua ujung keyframe — bukan var() — supaya
 *      keadaan akhirnya tidak pernah bergantung pada dukungan var() di dalam
 *      @keyframes. Karena itu viewBox-nya selalu 64×64 dan r selalu 26;
 *      yang berubah hanya ukuran CSS-nya.
 */
import { computed, useId } from 'vue'

const props = defineProps({
    persen: { type: Number, default: 0 },
    // merek = kemajuan (tidak ada "nilai bagus/jelek"), ok/warn/danger = penilaian
    nada: { type: String, default: 'merek' },
    ukuran: { type: Number, default: 64 },
    tebal: { type: Number, default: 7 },
    // true → lintasan kosong + isi tengah apa adanya (belum ada data)
    kosong: { type: Boolean, default: false },
})

const uid = useId()
const R = 26
const LINGKAR = 2 * Math.PI * R

const busur = computed(() => {
    const p = Math.min(100, Math.max(0, Number(props.persen) || 0))
    return `${(p / 100) * LINGKAR} ${LINGKAR}`
})
</script>

<template>
    <span class="cincin" :class="`nada--${nada}`" :style="{ width: ukuran + 'px', height: ukuran + 'px' }">
        <svg viewBox="0 0 64 64" aria-hidden="true">
            <defs>
                <!-- Gradien merek hanya untuk kemajuan dan keadaan baik: kilau
                     biru→azure identitas An-Nur jadi imbalan, sementara keadaan
                     yang perlu perhatian tampil rata dan tegas. -->
                <linearGradient :id="uid" x1="0" y1="0" x2="1" y2="1">
                    <stop class="stop-a" offset="0%" />
                    <stop class="stop-b" offset="100%" />
                </linearGradient>
            </defs>
            <circle class="lintasan" cx="32" cy="32" :r="R" :stroke-width="tebal" />
            <circle v-if="!kosong" class="busur" cx="32" cy="32" :r="R"
                    :stroke-width="tebal" :stroke="`url(#${uid})`" :stroke-dasharray="busur" />
        </svg>
        <span class="tengah">
            <!-- Isi tengah milik pemanggil: kehadiran menaruh persen, capaian
                 Qur'an menaruh jumlah juz. -->
            <slot>{{ Math.round(persen) }}<small>%</small></slot>
        </span>
    </span>
</template>

<style scoped>
.cincin { position: relative; display: block; flex: 0 0 auto; }
.cincin svg { width: 100%; height: 100%; display: block; transform: rotate(-90deg); }
.cincin circle { fill: none; stroke-linecap: round; }
.lintasan { stroke: var(--s-border-kuat); opacity: .55; }

/* Warna hanya PENEGAS — angka di tengah cincin yang membawa artinya.
   Perhentian paling terang dijaga tetap pekat: #05B2EC di atas kaca putih
   hanya ±2,3:1, sedangkan #0F74CE (warna pita kartu, dipilih justru karena
   kontrasnya) mencapai 4,5:1. Di mode gelap kebalikannya yang benar. */
.stop-a { stop-color: var(--s-primary-kuat); }
.stop-b { stop-color: #0F74CE; }
@media (prefers-color-scheme: dark) {
    :root:not([data-tema="terang"]) .stop-b { stop-color: var(--biru-muda); }
}
:root[data-tema="gelap"] .stop-b { stop-color: var(--biru-muda); }
.nada--warn .stop-a, .nada--warn .stop-b { stop-color: var(--s-warn); }
.nada--danger .stop-a, .nada--danger .stop-b { stop-color: var(--s-danger); }

/* Sapuan masuk sekali saat cincin muncul: gerak yang menjelaskan "terisi
   sampai sini". Aturan prefers-reduced-motion global di santri.css memangkas
   durasinya jadi nol, dan nilai akhirnya tetap benar. */
.busur { animation: sapu .7s var(--ease) both; }
@keyframes sapu {
    from { stroke-dashoffset: 163.36; }
    to { stroke-dashoffset: 0; }
}

.tengah {
    position: absolute; inset: 0;
    display: grid; place-content: center; text-align: center;
    font-size: 17px; font-weight: 800; letter-spacing: -.02em;
    line-height: 1; color: var(--s-text);
    font-variant-numeric: tabular-nums;
}
.tengah :deep(small) { font-size: 10px; font-weight: 700; }
</style>

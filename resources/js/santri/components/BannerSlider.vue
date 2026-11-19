<script setup>
/**
 * Banner geser untuk Beranda.
 *
 * Gesernya memakai scroll-snap ASLI peramban, bukan penangan sentuh buatan
 * sendiri: inersia, tahan-jari di tengah gerakan, dan arah baca kanan-kiri
 * semuanya ikut perilaku bawaan sistem. Penangan buatan sendiri selalu
 * terasa sedikit meleset, dan harus ditulis ulang tiap ada kasus tepi.
 *
 * Ukurannya dikunci lewat `aspect-ratio` dari dimensi gambar aslinya
 * (804×440), jadi tingginya mengikuti lebar berapa pun TANPA pergeseran
 * tata letak saat gambar selesai dimuat — pembaca tidak melihat isi
 * beranda melompat.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'

const props = defineProps({
    /** [{ src, alt }] */
    gambar: { type: Array, default: () => [] },
    /** Lebar : tinggi gambar aslinya. */
    rasio: { type: String, default: '804 / 440' },
    /** Jeda pindah otomatis (ms). 0 = tidak pindah sendiri. */
    jeda: { type: Number, default: 5000 },
})

const rel = ref(null)
const aktif = ref(0)
let pewaktu = null
let tahan = false   // jari sedang menyentuh / penunjuk di atasnya

const banyak = computed(() => props.gambar.length)

/** Hormati setelan "kurangi gerak" — jangan pernah memaksa gerakan. */
const kurangiGerak = () =>
    window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false

function keSlide(i, halus = true) {
    const el = rel.value
    if (!el || !banyak.value) return
    const tujuan = ((i % banyak.value) + banyak.value) % banyak.value
    el.scrollTo({ left: el.clientWidth * tujuan, behavior: halus && !kurangiGerak() ? 'smooth' : 'auto' })
}

/* Indikator dibaca dari posisi gulir, bukan dari hitungan sendiri — kalau
   dihitung sendiri ia akan meleset begitu pengguna menggeser manual. */
function padaGulir() {
    const el = rel.value
    if (!el || !el.clientWidth) return
    aktif.value = Math.round(el.scrollLeft / el.clientWidth)
}

function mulaiOtomatis() {
    hentikanOtomatis()
    if (!props.jeda || banyak.value < 2 || kurangiGerak()) return
    if (document.visibilityState !== 'visible') return
    pewaktu = setInterval(() => {
        if (!tahan) keSlide(aktif.value + 1)
    }, props.jeda)
}
function hentikanOtomatis() {
    if (pewaktu) { clearInterval(pewaktu); pewaktu = null }
}

/* Tab tersembunyi → berhenti. Tidak ada gunanya menggeser banner yang tidak
   dilihat siapa pun, dan itu membangunkan layar yang sedang diam. */
function padaVisibilitas() {
    document.visibilityState === 'visible' ? mulaiOtomatis() : hentikanOtomatis()
}

onMounted(() => {
    mulaiOtomatis()
    document.addEventListener('visibilitychange', padaVisibilitas)
})
onUnmounted(() => {
    hentikanOtomatis()
    document.removeEventListener('visibilitychange', padaVisibilitas)
})
</script>

<template>
    <div v-if="banyak" class="slider" :style="{ '--rasio': rasio }">
        <div ref="rel" class="rel" @scroll.passive="padaGulir"
             @pointerdown="tahan = true" @pointerup="tahan = false"
             @pointercancel="tahan = false" @pointerleave="tahan = false"
             @mouseenter="tahan = true" @mouseleave="tahan = false">
            <div v-for="(g, i) in gambar" :key="i" class="slide">
                <!-- Dua slide pertama diunduh di muka, bukan ditunda.
                     Slide di luar layar MENDATAR tidak ikut terpicu oleh
                     lazy-load: terukur `naturalWidth` 0 saat slider sudah
                     tampil, jadi perpindahan otomatis pertama akan
                     memperlihatkan kotak kosong sesaat. Sisanya tetap
                     ditunda bila kelak slide-nya bertambah banyak. -->
                <img :src="g.src" :alt="g.alt || ''"
                     :loading="i < 2 ? 'eager' : 'lazy'" decoding="async"
                     :fetchpriority="i === 0 ? 'high' : 'auto'">
            </div>
        </div>

        <div v-if="banyak > 1" class="titik" role="tablist" aria-label="Pilih banner">
            <button v-for="(g, i) in gambar" :key="i" type="button" role="tab"
                    class="titik-tombol" :class="{ aktif: aktif === i }"
                    :aria-selected="aktif === i"
                    :aria-label="`Banner ${i + 1} dari ${banyak}`"
                    @click="keSlide(i)">
                <span aria-hidden="true"></span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.slider { position: relative; padding-inline: var(--gutter); }

.rel {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    border-radius: var(--s-r-lg);
    /* Sentuhan tegak tetap menggulir halaman; hanya geser mendatar yang
       ditangkap slider. Tanpa ini banner "menangkap" jari saat orang
       bermaksud menggulir beranda. */
    touch-action: pan-y pinch-zoom;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
}
.rel::-webkit-scrollbar { display: none; }

.slide {
    flex: 0 0 100%;
    scroll-snap-align: start;
    scroll-snap-stop: always;
}
.slide img {
    display: block;
    width: 100%;
    /* Tinggi mengikuti lebar — nol pergeseran tata letak saat gambar dimuat. */
    aspect-ratio: var(--rasio);
    object-fit: cover;
    border-radius: var(--s-r-lg);
    background: var(--s-surface-2);
}

.titik {
    position: absolute; left: 0; right: 0; bottom: 10px;
    display: flex; justify-content: center; gap: 6px;
}
/* Bidang sentuh 24px walau titiknya kecil — titik 7px mustahil ditekan. */
.titik-tombol {
    width: 24px; height: 24px; padding: 0;
    display: grid; place-items: center;
    background: none; border: 0; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.titik-tombol span {
    width: 7px; height: 7px; border-radius: 999px;
    background: rgba(255, 255, 255, .55);
    box-shadow: 0 1px 3px rgba(0, 0, 0, .35);
    transition: width .25s var(--ease), background .25s var(--ease);
}
.titik-tombol.aktif span { width: 20px; background: #fff; }
.titik-tombol:focus-visible { outline: 2px solid #fff; outline-offset: -2px; border-radius: 999px; }

@media (prefers-reduced-motion: reduce) {
    .rel { scroll-behavior: auto; }
    .titik-tombol span { transition: none; }
}
</style>

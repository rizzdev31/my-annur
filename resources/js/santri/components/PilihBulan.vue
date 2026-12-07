<script setup>
/**
 * Pil periode — duduk di kanan pemilih sisi kartu (Identitas / Saldo).
 *
 * Pengganti StripTanggal (strip 7 hari di bawah kartu). Strip itu menjanjikan
 * pemilihan HARI padahal satu-satunya hal yang berubah saat diketuk adalah
 * BULAN rekapnya — mengetuk Senin dan Rabu di pekan yang sama memuat angka
 * yang sama persis. Jadi yang ditampilkan sekarang memang bulan, dan tidak
 * ada lagi target ketuk yang tidak melakukan apa pun.
 *
 * Tombol "berikutnya" mati di bulan berjalan: bulan yang belum terjadi tidak
 * punya sesi untuk direkap, dan halaman kosong lebih membingungkan daripada
 * tombol yang jelas-jelas tidak bisa ditekan.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'
import { periode } from '../store/periode'

/* Tanpa ikon kalender di dalam pil, dan itu keputusan ruang: pil + pemilih
   sisi harus muat satu baris di 390px (ponsel paling umum). Yang dilepas
   adalah ikonnya, BUKAN kata "Bulan ini" — bagi wali yang belum terbiasa,
   kata itu yang menjelaskan angka di atasnya, sedangkan ikon kalender hanya
   mengulang apa yang sudah dikatakan "Des 2026". */

/* Label dipecah supaya bulannya boleh disingkat tanpa ikut memotong tahun:
   "Desember 2026" → "Des" + "2026". Ruang di kepala hanya ±130px. */
const bagian = computed(() => {
    const t = periode.labelTampil.trim().split(/\s+/)
    const tahun = t.length > 1 ? t[t.length - 1] : ''
    const bulan = t.slice(0, -1).join(' ') || t[0] || ''
    return { bulan, tahun, singkat: bulan.slice(0, 3), penuh: `${bulan} ${tahun}`.trim() }
})
</script>

<template>
    <!-- Wilayah live dipasang di PEMBUNGKUS, bukan di tulisan bulannya:
         bagian tengah berganti antara <button> dan <div> saat periode
         berpindah, dan wilayah live yang ikut dibongkar-pasang tidak
         dibacakan. Isi pil ini hanya teks bulan + kata keadaan, jadi
         aria-atomic membacakan keduanya sekali jalan. -->
    <div class="pil" :class="{ 'pil--lampau': !periode.diBulanIni }"
         aria-live="polite" aria-atomic="true">
        <span class="pil-kilau" aria-hidden="true"></span>

        <button type="button" class="pil-nav" :disabled="periode.memuat"
                :aria-label="`Lihat bulan sebelum ${bagian.penuh}`"
                @click="periode.geser(-1)">
            <Ikon nama="chevron-left" />
        </button>

        <!-- Pusat pil: tombol pulang ke bulan ini HANYA saat ada yang perlu
             dipulangkan. Di bulan berjalan ia bukan tombol yang dimatikan
             melainkan benar-benar label — tombol mati tidak bisa difokus,
             dan bulan yang sedang dilihat tidak boleh jadi satu-satunya
             keterangan yang tak terjangkau papan tombol. -->
        <button v-if="!periode.diBulanIni" type="button" class="pil-isi"
                :disabled="periode.memuat"
                :aria-label="`Periode ${bagian.penuh}. Ketuk untuk kembali ke bulan ini`"
                @click="periode.reset()">
            <span class="pil-teks">
                <b class="s-angka">{{ bagian.singkat }} {{ bagian.tahun }}</b>
                <small>Ke bulan ini</small>
            </span>
        </button>
        <div v-else class="pil-isi pil-isi--label">
            <span class="pil-teks">
                <b class="s-angka">{{ bagian.singkat }} {{ bagian.tahun }}</b>
                <small>Bulan ini</small>
            </span>
        </div>

        <button type="button" class="pil-nav" :disabled="periode.diBulanIni || periode.memuat"
                :aria-label="periode.diBulanIni ? 'Bulan berikutnya belum tersedia'
                                                : `Lihat bulan setelah ${bagian.penuh}`"
                @click="periode.geser(1)">
            <Ikon nama="chevron-right" />
        </button>
    </div>
</template>

<style scoped>
/* ── Kaca di atas bidang biru ──────────────────────────────────────────────
   Tiga lapis, bukan satu: isian tembus pandang + buram latar (kacanya),
   kilau tepi atas (sumber cahaya di atas), dan sapuan diagonal tipis
   (pantulan). Tanpa lapis ketiga, kaca hanya terlihat seperti kotak putih
   40% — buram tanpa pantulan tidak dibaca mata sebagai bahan. */
.pil {
    position: relative;
    flex: 0 0 auto;
    display: flex; align-items: stretch;
    gap: 1px; padding: 3px;
    border-radius: 999px;
    background: linear-gradient(145deg, rgba(255, 255, 255, .26), rgba(255, 255, 255, .13));
    -webkit-backdrop-filter: saturate(180%) blur(14px);
    backdrop-filter: saturate(180%) blur(14px);
    border: 1px solid rgba(255, 255, 255, .3);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .45),
        inset 0 -1px 0 rgba(10, 39, 166, .12),
        0 8px 20px -12px rgba(2, 20, 80, .6);
    /* TANPA overflow:hidden. Sapuan kilau dikurung oleh border-radius-nya
       sendiri, bukan oleh kliping induk — induk yang mengklip juga akan
       memotong cincin fokus tombol di dalamnya (3px dari tepi, sedangkan
       padding pil cuma 3px), dan pengguna papan tombol kehilangan penanda
       posisinya. */
    transition: border-color .25s var(--ease), background .25s var(--ease);
}
/* Sedang melihat bulan lampau = keadaan yang harus kelihatan tanpa dibaca:
   tepinya menguat supaya pil tidak menyamar sebagai "normal". */
.pil--lampau {
    border-color: rgba(255, 255, 255, .62);
    background: linear-gradient(145deg, rgba(255, 255, 255, .34), rgba(255, 255, 255, .18));
}

/* Sapuan pantulan. pointer-events:none — ia melintang di atas tombol. */
.pil-kilau {
    position: absolute; inset: 0;
    border-radius: inherit;
    pointer-events: none;
    background: linear-gradient(112deg, transparent 30%, rgba(255, 255, 255, .34) 50%, transparent 70%);
    opacity: .85;
}

.pil-nav,
.pil-isi {
    position: relative; z-index: 1;
    display: flex; align-items: center; justify-content: center;
    min-height: 40px;
    border: 0; border-radius: 999px;
    background: transparent;
    color: #fff;
    cursor: pointer;
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
    transition: background .18s var(--ease), transform .18s var(--ease), opacity .18s var(--ease);
}
.pil-nav { width: 32px; }
.pil-nav :deep(.ikon) { width: 17px; height: 17px; stroke-width: 2.4; }

.pil-isi { padding: 0 var(--s2) 0 7px; }
.pil-teks { display: flex; flex-direction: column; align-items: flex-start; line-height: 1.05; }
.pil-teks b { font-size: 12.5px; font-weight: 800; letter-spacing: -.01em; }
/* 9px hanya untuk kata keadaan ini, dan warnanya putih 88% di atas biru
   (bukan opacity pada induk) supaya kontrasnya tetap terukur. */
.pil-teks small {
    font-size: 9px; font-weight: 700; letter-spacing: .02em;
    color: rgba(255, 255, 255, .88);
}

/* Umpan balik tekan/hover dipagari `button.` — sejak pusat pil boleh
   berupa <div> di bulan berjalan, selektor `.pil-isi` saja akan membuat
   keterangan yang tidak bisa diketuk ikut menyala saat disentuh. */
.pil-nav:active:not(:disabled),
button.pil-isi:active:not(:disabled) { background: rgba(255, 255, 255, .26); transform: scale(.94); }
@media (hover: hover) and (pointer: fine) {
    .pil-nav:not(:disabled):hover,
    button.pil-isi:not(:disabled):hover { background: rgba(255, 255, 255, .2); }
}
.pil-nav:focus-visible, button.pil-isi:focus-visible { outline: 2px solid #fff; outline-offset: 1px; }

/* Nonaktif: tulisan bulan TIDAK pernah dipudarkan — ia keterangan, bukan
   kontrol. Yang pudar hanya anak panah yang memang tak bisa ditekan. */
.pil-nav:disabled { opacity: .38; cursor: default; }
.pil-isi:disabled { cursor: default; }
.pil-isi--label { cursor: default; }

@media (max-width: 360px) {
    .pil-nav { width: 29px; }
    .pil-isi { padding-right: 6px; }
    .pil-teks b { font-size: 12px; }
}
</style>

<script setup>
/**
 * Menu fitur beranda — satu tombol untuk SETIAP halaman yang ada.
 *
 * Kenapa ada: sebelum ini satu-satunya jalan ke sebelas halaman portal adalah
 * laci di balik ikon tiga garis, ditambah empat pintu di nav bawah. Pembacanya
 * wali santri, bukan pengguna aplikasi harian — ikon tiga garis tidak mereka
 * baca sebagai "di sini semua isinya". Jadi pintunya dipajang.
 *
 * Bentuknya SATU BARIS yang digeser, bukan petak 3 baris. Petak 11 tile
 * memakan ±270px — hampir satu layar penuh sebelum wali sampai ke angka
 * kehadiran anaknya, padahal angka itulah alasan ia membuka portal. Satu
 * baris memakan ±100px dan tetap memuat sebelas pintu yang sama.
 *
 * Isinya SAMA dengan laci — sengaja. Dua daftar fitur yang berbeda isi akan
 * membuat salah satunya terasa "menu yang salah".
 *
 * `sertifikat` tidak ikut: rutenya butuh /:jenis/:id, jadi tidak ada tujuan
 * yang bisa dituju tanpa memilih satu sertifikat lebih dulu.
 */
import { ref, onMounted, onUnmounted } from 'vue'
import Ikon from './Ikon.vue'
import { useGeser } from '../geser'

/* `label` dipendekkan jadi satu kata supaya tile cukup 66px dan barisnya
   tidak jadi dua. Yang hilang di mata dikembalikan di `lengkap`: itulah nama
   yang dibacakan pembaca layar, jadi "Sekolah" tidak pernah berdiri sendiri
   tanpa keterangan bagi yang tidak melihat ikonnya. Dua tile pertama memakai
   kata yang SAMA dengan seksi Kehadiran di bawahnya ("Sekolah" /
   "Pesantren") — satu hal, satu nama, di satu halaman. */
const fitur = [
    { name: 'absensi',     ikon: 'graduation-cap',    label: 'Sekolah',   lengkap: 'Laporan pembelajaran sekolah' },
    { name: 'controlling', ikon: 'moon-star',         label: 'Pesantren', lengkap: 'Kegiatan pesantren' },
    { name: 'tahfidz',     ikon: 'book-marked',       label: 'Tahfidz',   lengkap: 'Tahfidz, hafalan Al-Qur\'an' },
    { name: 'tahsin',      ikon: 'book-open',         label: 'Tahsin',    lengkap: 'Tahsin, bacaan Al-Qur\'an' },
    { name: 'prestasi',    ikon: 'medal',             label: 'Prestasi',  lengkap: 'Prestasi santri' },
    { name: 'agenda',      ikon: 'calendar-days',     label: 'Agenda',    lengkap: 'Agenda santri' },
    { name: 'izin',        ikon: 'file-text',         label: 'Perizinan', lengkap: 'Perizinan santri' },
    { name: 'kesehatan',   ikon: 'heart-pulse',       label: 'Kesehatan', lengkap: 'Riwayat kesehatan' },
    { name: 'keuangan',    ikon: 'wallet',            label: 'Keuangan',  lengkap: 'Keuangan dan tagihan' },
    { name: 'agent',       ikon: 'bot',               label: 'Agent',     lengkap: 'An Nur Agent' },
    { name: 'akun',        ikon: 'circle-user-round', label: 'Akun',      lengkap: 'Akun dan pengaturan' },
]

const strip = ref(null)

// Seret-untuk-menggulir, tetikus saja. Anak panah di kanan-kiri sudah
// menangani penunjuk halus, tapi anak panah itu melompat per-halaman;
// menyeret memberi kendali sejauh apa pun yang diinginkan.
useGeser(strip)

const diAwal = ref(true)
const diAkhir = ref(true)   // true dulu: anak panah baru muncul setelah
                            // terbukti ada yang bisa digeser, bukan sebaliknya
const bisaGeser = ref(false)

/** Satu-satunya tempat yang memutuskan keadaan anak panah. Dipanggil dari
 *  gulir, dari perubahan ukuran, dan sekali saat dipasang — supaya tidak ada
 *  jalur yang bisa menyisakan tombol aktif padahal sudah di ujung. */
function perbaruiTepi() {
    const el = strip.value
    if (!el) return
    const maks = el.scrollWidth - el.clientWidth
    bisaGeser.value = maks > 4            // 4px: ampun untuk pembulatan subpiksel
    diAwal.value = el.scrollLeft <= 2
    diAkhir.value = el.scrollLeft >= maks - 2
}

function geser(arah) {
    const el = strip.value
    if (!el) return
    // Satu langkah = selebar yang terlihat MINUS satu tile. Menggeser persis
    // satu layar membuat tile tepi lompat hilang, dan wali kehilangan jangkar
    // "tadi aku sampai mana".
    const langkah = Math.max(el.clientWidth - 78, 120)
    const halus = !window.matchMedia('(prefers-reduced-motion: reduce)').matches
    el.scrollBy({ left: arah * langkah, behavior: halus ? 'smooth' : 'auto' })
}

/* ResizeObserver, bukan hanya window.resize: lebar strip juga berubah saat
   bilah alamat peramban ponsel menyusut dan saat layar diputar — keduanya
   tidak selalu memancarkan resize pada elemen. */
let pengamat = null
onMounted(() => {
    perbaruiTepi()
    if (window.ResizeObserver && strip.value) {
        pengamat = new ResizeObserver(perbaruiTepi)
        pengamat.observe(strip.value)
    }
    window.addEventListener('resize', perbaruiTepi, { passive: true })
})
onUnmounted(() => {
    pengamat?.disconnect()
    window.removeEventListener('resize', perbaruiTepi)
})
</script>

<template>
    <section class="bagian">
        <!-- Ikon tiga garis dipakai ulang DENGAN SENGAJA: ia ikon yang sama
             dengan tombol laci di kepala, jadi wali yang menemukan menu ini
             lebih dulu punya petunjuk bahwa tombol itu membuka hal yang sama.
             Judulnya "Semua Menu", bukan "Menu Layanan" — "Layanan" sudah
             dipakai sebagai nama salah satu grup di dalam laci. -->
        <div class="bagian-kepala">
            <Ikon nama="menu" />
            <h2>Semua Menu</h2>

            <!-- Anak panah hanya muncul bila memang ada yang bisa digeser.
                 Di tablet lebar sebelas tile bisa muat sekaligus, dan tombol
                 geser yang tidak menggeser apa pun adalah janji kosong. -->
            <div v-if="bisaGeser" class="geser-nav">
                <button type="button" :disabled="diAwal"
                        aria-label="Geser menu ke kiri" @click="geser(-1)">
                    <Ikon nama="chevron-left" />
                </button>
                <button type="button" :disabled="diAkhir"
                        aria-label="Geser menu ke kanan" @click="geser(1)">
                    <Ikon nama="chevron-right" />
                </button>
            </div>
        </div>

        <!-- Satu permukaan kaca memuat seluruh baris, bukan sebelas kartu kaca
             berdiri sendiri: sebelas tepi buram bersebelahan terbaca sebagai
             kebisingan, dan tiap backdrop-filter punya biaya komposisi
             sendiri di ponsel kelas bawah. -->
        <div class="papan s-kartu">
            <span class="papan-kilau" aria-hidden="true"></span>

            <!-- Lebar tepi kabur diikat ke keadaan gulir: tepi yang masih
                 memudar = masih ada lanjutannya. Itu petunjuk yang terbaca
                 tanpa harus mencoba menggeser dulu. -->
            <nav ref="strip" class="strip" aria-label="Semua menu portal santri"
                 :style="{ '--kabur-kiri': diAwal ? '0px' : '18px',
                           '--kabur-kanan': diAkhir ? '0px' : '18px' }"
                 @scroll.passive="perbaruiTepi">
                <RouterLink v-for="f in fitur" :key="f.name" class="tile"
                            :to="{ name: f.name }" :aria-label="f.lengkap">
                    <span class="tile-ikon"><Ikon :nama="f.ikon" /></span>
                    <span class="tile-teks">{{ f.label }}</span>
                </RouterLink>
            </nav>
        </div>
    </section>
</template>

<style scoped>
/* `.bagian` dan `.bagian-kepala` ditulis ulang di sini, bukan diwarisi dari
   Beranda: gaya Vue ber-scope hanya menular ke elemen AKAR komponen anak,
   jadi `.bagian` di akar memang kebagian sedangkan judul di dalamnya tidak.
   Jarak atasnya s5, bukan s7 seperti seksi lain: menu ini elemen pertama di
   bawah kartu identitas, jadi ia bagian dari blok pembuka — bukan seksi baru
   yang perlu dijauhkan. */
.bagian { padding-inline: var(--gutter); margin-top: var(--s5); }
.bagian-kepala { display: flex; align-items: center; gap: var(--s2); margin-bottom: var(--s3); }
.bagian-kepala :deep(.ikon) {
    width: calc(var(--ikon) + 1px); height: calc(var(--ikon) + 1px);
    color: var(--s-text);
}
.bagian-kepala h2 {
    margin: 0; flex: 1 1 auto;
    font-size: var(--f-judul); font-weight: 800; letter-spacing: -.02em;
    color: var(--s-text);
}

/* ── Anak panah geser ──────────────────────────────────────────────────────
   Pola yang sama dengan nav pekan di rancangan: kotak tombol 40px demi
   ambang sentuh, lingkarannya 32px digambar pseudo-element di tengahnya,
   jadi yang terlihat kecil tapi yang bisa dipencet tetap besar. */
.geser-nav { display: flex; gap: var(--s1); flex: 0 0 auto; margin-block: -8px; }
.geser-nav button {
    position: relative; width: 40px; height: 40px;
    display: grid; place-items: center;
    border: 0; padding: 0; background: transparent;
    color: var(--s-text-muted); cursor: pointer;
    transition: transform .15s var(--ease), color .2s var(--ease), opacity .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.geser-nav button::before {
    content: "";
    position: absolute; left: 50%; top: 50%;
    width: 32px; height: 32px; margin: -16px 0 0 -16px;
    border: 1px solid var(--s-border-kuat); border-radius: 50%;
    background: var(--s-surface-2);
    transition: background .2s var(--ease);
}
.geser-nav button :deep(.ikon) { position: relative; width: 17px; height: 17px; }
.geser-nav button:active:not(:disabled) { transform: scale(.9); }
.geser-nav button:active:not(:disabled)::before { background: var(--lapis-isi); }
@media (hover: hover) and (pointer: fine) {
    .geser-nav button:not(:disabled):hover { color: var(--s-text); }
    .geser-nav button:not(:disabled):hover::before { background: var(--lapis-isi); }
}
/* Di ujung: dipudarkan, TIDAK disembunyikan. Tombol yang hilang-muncul
   membuat posisi tombol sebelahnya bergeser di bawah jempol. */
.geser-nav button:disabled { opacity: .35; cursor: default; }

/* ── Papan kaca ────────────────────────────────────────────────────────────
   Nilai kaca dipegang sebagai variabel lokal, lalu HANYA variabelnya yang
   ditimpa di tema gelap. Tanpa ini tiap gradien harus ditulis dua kali dan
   salah satunya pasti ketinggalan saat disetel ulang. */
.papan {
    --sheen-pojok: rgba(255, 255, 255, .55);
    --sheen-atas:  rgba(255, 255, 255, .22);
    --tile-isi-2:  rgba(255, 255, 255, .35);
    --tile-kilau:  rgba(255, 255, 255, .75);
    --tile-bayang: rgba(10, 39, 166, .5);

    position: relative;
    padding: var(--s2);
    border-radius: var(--s-r-xl);
    overflow: hidden;
}
/* Mengikuti aturan tema portal ini: gelap mengikuti sistem KECUALI wali
   sudah memilih terang sendiri di halaman Akun. */
@media (prefers-color-scheme: dark) {
    :root:not([data-tema="terang"]) .papan {
        --sheen-pojok: rgba(160, 205, 255, .16);
        --sheen-atas:  rgba(255, 255, 255, .07);
        --tile-isi-2:  rgba(255, 255, 255, .06);
        --tile-kilau:  rgba(255, 255, 255, .1);
        --tile-bayang: rgba(0, 0, 0, .7);
    }
}
:root[data-tema="gelap"] .papan {
    --sheen-pojok: rgba(160, 205, 255, .16);
    --sheen-atas:  rgba(255, 255, 255, .07);
    --tile-isi-2:  rgba(255, 255, 255, .06);
    --tile-kilau:  rgba(255, 255, 255, .1);
    --tile-bayang: rgba(0, 0, 0, .7);
}

/* Pantulan tipis di pojok kiri-atas: arah cahaya yang sama dengan kartu
   identitas dan pil tanggal, jadi ketiganya terbaca satu bahan. */
.papan-kilau {
    position: absolute; inset: 0;
    pointer-events: none;
    background:
        radial-gradient(130% 80% at 0% 0%, var(--sheen-pojok), transparent 58%),
        linear-gradient(180deg, var(--sheen-atas), transparent 46%);
}

/* ── Baris yang digeser ────────────────────────────────────────────────────
   scroll-snap `proximity`, bukan `mandatory`: dengan mandatory, gulir pendek
   dari jempol selalu dipaksa kembali ke tile terdekat dan terasa melawan
   tangan. */
.strip {
    position: relative; z-index: 1;
    display: flex; gap: var(--s1);
    overflow-x: auto;
    scroll-snap-type: x proximity;
    scroll-behavior: auto;
    /* Saat papan tombol memindahkan fokus ke tile berikutnya, peramban
       menggulirkannya "mepet tepi" — tepat ke dalam pita kabur, sehingga
       cincin fokusnya ikut memudar. scroll-padding menyisakan ruang selebar
       pita itu, jadi tile yang difokus selalu berhenti di area yang jernih. */
    scroll-padding-inline: 20px;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior-x: contain;
    /* Tepi memudar = ada lanjutannya. Lebarnya dari keadaan gulir, jadi
       tepi yang sudah habis tidak memudar sia-sia. */
    -webkit-mask-image: linear-gradient(to right,
        transparent 0, #000 var(--kabur-kiri, 0px),
        #000 calc(100% - var(--kabur-kanan, 0px)), transparent 100%);
    mask-image: linear-gradient(to right,
        transparent 0, #000 var(--kabur-kiri, 0px),
        #000 calc(100% - var(--kabur-kanan, 0px)), transparent 100%);
    /* TANPA transition di sini: gradien mask-image tidak bisa diinterpolasi
       peramban, jadi deklarasinya hanya akan jadi janji yang tidak pernah
       dijalankan. Pita kabur berganti seketika — dan itu memang tidak
       terlihat, karena ia hanya berubah saat halaman sedang digulir. */
}

/* Isyarat seret hanya untuk penunjuk halus; di layar sentuh tidak ada kursor.
   snap dimatikan SELAMA menyeret: dengan snap hidup, tiap pelepasan jari
   menarik strip kembali ke tile terdekat dan seretan terasa melawan tangan. */
@media (hover: hover) and (pointer: fine) {
    .strip { cursor: grab; }
    .strip.sedang-geser { cursor: grabbing; scroll-snap-type: none; }
}
.strip::-webkit-scrollbar { display: none; }

.tile {
    position: relative;
    flex: 0 0 auto;
    scroll-snap-align: start;
    width: 66px;
    display: flex; flex-direction: column; align-items: center;
    gap: 5px;
    padding: var(--s2) 2px 9px;
    border-radius: var(--s-r-lg);
    text-decoration: none;
    color: var(--s-text);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
    transition: transform .18s var(--ease);
}
.tile::before {
    content: ""; position: absolute; inset: 0; z-index: 0;
    border-radius: inherit;
    background: var(--lapis-isi);
    box-shadow: inset 0 0 0 1px var(--lapis-tepi);
    opacity: 0; transition: opacity .18s var(--ease);
}
.tile > * { position: relative; z-index: 1; }
@media (hover: hover) and (pointer: fine) { .tile:hover::before { opacity: 1; } }
.tile:active { transform: scale(.95); }
.tile:active::before { opacity: 1; }

/* Ikon dalam kotak bulat berkaca sendiri: lencananya yang memberi warna
   merek, sedangkan tulisannya tetap tinta badan supaya kontrasnya terukur. */
.tile-ikon {
    display: grid; place-items: center;
    width: 38px; height: 38px;
    border-radius: 13px;
    color: var(--s-primary-soft-ink);
    background: linear-gradient(160deg, var(--s-primary-soft), var(--tile-isi-2));
    box-shadow:
        inset 0 1px 0 var(--tile-kilau),
        0 4px 10px -6px var(--tile-bayang);
}
.tile-ikon :deep(.ikon) { width: 19px; height: 19px; }

/* Satu baris, dan kalau tidak muat dipotong elipsis — BUKAN dibungkus:
   tile yang tingginya berbeda-beda membuat barisnya bergelombang. Semua
   label sudah dipilih cukup pendek; elipsis di sini jaring pengaman untuk
   huruf raksasa di pengaturan aksesibilitas peramban. */
.tile-teks {
    max-width: 100%;
    font-size: var(--f-kecil); font-weight: 700; line-height: 1.2;
    letter-spacing: -.01em; text-align: center;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

@media (max-width: 360px) {
    .tile { width: 62px; }
    .tile-ikon { width: 36px; height: 36px; border-radius: 12px; }
}
</style>

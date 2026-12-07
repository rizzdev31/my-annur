<script setup>
/**
 * Menu fitur beranda — satu tombol untuk SETIAP halaman yang ada.
 *
 * Kenapa ada lagi: sebelum ini satu-satunya jalan ke sebelas halaman portal
 * adalah laci di balik ikon hamburger, ditambah empat pintu di nav bawah.
 * Pembacanya wali santri, bukan pengguna aplikasi harian — ikon tiga garis
 * tidak mereka baca sebagai "di sini semua isinya". Hasilnya halaman yang
 * datanya sudah lengkap (Tahfidz, Kesehatan, Perizinan) tidak pernah dibuka.
 * Jadi pintunya dipajang, bukan disembunyikan.
 *
 * Isinya SAMA dengan laci — sengaja. Dua daftar fitur yang berbeda isi akan
 * membuat satu di antaranya terasa "menu yang salah".
 *
 * `sertifikat` tidak ikut: rutenya butuh /:jenis/:id, jadi tidak ada tujuan
 * yang bisa dituju tanpa memilih satu sertifikat lebih dulu.
 */
import Ikon from './Ikon.vue'

const fitur = [
    { name: 'absensi',    ikon: 'graduation-cap',    label: 'Pembelajaran', ket: 'Sekolah' },
    { name: 'controlling',ikon: 'moon-star',         label: 'Kegiatan',     ket: 'Pesantren' },
    { name: 'tahfidz',    ikon: 'book-marked',       label: 'Tahfidz',      ket: 'Hafalan' },
    { name: 'tahsin',     ikon: 'book-open',         label: 'Tahsin',       ket: 'Bacaan' },
    { name: 'prestasi',   ikon: 'medal',             label: 'Prestasi',     ket: 'Penghargaan' },
    { name: 'agenda',     ikon: 'calendar-days',     label: 'Agenda',       ket: 'Jadwal' },
    { name: 'izin',       ikon: 'file-text',         label: 'Perizinan',    ket: 'Pengajuan' },
    { name: 'kesehatan',  ikon: 'heart-pulse',       label: 'Kesehatan',    ket: 'Riwayat' },
    { name: 'keuangan',   ikon: 'wallet',            label: 'Keuangan',     ket: 'Tagihan' },
    { name: 'agent',      ikon: 'bot',               label: 'An Nur',       ket: 'Agent' },
    { name: 'akun',       ikon: 'circle-user-round', label: 'Akun',         ket: 'Pengaturan' },
]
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
        </div>

        <!-- Satu permukaan kaca memuat seluruh petak, bukan sebelas kartu
             kaca berdiri sendiri: sebelas tepi buram bersebelahan terbaca
             sebagai kebisingan, dan tiap backdrop-filter punya biaya
             komposisi sendiri di ponsel kelas bawah. -->
        <div class="papan s-kartu">
            <span class="papan-kilau" aria-hidden="true"></span>
            <nav class="petak" aria-label="Semua menu portal santri">
                <RouterLink v-for="f in fitur" :key="f.name" class="tile" :to="{ name: f.name }">
                    <span class="tile-ikon"><Ikon :nama="f.ikon" /></span>
                    <span class="tile-teks">
                        <b>{{ f.label }}</b>
                        <small>{{ f.ket }}</small>
                    </span>
                </RouterLink>
            </nav>
        </div>
    </section>
</template>

<style scoped>
/* `.bagian` dan `.bagian-kepala` ditulis ulang di sini, bukan diwarisi dari
   Beranda: gaya Vue ber-scope hanya menular ke elemen AKAR komponen anak,
   jadi `.bagian` di akar memang kebagian sedangkan judul di dalamnya tidak.
   Nilainya disamakan dengan seksi beranda lain supaya satu halaman tetap
   satu irama. */
.bagian { padding-inline: var(--gutter); margin-top: var(--s7); }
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

/* Nilai kaca dipegang sebagai variabel lokal, lalu HANYA variabelnya yang
   ditimpa di tema gelap. Tanpa ini tiap gradien harus ditulis dua kali dan
   salah satunya pasti ketinggalan saat disetel ulang. */
.papan {
    --sheen-pojok: rgba(255, 255, 255, .55);
    --sheen-atas:  rgba(255, 255, 255, .22);
    --tile-isi-2:  rgba(255, 255, 255, .35);
    --tile-kilau:  rgba(255, 255, 255, .75);
    --tile-bayang: rgba(10, 39, 166, .5);

    position: relative;
    padding: var(--s3);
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

/* auto-fit + minmax: empat kolom di 390px, tiga di 320px — tanpa satu pun
   media query, dan target sentuhnya tidak pernah menyusut di bawah 72px. */
.petak {
    position: relative; z-index: 1;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(72px, 1fr));
    gap: var(--s1);
}

.tile {
    position: relative;
    display: flex; flex-direction: column; align-items: center; justify-content: flex-start;
    gap: 7px; min-height: 86px;
    padding: var(--s3) 2px var(--s2);
    border-radius: var(--s-r-lg);
    text-decoration: none;
    color: var(--s-text);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
    transition: transform .18s var(--ease), background .18s var(--ease);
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
   merek, sedangkan tulisannya tetap tinta badan supaya tetap 7:1 terbaca. */
.tile-ikon {
    display: grid; place-items: center;
    width: 42px; height: 42px;
    border-radius: 14px;
    color: var(--s-primary-soft-ink);
    background: linear-gradient(160deg, var(--s-primary-soft), var(--tile-isi-2));
    box-shadow:
        inset 0 1px 0 var(--tile-kilau),
        0 4px 10px -6px var(--tile-bayang);
}
.tile-ikon :deep(.ikon) { width: 21px; height: 21px; }

.tile-teks { display: flex; flex-direction: column; align-items: center; gap: 1px; text-align: center; }
.tile-teks b {
    font-size: var(--f-kecil); font-weight: 700; line-height: 1.2;
    letter-spacing: -.01em;
}
/* Keterangan baris kedua memakai tinta redup yang sudah terukur (--s-text-muted,
   7,6:1), bukan abu dekor: ia membawa arti — "Kegiatan" tanpa "Pesantren"
   bisa dibaca sebagai kegiatan sekolah. */
.tile-teks small { font-size: 9.5px; font-weight: 600; line-height: 1.2; color: var(--s-text-muted); }

@media (max-width: 360px) {
    .tile { min-height: 82px; padding-top: var(--s2); }
    .tile-ikon { width: 38px; height: 38px; border-radius: 12px; }
}
</style>

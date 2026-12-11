<script setup>
/**
 * Berita pesantren (dari CMS) — petak bergambar yang judulnya duduk DI ATAS
 * gambarnya, bukan kartu putih dengan gambar di pucuk.
 *
 * Bentuk lamanya: kartu 208px dengan gambar 104px di atas, lalu judul 11,5px,
 * lalu ringkasan 10px, lalu tanggal 10px. Empat lapis teks berbeda ukuran di
 * ruang selebar jempol — dan tiga di antaranya terpotong ellipsis. Hasilnya
 * kartu yang tingginya habis untuk teks yang tidak terbaca, sementara
 * gambarnya (satu-satunya yang benar-benar mengundang) dapat porsi terkecil.
 *
 * Sekarang gambar mengisi seluruh petak, judul diletakkan di atas gradien
 * gelap di kakinya, dan ringkasan DIBUANG: petak ini pintu ke situs
 * pesantren, bukan tempat membaca beritanya. Satu petak terakhir berisi
 * ajakan ke situs supaya gulirannya berakhir pada tujuan, bukan menggantung.
 *
 * Teks putih di atas gambar hanya aman kalau gelapnya dijamin — scrim-nya
 * pekat (rgba(4,9,22,.88) di kaki) dan tidak bergantung pada gelap-terangnya
 * foto yang dikirim CMS.
 */
import { ref } from 'vue'
import Ikon from './Ikon.vue'
import { useGeser } from '../geser'

// Seret-untuk-menggulir, tetikus saja: di layar sentuh peramban sudah
// melakukannya sendiri dengan momentum yang tidak bisa ditiru.
const gulir = ref(null)
useGeser(gulir)

defineProps({
    // [{ judul, ringkasan, gambar, link, tanggal }]
    item: { type: Array, default: () => [] },
    sumber: { type: String, required: true },
})
</script>

<template>
    <!-- Ada isi → guliran petak. -->
    <div v-if="item.length" ref="gulir" class="gulir">
        <a v-for="(b, i) in item" :key="i" class="petak"
           :href="b.link || sumber" target="_blank" rel="noopener"
           :aria-label="`Berita: ${b.judul}${b.tanggal ? ', ' + b.tanggal : ''} — buka di situs pesantren`">
            <img v-if="b.gambar" :src="b.gambar" alt="" loading="lazy" decoding="async">
            <!-- Tanpa gambar: gradien merek + ikon air, BUKAN kotak abu-abu
                 kosong yang terbaca sebagai gambar gagal dimuat. -->
            <span v-else class="petak-nihil" aria-hidden="true"><Ikon nama="newspaper" /></span>

            <span class="scrim" aria-hidden="true"></span>
            <span class="isi">
                <time v-if="b.tanggal">{{ b.tanggal }}</time>
                <b>{{ b.judul }}</b>
            </span>
        </a>

        <!-- Petak penutup: guliran berakhir pada tujuan. -->
        <a class="petak petak--situs" :href="sumber" target="_blank" rel="noopener">
            <span class="situs-ikon"><Ikon nama="newspaper" /></span>
            <b>Semua berita</b>
            <small>ppmannursidoarjo.com</small>
            <span class="situs-panah"><Ikon nama="chevron-right" /></span>
        </a>
    </div>

    <!-- Cache kosong (CMS mati / sinkron belum jalan) → satu baris tautan,
         bukan petak kosong yang berpura-pura punya berita. -->
    <div v-else class="s-panel">
        <span class="s-panel-kilap" aria-hidden="true"></span>
        <a class="s-baris s-baris--rapat" :href="sumber" target="_blank" rel="noopener">
            <span class="s-petak"><Ikon nama="newspaper" /></span>
            <span class="s-baris-isi">
                <b class="s-baris-fakta kosong-judul">Berita &amp; Info Pesantren</b>
                <span class="s-baris-fakta">Kunjungi situs resmi PP An-Nur Sidoarjo</span>
            </span>
            <Ikon nama="chevron-right" class="s-baris-panah" />
        </a>
    </div>
</template>

<style scoped>
/* Guliran mendatar: judul berita panjang-panjang, dan menumpuknya ke bawah
   mendorong seluruh isi beranda terlalu jauh. Margin negatif membuat
   gulirannya tepi-ke-tepi sementara petak pertama tetap sejajar dengan
   seksi lain. */
.gulir {
    display: flex; gap: var(--s3); overflow-x: auto;
    margin-inline: calc(var(--gutter) * -1);
    padding-inline: var(--gutter); padding-block: 2px;

    /* scroll-padding WAJIB menyamai padding-inline di atas.
       Tanpanya, snapport mulai di tepi kotak padding — jadi `start` meratakan
       petak ke TEPI LAYAR, bukan ke garis gutter. Akibatnya begitu guliran
       disentuh, petak pertama melompat menempel ke tepi dan gutter 20px-nya
       hilang: berita jadi satu-satunya seksi beranda yang tidak sejajar
       dengan seksi lain. */
    scroll-padding-inline: var(--gutter);

    /* proximity, bukan mandatory. Dengan mandatory peramban WAJIB berhenti
       di titik snap, dan di ujung guliran titik snap petak terakhir tidak
       pernah tercapai — ia memantul balik ke petak sebelumnya, jadi petak
       penutup tidak bisa dilihat utuh. proximity menyimpan rasa snap-nya
       dan melepaskannya justru di tempat yang bermasalah. */
    scroll-snap-type: x proximity;

    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
}
.gulir::-webkit-scrollbar { display: none; }

/* Isyarat seret hanya untuk penunjuk halus. Di layar sentuh tidak ada
   kursor, dan `grab` di sana hanya menambah aturan yang tidak pernah
   terlihat. */
@media (hover: hover) and (pointer: fine) {
    .gulir { cursor: grab; }
    .gulir.sedang-geser { cursor: grabbing; scroll-snap-type: none; }
}

.petak {
    position: relative; flex: 0 0 158px; height: 204px;
    scroll-snap-align: start;
    border-radius: var(--s-r-lg); overflow: hidden;
    text-decoration: none; color: #fff;
    background: var(--s-surface-2);
    box-shadow: var(--bayang-1);
    -webkit-tap-highlight-color: transparent;
    transition: box-shadow .2s var(--ease);
}
/* Tanpa transform: petak ini bersebelahan dalam guliran, dan menggesernya
   saat ditekan membuat snap-nya ikut bergoyang. */
.petak:active { box-shadow: var(--bayang-2); }
@media (hover: hover) and (pointer: fine) {
    .petak:hover { box-shadow: var(--bayang-2); }
}

.petak img { width: 100%; height: 100%; object-fit: cover; display: block; }
.petak-nihil {
    width: 100%; height: 100%; display: grid; place-items: center;
    background: linear-gradient(150deg, var(--biru-tua), var(--biru-muda));
    color: rgba(255, 255, 255, .55);
}
.petak-nihil :deep(.ikon) { width: 34px; height: 34px; }

/* Scrim-nya pekat dan tinggi: teks putih harus aman di atas foto apa pun
   yang dikirim CMS, termasuk foto langit siang. */
.scrim {
    position: absolute; inset: 0;
    background: linear-gradient(to top, rgba(4, 9, 22, .9) 0%, rgba(4, 9, 22, .74) 28%, rgba(4, 9, 22, .12) 58%, transparent 78%);
}
.isi {
    position: absolute; inset: auto 0 0 0;
    display: flex; flex-direction: column; gap: 3px;
    padding: var(--s3);
}
.isi time {
    font-size: var(--f-label); font-weight: 600; color: rgba(255, 255, 255, .82);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.isi b {
    font-size: var(--f-kecil); font-weight: 800; line-height: 1.35; letter-spacing: -.01em;
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
}

/* Petak penutup memakai bahan kaca, bukan foto — ia bukan berita.

   Lebarnya 132px → 146px. Dengan border-box (Preflight Tailwind), 132px
   menyisakan 98px isi setelah padding 2×16 dan tepi 2×1 — sementara
   "ppmannursidoarjo.com" pada 10px menuntut ~104px. Selisih 6px itu
   dipotong `overflow: hidden` milik .petak, jadi alamatnya terpenggal di
   tengah kata tanpa elipsis. 146px memberi 112px: muat dengan sisa 8px,
   dan tetap lebih sempit dari petak berita (158px) supaya ia tidak
   terbaca sebagai berita keenam. */
.petak--situs {
    flex: 0 0 146px;
    display: flex; flex-direction: column; justify-content: center; gap: 2px;
    padding: var(--s4);
    background: var(--kaca);
    -webkit-backdrop-filter: var(--kaca-buram);
    backdrop-filter: var(--kaca-buram);
    border: 1px solid var(--kaca-tepi);
    color: var(--s-text);
}
.situs-ikon {
    width: 36px; height: 36px; margin-bottom: var(--s2);
    display: grid; place-items: center; border-radius: 12px;
    background: var(--lapis-isi); color: var(--s-primary);
}
.situs-ikon :deep(.ikon) { width: 18px; height: 18px; }
.petak--situs b { font-size: var(--f-sedang); font-weight: 800; }
/* Jaring pengaman: kalau peramban merender alamatnya lebih lebar dari
   perhitungan di atas, ia MEMBUNGKUS, bukan terpotong. Alamat yang
   membungkus jelek; alamat yang terpenggal di tengah kata salah. */
.petak--situs small {
    font-size: var(--f-label); color: var(--s-text-muted);
    overflow-wrap: anywhere;
}
.situs-panah {
    position: absolute; top: var(--s3); right: var(--s3);
    color: var(--s-text-dekor);
}
.situs-panah :deep(.ikon) { width: 16px; height: 16px; }

.kosong-judul { font-size: var(--f-sedang); font-weight: 800; color: var(--s-text); }

/* Di bawah 360px petak berita menyusut; dulu petak penutup TIDAK ikut, jadi
   di layar tersempit ia malah jadi yang terlebar di barisan — dan isinya
   kembali mepet karena padding-nya tidak ikut mengecil. */
@media (max-width: 360px) {
    .petak { flex-basis: 146px; height: 192px; }
    .petak--situs { flex-basis: 138px; padding: var(--s3); }
}
</style>

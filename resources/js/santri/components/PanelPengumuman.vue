<script setup>
/**
 * Pengumuman pesantren di beranda — daftar di satu panel, bukan dua kartu
 * kembar bergambar.
 *
 * Bentuk lamanya: grid dua kolom, tiap kartu bergambar 88px di atas judul
 * 11,5px yang dipotong tiga baris dan isi yang dipotong dua baris. Di lebar
 * 430px tiap kolom cuma ±185px, jadi judul pengumuman sepanjang "Panggilan
 * Wali Santri Kelas 9 — Persiapan Ujian" muncul sebagai tiga baris remuk di
 * atas cuplikan isi yang berhenti di tengah kata. Dua kartu itu juga berarti
 * pengumuman KETIGA tidak pernah terlihat, padahal yang paling sering
 * mendesak justru yang terbaru.
 *
 * Satu masalah lagi yang bukan soal tampilan: kartu pengumuman TANPA tautan
 * dirender sebagai <div> — tidak bisa diketuk sama sekali. Isi lengkapnya
 * ada di popup, tapi tidak ada satu pun jalan ke sana dari kartunya. Di sini
 * setiap baris selalu bisa diketuk: yang bertautan membuka tautannya, yang
 * tidak membuka popup pengumuman.
 *
 * Isi (cuplikan badan pengumuman) sengaja TIDAK ditampilkan: tiga baris
 * teks terpotong bukan informasi, dan daftar ini tugasnya memberi tahu
 * "ada apa dan kapan", bukan menggantikan popupnya.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'

const props = defineProps({
    // [{ id, judul, isi, gambar, link, tanggal }]
    item: { type: Array, default: () => [] },
    memuat: { type: Boolean, default: false },
    // Popup pengumuman punya isi? Kalau tidak, kakinya tidak digambar.
    adaSemua: { type: Boolean, default: false },
})
const emit = defineEmits(['semua'])

/** Tiga baris. Yang keempat ke bawah milik popup — beranda bukan arsip. */
const tampil = computed(() => props.item.slice(0, 3))
const sisa = computed(() => Math.max(0, props.item.length - tampil.value.length))
</script>

<template>
    <div class="s-panel">
        <span class="s-panel-kilap" aria-hidden="true"></span>

        <template v-if="memuat">
            <div v-for="i in 2" :key="i" class="s-baris s-baris--rapat rangka">
                <span class="rangka-petak"></span>
                <span class="s-baris-isi">
                    <i class="rangka-garis rangka-garis--judul"></i>
                    <i class="rangka-garis rangka-garis--ket"></i>
                </span>
            </div>
        </template>

        <template v-else>
            <component v-for="p in tampil" :key="p.id"
                       :is="p.link ? 'a' : 'button'"
                       :href="p.link || undefined"
                       :target="p.link ? '_blank' : undefined"
                       :rel="p.link ? 'noopener' : undefined"
                       :type="p.link ? undefined : 'button'"
                       class="s-baris s-baris--rapat"
                       @click="p.link ? null : emit('semua')">
                <!-- Gambar pengumuman dipakai kalau ada, tapi ukurannya petak
                     kecil: gambar pengumuman pesantren hampir selalu poster
                     penuh teks yang tidak terbaca pada lebar apa pun yang
                     masuk ke beranda. Yang memikul arti di sini judulnya. -->
                <span class="s-petak" :class="{ 's-petak--aksen': !p.gambar }">
                    <img v-if="p.gambar" :src="p.gambar" alt="" loading="lazy" decoding="async">
                    <Ikon v-else nama="info" />
                </span>

                <span class="s-baris-isi">
                    <b class="judul">{{ p.judul }}</b>
                    <span class="meta">
                        <time v-if="p.tanggal">{{ p.tanggal }}</time>
                        <!-- Tautan luar diberi tahu SEBELUM diketuk: tab baru
                             yang muncul tanpa peringatan membuat orang merasa
                             aplikasinya hilang. -->
                        <span v-if="p.link" class="s-pil">
                            <Ikon nama="paperclip" />tautan
                        </span>
                    </span>
                </span>

                <Ikon nama="chevron-right" class="s-baris-panah" />
            </component>

            <button v-if="adaSemua" type="button" class="s-kaki kaki-tombol" @click="emit('semua')">
                <Ikon nama="info" />
                <span>Baca semua pengumuman<template v-if="sisa"> · {{ sisa }} lagi</template></span>
                <Ikon nama="chevron-right" class="kaki-panah" />
            </button>
        </template>
    </div>
</template>

<style scoped>
/* Tombol HTML membawa gaya bawaan peramban; baris dan kaki panel harus
   dinetralkan supaya <a> dan <button> benar-benar terlihat sama. */
button.s-baris, .kaki-tombol {
    width: 100%; border: 0; background: none; font: inherit; cursor: pointer;
}
.judul {
    font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); line-height: 1.35;
    /* Dua baris, bukan tiga: judul yang lebih panjang dari itu selalu bisa
       dibaca utuh di popup, dan tinggi barisnya tetap tenang. */
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.meta time { font-size: var(--f-label); color: var(--s-text-muted); }

.kaki-tombol {
    display: flex; align-items: center; gap: var(--s2);
    min-height: 44px; text-align: left;
    color: var(--s-primary); font-weight: 700; font-size: var(--f-kecil);
    transition: background-color .18s var(--ease);
}
.kaki-tombol :deep(.ikon) { width: 15px; height: 15px; }
.kaki-tombol span { flex: 1 1 auto; }
.kaki-panah { color: var(--s-primary); }
.kaki-tombol:active { background: var(--lapis-isi); }
@media (hover: hover) and (pointer: fine) {
    .kaki-tombol:hover { background: var(--lapis-isi); }
}

/* ── Kerangka ───────────────────────────────────────────────────────────── */
.rangka { opacity: .6; animation: denyut 1.4s ease-in-out infinite; }
@keyframes denyut { 50% { opacity: .3; } }
.rangka-petak { width: 46px; height: 46px; border-radius: 14px; background: var(--s-surface-2); }
.rangka-garis { display: block; height: 11px; border-radius: 999px; background: var(--s-surface-2); }
.rangka-garis--judul { width: 72%; height: 13px; }
.rangka-garis--ket { width: 38%; margin-top: 6px; }
</style>

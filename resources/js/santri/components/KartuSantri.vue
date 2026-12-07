<script setup>
/**
 * Kartu identitas elektronik santri, bisa dibalik ke sisi keuangan.
 *
 * Seluruh isi kartu memakai satuan `cqw` (container query width), jadi
 * proporsinya identik di lebar layar berapa pun tanpa satu pun media query.
 *
 * Jenjang menentukan warna DAN logo kanan:
 *   smp → biru,  logo MUBOSTA
 *   ma  → navy #1A2849 + pita emas #D6B065, logo eMAS
 * Nilainya datang dari backend (diturunkan dari kelas.tingkat), bukan ditebak
 * di sini — supaya hanya ada satu tempat yang memutuskan.
 */
import { ref, computed, watch } from 'vue'
import Ikon from './Ikon.vue'
import PilihBulan from './PilihBulan.vue'

const props = defineProps({
    santri: { type: Object, default: () => ({}) },
    berlakuSampai: { type: String, default: null },
})

const sisi = ref('depan')
const saldoTersembunyi = ref(false)

const jenjang = computed(() => (props.santri?.jenjang === 'ma' ? 'ma' : 'smp'))

// Nomor induk dikelompokkan seperti nomor kartu: 4273 7673 518.
const nomor = computed(() => {
    const n = String(props.santri?.nisn || '').replace(/\D/g, '')
    return n ? n.replace(/(\d{4})(?=\d)/g, '$1 ') : '—'
})

const lahir = computed(() => {
    const t = props.santri?.tempat_lahir
    const d = props.santri?.tanggal_lahir
    if (t && d) return `${t}, ${d}`
    return d || t || '—'
})

// Baris ketiga kartu: tabel santri TIDAK punya kolom alamat, jadi ruas itu
// diisi program Qur'an — data nyata, dan lebih berguna di portal pesantren.
const program = computed(() => {
    const p = props.santri?.program
    return p ? `Program ${p}` : (props.santri?.tahsin_label || 'Program Qur\'an')
})
// Dua ruas baris ini tidak boleh berisi teks yang sama. Saat program_quran
// kosong, judulnya mundur ke label tahsin — jadi keterangannya harus beralih
// ke teks tetap, bukan mengulang label yang sama persis di bawahnya.
const programKet = computed(() =>
    props.santri?.program ? (props.santri?.tahsin_label || '—') : 'Program Qur\'an')

// Sisi yang membelakangi dibuat inert: tanpa ini tombolnya masih terjangkau
// Tab dan dibacakan pembaca layar padahal tidak terlihat.
const depanInert = computed(() => sisi.value === 'belakang')

watch(sisi, () => { saldoTersembunyi.value = false })
</script>

<template>
    <div>
        <!-- Pemilih sisi. Kotaknya 44px penuh; pil di dalam kartu pernah
             dicoba dan pelebar sentuhnya terpotong overflow:hidden kartu. -->
        <!-- Satu baris, dua urusan: KIRI memilih sisi kartu, KANAN memilih
             periode yang dibaca seluruh beranda. Keduanya kontrol yang
             mengubah apa yang terlihat, jadi keduanya duduk sejajar di atas
             kartu — bukan satu di atas kartu dan satu di bawahnya. -->
        <div class="kartu-bar">
            <div class="kartu-pilih" role="group" aria-label="Sisi kartu">
                <button type="button" :aria-pressed="sisi === 'depan'" @click="sisi = 'depan'">Identitas</button>
                <button type="button" :aria-pressed="sisi === 'belakang'" @click="sisi = 'belakang'">Saldo</button>
            </div>
            <PilihBulan />
        </div>

        <div class="kartu-bolak" :data-sisi="sisi">
            <div class="kartu-putar">

                <!-- ══ Sisi identitas ══ -->
                <article class="kartu" :class="`kartu--${jenjang}`" aria-label="Sisi identitas"
                         :inert="depanInert" :aria-hidden="depanInert">
                    <div class="kartu-panel" aria-hidden="true"></div>
                    <div class="kartu-kilap" aria-hidden="true"></div>

                    <div class="kartu-isi">
                        <div class="kartu-logo">
                            <img class="logo-pondok" src="/aset-santri/logo-pondok.png"
                                 alt="Pondok Pesantren Muhammadiyah Sidoarjo">
                            <img class="logo-jenjang" :src="jenjang === 'ma' ? '/aset-santri/logo-ma.png' : '/aset-santri/logo-smp.png'"
                                 :alt="santri?.sekolah || ''">
                        </div>

                        <div class="kartu-badan">
                            <img v-if="santri?.foto" class="kartu-foto" :src="santri.foto" :alt="`Foto ${santri?.nama || 'santri'}`">
                            <div v-else class="kartu-foto kartu-foto--kosong" aria-hidden="true">
                                <Ikon nama="user" />
                            </div>

                            <div>
                                <p class="kartu-nis">
                                    <small>NISN</small>
                                    <span class="nis-angka">{{ nomor }}</span>
                                </p>
                                <ul class="kartu-data">
                                    <li>
                                        <Ikon nama="user" />
                                        <div><b>{{ santri?.nama || '—' }}</b><span>{{ lahir }}</span></div>
                                    </li>
                                    <li>
                                        <Ikon nama="graduation-cap" />
                                        <div><b>{{ santri?.sekolah || '—' }}</b><span>Kelas {{ santri?.kelas || '—' }}</span></div>
                                    </li>
                                    <li>
                                        <Ikon nama="book-marked" />
                                        <div><b>{{ program }}</b><span>{{ programKet }}</span></div>
                                    </li>
                                </ul>
                            </div>

                            <div class="kartu-kanan">
                                <span class="kartu-tanda">
                                    <span class="chip" aria-hidden="true"></span>
                                    <img class="nfc" src="/aset-santri/kartu-nfc.svg" alt="">
                                </span>
                                <img class="qr" src="/aset-santri/kartu-qr.svg" alt="">
                            </div>
                        </div>
                    </div>

                    <div class="kartu-pita">
                        <p>Desa Penatarsewu, Kecamatan Tanggulangin<br>Kabupaten Sidoarjo &mdash; Jawa Timur</p>
                        <p v-if="berlakuSampai" class="kartu-berlaku">
                            <small>BERLAKU S/D</small><b>{{ berlakuSampai }}</b>
                        </p>
                    </div>
                </article>

                <!-- ══ Sisi keuangan ══ -->
                <article class="kartu kartu-belakang" :class="`kartu--${jenjang}`" aria-label="Sisi keuangan"
                         :inert="!depanInert" :aria-hidden="!depanInert">
                    <div class="kartu-panel" aria-hidden="true"></div>
                    <div class="kartu-kilap" aria-hidden="true"></div>
                    <img class="kartu-nfc-sudut" src="/aset-santri/kartu-nfc.svg" alt="">

                    <div class="kartu-isi">
                        <div class="kartu-logo">
                            <img class="logo-pondok" src="/aset-santri/logo-pondok.png" alt="">
                            <img class="logo-jenjang" :src="jenjang === 'ma' ? '/aset-santri/logo-ma.png' : '/aset-santri/logo-smp.png'" alt="">
                        </div>

                        <!-- Modul keuangan BELUM ADA. Yang ditampilkan keadaan
                             sebenarnya, bukan angka contoh di atas kartu. -->
                        <div class="kartu-saldo">
                            <div class="saldo-kepala">
                                <span class="chip" aria-hidden="true"></span>
                                <p class="saldo-label">TOTAL SALDO SAAT INI</p>
                            </div>
                            <p class="saldo-baris">
                                <span class="saldo-angka saldo-angka--kosong">Belum tersedia</span>
                            </p>
                            <p class="saldo-catatan">Modul keuangan belum aktif di sistem.</p>
                        </div>
                    </div>

                    <div class="kartu-pita">
                        <p>Desa Penatarsewu, Kecamatan Tanggulangin<br>Kabupaten Sidoarjo &mdash; Jawa Timur</p>
                        <p v-if="berlakuSampai" class="kartu-berlaku">
                            <small>BERLAKU S/D</small><b>{{ berlakuSampai }}</b>
                        </p>
                    </div>
                </article>

            </div>
        </div>
    </div>
</template>

<style scoped>
/* ── Pemilih sisi ──────────────────────────────────────────────────────── */
/* wrap + justify-content:flex-end: di layar ±320px pil tanggal turun ke
   baris kedua dan tetap rata kanan, bukan memeras tombol "Identitas"
   sampai hurufnya terpotong. */
.kartu-bar {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: var(--s2);
    margin: 0 0 var(--s3);
}
.kartu-bar > .kartu-pilih { flex: 0 0 auto; }
.kartu-bar > :last-child { margin-left: auto; }

.kartu-pilih {
    display: grid; grid-template-columns: 1fr 1fr;
    gap: 3px; width: fit-content;
    margin: 0;
    padding: 2px; border-radius: 999px;
    background: rgba(255, 255, 255, .18);
    -webkit-backdrop-filter: blur(10px);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, .26);
}
/* Padding mendatar dipangkas dari s4 ke s3 saat pil periode masuk ke baris
   ini: dua kontrol harus muat berdampingan di 390px. Tinggi 44px tidak
   ikut dipangkas — itu ambang sentuh, bukan hiasan. */
.kartu-pilih button {
    min-height: 44px; padding: 0 var(--s3);
    border: 0; border-radius: 999px;
    background: transparent;
    color: rgba(255, 255, 255, .82);
    font-size: var(--f-kecil); font-weight: 700; letter-spacing: -.01em;
    cursor: pointer;
    transition: background .2s var(--ease), color .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.kartu-pilih button[aria-pressed="true"] {
    background: #fff; color: var(--biru-tua);
    box-shadow: 0 2px 8px -3px rgba(4, 18, 80, .5);
}

/* ── Rangka bolak-balik ────────────────────────────────────────────────── */
.kartu-bolak { perspective: 1400px; }
.kartu-putar {
    position: relative;
    aspect-ratio: 396 / 249;
    transform-style: preserve-3d;
    transition: transform .6s var(--ease);
}
.kartu-bolak[data-sisi="belakang"] .kartu-putar { transform: rotateY(180deg); }
.kartu-putar > .kartu {
    position: absolute; inset: 0;
    -webkit-backface-visibility: hidden;
    backface-visibility: hidden;
}
.kartu-belakang { transform: rotateY(180deg); }
@media (prefers-reduced-motion: reduce) { .kartu-putar { transition: none; } }

/* ── Cangkang kartu ────────────────────────────────────────────────────── */
.kartu {
    position: relative;
    aspect-ratio: 396 / 249;
    border-radius: var(--s-r-xl);
    border: 2px solid rgba(255, 255, 255, .7);
    box-shadow:
        inset 0 1px 0 rgba(255, 255, 255, .35),
        0 -6px 18px rgba(255, 255, 255, .14),
        0 26px 50px -26px rgba(4, 18, 80, .8);
    overflow: hidden;
    container-type: inline-size;
    background: linear-gradient(90deg, var(--kartu-g1) 0%, var(--kartu-g2) 58.65%, var(--kartu-g3) 100%);
    color: #fff;
    font-family: 'Montserrat', 'Plus Jakarta Sans', sans-serif;
}
/* Jenjang diset per-kartu, bukan di :root — supaya dua kartu berbeda jenjang
   bisa hidup berdampingan (mis. di layar admin nanti). */
.kartu--ma {
    --kartu-g1: #1A2849; --kartu-g2: #1A2849; --kartu-g3: #1A2849;
    --kartu-pita: #D6B065; --kartu-pita-ink: #1A2849;
}
.kartu--ma .kartu-panel { display: none; }

.kartu::after {
    content: "";
    position: absolute; inset: 0;
    background: url('/aset-santri/noise.png') top left / 187% 179%;
    mix-blend-mode: soft-light; opacity: .25; pointer-events: none;
}
.kartu-panel {
    position: absolute; inset: 0 auto 0 0;
    width: 42cqw;
    background: linear-gradient(180deg, var(--kartu-panel) 18%, rgba(0, 123, 255, .3) 100%);
    border-bottom-right-radius: 14cqw;
    -webkit-mask-image: linear-gradient(90deg, #000 52%, transparent 100%);
    mask-image: linear-gradient(90deg, #000 52%, transparent 100%);
}
.kartu-kilap {
    position: absolute; inset: 0; pointer-events: none;
    background: linear-gradient(112deg,
        transparent 28%, rgba(255, 255, 255, .16) 44%,
        rgba(255, 255, 255, .05) 52%, transparent 64%);
}
.kartu-pita {
    position: absolute; inset: auto 0 0 0;
    height: 13cqw;
    background: var(--kartu-pita);
    color: var(--kartu-pita-ink);
    display: flex; align-items: center; justify-content: space-between;
    gap: 2cqw; padding-inline: 7cqw;
}
.kartu-pita p { margin: 0; font-weight: 700; font-size: 2.05cqw; line-height: 1.4; }
.kartu-berlaku { text-align: right; flex: 0 0 auto; }
.kartu-berlaku small { display: block; font-size: 1.5cqw; font-weight: 500; letter-spacing: .08em; opacity: .85; }
.kartu-berlaku b { display: block; font-size: 2.6cqw; font-variant-numeric: tabular-nums; }

.kartu-isi {
    position: absolute; inset: 0 0 13cqw 0;
    padding: 5.2cqw 7cqw 0;
    display: flex; flex-direction: column;
}
.kartu-logo { display: flex; align-items: center; justify-content: space-between; gap: 3cqw; }
.logo-pondok { height: 6.6cqw; width: auto; }
.logo-jenjang { height: 6.2cqw; width: auto; }

/* Cip EMV digambar CSS — tidak ada asetnya, dan menggambarnya sendiri
   membuatnya ikut menskala bersama kartu. */
.chip {
    position: relative; flex: 0 0 auto;
    width: 8.6cqw; height: 6.6cqw;
    border-radius: 1.2cqw;
    background: linear-gradient(145deg, var(--kartu-chip1), var(--kartu-chip2) 55%, var(--kartu-chip1));
    box-shadow: inset 0 0 0 .22cqw rgba(120, 85, 10, .35);
    overflow: hidden;
}
.chip::before {
    content: ""; position: absolute; inset: 1.3cqw 2cqw;
    border: .4cqw solid rgba(110, 78, 8, .55); border-radius: .4cqw;
}
.chip::after {
    content: ""; position: absolute; left: 0; right: 0; top: 50%;
    height: .4cqw; margin-top: -.2cqw; background: rgba(110, 78, 8, .55);
}

.kartu-badan {
    flex: 1 1 auto;
    display: grid;
    grid-template-columns: 24.5cqw minmax(0, 1fr) 20.5cqw;
    column-gap: 3.2cqw;
    align-content: center;
    padding-block: 2.2cqw 1.4cqw;
}
.kartu-foto {
    width: 100%; aspect-ratio: 97 / 120; object-fit: cover;
    border-radius: .7cqw .7cqw .7cqw 4.2cqw;
    background: #fff; align-self: center;
    box-shadow: 0 2cqw 4cqw -2cqw rgba(0, 10, 50, .55);
}
.kartu-foto--kosong {
    display: grid; place-items: center;
    background: rgba(255, 255, 255, .16);
    color: rgba(255, 255, 255, .7);
}
.kartu-foto--kosong :deep(.ikon) { width: 9cqw; height: 9cqw; }

.kartu-nis { margin: 0 0 2cqw; }
.kartu-nis small {
    display: block; font-size: 1.45cqw; font-weight: 500;
    letter-spacing: .1em; opacity: .85; margin-bottom: .8cqw;
}
.nis-angka {
    display: block; font-size: 4.2cqw; font-weight: 600;
    letter-spacing: .06em; font-variant-numeric: tabular-nums;
    line-height: 1; white-space: nowrap;
}
.kartu-data { display: flex; flex-direction: column; gap: 1.6cqw; list-style: none; margin: 0; padding: 0; }
.kartu-data li { display: grid; grid-template-columns: 4.2cqw minmax(0, 1fr); align-items: center; column-gap: 1.5cqw; }
.kartu-data :deep(.ikon) { width: 4.2cqw; height: 4.2cqw; stroke-width: 2.2; }
.kartu-data b {
    display: block; font-size: 2.04cqw; font-weight: 600; line-height: 1.25;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.kartu-data span {
    display: block; font-size: 1.7cqw; font-weight: 400; line-height: 1.3; opacity: .88;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.kartu-kanan { display: flex; flex-direction: column; align-items: flex-end; justify-content: center; gap: 2.2cqw; }
.kartu-tanda { display: flex; align-items: center; gap: 2cqw; }
.kartu-kanan .nfc { width: 5.4cqw; height: 6.8cqw; }
.kartu-kanan .qr { width: 20.5cqw; height: 20.5cqw; border-radius: .8cqw; }
.kartu-nfc-sudut { position: absolute; right: 7cqw; top: 15cqw; width: 6cqw; height: 7.5cqw; opacity: .9; }

/* ── Sisi saldo ────────────────────────────────────────────────────────── */
.kartu-saldo {
    flex: 1 1 auto;
    display: flex; flex-direction: column; justify-content: center;
    gap: 1.2cqw; padding-bottom: 2cqw;
}
.saldo-kepala { display: flex; align-items: center; gap: 2.6cqw; }
.saldo-label { margin: 0; font-size: 1.9cqw; font-weight: 500; letter-spacing: .1em; opacity: .85; }
.saldo-baris { display: flex; align-items: center; gap: 3cqw; margin: 0; }
.saldo-angka { font-size: 7.2cqw; font-weight: 700; letter-spacing: .01em; font-variant-numeric: tabular-nums; }
.saldo-angka--kosong { font-size: 4.6cqw; font-weight: 600; opacity: .75; }
.saldo-catatan { margin: 0; font-size: 1.9cqw; opacity: .7; }
</style>

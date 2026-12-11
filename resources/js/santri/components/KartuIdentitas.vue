<script setup>
/**
 * Kartu identitas santri — desain 2026, siap cetak.
 *
 * Menggantikan KartuSantri.vue, yang TIDAK dihapus: ia masih dapat dipilih
 * dari Akun → Tampilan selama desain ini belum diputuskan.
 *
 * ── Apa yang berubah, dan mengapa ──────────────────────────────────────────
 *
 * 1. Kartu lama berkostum kartu bank: cip EMV digambar CSS, lambang NFC,
 *    kilap diagonal, lapisan derau soft-light, tepi putih 2px, dan bayangan
 *    putih yang memancar ke ATAS. Tidak satu pun punya arti di sini — kartu
 *    santri tidak punya cip, tidak punya NFC, dan tidak membayar apa pun.
 *    Semuanya dibuang. Yang tersisa satu bidang warna merek dan satu garis
 *    rambut: itu bahasa kartu identitas, bukan hiasan.
 *
 * 2. QR lama adalah /aset-santri/kartu-qr.svg — SATU berkas hiasan yang sama
 *    untuk semua santri. Ia tampak seperti fitur kredensial padahal tidak
 *    bisa dipindai dan tidak mewakili siapa pun. Diganti barcode Code128
 *    sungguhan dari GET /santri/kartu, dibuat BarcodeService — generator
 *    yang sama yang mencetak kartu fisik dan dibaca kiosk Controlling.
 *
 * 3. Zona pindai berlatar PUTIH. Itu syarat, bukan selera: pemindai butuh
 *    bar gelap di atas terang, dan barcode di atas bidang navy tidak terbaca.
 *    Pita emas lama yang memuat alamat jalan — bukan data identitas, dan
 *    terukur 6,8px di layar 390px — digantikan zona ini.
 *
 * 4. Ikon per-ruas (orang, toga, buku) dihapus. Ikon orang di samping nama
 *    tidak menambah satu bit informasi, dan tiga ikon memakan ruang yang
 *    dibutuhkan hurufnya agar terbaca.
 *
 * 5. Ruas dipangkas dari enam jadi empat. Kartu lama memuat label 1,45cqw:
 *    di layar 390px kartunya ~358px lebar, jadi angka itu 5,2px — di bawah
 *    batas keterbacaan siapa pun. Empat ruas memberi label 2,6cqw (9,3px)
 *    dan nilai 3,6cqw (12,9px). Lebih sedikit, supaya terbaca.
 *
 * Rasio 856:540 = ISO/IEC 7810 ID-1 (85,6 × 54 mm), ukuran KTP dan kartu
 * bank — jadi berkas cetaknya tidak perlu diubah skalanya. Kartu lama pakai
 * 396:249, mendekati tapi tidak tepat.
 *
 * Seluruh ukuran dalam cqw (container query width): satu desain, identik di
 * lebar layar berapa pun, tanpa satu pun media query.
 *
 * Jenjang menentukan warna DAN logo kanan — aturan yang sama seperti kartu
 * lama, dan nilainya tetap datang dari backend (diturunkan dari
 * kelas.tingkat), bukan ditebak di sini:
 *   smp → biru merek,  logo MUBOSTA
 *   ma  → navy #1A2849 + aksen emas #D6B065, logo eMAS
 */
import { ref, computed, watch, onMounted } from 'vue'
import api from '../api'
import Ikon from './Ikon.vue'
import PilihBulan from './PilihBulan.vue'

const props = defineProps({
    santri: { type: Object, default: () => ({}) },
    berlakuSampai: { type: String, default: null },
})

const sisi = ref('depan')
const jenjang = computed(() => (props.santri?.jenjang === 'ma' ? 'ma' : 'smp'))

/* ── Barcode ───────────────────────────────────────────────────────────────
   Dipakai sebagai data-URI, bukan v-html: SVG dari server tetap masuk
   sebagai gambar, jadi tidak ada jalur eksekusi sama sekali. Sebagai <img>
   ia juga dapat punya alt yang bermakna.

   Singgahan tingkat-modul, bukan per-komponen: kartu ini hanya dirender di
   beranda, jadi ia dibongkar setiap kali wali pindah halaman dan dibangun
   lagi setiap kali ia kembali. Tanpa singgahan, satu sesi menjelajah berarti
   satu permintaan /kartu per kunjungan beranda — padahal barcode seorang
   santri tidak pernah berubah. Dikunci per NIS supaya berganti akun di
   peramban yang sama tidak mewarisi barcode akun sebelumnya. */
const singgahan = { nis: null, svg: null }

const barcode = ref(null)
const nisMesin = ref(null)
const barcodeGagal = ref(false)

const barcodeSrc = computed(() =>
    barcode.value ? `data:image/svg+xml;charset=utf-8,${encodeURIComponent(barcode.value)}` : null)

async function ambilBarcode() {
    const nis = String(props.santri?.nisn || '')
    if (nis && singgahan.nis === nis && singgahan.svg) {
        barcode.value = singgahan.svg
        nisMesin.value = nis
        barcodeGagal.value = false
        return
    }
    barcode.value = null
    barcodeGagal.value = false
    try {
        const { data } = await api.get('/kartu')
        barcode.value = data?.data?.barcode || null
        nisMesin.value = data?.data?.nis || null
        barcodeGagal.value = !barcode.value
        if (barcode.value && nisMesin.value) {
            singgahan.nis = String(nisMesin.value)
            singgahan.svg = barcode.value
        }
    } catch {
        barcodeGagal.value = true
    }
}
onMounted(ambilBarcode)

/* Nomor induk dikelompokkan per empat supaya terbaca saat didiktekan —
   tetapi yang di-encode barcode TIDAK dikelompokkan: spasi akan membuat
   hasil pindai tidak cocok dengan kolom nip. */
const nomor = computed(() => {
    const n = String(props.santri?.nisn || '').replace(/\D/g, '')
    return n ? n.replace(/(\d{4})(?=\d)/g, '$1 ') : '—'
})

/* Program sudah diturunkan backend dari jenis kelas Qur'an yang berjalan,
   dan itu menutupi SEMUA santri aktif. Tidak ada lagi jatuh ke tahsin_label:
   penggantian itulah yang dulu memasang "Level 0" di ruas Program untuk 103
   santri, sebuah tingkat tahsin di tempat yang seharusnya menyebut Tahfidz
   atau Tahsin. */
const program = computed(() => props.santri?.program || '—')

// Sisi yang membelakangi dibuat inert: tanpa ini tombolnya masih terjangkau
// Tab dan dibacakan pembaca layar padahal tidak terlihat.
const depanInert = computed(() => sisi.value === 'belakang')

watch(() => props.santri?.nisn, (baru, lama) => { if (baru !== lama) ambilBarcode() })
</script>

<template>
    <div>
        <!-- Satu baris, dua urusan: KIRI memilih sisi kartu, KANAN memilih
             periode yang dibaca seluruh beranda. -->
        <div class="kartu-bar">
            <div class="kartu-pilih" role="group" aria-label="Sisi kartu">
                <button type="button" :aria-pressed="sisi === 'depan'" @click="sisi = 'depan'">Identitas</button>
                <button type="button" :aria-pressed="sisi === 'belakang'" @click="sisi = 'belakang'">Saldo</button>
            </div>
            <PilihBulan />
        </div>

        <div class="bolak" :data-sisi="sisi">
            <div class="putar">

                <!-- ══ Sisi identitas ══ -->
                <article class="kartu" :class="`kartu--${jenjang}`" aria-label="Sisi identitas"
                         :inert="depanInert" :aria-hidden="depanInert">

                    <header class="kop">
                        <img class="kop-lambang" src="/aset-santri/logo-pondok.png"
                             alt="Pondok Pesantren Muhammadiyah An Nur Sidoarjo">
                        <p class="kop-teks">
                            <span>Pondok Pesantren Muhammadiyah</span>
                            <b>An Nur Sidoarjo</b>
                        </p>
                        <img class="kop-jenjang"
                             :src="jenjang === 'ma' ? '/aset-santri/logo-ma.png' : '/aset-santri/logo-smp.png'"
                             :alt="santri?.sekolah || ''">
                    </header>

                    <div class="badan">
                        <img v-if="santri?.foto" class="foto" :src="santri.foto"
                             :alt="`Foto ${santri?.nama || 'santri'}`">
                        <div v-else class="foto foto--kosong" aria-hidden="true"><Ikon nama="user" /></div>

                        <div class="rincian">
                            <p class="nama">{{ santri?.nama || '—' }}</p>
                            <p class="sekolah">{{ santri?.sekolah || '—' }}</p>

                            <dl class="ruas">
                                <div>
                                    <dt>NISN</dt>
                                    <dd class="angka">{{ nomor }}</dd>
                                </div>
                                <div>
                                    <dt>Kelas</dt>
                                    <dd>{{ santri?.kelas || '—' }}</dd>
                                </div>
                                <div>
                                    <dt>Program</dt>
                                    <dd>{{ program }}</dd>
                                </div>
                                <div>
                                    <dt>Berlaku s/d</dt>
                                    <dd class="angka">{{ berlakuSampai || '—' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>

                    <!-- Zona pindai. Putih karena pemindai butuh bar gelap di
                         atas latar terang — di atas navy ia tidak terbaca. -->
                    <div class="zona">
                        <img v-if="barcodeSrc" class="zona-bar" :src="barcodeSrc"
                             :alt="`Barcode nomor induk ${nisMesin}`">
                        <p v-else-if="barcodeGagal" class="zona-kosong">Barcode belum tersedia</p>
                        <div v-else class="zona-rangka" aria-hidden="true"></div>

                        <div class="zona-kaki">
                            <span class="zona-nis">{{ nisMesin || '—' }}</span>
                            <span class="zona-cap">Kartu Santri</span>
                        </div>
                    </div>
                </article>

                <!-- ══ Sisi keuangan ══ -->
                <article class="kartu kartu--balik" :class="`kartu--${jenjang}`" aria-label="Sisi keuangan"
                         :inert="!depanInert" :aria-hidden="!depanInert">

                    <header class="kop">
                        <img class="kop-lambang" src="/aset-santri/logo-pondok.png" alt="">
                        <p class="kop-teks">
                            <span>Pondok Pesantren Muhammadiyah</span>
                            <b>An Nur Sidoarjo</b>
                        </p>
                        <img class="kop-jenjang"
                             :src="jenjang === 'ma' ? '/aset-santri/logo-ma.png' : '/aset-santri/logo-smp.png'" alt="">
                    </header>

                    <!-- Modul keuangan BELUM ADA. Yang ditampilkan keadaan
                         sebenarnya, bukan angka contoh di atas kartu. -->
                    <div class="saldo">
                        <p class="saldo-label">Total saldo saat ini</p>
                        <p class="saldo-angka">Belum tersedia</p>
                        <p class="saldo-catatan">Modul keuangan belum aktif di sistem.</p>
                    </div>

                    <div class="zona zona--balik">
                        <p class="zona-ket">
                            Kartu ini milik Pondok Pesantren Muhammadiyah An Nur Sidoarjo.
                            Bila ditemukan, mohon kembalikan ke kantor pesantren.
                        </p>
                    </div>
                </article>

            </div>
        </div>
    </div>
</template>

<style scoped>
/* ── Pemilih sisi ──────────────────────────────────────────────────────────
   wrap + space-between: di layar ±320px pil tanggal turun ke baris kedua dan
   tetap rata kanan, bukan memeras tombol "Identitas" sampai terpotong. */
.kartu-bar {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: var(--s2);
    margin-bottom: var(--s3);
}
/* Tinggi 44px tidak boleh dipangkas — itu ambang sentuh, bukan hiasan. */
.kartu-pilih { display: flex; gap: var(--s1); }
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
.kartu-pilih button:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }

/* ── Rangka bolak-balik ────────────────────────────────────────────────────
   Rasio ISO/IEC 7810 ID-1 (85,6 × 54 mm) — ukuran KTP dan kartu bank. */
.bolak { perspective: 1600px; }
.putar {
    position: relative;
    aspect-ratio: 856 / 540;
    transform-style: preserve-3d;
    transition: transform .55s var(--ease);
}
.bolak[data-sisi="belakang"] .putar { transform: rotateY(180deg); }
.putar > .kartu {
    position: absolute; inset: 0;
    -webkit-backface-visibility: hidden;
    backface-visibility: hidden;
}
.kartu--balik { transform: rotateY(180deg); }
@media (prefers-reduced-motion: reduce) { .putar { transition: none; } }

/* ── Cangkang ──────────────────────────────────────────────────────────────
   Satu bidang rata. Tanpa kilap, tanpa derau, tanpa tepi putih: kartu
   identitas modern adalah warna dan huruf, dan setiap lapisan tambahan
   hanya mengurangi kontras teks di atasnya. Bayangan tunggal, menurun —
   benda berat yang terletak, bukan benda memancar. */
.kartu {
    aspect-ratio: 856 / 540;
    border-radius: 4.2cqw;
    overflow: hidden;
    container-type: inline-size;
    background: var(--k-bidang);
    color: #fff;
    box-shadow: 0 2.4cqw 5cqw -2.4cqw rgba(4, 16, 60, .55);
    display: flex; flex-direction: column;
    font-family: 'Plus Jakarta Sans', 'Montserrat', sans-serif;
}
/* Jenjang diset per-kartu, bukan di :root — supaya dua kartu berbeda jenjang
   bisa hidup berdampingan (mis. di layar admin nanti). */
.kartu--smp {
    --k-bidang: linear-gradient(152deg, #0A3AC4 0%, #0129AB 46%, #001B74 100%);
    --k-aksen: rgba(255, 255, 255, .62);
    --k-garis: rgba(255, 255, 255, .18);
}
.kartu--ma {
    --k-bidang: linear-gradient(152deg, #243764 0%, #1A2849 48%, #101A33 100%);
    --k-aksen: #D6B065;
    --k-garis: rgba(214, 176, 101, .32);
}

/* ── Kop ───────────────────────────────────────────────────────────────────
   Garis rambut di bawahnya memisahkan penerbit dari pemegang kartu. Itu satu
   piksel yang melakukan pekerjaan yang dulu dilakukan panel biru melengkung. */
/* Lambang DIKECILKAN dari 7cqw ke 5,6cqw. Dua lambang sebesar itu mengapit
   dua baris teks: empat benda saling berebut di satu baris, dan logo pondok
   yang rinci jadi bubur pada 25px. Lambang kecil yang rapat terbaca sebagai
   tanda; lambang besar terbaca sebagai gambar. Tingginya juga yang
   menentukan tinggi kop, jadi memangkasnya membebaskan 2,1cqw untuk badan. */
.kop {
    flex: 0 0 auto;
    display: flex; align-items: center; gap: 2.2cqw;
    padding: 3.6cqw 5.4cqw 2.6cqw;
    border-bottom: 1px solid var(--k-garis);
}
.kop-lambang { height: 5.6cqw; width: auto; flex: 0 0 auto; }
.kop-jenjang { height: 5.2cqw; width: auto; flex: 0 0 auto; }
.kop-teks { flex: 1 1 auto; min-width: 0; margin: 0; }
.kop-teks span {
    display: block; font-size: 1.95cqw; font-weight: 500; line-height: 1.25;
    letter-spacing: .08em; text-transform: uppercase;
    color: rgba(255, 255, 255, .66);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
/* Huruf besar berjarak, bukan huruf judul: nama lembaga di kartu identitas
   adalah penanda penerbit, dan huruf besar berjarak membacanya begitu. */
.kop-teks b {
    display: block; font-size: 2.7cqw; font-weight: 700; line-height: 1.2;
    letter-spacing: .07em; text-transform: uppercase;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

/* ── Badan ─────────────────────────────────────────────────────────────────
   ANGGARAN TINGGI. Rasio ID-1 memberi tepat 63,08cqw tinggi, dan itu batas
   keras: .kartu overflow:hidden, jadi kelebihan apa pun MEMOTONG blok ruas
   di dasar kolom kanan tanpa gejala lain. Rancangan pertama butuh ~68,6cqw
   dan akan terpotong begitu nama memakai dua baris.
   Sekarang: kop 11,9 + badan 34,1 + zona 15,0 = 61,0cqw, sisa 2,1cqw.
   Kolom kanan (nama 2 baris 10,2 + sekolah 3,6 + ruas 2 baris 14,9 = 28,7)
   yang menentukan, bukan fotonya (21cqw × 4/3 = 28,0). Tinggi yang dibebaskan
   kop dipakai pita pindai untuk baris kakinya, bukan dibiarkan jadi udara.
   Nama 41 karakter — terpanjang yang ada di basis data — PASTI dua baris di
   lebar kolom 65cqw, jadi dua baris adalah kasus normal, bukan tepi. */
.badan {
    flex: 1 1 auto; min-height: 0;
    display: grid; grid-template-columns: 21cqw minmax(0, 1fr);
    column-gap: 4.2cqw;
    padding: 3cqw 5.4cqw 2.4cqw;
}
/* 3:4 — rasio foto identitas, bukan rasio hiasan. Sudut seragam: sudut
   asimetris pada kartu lama membaca sebagai stiker, bukan pasfoto. */
.foto {
    width: 100%; aspect-ratio: 3 / 4; object-fit: cover;
    align-self: start;
    border-radius: 1.6cqw;
    background: rgba(255, 255, 255, .1);
    box-shadow: 0 0 0 1px var(--k-garis);
}
.foto--kosong { display: grid; place-items: center; color: rgba(255, 255, 255, .55); }
.foto--kosong :deep(.ikon) { width: 7cqw; height: 7cqw; }

.rincian { min-width: 0; display: flex; flex-direction: column; }
.nama {
    margin: 0;
    font-size: 4.8cqw; font-weight: 700; line-height: 1.06; letter-spacing: -.015em;
    /* Nama panjang membungkus ke dua baris, bukan terpotong: nama terpotong
       di kartu identitas adalah kartu yang salah. */
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
    overflow: hidden;
}
.sekolah {
    margin: .6cqw 0 0;
    font-size: 2.5cqw; font-weight: 500; letter-spacing: .04em;
    text-transform: uppercase; color: var(--k-aksen);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

.ruas {
    margin: auto 0 0; padding: 0;
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1.5cqw 3.4cqw;
}
.ruas > div { min-width: 0; }
.ruas dt {
    font-size: 2.1cqw; font-weight: 500; letter-spacing: .1em;
    text-transform: uppercase; color: rgba(255, 255, 255, .62);
    margin-bottom: .4cqw;
}
.ruas dd {
    margin: 0;
    font-size: 3.3cqw; font-weight: 600; line-height: 1.15;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
/* Angka bertabel: lebar digit tetap, jadi NISN tidak bergeser antar kartu. */
.angka { font-variant-numeric: tabular-nums; letter-spacing: .02em; }

/* ── Zona pindai ───────────────────────────────────────────────────────────
   Latar putih adalah syarat optik, bukan selera: pemindai butuh bar gelap di
   atas latar terang. Inilah yang membuat kartu ini benar-benar satu kartu
   dengan yang dicetak — bar yang sama, dari generator yang sama. */
.zona {
    flex: 0 0 auto;
    background: #fff;
    /* Padding mendatar 3,4cqw, bukan 5,4cqw seperti badan: pita pindai
       memang harus lebih lebar dari kolom teks di atasnya — itu yang
       membuatnya terbaca sebagai zona mesin, bukan kotak sejajar. Lebarnya
       sekaligus menambah modul: 0,508 mm/modul saat dicetak ID-1. */
    padding: 1.6cqw 3.4cqw 1.8cqw;
    display: flex; flex-direction: column; align-items: center; gap: .5cqw;
}
.zona-bar {
    display: block; width: 100%; height: 8.2cqw;
    /* Bar harus meregang penuh selebar zona; tingginya yang ditetapkan,
       bukan rasionya — pemindai membaca lebar relatif bar, bukan tinggi. */
    object-fit: fill;
}
.zona-rangka {
    width: 100%; height: 8.2cqw; border-radius: .6cqw;
    background: repeating-linear-gradient(90deg,
        rgba(16, 26, 51, .1) 0 .7cqw, transparent .7cqw 1.5cqw);
}
/* Baris kaki: angka yang terbaca manusia di kiri, penanda kartu di kanan.
   Ini yang menghentikan barcode terbaca sebagai stiker yang ditempel di
   tengah — pita punya dasar, jadi barnya duduk di atas sesuatu. Angkanya
   juga punya kerja: ia TIDAK dikelompokkan per empat seperti di blok ruas,
   supaya petugas yang pemindainya gagal mengetik persis apa yang di-encode,
   bukan versi berspasi yang tak akan cocok dengan kolom nip. */
.zona-kaki {
    display: flex; align-items: baseline; justify-content: space-between;
    gap: 2cqw; width: 100%;
}
.zona-nis {
    font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
    font-size: 2.4cqw; font-weight: 600; letter-spacing: .2em;
    font-variant-numeric: tabular-nums; color: #101A33;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.zona-cap {
    flex: 0 0 auto;
    font-size: 2cqw; font-weight: 700; letter-spacing: .14em;
    text-transform: uppercase; color: rgba(16, 26, 51, .42);
}
.zona-kosong {
    margin: 0; color: #101A33;
    font-size: 2.4cqw; font-weight: 500; opacity: .6;
    padding-block: 2.6cqw;
}

.zona--balik { align-items: flex-start; padding-block: 3cqw; }
.zona-ket {
    margin: 0; color: #101A33;
    font-size: 2.3cqw; font-weight: 500; line-height: 1.45;
}

/* ── Sisi saldo ────────────────────────────────────────────────────────── */
.saldo {
    flex: 1 1 auto; min-height: 0;
    display: flex; flex-direction: column; justify-content: center;
    gap: 1cqw; padding: 3.4cqw 5.4cqw;
}
.saldo-label {
    margin: 0; font-size: 2.4cqw; font-weight: 500;
    letter-spacing: .1em; text-transform: uppercase;
    color: rgba(255, 255, 255, .62);
}
.saldo-angka { margin: 0; font-size: 5.4cqw; font-weight: 700; letter-spacing: -.01em; }
.saldo-catatan { margin: 0; font-size: 2.4cqw; font-weight: 500; color: rgba(255, 255, 255, .6); }
</style>

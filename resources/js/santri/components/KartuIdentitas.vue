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
 *    untuk semua santri: tampak seperti fitur kredensial padahal tidak bisa
 *    dipindai dan tidak mewakili siapa pun. Sempat diganti barcode Code128
 *    sungguhan, lalu barcode itu pun dikeluarkan dari kartu: kartu fisik
 *    akan memakai NFC dengan id yang sama, dan barcode utama tetap hidup di
 *    Smart Controlling untuk cetak dan kiosk. Yang dipindai bukan layar
 *    ponsel wali, jadi salinan di layar hanya memakan tinggi.
 *
 * 3. Kaki kartu memuat penerbit dan alamatnya, ditutup penanda sistem.
 *    Pita emas lama memang memuat alamat juga, tetapi setinggi 13% kartu
 *    dan terukur 6,8px di layar 390px. Sekarang ia bagian dari bidang
 *    merek, dikurung garis rambut yang sama dengan garis di bawah kop.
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
import { ref, computed } from 'vue'
import Ikon from './Ikon.vue'
import PilihBulan from './PilihBulan.vue'

const props = defineProps({
    santri: { type: Object, default: () => ({}) },
    berlakuSampai: { type: String, default: null },
})

const sisi = ref('depan')
const jenjang = computed(() => (props.santri?.jenjang === 'ma' ? 'ma' : 'smp'))

/* Barcode DIHAPUS dari kartu digital — bukan dari sistem.
   Kartu fisik akan memakai NFC yang membawa id yang sama, dan barcode utama
   tetap hidup di Smart Controlling (admin.smart-habbit.controlling.barcode)
   untuk cetak dan kiosk. Yang hilang hanya salinannya di layar, yang di sini
   memakan seperempat tinggi kartu untuk sesuatu yang tidak pernah dipindai
   dari ponsel wali.

   GET /santri/kartu sengaja DIPERTAHANKAN meski kini tidak ada yang
   memanggilnya: itu satu-satunya pintu yang memberi id kartu seorang santri
   tanpa parameter — bentuk yang dibutuhkan saat NFC digarap. */

/* Nomor induk dikelompokkan per empat supaya terbaca saat didiktekan.
   Nilai aslinya tanpa spasi — itu yang dibaca kiosk dan yang kelak ditulis
   ke tag NFC — jadi pengelompokan ini MURNI tampilan dan tidak boleh ikut
   ke mana pun selain layar. */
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

                    <!-- Lockup sudah memuat nama lembaga (pondok dalam
                         kaligrafi, jenjang dalam pita namanya), jadi teks
                         Latin di sampingnya hanya mengulang. -->
                    <header class="kop">
                        <img class="kop-lambang" src="/aset-santri/logo-pondok.png"
                             alt="Pondok Pesantren Muhammadiyah An Nur Sidoarjo">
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

                    <!-- Kaki: penerbit dan tempatnya, ditutup penanda sistem.
                         Garis rambutnya mencerminkan garis di bawah kop, jadi
                         badan kartu terkurung dua garis yang sama. -->
                    <footer class="kaki">
                        <p class="kaki-teks">
                            <b>Pondok Pesantren Muhammadiyah An Nur</b>
                            <span>Desa Penatarsewu, Tanggulangin, Sidoarjo &mdash; Jawa Timur</span>
                        </p>
                        <span class="holo" aria-hidden="true">
                            <img src="/logo.png" alt="">
                        </span>
                    </footer>
                </article>

                <!-- ══ Sisi keuangan ══ -->
                <article class="kartu kartu--balik" :class="`kartu--${jenjang}`" aria-label="Sisi keuangan"
                         :inert="!depanInert" :aria-hidden="!depanInert">

                    <header class="kop">
                        <img class="kop-lambang" src="/aset-santri/logo-pondok.png" alt="">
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

                    <!-- Kaki: penerbit dan tempatnya, ditutup penanda sistem.
                         Garis rambutnya mencerminkan garis di bawah kop, jadi
                         badan kartu terkurung dua garis yang sama. -->
                    <footer class="kaki">
                        <p class="kaki-teks">
                            <b>Pondok Pesantren Muhammadiyah An Nur</b>
                            <span>Desa Penatarsewu, Tanggulangin, Sidoarjo &mdash; Jawa Timur</span>
                        </p>
                        <span class="holo" aria-hidden="true">
                            <img src="/logo.png" alt="">
                        </span>
                    </footer>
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
    position: relative;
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
/* ── Cahaya yang lewat ─────────────────────────────────────────────────────
   Satu berkas cahaya lebar yang menyapu bidang merek dengan sangat lambat.

   Ini BUKAN .kartu-kilap yang saya buang dari kartu lama. Kilap itu diam:
   sebuah pita putih yang dicetak permanen di kaca, dan karena tidak pernah
   bergerak ia terbaca sebagai plastik mengkilap, bukan cahaya. Berkas ini
   bergerak, puncaknya hanya .09 alfa, dan satu putarannya 16 detik — pada
   kecepatan itu mata tidak menangkapnya sebagai animasi, hanya menangkap
   bahwa kartunya tidak mati.

   Transform saja, jadi tidak ada tata letak yang dihitung ulang; dan ia
   berada di LAPISAN 0 sementara kop/badan/kaki di lapisan 1, supaya cahaya
   lewat di belakang teks dan tidak pernah mengurangi kontrasnya. */
.kartu::after {
    content: ""; position: absolute; inset: 0 -20%;
    z-index: 0; pointer-events: none;
    background: linear-gradient(104deg,
        transparent 38%, rgba(255, 255, 255, .09) 50%, transparent 62%);
    animation: kartu-cahaya 16s ease-in-out infinite;
}
@keyframes kartu-cahaya {
    0%, 100% { transform: translateX(-26%); }
    50%      { transform: translateX(26%); }
}

/* Gerak adalah hiasan di sini, bukan informasi: saat pemakai memintanya
   berhenti, keduanya berhenti tanpa ada yang hilang. */
@media (prefers-reduced-motion: reduce) {
    .kartu::after, .holo::after { animation: none; }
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
/* ── Kop ───────────────────────────────────────────────────────────────────
   Lockup diukur lewat LEBAR, bukan tinggi. Ketiganya mendatar dan ramping —
   pondok 6,03:1, MA 4,85:1, SMP 4,47:1 — jadi membatasi tingginya membiarkan
   lebarnya lepas: pada tinggi 5,6cqw lockup pondok memakan 33,8cqw dan
   jenjangnya 25,2cqw. Dua benda itu plus teks Latin di antaranya mengisi
   hampir seluruh baris, dan itulah yang terbaca sebagai "logo kebesaran",
   bukan ukuran lambangnya sendiri.

   Teks Latinnya sendiri sudah dihapus: lockup pondok memuat nama lembaga
   dalam kaligrafi dan lockup jenjang memuat namanya di pita, jadi barisnya
   mengulang apa yang sudah tergambar. */
.kop {
    position: relative; z-index: 1;
    flex: 0 0 auto;
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3);
    padding: 4cqw 5.4cqw 3cqw;
    border-bottom: 1px solid var(--k-garis);
}
.kop-lambang { width: 33cqw; height: auto; flex: 0 0 auto; }
/* Jenjang sengaja lebih kecil dari pondok: penerbitnya satu tingkat di atas
   unitnya, dan eMAS yang sebelumnya sejajar membuat keduanya berebut. */
.kop-jenjang { width: 21cqw; height: auto; flex: 0 0 auto; }

/* ── Badan ─────────────────────────────────────────────────────────────────
   ANGGARAN TINGGI. Rasio ID-1 memberi tepat 63,08cqw tinggi, dan itu batas
   keras: .kartu overflow:hidden, jadi kelebihan apa pun MEMOTONG blok ruas
   di dasar kolom kanan tanpa gejala lain. Rancangan pertama butuh ~68,6cqw
   dan akan terpotong begitu nama memakai dua baris.
   Sekarang: kop 12,6 + badan 36,1 + kaki 12,5 = 61,2cqw, sisa 1,9cqw.
   Tinggi kaki kini ditentukan tempelan hologram (7,5cqw), bukan dua baris
   teksnya (5,8cqw) — jadi memperbesar hologram berarti memakan badan.
   Pita pindai (15,0cqw) diganti kaki (12,2cqw); selisihnya DAN kelonggaran
   lama dibelanjakan ke foto 21→23cqw dan huruf yang naik satu tingkat,
   bukan dibiarkan jadi udara. Kini FOTO yang menentukan tinggi badan
   (23cqw × 4/3 = 30,7) dan kolom kanan mengikut di 30,5.
   Nama 41 karakter — terpanjang yang ada di basis data — PASTI dua baris di
   lebar kolom 65cqw, jadi dua baris adalah kasus normal, bukan tepi. */
.badan {
    position: relative; z-index: 1;
    flex: 1 1 auto; min-height: 0;
    display: grid; grid-template-columns: 23cqw minmax(0, 1fr);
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
    font-size: 5.1cqw; font-weight: 700; line-height: 1.06; letter-spacing: -.015em;
    /* Nama panjang membungkus ke dua baris, bukan terpotong: nama terpotong
       di kartu identitas adalah kartu yang salah. */
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
    overflow: hidden;
}
.sekolah {
    margin: .6cqw 0 0;
    font-size: 2.6cqw; font-weight: 500; letter-spacing: .04em;
    text-transform: uppercase; color: var(--k-aksen);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}

.ruas {
    margin: auto 0 0; padding: 0;
    display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1.8cqw 3.4cqw;
}
.ruas > div { min-width: 0; }
.ruas dt {
    font-size: 2.2cqw; font-weight: 500; letter-spacing: .1em;
    text-transform: uppercase; color: rgba(255, 255, 255, .62);
    margin-bottom: .4cqw;
}
.ruas dd {
    margin: 0;
    font-size: 3.5cqw; font-weight: 600; line-height: 1.15;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
/* Angka bertabel: lebar digit tetap, jadi NISN tidak bergeser antar kartu. */
.angka { font-variant-numeric: tabular-nums; letter-spacing: .02em; }

/* ── Kaki ──────────────────────────────────────────────────────────────────
   Menggantikan pita pindai putih. Pita itu putih karena pemindai menuntutnya;
   begitu barcode-nya pergi, alasan satu-satunya ikut pergi — teks alamat
   adalah teks biasa dan tempatnya di bidang merek, bukan di zona mesin.

   Garis rambut di atasnya cermin dari garis di bawah kop: badan kartu
   terkurung dua garis yang sama, dan itu yang membuat ketiga bagiannya
   terbaca sebagai satu susunan, bukan tiga potongan yang ditumpuk. */
.kaki {
    position: relative; z-index: 1;
    flex: 0 0 auto;
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3);
    /* PUTIH. Garis rambut dibuang bersamanya: putih di atas navy sudah
       tepi yang paling tegas yang bisa dimiliki kartu ini, dan garis di
       atas tepi itu hanya menggandakan pekerjaan yang sama. */
    background: #fff;
    padding: 2.4cqw 5.4cqw 2.6cqw;
}
.kaki-teks { margin: 0; min-width: 0; }
.kaki-teks b {
    display: block; font-size: 2.3cqw; font-weight: 700; line-height: 1.3;
    letter-spacing: .01em; color: #101A33;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
/* .62 bukan .5: di atas putih itu 4,86:1 — masih lolos AA untuk teks
   kecil. Lebih pudar sedikit saja dan alamatnya jatuh di bawah ambang. */
.kaki-teks span {
    display: block; font-size: 2.1cqw; font-weight: 400; line-height: 1.35;
    color: rgba(16, 26, 51, .62);
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
/* ── Tempelan hologram ─────────────────────────────────────────────────────
   /logo.png — lambang yang dipakai AdminLayout sebagai tanda Smart System.
   Dulu saya tolak memasangnya karena di atas navy ia jadi tempelan dan
   menggandakan lockup pondok di kop. Di atas KAKI PUTIH keduanya tidak
   berlaku lagi: lambang berwarna memang tempatnya di bidang terang, dan
   sebagai hologram ia dibaca sebagai elemen pengaman, bukan logo kedua.

   Pelangi dari conic-gradient, bukan gambar: ia ikut menskala bersama
   kartu dan tidak menambah satu permintaan pun. Lambangnya multiply
   supaya terbenam DI DALAM pelangi — hologram yang ditempel di atas
   warna akan terbaca sebagai stiker. */
.holo {
    position: relative; flex: 0 0 auto;
    width: 7.5cqw; height: 7.5cqw;
    border-radius: 50%; overflow: hidden;
    /* Tanpa ini, multiply pada lambang membaur dengan apa pun yang kebetulan
       ada di konteks penumpukan induknya. Dikurung, ia hanya membaur dengan
       pelanginya sendiri — itu yang dimaksud. */
    isolation: isolate;
    display: grid; place-items: center;
    background: conic-gradient(from 210deg,
        #a8dcff, #d9bcff, #ffd3e6, #fff2bd, #bdffd8, #a8dcff);
    box-shadow:
        inset 0 0 0 .28cqw rgba(255, 255, 255, .92),
        0 .4cqw 1cqw -.4cqw rgba(16, 26, 51, .45);
}
.holo img {
    position: relative; z-index: 1;
    width: 68%; height: 68%; object-fit: contain;
    mix-blend-mode: multiply; opacity: .9;
}
/* Kilau berjalan: inilah yang membuatnya terbaca sebagai hologram dan
   bukan lingkaran berwarna. Transform saja — tidak ada tata letak yang
   dihitung ulang per bingkai. */
.holo::after {
    content: ""; position: absolute; inset: -45%;
    background: linear-gradient(115deg,
        transparent 42%, rgba(255, 255, 255, .9) 50%, transparent 58%);
    animation: holo-kilau 4.5s linear infinite;
}
@keyframes holo-kilau {
    from { transform: translateX(-65%); }
    to   { transform: translateX(65%); }
}

/* ── Sisi saldo ────────────────────────────────────────────────────────── */
.saldo {
    position: relative; z-index: 1;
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

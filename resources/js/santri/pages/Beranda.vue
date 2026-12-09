<script setup>
/**
 * Dashboard santri — hasil porting rancangan Figma "Arena Glamour / Section 2".
 *
 * Semua angka di halaman ini datang dari GET /api/santri/beranda. Tidak ada
 * satu pun angka contoh: kalau datanya belum ada, yang digambar keadaan
 * kosongnya, bukan nol yang menyamar sebagai fakta.
 *
 * Pemetaan dari rancangan ke data nyata dicatat di docs/PORT-Beranda-Santri.md.
 */
import { ref, computed, watch, onMounted } from 'vue'
import api from '../api'
import { auth } from '../store/auth'
import { periode } from '../store/periode'
import Ikon from '../components/Ikon.vue'
import MenuFitur from '../components/MenuFitur.vue'
import PengumumanPopup from '../components/PengumumanPopup.vue'
import BannerSlider from '../components/BannerSlider.vue'
import PengumumanKhusus from '../components/PengumumanKhusus.vue'
import RingkasanKehadiran from '../components/RingkasanKehadiran.vue'
import PanelPengumuman from '../components/PanelPengumuman.vue'
import GulirBerita from '../components/GulirBerita.vue'
import KartuPrestasi from '../components/KartuPrestasi.vue'
import PanelCapaianQuran from '../components/PanelCapaianQuran.vue'

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)
const pengRef = ref(null)
const adaPengumuman = ref(false)

// DI SINI, bukan di onMounted: store periode hidup selama tab terbuka,
// dan pengaitnya di bawah hanya bereaksi pada PERUBAHAN. Mengembalikannya
// sebelum pengait dipasang membuat halaman selalu terbuka di bulan berjalan
// tanpa memicu pemuatan kedua.
periode.mulaiUlang()

async function muat() {
    memuat.value = true
    galat.value = false
    // Pil tanggal di kepala membaca bendera ini supaya tombolnya mati
    // selagi data berganti — ketukan beruntun pernah membuat jawaban
    // bulan lama datang terakhir dan menang.
    periode.memuat = true
    // Dicatat SEBELUM permintaan dikirim: kalau wali menggeser bulan lagi
    // sementara jawaban ini masih di jalan, labelnya tidak boleh menempel
    // pada bulan yang sudah bukan yang ditampilkan.
    const untuk = periode.offset
    try {
        const r = await api.get('/beranda', { params: { bulan: periode.kunci } })
        d.value = r.data.data
        // Label periode diambil dari JAWABAN, bukan dari jam perangkat:
        // yang berhak menyebut "Desember 2026" adalah bulan yang angkanya
        // benar-benar dihitung server.
        periode.catatLabel(untuk, d.value?.bulan)
        // Kartu identitas dirender Layout (harus di dalam kepala biru), jadi
        // datanya dioper lewat store — termasuk masa berlakunya.
        if (d.value?.santri) {
            auth.santri = { ...auth.santri, ...d.value.santri, berlaku_sampai: d.value.berlaku_sampai }
        }
        // Jenjang menyetel warna kartu lewat atribut di <html>, jadi satu
        // keputusan backend ikut ke seluruh halaman tanpa prop berantai.
        if (d.value?.santri?.jenjang) {
            document.documentElement.setAttribute('data-jenjang', d.value.santri.jenjang)
        }
    } catch (_) {
        galat.value = true
    } finally {
        memuat.value = false
        periode.memuat = false
    }
}
onMounted(() => { muat(); muatBerita() })

// Pil tanggal tidak memanggil beranda langsung — ia hanya menggeser periode,
// dan beranda memuat ulang karena periodenya berubah. Satu arah, jadi tidak
// ada jalur kedua yang bisa memuat data tanpa memperbarui labelnya.
watch(() => periode.kunci, () => muat())

/* Capaian Qur'an DULU diberi judul "Prestasi Santri", padahal isinya
   kemajuan Qur'an — bukan penghargaan yang diraih. Judulnya menjanjikan
   satu hal, angkanya bercerita hal lain, dan wali yang mencari prestasi
   anaknya tidak pernah menemukannya karena memang belum pernah ada yang
   dicatat. Sejak itu keduanya jadi dua seksi dengan namanya sendiri —
   dan sejak sekarang dua komponen: PanelCapaianQuran & KartuPrestasi. */

/* Prestasi SUNGGUHAN — penghargaan yang benar-benar diraih. */
const prestasi = computed(() => d.value?.prestasi ?? { total: 0, juara: 0, sorot: null })

const berita = computed(() => d.value?.berita || [])

/* Berita pesantren dari CMS — endpoint yang SAMA dengan PWA guru.
   Sengaja dipanggil TERPISAH dari /beranda: ia hanya membaca cache, jadi
   kegagalannya (CMS mati, sinkron belum jalan) tidak boleh ikut
   menjatuhkan seluruh beranda. Gagal = seksinya menyusut jadi tautan. */
const beritaCms = ref([])
const beritaSumber = ref('https://ppmannursidoarjo.com')

async function muatBerita() {
    try {
        const r = (await api.get('/berita')).data
        beritaCms.value = r?.data ?? []
        if (r?.sumber) beritaSumber.value = r.sumber
    } catch (_) {
        beritaCms.value = []
    }
}

/* ── Banner ───────────────────────────────────────────────────────────────
   Aset statis di public/aset-santri/, sudah dikonversi ke WebP (529 KB → 97 KB).
   Rasionya ditulis tangan dari dimensi berkas aslinya supaya tinggi kotaknya
   sudah benar SEBELUM gambar selesai diunduh — tanpa itu isi beranda melompat
   saat banner muncul. Teks alt bersifat fungsional: isi gambarnya grafis
   promosi, bukan informasi yang hanya ada di situ. */
const bannerSlide = [
    { src: '/aset-santri/banner-1.webp', alt: 'Banner informasi PP An-Nur Sidoarjo' },
    { src: '/aset-santri/banner-2.webp', alt: 'Banner informasi PP An-Nur Sidoarjo' },
]
</script>

<template>
    <!-- ══ Menu layanan ══
         Elemen PERTAMA di bawah kartu identitas, mendahului banner. Yang
         dicari wali saat membuka portal adalah pintu ke data anaknya; banner
         promosi tidak pernah jadi alasan seseorang membuka aplikasi ini,
         jadi ia tidak berhak menempati layar pertama di atas menu.

         Di LUAR cabang galat, dan itu disengaja: kalau /api/santri/beranda
         gagal, menu inilah satu-satunya hal di halaman yang masih berguna.
         Menyembunyikannya bersama rekap akan menyisakan layar yang hanya
         berisi pesan error tanpa satu pun jalan keluar. -->
    <MenuFitur />

    <!-- Banner geser. Sengaja DI LUAR cabang galat: ia tidak bergantung pada
         /api/santri/beranda, jadi tidak ada alasan ia ikut hilang saat
         pemuatan data gagal. -->
    <BannerSlider class="banner-utama" :gambar="bannerSlide" rasio="804 / 440" />

    <PengumumanPopup ref="pengRef" @loaded="adaPengumuman = $event" />

    <!-- Pengumuman yang ditujukan ke santri ini. Diletakkan TINGGI di
         halaman dan di luar cabang galat: tagihan dan panggilan wali tidak
         boleh ikut hilang hanya karena rekap kehadiran gagal dimuat. -->
    <PengumumanKhusus />

    <div v-if="galat" class="bagian">
        <div class="s-kartu keadaan">
            <p class="s-body-kuat">Gagal memuat data</p>
            <p class="s-kecil">Periksa koneksi, lalu coba lagi.</p>
            <button class="tombol-ulang s-tap" type="button" @click="muat">Coba lagi</button>
        </div>
    </div>

    <template v-else>
        <!-- ══ Kehadiran bulan ini ══ -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="badge-check" />
                <h2>Kehadiran {{ d?.bulan || '' }}</h2>
            </div>

            <RingkasanKehadiran :kbm="d?.kbm" :controlling="d?.controlling"
                                :tren="d?.tren || []" :memuat="memuat" />
        </section>

        <!-- ══ Pengumuman internal pesantren ══
             Dulu berlabel "Berita Terkini" padahal isinya `Pengumuman` —
             berita pesantren yang sesungguhnya ada di seksi berikutnya,
             dari CMS. Dua hal berbeda, jadi namanya dibedakan. -->
        <section v-if="berita.length" class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="info" />
                <h2>Pengumuman</h2>
            </div>
            <PanelPengumuman :item="berita" :memuat="memuat" :ada-semua="adaPengumuman"
                             @semua="pengRef.open()" />
        </section>

        <!-- ══ Berita pesantren (CMS) ══
             Membaca cache `berita_pesantren` yang SAMA dengan PWA guru —
             diisi perintah terjadwal `berita:sync`, tidak pernah ditarik
             saat halaman dibuka. Kalau cache kosong (CMS mati / sinkron
             belum jalan), seksinya menyusut jadi satu tautan ke situs,
             bukan kartu kosong. -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="newspaper" />
                <h2>Berita Pesantren</h2>
                <a v-if="beritaCms.length" class="tautan" :href="beritaSumber"
                   target="_blank" rel="noopener">Lihat Semua</a>
            </div>

            <GulirBerita :item="beritaCms" :sumber="beritaSumber" />
        </section>

        <!-- ══ Lajur logo unit ══
             Berkasnya 804×108 dan isinya HANYA dua logo di tengah: MUBOSTA
             dan MA èMAS. Digambar selebar layar apa adanya, ia jadi pita
             putih kosong dengan dua logo mungil di tengahnya — ruang kosong
             yang paling kentara di beranda. Kotaknya dipersempit jadi
             480:108 dan gambarnya di-`cover`, sehingga marjin putih kiri-
             kanan terpangkas dan logonya tampil ±1,7× lebih besar. Tidak ada
             piksel logo yang hilang: keduanya duduk di 47% tengah berkas,
             sementara jendela ini memperlihatkan 60% tengahnya. -->
        <div class="bagian sampul sampul--logo">
            <img class="s-sampul" src="/aset-santri/banner-info.webp"
                 alt="Logo MUBOSTA dan MA èMAS" loading="lazy" decoding="async">
        </div>

        <!-- ══ Prestasi sungguhan ══
             Dipisah dari capaian Qur'an: yang satu penghargaan yang diraih,
             yang lain kemajuan hafalan. Menyatukannya di bawah satu judul
             adalah sebab wali tidak pernah menemukan prestasi anaknya. -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="medal" />
                <h2>Prestasi Santri</h2>
                <RouterLink class="tautan" :to="{ name: 'prestasi' }">Lihat Semua</RouterLink>
            </div>
            <KartuPrestasi :prestasi="prestasi" :memuat="memuat" />
        </section>

        <!-- ══ Capaian Qur'an ══ -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="trophy" />
                <h2>Capaian Qur'an</h2>
                <RouterLink class="tautan" :to="{ name: 'tahfidz' }">Lihat Semua</RouterLink>
            </div>
            <PanelCapaianQuran :tahfidz="d?.tahfidz" :tahsin="d?.tahsin" :memuat="memuat" />
        </section>
    </template>

    <!-- Pelat penutup — elemen terakhir halaman, di luar cabang galat.
         Isinya nama dan versi aplikasi, jadi ia memang penutup, bukan
         konten: rasionya dibiarkan utuh karena maskot di kedua tepinya
         akan terpotong kalau dipersempit. -->
    <div class="bagian sampul sampul--penutup">
        <img class="s-sampul" src="/aset-santri/banner-penutup.webp"
             alt="Santri Smart System versi 1.0.0" loading="lazy" decoding="async">
    </div>
</template>

<style scoped>
/* Irama tegak beranda. Dulu s7 (32px) antar-seksi: dengan enam seksi, itu
   192px ruang kosong dalam satu halaman — layar penuh yang digulir tanpa
   satu pun informasi di dalamnya. s6 (24px) masih memisahkan seksi dengan
   jelas karena tiap seksi kini punya tepi kaca sendiri; jaraknya tidak
   perlu lagi memikul tugas pemisah sendirian. */
.bagian { padding-inline: var(--gutter); margin-top: var(--s6); }

/* ── Sampul ─────────────────────────────────────────────────────────────────
   Bingkainya (radius 14px, tepi bernada merek, bayangan) datang dari
   `.s-sampul` di santri.css dan dipakai bersama banner geser — tiga sampul
   di satu halaman wajib punya sudut dan tepi yang persis sama, kalau tidak
   ketiganya terbaca sebagai tiga tempelan dari tiga tempat.

   Kenapa 14px dan bukan 24px seperti panel: panel itu kartu kaca yang lunak,
   sampul itu pelat cetak. Gambar selebar layar dengan sudut 24px terbaca
   sebagai gelembung — dan karena ketiga sampul An-Nur berlatar PUTIH,
   gelembung itu melebur dengan latar halaman alih-alih berdiri sebagai
   bidang. Sudut lebih tajam + tepi bernada merek yang menggantikan cincin
   kaca putih (yang di atas karya putih sama saja dengan tidak ada tepi)
   membuat ketiganya akhirnya punya batas.

   Di sini tinggal rasio dan jaraknya. */
.banner-utama { margin-top: var(--s5); }
.sampul { margin-top: var(--s5); }

/* Rasio dari dimensi berkas aslinya → nol pergeseran tata letak. */
.sampul--logo img { aspect-ratio: 480 / 108; }
.sampul--penutup img { aspect-ratio: 804 / 258; }

/* Penutup butuh jarak bawah sendiri: bilah navigasi bawah menutupi area ini,
   dan padding-bottom halaman hanya memperhitungkan seksi terakhir. */
.sampul--penutup { margin-bottom: var(--s5); }

/* ── Kepala seksi ───────────────────────────────────────────────────────── */
.bagian-kepala { display: flex; align-items: center; gap: var(--s2); margin-bottom: var(--s3); }
.bagian-kepala :deep(.ikon) { width: calc(var(--ikon) + 1px); height: calc(var(--ikon) + 1px); color: var(--s-text); }
.bagian-kepala h2 {
    margin: 0; flex: 1 1 auto;
    font-size: var(--f-judul); font-weight: 800; letter-spacing: -.02em;
    color: var(--s-text);
}
.tautan {
    flex: 0 0 auto;
    display: inline-flex; align-items: center;
    min-height: 44px; margin-block: -11px;
    padding-left: var(--s2); padding-right: 0;
    border: 0; background: none; cursor: pointer;
    font-size: var(--f-kecil); font-weight: 700;
    color: var(--s-primary); text-decoration: none;
    -webkit-tap-highlight-color: transparent;
}
@media (hover: hover) and (pointer: fine) { .tautan:hover { text-decoration: underline; } }

/* ── Keadaan galat ──────────────────────────────────────────────────────── */
.keadaan { padding: var(--s6); text-align: center; }
.keadaan p { margin: 0 0 var(--s1); color: var(--s-text); }
.keadaan .s-kecil { color: var(--s-text-muted); }
.tombol-ulang {
    margin-top: var(--s4); padding: 0 var(--s5);
    border: 0; border-radius: 999px;
    background: var(--s-primary); color: var(--s-primary-ink);
    font-weight: 700; font-size: var(--f-kecil); cursor: pointer;
}
</style>

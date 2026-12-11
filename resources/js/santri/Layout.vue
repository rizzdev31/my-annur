<script setup>
/**
 * Cangkang portal santri.
 *
 * Tiga keputusan yang perlu diingat saat membacanya:
 *
 * 1. Tombol laci di KIRI dan lacinya masuk dari KIRI — arah gerak harus searah
 *    pemicunya, kalau tidak otak membacanya sebagai dua hal terpisah.
 * 2. Nav bawah empat pintu TANPA FAB. Rancangan memakai 2+FAB+2, tapi FAB-nya
 *    An Nur Agent dan modul itu belum ada. Lebih baik empat pintu rata
 *    daripada tombol besar yang tidak menuju ke mana-mana.
 * 3. Hover HANYA dipasang di balik `@media (hover: hover)`. Di layar sentuh
 *    :hover menempel setelah diketuk dan kotaknya tidak mau hilang.
 * 4. Bilah atas TETAP di tempatnya, di semua halaman. Dulu hanya halaman
 *    dalam yang menempel; di beranda bilahnya ikut tergulir, jadi tombol
 *    menu dan lonceng — dua pintu yang paling sering dipakai — hilang
 *    begitu wali menggulir sedikit saja. Dan ia hanya ADA SATU: Lonceng
 *    memasang setInterval sendiri, jadi menyalinnya ke bilah kedua berarti
 *    dua kali permintaan /notifikasi/jumlah selamanya.
 */
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { auth } from './store/auth'
import Ikon from './components/Ikon.vue'
import Lonceng from './components/Lonceng.vue'
import KartuIdentitas from './components/KartuIdentitas.vue'
import KartuSantri from './components/KartuSantri.vue'
import { desainKartu } from './store/tampilan'

const route = useRoute()
const router = useRouter()
const laci = ref(false)

const initial = (n) => (n || '?').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase()

// Hanya menu yang BENAR-BENAR punya halaman. Keuangan, An Nur Mart, Ramah
// Anak, Lapor Annur, Ekstrakurikuler dan Status Santri sengaja tidak dipasang
// — modulnya belum ada, dan pintu yang tidak menuju ke mana-mana lebih buruk
// daripada pintu yang belum ada.
const grup = [
    {
        judul: 'Pembelajaran',
        item: [
            { name: 'absensi', label: 'Pembelajaran Sekolah', ikon: 'graduation-cap' },
            { name: 'controlling', label: 'Kegiatan Pesantren', ikon: 'moon-star' },
            { name: 'tahfidz', label: 'Tahfidz', ikon: 'book-marked' },
            { name: 'tahsin', label: 'Tahsin', ikon: 'book-open' },
            { name: 'prestasi', label: 'Prestasi Santri', ikon: 'medal' },
        ],
    },
    {
        judul: 'Kesantrian',
        item: [
            { name: 'agenda', label: 'Agenda Santri', ikon: 'calendar-days' },
            { name: 'izin', label: 'Perizinan Santri', ikon: 'file-text' },
            { name: 'kesehatan', label: 'Kesehatan', ikon: 'heart-pulse' },
        ],
    },
    // Grup ketiga mengikuti bentuk referensi (3 grup). Isinya tujuan yang
    // memang punya halaman — Keuangan, Agent, dan Akun hanya hidup di nav
    // bawah sebelumnya, sehingga laci tidak pernah mencerminkan empat
    // halaman itu dan menyisakan lubang kosong di tengahnya.
    {
        judul: 'Layanan',
        item: [
            { name: 'keuangan', label: 'Keuangan', ikon: 'wallet' },
            { name: 'agent', label: 'An Nur Agent', ikon: 'bot' },
            { name: 'akun', label: 'Akun', ikon: 'circle-user-round' },
        ],
    },
]

// Disamakan dengan referensi HTML: dua pintu, FAB An Nur Agent di tengah,
// dua pintu lagi. Absen pesantren dan Tahfidz pindah ke laci — nav bawah
// maksimal lima tempat, dan lima itu sudah terisi.
const navKiri = [
    { name: 'beranda', label: 'Home', ikon: 'house' },
    { name: 'keuangan', label: 'Keuangan', ikon: 'wallet' },
]
const navKanan = [
    { name: 'absensi', label: 'Laporan', ikon: 'clipboard-check' },
    { name: 'akun', label: 'Akun', ikon: 'circle-user-round' },
]

const judul = computed(() => route.meta.title || 'Portal Santri')
const diBeranda = computed(() => route.name === 'beranda')

/**
 * Bilah halaman-dalam menempel saat digulir.
 *
 * Begitu menempel, sudut bawahnya diluruskan dan bayangannya muncul —
 * tanpa itu bilah melayang terlihat seperti kartu yang nyangkut, bukan
 * bilah aplikasi. Pendengar pasif + ambang 4px: tidak ada kerja per piksel.
 */
const tergulir = ref(false)
function padaGulir() { tergulir.value = window.scrollY > 4 }

/**
 * Tinggi bilah diukur, bukan ditebak.
 *
 * Bilahnya `fixed`, jadi ia tidak lagi memakan tempat di aliran dan isi
 * halaman harus diberi jarak sebesar tingginya. Angka tetap akan salah
 * begitu pemakai memperbesar ukuran huruf peramban atau pada ponsel
 * ber-notch yang safe-area-nya lain — dan salahnya berupa judul halaman
 * yang tertutup bilah. Jadi diukur dan dibagikan sebagai `--bilah-h`.
 */
/*
 * Membuka An Nur Agent lewat animasi pendek, bukan pindah seketika.
 *
 * 380ms — cukup untuk terbaca sebagai "robotnya bangun", dan masih di bawah
 * ambang di mana penundaan terasa sebagai aplikasi yang lambat. Tetap
 * RouterLink supaya href-nya nyata: tekan-lama, buka di tab baru, dan
 * pembaca layar semuanya tetap bekerja; hanya klik biasa yang dicegat.
 *
 * Dilewati saat prefers-reduced-motion — di sana penundaan tanpa animasi
 * hanyalah penundaan.
 */
const membuka = ref(false)
let pewaktuAgent = null

const hrefAgent = computed(() => router.resolve({ name: 'agent' }).href)

function bukaAgent(e) {
    // Klik dengan pengubah = pemakai memang ingin tab/jendela baru.
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return
    e.preventDefault()
    if (route.name === 'agent') return      // sudah di sana: tidak ke mana-mana
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
        router.push({ name: 'agent' })
        return
    }
    membuka.value = true
    clearTimeout(pewaktuAgent)
    pewaktuAgent = setTimeout(() => {
        membuka.value = false
        router.push({ name: 'agent' })
    }, 380)
}

const bilah = ref(null)
let pengamat = null

function ukurBilah() {
    const t = bilah.value?.offsetHeight
    if (t) document.documentElement.style.setProperty('--bilah-h', `${t}px`)
}

onMounted(() => {
    padaGulir()
    window.addEventListener('scroll', padaGulir, { passive: true })

    ukurBilah()
    if (window.ResizeObserver && bilah.value) {
        pengamat = new ResizeObserver(ukurBilah)
        pengamat.observe(bilah.value)
    }
})
onUnmounted(() => {
    window.removeEventListener('scroll', padaGulir)
    pengamat?.disconnect()
    clearTimeout(pewaktuAgent)   // ditutup di tengah animasi buka
})

// Judul berganti saat pindah halaman → tingginya bisa berubah (satu baris
// vs dua). Diukur ulang setelah DOM-nya diperbarui.
watch(() => route.name, () => nextTick(ukurBilah))

// Nama santri jadi anak kalimat judul: wali membuka portal ini untuk
// ANAKNYA, jadi namanya layak terlihat di tiap halaman, bukan cuma beranda.
const namaSantri = computed(() => auth.santri?.nama || '')

function buka() { laci.value = true }
function tutup() { laci.value = false }
/* `pergi()` dihapus: item laci sekarang <RouterLink>, bukan <button>.
   Tombol + router.push() berarti menu navigasi yang tidak punya href —
   tidak bisa ditahan-lalu-buka, tidak bisa disalin tautannya, dan tidak
   terbaca pembaca layar sebagai tautan. RouterLink juga yang memasang
   aria-current="page" sendiri, jadi keadaan aktifnya tidak perlu lagi
   dibandingkan dengan tangan. */
async function keluar() { tutup(); await auth.logout(); router.replace({ name: 'login' }) }

// Kunci gulir halaman selagi laci terbuka.
watch(laci, (buka) => {
    document.body.style.overflow = buka ? 'hidden' : ''
})

function padaTombol(e) { if (e.key === 'Escape' && laci.value) tutup() }
</script>

<template>
    <div class="layar" @keydown="padaTombol">
        <!-- ══ Bilah atas — SATU, dan tidak pernah bergerak ══
             Dulu bilah beranda ikut tergulir sementara halaman dalam
             menempel, jadi tombol menu dan lonceng hilang di layar yang
             paling sering dibuka. Sekarang keduanya satu bilah `fixed`.
             Di beranda ia bening dulu supaya hero terbaca utuh sebagai
             satu bidang, lalu memekat begitu digulir. -->
        <header ref="bilah" class="bilah"
                :class="{ 'bilah--pekat': !diBeranda || tergulir, 'bilah--nempel': tergulir }">
            <div class="bilah-baris">
                <button class="tombol-bilah" type="button" aria-label="Buka menu"
                        :aria-expanded="laci" @click="buka">
                    <Ikon nama="menu" />
                </button>
                <div class="kepala-teks">
                    <template v-if="diBeranda">
                        <p class="salam">Assalamualaikum, {{ (namaSantri || 'Santri').split(' ')[0] }}</p>
                        <h1 class="judul">Dashboard Santri</h1>
                    </template>
                    <template v-else>
                        <h1 class="judul">{{ judul }}</h1>
                        <p v-if="namaSantri" class="anak-judul">{{ namaSantri }}</p>
                    </template>
                </div>

                <!-- Keputusan perizinan sampai ke wali lewat sini, jadi
                     loncengnya ada di SEMUA halaman, bukan cuma di beranda. -->
                <Lonceng />
            </div>
        </header>

        <!-- ══ Hero beranda ══
             Isi yang bergulir, bukan bilah: gradien + kartu identitas.
             Bidangnya tetap dimulai dari puncak layar, jadi bilah bening
             di atasnya duduk di dalam hero, bukan di atas halaman putih. -->
        <div v-if="diBeranda" class="hero">
            <!-- Kartu identitas HARUS berada di dalam bidang biru. Halaman
                 tidak bisa mengisi slot bernama milik Layout, jadi kartunya
                 dirender di sini dan datanya datang dari store yang diisi
                 Beranda setelah /api/santri/beranda selesai. -->
            <!-- Dua desain hidup berdampingan sampai yang baru diputuskan;
                 pilihannya di Akun → Tampilan. `component :is` dipakai, bukan
                 dua blok v-if, supaya tidak ada satu pun prop yang bisa
                 diteruskan ke salah satu kartu saja dan terlupa di kartu
                 lainnya saat propnya kelak bertambah. -->
            <component :is="desainKartu === 'klasik' ? KartuSantri : KartuIdentitas"
                       v-if="auth.santri"
                       :santri="auth.santri" :berlaku-sampai="auth.santri?.berlaku_sampai" />
            <div v-else class="kartu-rangka" aria-hidden="true"></div>
        </div>

        <main :class="diBeranda ? 'isi isi--beranda' : 'isi'"><slot /></main>

        <!-- ══ Nav bawah ══ -->
        <nav class="nav" aria-label="Navigasi utama">
            <div class="nav-pil">
                <RouterLink v-for="n in navKiri" :key="n.name" class="nav-item" :to="{ name: n.name }"
                            :aria-current="route.name === n.name ? 'page' : undefined">
                    <span class="nav-ikon"><Ikon :nama="n.ikon" /></span>
                    <span>{{ n.label }}</span>
                </RouterLink>

                <div class="fab-slot">
                    <!-- <a> biasa, BUKAN RouterLink. RouterLink memasang handler
                         kliknya sendiri pada elemen yang sama, dan di elemen
                         target urutan jalannya mengikuti urutan pendaftaran —
                         navigasinya bisa terjadi sebelum preventDefault kita,
                         sehingga animasi bukanya tidak pernah terlihat.
                         Href-nya tetap nyata (dari router.resolve), jadi
                         tekan-lama, buka di tab baru dan pembaca layar tidak
                         kehilangan apa pun. -->
                    <a class="fab" :class="{ 'fab--buka': membuka }"
                       :href="hrefAgent" aria-label="Buka An Nur Agent"
                       :aria-current="route.name === 'agent' ? 'page' : undefined"
                       @click="bukaAgent">
                        <img class="cincin" src="/aset-santri/fab-cincin.svg" alt="">
                        <span class="aura" aria-hidden="true"></span>
                        <span class="denyut" aria-hidden="true"></span>
                        <span class="bulat">
                            <Ikon nama="bot" />
                            <span>An Nur <b>Agent</b></span>
                        </span>
                    </a>
                </div>

                <RouterLink v-for="n in navKanan" :key="n.name" class="nav-item" :to="{ name: n.name }"
                            :aria-current="route.name === n.name ? 'page' : undefined">
                    <span class="nav-ikon"><Ikon :nama="n.ikon" /></span>
                    <span>{{ n.label }}</span>
                </RouterLink>
            </div>
        </nav>

        <!-- ══ Sidebar ══ -->
        <Transition name="laci">
            <div v-if="laci" class="laci-bungkus">
                <div class="tirai" @click="tutup"></div>

                <aside class="laci" aria-label="Menu santri">
                    <!-- Hero identitas: satu-satunya blok biru di laci.
                         Sebelumnya kepala laci sewarna daftarnya, jadi laci
                         terbuka hanya terbaca sebagai daftar sebelas baris
                         tanpa pangkal. Blok gradien merek di pucuk memberi
                         laci ini jangkar — dan menjawab pertanyaan pertama
                         orang yang membukanya: "ini portal siapa?" -->
                    <div class="laci-hero">
                        <span class="hero-kilap" aria-hidden="true"></span>

                        <button class="laci-tutup" type="button" aria-label="Tutup menu" @click="tutup">
                            <i></i>
                        </button>

                        <img v-if="auth.santri?.foto" class="hero-foto" :src="auth.santri.foto" alt="">
                        <span v-else class="hero-foto hero-foto--huruf">{{ initial(auth.santri?.nama) }}</span>

                        <b class="hero-nama">{{ auth.santri?.nama || 'Santri' }}</b>
                        <!-- Kelas dan NISN jadi dua pil, bukan satu baris
                             "123456 · VII A" yang terpotong di tengah angka
                             pada nama panjang. -->
                        <span class="hero-pil-baris">
                            <span v-if="auth.santri?.kelas" class="hero-pil">{{ auth.santri.kelas }}</span>
                            <span class="hero-pil hero-pil--nomor">
                                NISN {{ auth.santri?.nisn || '—' }}
                            </span>
                        </span>
                    </div>

                    <nav class="laci-isi">
                        <div v-for="g in grup" :key="g.judul" class="laci-grup">
                            <!-- Label grup + garis yang menjangkau tepi:
                                 pemisah yang tidak memakan tinggi satu baris
                                 penuh seperti garis utuh, tapi tetap membuat
                                 tiga grup terbaca sebagai tiga kelompok. -->
                            <h2><span>{{ g.judul }}</span><i aria-hidden="true"></i></h2>

                            <RouterLink v-for="m in g.item" :key="m.name" class="laci-item"
                                        :to="{ name: m.name }" @click="tutup">
                                <!-- Ubin ikon HANYA pada item aktif. Memberi
                                     ubin pada sebelas baris sekaligus membuat
                                     lacinya terasa penuh — persis alasan versi
                                     sebelumnya memilih ikon telanjang. Di sini
                                     ubinnya dipakai sebagai penanda, bukan
                                     hiasan: satu-satunya baris berubin adalah
                                     halaman yang sedang dibuka. -->
                                <span class="item-ikon"><Ikon :nama="m.ikon" /></span>
                                <span>{{ m.label }}</span>
                            </RouterLink>
                        </div>
                    </nav>

                    <div class="laci-kaki">
                        <button class="laci-keluar" type="button" @click="keluar">
                            <span class="item-ikon"><Ikon nama="log-out" /></span>
                            <span>Keluar</span>
                        </button>
                        <p class="laci-versi">Portal Santri An-Nur</p>
                    </div>
                </aside>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
.layar {
    max-width: var(--lebar);
    margin-inline: auto;
    min-height: 100dvh;
    position: relative;
    padding-bottom: 112px;
    overflow-x: clip;
}

/* ── Bilah atas ─────────────────────────────────────────────────────────────
   SATU bilah untuk semua halaman, dan ia `fixed`: tombol menu dan lonceng
   adalah dua pintu paling sering dipakai, jadi keduanya tidak boleh hilang
   karena wali menggulir. Lebarnya mengikuti --lebar dan dipusatkan sama
   seperti .nav di bawah, kalau tidak ia melebar penuh di layar lebar
   sementara isinya tetap di tengah. */
.bilah {
    position: fixed; top: 0; left: 50%;
    transform: translateX(-50%);
    width: 100%; max-width: var(--lebar);
    z-index: 40;
    padding: calc(env(safe-area-inset-top) + var(--s4)) var(--gutter) var(--s4);
    color: #fff;
    /* Dipakai lencana lonceng supaya cincinnya menyatu dengan bilah. */
    --lencana-tepi: var(--bilah-cincin);
}

/* Bidang bilah dipasang sebagai lapisan sendiri supaya bisa dipudarkan
   tanpa ikut memudarkan ikon dan judul di atasnya. */
.bilah::before {
    content: "";
    position: absolute; inset: 0;
    /* Diagonal, bukan tegak: dua warna merek bertemu tanpa pita mendatar
       yang terlihat sebagai garis di layar panjang. */
    background: var(--bilah-gradien);
    border-radius: 0 0 var(--s-r-lg) var(--s-r-lg);
    box-shadow: 0 8px 22px -12px rgba(0, 24, 80, .55);
    /* Di puncak beranda bilah BENING: hero di bawahnya sudah berwarna, dan
       dua bidang biru bertumpuk memunculkan garis jahitan di tengah hero. */
    opacity: 0;
    transition: opacity .22s var(--ease), border-radius .22s var(--ease);
    z-index: -1;
}
.bilah--pekat::before { opacity: 1; }

/* Sudut diluruskan HANYA saat tergulir, bukan tiap kali bilah berlatar.
   Keduanya sifat yang berbeda: di halaman dalam bilah sudah berlatar sejak
   posisi gulir 0, dan di sana sudut bulatnya benar — yang terbaca sebagai
   "kartu nyangkut" adalah bilah bersudut bulat di TENGAH gulungan, bukan di
   puncaknya. Menyatukan kedua kelas membuat sudutnya lurus sejak awal dan
   menyisakan satu aturan yang tidak pernah cocok. */
.bilah--nempel::before { border-radius: 0; }

.bilah-baris { display: flex; align-items: center; gap: var(--s2); }

/* ── Hero beranda ───────────────────────────────────────────────────────────
   Isi yang bergulir, bukan bilah. Bidangnya dimulai dari puncak layar
   (bilah di atasnya `fixed` dan bening), lalu diberi jarak sebesar tinggi
   bilah supaya kartu identitas tidak tertimpa. */
.hero {
    position: relative; z-index: 2;
    padding: calc(var(--bilah-h) + var(--s2)) var(--gutter) 0;
}
.hero::before {
    content: "";
    position: absolute; left: -38px; top: -8px;
    width: calc(100% + 76px);
    height: calc(100% + 14px);
    /* SVG dipakai sebagai MASK, bukan gambar: berkas aslinya memanggang abu
       #E9E9E9 di bagian bawah — abu untuk halaman terang, yang nyangkut
       begitu temanya gelap. Perhentian terbawah = var(--s-bg), jadi bentuknya
       selalu luruh ke warna halaman. */
    background: var(--hero-gradien);
    -webkit-mask: url('/aset-santri/header-bg.svg') no-repeat center top / 100% 100%;
    mask: url('/aset-santri/header-bg.svg') no-repeat center top / 100% 100%;
    z-index: -1;
}

.kepala-teks { flex: 1 1 auto; min-width: 0; }

/* Tombol hantu: tanpa bingkai, tanpa isi. Dua kotak kaca bertepi di atas
   bidang berwarna terbaca sebagai tempelan; bilah yang rapi hanya
   menampilkan ikonnya, dan bidang sentuhnya tetap 44px. */
.tombol-bilah {
    flex: 0 0 auto; width: 44px; height: 44px; margin-left: -10px;
    display: grid; place-items: center;
    background: transparent; border: 0; border-radius: 50%;
    color: #fff;              /* <button> tidak mewarisi color */
    cursor: pointer;
    transition: background .18s var(--ease), transform .18s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.tombol-bilah:active { background: rgba(255, 255, 255, .22); transform: scale(.92); }
.tombol-bilah:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
.tombol-bilah :deep(.ikon) { width: calc(var(--ikon) + 3px); height: calc(var(--ikon) + 3px); }
@media (hover: hover) and (pointer: fine) {
    .tombol-bilah:hover { background: rgba(255, 255, 255, .16); }
}
.salam { margin: 0; font-size: var(--f-sedang); font-weight: 500; opacity: .92; }
.anak-judul {
    margin: 1px 0 0; font-size: var(--f-label); font-weight: 500;
    letter-spacing: .01em;
    /* Warna, bukan opacity: putih 78% di atas biru hanya 2,61:1. Pada 90%
       terukur 4,92:1 terhadap perhentian gradien paling terang. */
    color: rgba(255, 255, 255, .9);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

/* Judul bilah berukuran bilah, bukan ukuran hero.
   Dulu beranda memakai --f-display (22px) karena judulnya berdiri sendiri
   di atas kartu identitas. Sekarang ia berbagi baris dengan tombol menu
   dan lonceng di bilah yang tidak bergerak, jadi ukurannya disamakan
   dengan halaman dalam — dan tinggi bilahnya jadi sama di semua halaman,
   yang penting karena --bilah-h dipakai memberi jarak seluruh isi. */
.judul {
    margin: 2px 0 0; font-size: 17px; font-weight: 800;
    letter-spacing: -.01em; line-height: 1.2;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

.kartu-rangka {
    aspect-ratio: 396 / 249;
    border-radius: var(--s-r-xl);
    background: rgba(255, 255, 255, .14);
    margin-top: 58px;
}
/* Bilah `fixed` tidak memakan tempat di aliran, jadi jaraknya dipasang di
   sini — tingginya diukur Layout dan dibagikan sebagai --bilah-h. */
.isi { padding: calc(var(--bilah-h) + var(--s5)) var(--gutter) 0; }
/* Di beranda jarak itu sudah diurus .hero, yang berada di atas <main>. */
.isi--beranda { padding: 0; }

/* ── Nav bawah ──────────────────────────────────────────────────────────── */
.nav {
    position: fixed; left: 50%; bottom: 0;
    transform: translateX(-50%);
    width: 100%; max-width: var(--lebar);
    z-index: 30; pointer-events: none;
}
.nav-pil {
    pointer-events: auto;
    background: var(--kaca-nav);
    -webkit-backdrop-filter: var(--kaca-buram);
    backdrop-filter: var(--kaca-buram);
    border-top: 1px solid var(--kaca-tepi);
    border-radius: var(--s-r-xl) var(--s-r-xl) 0 0;
    box-shadow: 0 -12px 36px -20px rgba(10, 39, 166, .5), var(--kaca-kilau);
    padding: var(--s2) var(--s3) calc(var(--s2) + env(safe-area-inset-bottom));
    display: grid; grid-template-columns: repeat(2, 1fr) 84px repeat(2, 1fr);
    align-items: end;
}

/* ── FAB An Nur Agent ───────────────────────────────────────────────────── */
.fab-slot { position: relative; }
.fab {
    position: absolute; left: 50%; bottom: 6px;
    transform: translateX(-50%);
    width: 72px; height: 72px;
    display: grid; place-items: center;
    text-decoration: none;
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
/* Cincin putih memotong bilah nav, sehingga lingkarannya tampak melayang di
   atasnya alih-alih ditempel. */
.fab .cincin {
    position: absolute; inset: -5px -7px -6px -4px;
    width: calc(100% + 11px); height: calc(100% + 11px);
}
.fab .bulat {
    position: relative;
    width: 72px; height: 72px; border-radius: 50%;
    background: linear-gradient(145deg, var(--biru-muda) -20%, var(--biru-madya) 45%, var(--biru-tua) 100%);
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px;
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .35), 0 10px 24px -10px rgba(1, 41, 171, .95);
    transition: transform .15s var(--ease), box-shadow .2s var(--ease);
}
.fab .bulat :deep(.ikon) { width: calc(var(--ikon) + 8px); height: calc(var(--ikon) + 8px); }
.fab .bulat > span { font-size: 8px; font-weight: 500; line-height: 1; letter-spacing: .01em; }
.fab .bulat > span b { font-weight: 800; }
.fab:active .bulat { transform: scale(.94); }

/* ── Aura hologram ─────────────────────────────────────────────────────────
   Cincin pelangi berputar pelan di BELAKANG bulatan. Blur-nya besar supaya
   ia terbaca sebagai cahaya yang memancar, bukan cakram berwarna yang
   ditempel — tanpa blur, conic-gradient hanya tampak seperti roda warna.

   9 detik per putaran: pada kecepatan itu mata menangkap bahwa tombolnya
   hidup tanpa pernah menangkap bahwa ada yang berputar. */
.fab .aura {
    position: absolute; width: 86px; height: 86px; border-radius: 50%;
    background: conic-gradient(from 0deg,
        rgba(127, 227, 192, .85), rgba(76, 125, 240, .85),
        rgba(214, 176, 101, .75), rgba(168, 220, 255, .85),
        rgba(127, 227, 192, .85));
    filter: blur(11px); opacity: .5;
    animation: fab-aura 9s linear infinite;
    pointer-events: none;
}
@keyframes fab-aura { to { transform: rotate(1turn); } }

/* Denyut hanya hidup saat tombolnya ditekan: cincin yang memuai sekali lalu
   habis. Ia dirender permanen tapi transparan — menambahkannya baru saat
   diklik berarti satu penataan ulang tepat di bingkai pertama animasi. */
.fab .denyut {
    position: absolute; width: 72px; height: 72px; border-radius: 50%;
    border: 2px solid rgba(168, 220, 255, .9);
    opacity: 0; pointer-events: none;
}

/* ── Saat dibuka ───────────────────────────────────────────────────────── */
.fab--buka .bulat { animation: fab-bangun .38s var(--ease); }
@keyframes fab-bangun {
    0%   { transform: scale(.9); }
    45%  { transform: scale(1.12); }
    100% { transform: scale(1); }
}
.fab--buka .denyut { animation: fab-denyut .38s ease-out; }
@keyframes fab-denyut {
    0%   { transform: scale(1);   opacity: .95; }
    100% { transform: scale(2.1); opacity: 0; }
}
.fab--buka .aura { animation-duration: 1.1s; opacity: .95; }

@media (prefers-reduced-motion: reduce) {
    .fab .aura { animation: none; }
    .fab--buka .bulat, .fab--buka .denyut { animation: none; }
}
/* Halaman Agent sedang terbuka: cincinnya menyala, bukan sekadar berubah
   warna teks seperti item nav biasa. */
.fab[aria-current="page"] .bulat {
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .45),
                0 0 0 3px var(--lapis-isi),
                0 10px 28px -8px rgba(1, 41, 171, 1);
}
.nav-item {
    display: flex; flex-direction: column; align-items: center; gap: var(--s1);
    min-height: 48px; justify-content: center; padding: var(--s1) 0;
    color: var(--s-text-muted); text-decoration: none;
    border-radius: var(--s-r);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.nav-ikon {
    display: grid; place-items: center;
    width: 40px; height: 26px; border-radius: 999px;
    transition: background .2s var(--ease);
}
.nav-item :deep(.ikon) { width: calc(var(--ikon) + 2px); height: calc(var(--ikon) + 2px); }
.nav-item span:last-child { font-size: var(--f-label); font-weight: 600; line-height: 1; letter-spacing: -.01em; }
.nav-item[aria-current="page"] { color: var(--s-primary); font-weight: 700; }
.nav-item[aria-current="page"] .nav-ikon {
    background: var(--lapis-isi);
    box-shadow: inset 0 0 0 1px var(--lapis-tepi);
}
.nav-item:active { transform: scale(.94); }

/* ── Sidebar ────────────────────────────────────────────────────────────── */
.laci-bungkus { position: fixed; inset: 0; z-index: 80; }
.tirai {
    position: absolute; inset: 0;
    background: var(--tirai);
    -webkit-backdrop-filter: blur(3px);
    backdrop-filter: blur(3px);
}
/* Laci tidak lagi menempel rata ke tepi layar: sudut kanannya dibulatkan
   sehingga ia terbaca sebagai LEMBAR yang menutupi halaman, bukan dinding
   yang memotongnya. Bayangannya menggantikan border-right — garis 1px di
   tepi lembar melengkung hanya terlihat seperti kesalahan gambar. */
.laci {
    position: absolute; top: 0; bottom: 0; left: 0;
    width: min(312px, 86vw);
    display: flex; flex-direction: column;
    overflow: hidden;
    border-radius: 0 var(--s-r-xl) var(--s-r-xl) 0;
    background: var(--laci-latar);
    box-shadow: 22px 0 60px -30px rgba(6, 10, 30, .75);
    overscroll-behavior: contain;
}

/* ── Hero identitas ─────────────────────────────────────────────────────── */
.laci-hero {
    position: relative; overflow: hidden; flex: 0 0 auto;
    padding: calc(var(--s5) + env(safe-area-inset-top)) var(--s4) var(--s5);
    /* Gradien yang SAMA dengan bilah kepala halaman (--bilah-gradien), bukan
       gradien baru: laci yang terbuka harus terasa keluar dari kepala itu. */
    background: var(--bilah-gradien);
    color: #fff;
    border-radius: 0 0 var(--s-r-xl) 0;
}
/* Kilap diagonal — bahan kaca yang sama dengan panel beranda. */
.hero-kilap {
    position: absolute; inset: 0; pointer-events: none;
    background: linear-gradient(118deg, transparent 30%, rgba(255, 255, 255, .16) 47%, transparent 64%);
}
.hero-foto {
    position: relative;
    display: block; width: 52px; height: 52px;
    border-radius: 16px; object-fit: cover;
    /* Cincin putih tipis: foto santri sering berlatar terang, dan tanpa
       cincin tepinya lebur ke dalam gradien birunya. */
    box-shadow: 0 0 0 2px rgba(255, 255, 255, .34), 0 8px 20px -8px rgba(2, 10, 40, .6);
}
.hero-foto--huruf {
    display: grid; place-items: center;
    background: rgba(255, 255, 255, .18);
    color: #fff; font-weight: 800; font-size: var(--f-judul);
}
.hero-nama {
    position: relative; display: block; margin-top: var(--s3);
    font-size: 15.5px; font-weight: 800; line-height: 1.3; letter-spacing: -.015em;
    /* Nama santri pesantren sering tiga sampai empat kata; dua baris penuh
       lebih baik daripada ellipsis yang memotong nama orang. */
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.hero-pil-baris { position: relative; display: flex; flex-wrap: wrap; gap: 5px; margin-top: var(--s2); }
.hero-pil {
    padding: 3px 9px; border-radius: 999px;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .26);
    font-size: var(--f-label); font-weight: 700; line-height: 1.35;
}
.hero-pil--nomor { font-variant-numeric: tabular-nums; }

/* Lingkaran 34px, kotak tombol 44px — pelebar tak terlihat yang bisa
   terpotong induknya adalah pola rapuh; di sini kotaknya yang dibesarkan. */
.laci-tutup {
    position: absolute; top: calc(var(--s4) + env(safe-area-inset-top)); right: var(--s3);
    width: 44px; height: 44px;
    display: grid; place-items: center;
    border: 0; padding: 0; background: transparent;
    color: #fff; cursor: pointer;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.laci-tutup::before {
    content: "";
    position: absolute; left: 50%; top: 50%;
    width: 34px; height: 34px; margin: -17px 0 0 -17px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .3);
}
.laci-tutup:active { transform: scale(.92); }
.laci-tutup i, .laci-tutup i::before {
    content: ""; display: block; position: relative;
    width: 13px; height: 2px; border-radius: 2px; background: currentColor;
}
.laci-tutup i { transform: rotate(45deg); }
.laci-tutup i::before { transform: rotate(-90deg); }

/* ── Daftar menu ────────────────────────────────────────────────────────── */
.laci-isi { flex: 1 1 auto; overflow-y: auto; padding: var(--s4) 0 var(--s5); }
.laci-grup + .laci-grup { margin-top: var(--s5); }
/* Label grup + garis yang memudar ke tepi. */
.laci-grup > h2 {
    display: flex; align-items: center; gap: var(--s2);
    margin: 0 var(--s4) var(--s2) 18px;
}
.laci-grup > h2 span {
    flex: 0 0 auto;
    font-size: 10px; font-weight: 800; letter-spacing: .1em;
    text-transform: uppercase; color: var(--s-text-muted);
}
.laci-grup > h2 i {
    flex: 1 1 auto; height: 1px;
    background: linear-gradient(90deg, var(--s-border-kuat), transparent);
}

.laci-item {
    position: relative;
    display: grid; grid-template-columns: 30px 1fr;
    align-items: center; gap: var(--s3);
    min-height: 48px; margin: 2px var(--s2); padding: 0 var(--s2) 0 var(--s3);
    width: calc(100% - var(--s4));
    border: 0; border-radius: 14px;
    background: transparent; text-align: left; text-decoration: none;
    color: var(--s-text-muted); cursor: pointer;
    font-size: 14.5px; font-weight: 600; letter-spacing: -.01em;
    transition: background .18s var(--ease), color .18s var(--ease), box-shadow .18s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
/* Ubin ikon: kotak 30px yang kosong sampai barisnya jadi halaman aktif. */
.item-ikon {
    width: 30px; height: 30px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 10px;
    background: transparent;
    transition: background .18s var(--ease), color .18s var(--ease);
}
.item-ikon :deep(.ikon) { width: 19px; height: 19px; }

@media (hover: hover) and (pointer: fine) {
    .laci-item:hover {
        background: var(--kaca); color: var(--s-text);
        box-shadow: inset 0 0 0 1px var(--kaca-tepi), 0 2px 10px -4px rgba(16, 24, 40, .18);
    }
    .tombol-bilah:hover { background: rgba(255, 255, 255, .26); }
    .laci-tutup:hover::before { background: rgba(255, 255, 255, .26); }
}
.laci-item:active { background: var(--lapis-isi); color: var(--s-text); }

/* Halaman yang sedang dibuka: lembar kaca + ubin ikon bernada merek + batang
   aksen di tepi. Tiga penanda sekaligus, dan dua di antaranya tetap terbaca
   tanpa warna — di laci inilah orang paling sering kehilangan jejak posisi. */
.laci-item[aria-current="page"] {
    color: var(--s-primary-kuat); font-weight: 800;
    background: var(--kaca);
    -webkit-backdrop-filter: var(--kaca-buram);
    backdrop-filter: var(--kaca-buram);
    box-shadow: inset 0 0 0 1px var(--kaca-tepi), 0 6px 18px -10px rgba(10, 39, 166, .55);
}
.laci-item[aria-current="page"] .item-ikon {
    background: var(--lapis-isi);
    color: var(--s-primary);
}
.laci-item[aria-current="page"]::after {
    content: "";
    position: absolute; left: calc(var(--s2) * -1); top: 50%;
    width: 4px; height: 24px; margin-top: -12px;
    border-radius: 0 4px 4px 0; background: var(--s-primary);
}

/* Aturan destructive-nav-separation: keluar dipisah garis + ruang. */
.laci-kaki {
    flex: 0 0 auto;
    border-top: 1px solid var(--s-border);
    padding: var(--s2) 0 calc(var(--s3) + env(safe-area-inset-bottom));
    background: linear-gradient(180deg, transparent, var(--lapis-isi));
}
.laci-keluar {
    display: grid; grid-template-columns: 30px 1fr;
    align-items: center; gap: var(--s3);
    width: calc(100% - var(--s4)); min-height: 48px;
    margin: 0 var(--s2); padding: 0 var(--s2) 0 var(--s3);
    border: 0; border-radius: 14px;
    background: transparent; color: var(--s-danger);
    font-size: 14.5px; font-weight: 700; letter-spacing: -.01em;
    cursor: pointer; text-align: left;
    transition: background .18s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.laci-keluar:active { background: var(--s-danger-soft); }
@media (hover: hover) and (pointer: fine) {
    .laci-keluar:hover { background: var(--s-danger-soft); }
}
.laci-versi { margin: var(--s2) 0 0 18px; font-size: var(--f-label); color: var(--s-text-muted); }

/* ── Gerak laci ─────────────────────────────────────────────────────────── */
.laci-enter-active .laci, .laci-leave-active .laci { transition: transform .32s var(--ease); }
.laci-enter-from .laci, .laci-leave-to .laci { transform: translateX(-101%); }
.laci-enter-active .tirai, .laci-leave-active .tirai { transition: opacity .3s var(--ease); }
.laci-enter-from .tirai, .laci-leave-to .tirai { opacity: 0; }
</style>

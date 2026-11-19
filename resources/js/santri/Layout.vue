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
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'
import { auth } from './store/auth'
import Ikon from './components/Ikon.vue'
import Lonceng from './components/Lonceng.vue'
import KartuSantri from './components/KartuSantri.vue'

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

onMounted(() => {
    padaGulir()
    window.addEventListener('scroll', padaGulir, { passive: true })
})
onUnmounted(() => window.removeEventListener('scroll', padaGulir))

// Nama santri jadi anak kalimat judul: wali membuka portal ini untuk
// ANAKNYA, jadi namanya layak terlihat di tiap halaman, bukan cuma beranda.
const namaSantri = computed(() => auth.santri?.nama || '')

function buka() { laci.value = true }
function tutup() { laci.value = false }
function pergi(name) { tutup(); if (route.name !== name) router.push({ name }) }
async function keluar() { tutup(); await auth.logout(); router.replace({ name: 'login' }) }

// Kunci gulir halaman selagi laci terbuka.
watch(laci, (buka) => {
    document.body.style.overflow = buka ? 'hidden' : ''
})

function padaTombol(e) { if (e.key === 'Escape' && laci.value) tutup() }
</script>

<template>
    <div class="layar" @keydown="padaTombol">
        <!-- ══ Kepala ══ -->
        <header class="kepala"
                :class="{ 'kepala--polos': !diBeranda, 'kepala--nempel': !diBeranda && tergulir }">
            <div class="kepala-baris">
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

            <!-- Kartu identitas HARUS berada di dalam kepala biru. Halaman
                 tidak bisa mengisi slot bernama milik Layout, jadi kartunya
                 dirender di sini dan datanya datang dari store yang diisi
                 Beranda setelah /api/santri/beranda selesai. -->
            <KartuSantri v-if="diBeranda && auth.santri"
                         :santri="auth.santri" :berlaku-sampai="auth.santri?.berlaku_sampai" />
            <div v-else-if="diBeranda" class="kartu-rangka" aria-hidden="true"></div>
        </header>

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
                    <RouterLink class="fab" :to="{ name: 'agent' }" aria-label="Buka An Nur Agent"
                                :aria-current="route.name === 'agent' ? 'page' : undefined">
                        <img class="cincin" src="/aset-santri/fab-cincin.svg" alt="">
                        <span class="bulat">
                            <Ikon nama="bot" />
                            <span>An Nur <b>Agent</b></span>
                        </span>
                    </RouterLink>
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
                    <div class="laci-kepala">
                        <img v-if="auth.santri?.foto" class="laci-foto" :src="auth.santri.foto" alt="">
                        <span v-else class="laci-foto laci-foto--huruf">{{ initial(auth.santri?.nama) }}</span>
                        <div class="laci-id">
                            <b>{{ auth.santri?.nama || 'Santri' }}</b>
                            <span>{{ auth.santri?.nisn || '—' }} &middot; {{ auth.santri?.kelas || '—' }}</span>
                        </div>
                        <button class="laci-tutup" type="button" aria-label="Tutup menu" @click="tutup"><i></i></button>
                    </div>

                    <nav class="laci-isi">
                        <div v-for="g in grup" :key="g.judul" class="laci-grup">
                            <h3>{{ g.judul }}</h3>
                            <button v-for="m in g.item" :key="m.name" type="button" class="laci-item"
                                    :aria-current="route.name === m.name ? 'page' : undefined"
                                    @click="pergi(m.name)">
                                <Ikon :nama="m.ikon" />
                                <span>{{ m.label }}</span>
                            </button>
                        </div>
                    </nav>

                    <div class="laci-kaki">
                        <button class="laci-keluar" type="button" @click="keluar">
                            <Ikon nama="log-out" />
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

/* ── Kepala ─────────────────────────────────────────────────────────────── */
.kepala {
    position: relative; z-index: 2;
    padding: calc(var(--s7) + env(safe-area-inset-top)) var(--gutter) 0;
    color: #fff;
}
.kepala::before {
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
/* ── Bilah halaman-dalam ────────────────────────────────────────────────
   Bukan versi pendek dari hero beranda, melainkan bentuk tersendiri:
   bilah aplikasi yang menempel, bertepi bawah bersih, tanpa mask dan tanpa
   gradien yang luruh ke warna halaman (di tema gelap gradien itu berubah
   jadi noda hitam setinggi sepertiga bilah). */
.kepala--polos {
    position: sticky; top: 0; z-index: 40;
    padding: calc(env(safe-area-inset-top) + var(--s4)) var(--gutter) var(--s4);
    /* Dipakai lencana lonceng supaya cincinnya menyatu dengan bilah. */
    --lencana-tepi: var(--bilah-cincin);
}
.kepala--polos::before {
    left: 0; top: 0; width: 100%; height: 100%;
    /* Diagonal, bukan tegak: dua warna merek bertemu tanpa pita mendatar
       yang terlihat sebagai garis di layar panjang. */
    background: var(--bilah-gradien);
    -webkit-mask: none; mask: none;
    border-radius: 0 0 var(--s-r-lg) var(--s-r-lg);
    box-shadow: 0 10px 26px -18px rgba(0, 38, 120, .85);
    transition: border-radius .22s var(--ease), box-shadow .22s var(--ease);
}
/* Menempel: sudut diluruskan dan bayangan dipertegas. Bilah melayang
   bersudut bulat di tengah gulungan terbaca sebagai kartu yang nyangkut. */
.kepala--nempel::before {
    border-radius: 0;
    box-shadow: 0 8px 22px -12px rgba(0, 24, 80, .55);
}

.kepala-baris { display: flex; align-items: center; gap: var(--s3); margin-bottom: var(--s5); }
/* Di bilah, barisnya ADALAH seluruh isi — tidak ada kartu di bawahnya. */
.kepala--polos .kepala-baris { margin-bottom: 0; gap: var(--s2); }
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

/* Judul bilah lebih kecil dari judul hero: ia berbagi baris dengan dua
   tombol, bukan berdiri sendiri di atas kartu. Dipagari .kepala--polos
   agar menang karena kekhususan, bukan karena urutan baris. */
.kepala--polos .judul { font-size: 17px; line-height: 1.2; letter-spacing: -.01em; }
.judul {
    margin: 2px 0 0; font-size: var(--f-display); font-weight: 800;
    letter-spacing: -.025em; line-height: 1.15;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

.kartu-rangka {
    aspect-ratio: 396 / 249;
    border-radius: var(--s-r-xl);
    background: rgba(255, 255, 255, .14);
    margin-top: 58px;
}
.isi { padding: var(--s5) var(--gutter) 0; }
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
.laci {
    position: absolute; top: 0; bottom: 0; left: 0;
    width: min(304px, 84vw);
    display: flex; flex-direction: column;
    background: var(--laci-latar);
    border-right: 1px solid var(--s-border);
    box-shadow: 18px 0 48px -28px rgba(6, 10, 30, .7);
    overscroll-behavior: contain;
}
.laci-kepala {
    display: flex; align-items: center; gap: var(--s3);
    padding: calc(var(--s5) + env(safe-area-inset-top)) var(--s4) var(--s4);
    border-bottom: 1px solid var(--s-border);
}
.laci-foto {
    width: 44px; height: 44px; border-radius: 14px;
    object-fit: cover; flex: 0 0 auto;
    box-shadow: 0 4px 12px -4px rgba(10, 39, 166, .45);
}
.laci-foto--huruf {
    display: grid; place-items: center;
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff; font-weight: 800; font-size: var(--f-sedang);
}
.laci-id { flex: 1 1 auto; min-width: 0; }
.laci-id b {
    display: block; font-size: 14px; font-weight: 800; line-height: 1.25;
    letter-spacing: -.01em; color: var(--s-text);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.laci-id span {
    display: block; margin-top: 2px; font-size: var(--f-kecil);
    color: var(--s-text-muted); font-variant-numeric: tabular-nums;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
/* Lingkaran 34px, kotak tombol 44px — pelebar tak terlihat yang bisa
   terpotong induknya adalah pola rapuh; di sini kotaknya yang dibesarkan. */
.laci-tutup {
    position: relative; flex: 0 0 auto;
    width: 44px; height: 44px; margin-right: -5px;
    display: grid; place-items: center;
    border: 0; padding: 0; background: transparent;
    color: var(--s-text-muted); cursor: pointer;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.laci-tutup::before {
    content: "";
    position: absolute; left: 50%; top: 50%;
    width: 34px; height: 34px; margin: -17px 0 0 -17px;
    border-radius: 50%;
    background: var(--s-surface);
    border: 1px solid var(--s-border);
    box-shadow: 0 2px 8px -3px rgba(16, 24, 40, .25);
}
.laci-tutup:active { transform: scale(.92); }
.laci-tutup i, .laci-tutup i::before {
    content: ""; display: block; position: relative;
    width: 13px; height: 2px; border-radius: 2px; background: currentColor;
}
.laci-tutup i { transform: rotate(45deg); }
.laci-tutup i::before { transform: rotate(-90deg); }

.laci-isi { flex: 1 1 auto; overflow-y: auto; padding: var(--s4) 0 var(--s6); }
.laci-grup + .laci-grup { margin-top: var(--s6); }
.laci-grup > h3 {
    margin: 0 0 var(--s2) 22px;
    font-size: 10.5px; font-weight: 700; letter-spacing: .1em;
    text-transform: uppercase; color: var(--s-text-muted); opacity: .8;
}
/* Ikon telanjang di kolom tetap 24px — semua ikon segaris persis, berapa pun
   lebar glifnya. Tanpa ubin ikon dan tanpa panah: dua hiasan itu yang membuat
   daftar sepuluh baris terasa penuh. */
.laci-item {
    position: relative; width: 100%;
    display: grid; grid-template-columns: 24px 1fr;
    align-items: center; gap: var(--s3);
    min-height: 46px; margin: 2px var(--s2); padding: 0 var(--s3);
    width: calc(100% - var(--s4));
    border: 0; border-radius: var(--s-r);
    background: transparent; text-align: left;
    color: var(--s-text-muted); cursor: pointer;
    font-size: 14.5px; font-weight: 600; letter-spacing: -.01em;
    transition: background .18s var(--ease), color .18s var(--ease),
                box-shadow .18s var(--ease), transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.laci-item :deep(.ikon) { justify-self: center; }
@media (hover: hover) and (pointer: fine) {
    .laci-item:hover {
        background: var(--s-surface); color: var(--s-text);
        box-shadow: 0 2px 10px -2px rgba(16, 24, 40, .14);
    }
    .tombol-bilah:hover { background: rgba(255, 255, 255, .26); }
    /* Terlewat saat porting: di referensi tombol tutup punya keadaan hover,
       di sini belum — satu-satunya kendali laci yang diam saat disentuh
       kursor. */
    .laci-tutup:hover { color: var(--s-text); }
    .laci-tutup:hover::before { background: var(--s-surface-2); }
}
.laci-item:active { transform: scale(.99); background: var(--s-surface); }
.laci-item[aria-current="page"] { color: var(--s-primary); font-weight: 700; }
.laci-item[aria-current="page"]::after {
    content: "";
    position: absolute; left: calc(var(--s2) * -1); top: 50%;
    width: 4px; height: 22px; margin-top: -11px;
    border-radius: 0 4px 4px 0; background: var(--s-primary);
}

/* Aturan destructive-nav-separation: keluar dipisah garis + ruang. */
.laci-kaki {
    flex: 0 0 auto;
    border-top: 1px solid var(--s-border);
    padding: var(--s2) 0 calc(var(--s3) + env(safe-area-inset-bottom));
}
.laci-keluar {
    display: grid; grid-template-columns: 24px 1fr;
    align-items: center; gap: var(--s3);
    width: calc(100% - var(--s4)); min-height: 46px;
    margin: 0 var(--s2); padding: 0 var(--s3);
    border: 0; border-radius: var(--s-r);
    background: transparent; color: #B42318;
    font-size: 14.5px; font-weight: 700; letter-spacing: -.01em;
    cursor: pointer; text-align: left;
    transition: background .18s var(--ease), transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.laci-keluar :deep(.ikon) { justify-self: center; }
.laci-keluar:active { transform: scale(.99); background: rgba(180, 35, 24, .1); }
.laci-versi { margin: var(--s2) 0 0 22px; font-size: var(--f-label); color: var(--s-text-muted); opacity: .8; }

/* ── Gerak laci ─────────────────────────────────────────────────────────── */
.laci-enter-active .laci, .laci-leave-active .laci { transition: transform .32s var(--ease); }
.laci-enter-from .laci, .laci-leave-to .laci { transform: translateX(-101%); }
.laci-enter-active .tirai, .laci-leave-active .tirai { transition: opacity .3s var(--ease); }
.laci-enter-from .tirai, .laci-leave-to .tirai { opacity: 0; }
</style>

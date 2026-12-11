<script setup>
/**
 * Akun — profil santri + setelan tampilan + keluar.
 *
 * Fotonya diperlakukan sebagai KARTU FOTO, bukan avatar bulat: rasio 97:120
 * dan sudut asimetris yang sama persis dengan pasfoto di kartu identitas,
 * lengkap dengan bingkai putih dan bayangan. Dua layar itu jadi terbaca
 * sebagai satu keluarga, dan fotonya cukup besar untuk benar-benar dilihat.
 *
 * Kartu profilnya menindih bentuk biru kepala supaya halaman ini punya titik
 * mendarat yang jelas, bukan daftar yang langsung dimulai begitu saja.
 *
 * Semua isinya data nyata dari store. Ruas yang kosong tidak dirender.
 */
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { auth } from '../store/auth'
import { desainKartu, pasangDesainKartu } from '../store/tampilan'
import Ikon from '../components/Ikon.vue'

const router = useRouter()
const KUNCI_TEMA = 'santri_tema'
const tema = ref('sistem')

const pilihanTema = [
    { nilai: 'sistem', label: 'Sistem', ikon: 'monitor' },
    { nilai: 'terang', label: 'Terang', ikon: 'sun' },
    { nilai: 'gelap', label: 'Gelap', ikon: 'moon' },
]

// Desain kartu identitas. Pilihan ini ada karena kartu lama belum dibuang:
// keputusan desain dibuat setelah melihat keduanya di ponsel sungguhan.
const pilihanDesain = [
    { nilai: 'baru', label: 'Baru', ikon: 'sparkles' },
    { nilai: 'klasik', label: 'Klasik', ikon: 'clock' },
]

function pasangTema(t) {
    tema.value = t
    try { localStorage.setItem(KUNCI_TEMA, t) } catch (_) { /* mode privat: abaikan */ }
    if (t === 'sistem') document.documentElement.removeAttribute('data-tema')
    else document.documentElement.setAttribute('data-tema', t)
}
onMounted(() => {
    let t = 'sistem'
    try { t = localStorage.getItem(KUNCI_TEMA) || 'sistem' } catch (_) { /* abaikan */ }
    pasangTema(t)
})

const s = computed(() => auth.santri || {})
const initial = computed(() =>
    (s.value.nama || '?').split(' ').slice(0, 2).map((w) => w[0]).join('').toUpperCase())

const jenjangLabel = computed(() => (s.value.jenjang === 'ma' ? 'MA / SMA' : 'SMP'))

// Hanya ruas yang benar-benar ada isinya yang masuk daftar — lebih baik
// baris itu hilang daripada menampilkan strip kosong yang terlihat rusak.
const rincian = computed(() => [
    { label: 'NISN', nilai: s.value.nisn, ikon: 'badge-check', angka: true },
    { label: 'Tempat, tanggal lahir', ikon: 'user',
      nilai: [s.value.tempat_lahir, s.value.tanggal_lahir].filter(Boolean).join(', ') },
    { label: 'Sekolah', nilai: s.value.sekolah, ikon: 'graduation-cap' },
    { label: 'Kelas', nilai: s.value.kelas, ikon: 'book-open' },
    { label: 'Program Qur\'an', nilai: s.value.program, ikon: 'book-marked' },
    { label: 'Level tahsin', nilai: s.value.tahsin_label, ikon: 'chart-column' },
].filter((r) => r.nilai))

const konfirmasi = ref(false)
async function keluar() {
    await auth.logout()
    router.replace({ name: 'login' })
}
</script>

<template>
    <div class="akun">
        <!-- ══ Kartu profil ══ -->
        <section class="s-kartu profil">
            <div class="foto-bingkai">
                <img v-if="s.foto" class="foto" :src="s.foto" :alt="`Pasfoto ${s.nama}`">
                <span v-else class="foto foto--huruf" aria-hidden="true">{{ initial }}</span>
            </div>

            <div class="profil-teks">
                <h2>{{ s.nama || 'Santri' }}</h2>
                <p v-if="s.sekolah || s.kelas" class="s-kecil">
                    {{ [s.sekolah, s.kelas && `Kelas ${s.kelas}`].filter(Boolean).join(' · ') }}
                </p>
                <div class="cip">
                    <span class="cip-butir cip-butir--jenjang">{{ jenjangLabel }}</span>
                    <span class="cip-butir cip-butir--aktif">
                        <Ikon nama="badge-check" /> Santri Aktif
                    </span>
                </div>
            </div>
        </section>

        <!-- ══ Rincian ══ -->
        <section v-if="rincian.length">
            <p class="s-label judul">Data Santri</p>
            <ul class="s-kartu daftar">
                <li v-for="r in rincian" :key="r.label">
                    <span class="daftar-ikon"><Ikon :nama="r.ikon" /></span>
                    <span class="daftar-teks">
                        <small>{{ r.label }}</small>
                        <b :class="{ 's-angka': r.angka }">{{ r.nilai }}</b>
                    </span>
                </li>
            </ul>
        </section>

        <!-- ══ Tampilan ══ -->
        <section>
            <p class="s-label judul">Tampilan</p>
            <div class="s-kartu tema" role="group" aria-label="Pilih tema">
                <button v-for="t in pilihanTema" :key="t.nilai" type="button"
                        :aria-pressed="tema === t.nilai" @click="pasangTema(t.nilai)">
                    <Ikon :nama="t.ikon" />
                    <span>{{ t.label }}</span>
                </button>
            </div>

            <p class="s-label judul desain-judul">Desain kartu</p>
            <div class="s-kartu tema" role="group" aria-label="Pilih desain kartu identitas">
                <button v-for="d in pilihanDesain" :key="d.nilai" type="button"
                        :aria-pressed="desainKartu === d.nilai" @click="pasangDesainKartu(d.nilai)">
                    <Ikon :nama="d.ikon" />
                    <span>{{ d.label }}</span>
                </button>
            </div>
            <p class="desain-ket s-mikro">Kartu identitas di beranda. Desain lama masih tersedia selama yang baru belum ditetapkan.</p>
        </section>

        <!-- ══ Keluar — dipisah ruang + warna bahaya ══ -->
        <section class="bagian-keluar">
            <button v-if="!konfirmasi" type="button" class="s-kartu keluar" @click="konfirmasi = true">
                <span class="keluar-ikon"><Ikon nama="log-out" /></span>
                <span>Keluar dari akun</span>
            </button>

            <div v-else class="s-kartu konfirmasi">
                <p class="s-body-kuat">Keluar dari akun?</p>
                <p class="s-kecil">Kamu perlu memasukkan NISN dan sandi lagi untuk masuk.</p>
                <div class="konfirmasi-tombol">
                    <button type="button" class="batal s-tap" @click="konfirmasi = false">Batal</button>
                    <button type="button" class="ya s-tap" @click="keluar">Ya, keluar</button>
                </div>
            </div>
        </section>

        <p class="versi s-mikro">Portal Santri An-Nur</p>
    </div>
</template>

<style scoped>
.akun { display: flex; flex-direction: column; gap: var(--s5); padding-bottom: var(--s6); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }
.desain-judul { margin-top: var(--s4); }
.desain-ket { margin: var(--s2) 0 0 var(--s1); color: var(--s-text-muted); }

/* ── Kartu profil ───────────────────────────────────────────────────────
   Kartu ini DULU diangkat -52px supaya menindih bentuk biru kepala, dan
   itu benar selama .kepala masih `position: relative; z-index: 2`.

   Sejak cangkangnya memakai `.bilah` yang `position: fixed; z-index: 40`
   di SEMUA halaman, angkatan itu justru menyelipkan kartu KE BAWAH bilah:
   terukur 32px teratas kartu dan 15px teratas foto tertutup pada posisi
   gulir 0.

   Menaikkan z-index kartu bukan jawabannya: kartunya memang akan terlihat
   utuh saat diam, tapi begitu halaman digulir ia melintas DI ATAS bilah
   dan menutupi judulnya. Bilah lengket harus tetap lapisan teratas, jadi
   kartunya berhenti menindih. */
.profil {
    position: relative; z-index: 3;
    display: grid; grid-template-columns: auto minmax(0, 1fr);
    gap: var(--s4); align-items: center;
    padding: var(--s4);
}

/* Bingkai putih + bayangan = kesan pasfoto yang ditempel, bukan avatar. */
.foto-bingkai {
    flex: 0 0 auto;
    padding: 3px;
    background: #fff;
    /* Sudut asimetris yang sama dengan pasfoto di kartu identitas. */
    border-radius: 8px 8px 8px 30px;
    box-shadow: 0 10px 22px -10px rgba(4, 18, 80, .55);
}
.foto {
    display: block;
    /* Menyempit hanya di layar sempit: di 375px ke atas tetap 92px penuh,
       di 320px turun ke ~83px supaya kolom nama tidak tergencet — nama
       seperti "Abdullah Nur Rochman Ramadhani" butuh lebar itu. */
    width: clamp(72px, 26vw, 92px); aspect-ratio: 97 / 120;
    object-fit: cover; object-position: center top;
    border-radius: 6px 6px 6px 27px;
    background: var(--s-surface-2);
}
.foto--huruf {
    display: grid; place-items: center;
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff; font-weight: 800; font-size: 28px; letter-spacing: .02em;
}

.profil-teks { min-width: 0; }
.profil-teks h2 {
    margin: 0;
    font-size: var(--f-judul); font-weight: 800; letter-spacing: -.02em;
    line-height: 1.25; color: var(--s-text);
}
.profil-teks p { margin: var(--s1) 0 0; color: var(--s-text-muted); }

.cip { display: flex; flex-wrap: wrap; gap: 6px; margin-top: var(--s3); }
.cip-butir {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 4px 10px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700; letter-spacing: .01em;
    white-space: nowrap;
}
.cip-butir :deep(.ikon) { width: 12px; height: 12px; stroke-width: 2.4; }
.cip-butir--jenjang {
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff;
}
/* Status aktif tidak ditandai warna saja — ada ikon centang di sampingnya
   (aturan color-not-only). */
.cip-butir--aktif { background: var(--s-ok-soft); color: var(--s-ok-ink); }

/* ── Daftar rincian ─────────────────────────────────────────────────────── */
.daftar { list-style: none; margin: 0; padding: var(--s2) 0; }
.daftar li {
    display: grid; grid-template-columns: 34px 1fr;
    align-items: center; gap: var(--s3);
    padding: var(--s3) var(--s4);
}
.daftar li + li { border-top: 1px solid var(--s-border); }
.daftar-ikon {
    width: 34px; height: 34px;
    display: grid; place-items: center; border-radius: var(--s-r);
    background: var(--lapis-isi); color: var(--s-primary);
}
.daftar-ikon :deep(.ikon) { width: 17px; height: 17px; }
.daftar-teks { min-width: 0; }
.daftar-teks small {
    display: block; font-size: var(--f-label); font-weight: 600;
    letter-spacing: .03em; color: var(--s-text-muted);
}
.daftar-teks b {
    display: block; font-size: var(--f-sedang); font-weight: 700;
    color: var(--s-text); margin-top: 2px; overflow-wrap: anywhere;
}

/* ── Tema ───────────────────────────────────────────────────────────────── */
.tema { display: grid; grid-template-columns: repeat(3, 1fr); gap: var(--s1); padding: var(--s2); }
.tema button {
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    min-height: 68px; justify-content: center;
    border: 0; border-radius: var(--s-r);
    background: transparent; color: var(--s-text-muted);
    font: inherit; font-size: var(--f-label); font-weight: 600;
    cursor: pointer;
    transition: background .18s var(--ease), color .18s var(--ease), transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.tema button :deep(.ikon) { width: 20px; height: 20px; }
.tema button:active { transform: scale(.97); }
.tema button[aria-pressed="true"] {
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff; font-weight: 700;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .28), 0 6px 16px -8px rgba(1, 41, 171, .8);
}

/* ── Keluar ─────────────────────────────────────────────────────────────── */
.bagian-keluar { margin-top: var(--s2); }
.keluar {
    display: flex; align-items: center; gap: var(--s3);
    width: 100%; min-height: 56px; padding: var(--s2) var(--s4);
    border: 1px solid var(--kaca-tepi);
    color: #B42318; font: inherit; font-size: var(--f-sedang); font-weight: 700;
    text-align: left; cursor: pointer;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.keluar:active { transform: scale(.99); }
.keluar-ikon {
    width: 34px; height: 34px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: var(--s-r);
    background: rgba(180, 35, 24, .1);
}
.keluar-ikon :deep(.ikon) { width: 17px; height: 17px; }

.konfirmasi { padding: var(--s4); }
.konfirmasi p { margin: 0; color: var(--s-text); }
.konfirmasi .s-kecil { margin-top: 2px; color: var(--s-text-muted); }
.konfirmasi-tombol { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s2); margin-top: var(--s4); }
.konfirmasi-tombol button {
    border: 0; border-radius: 999px;
    font: inherit; font-size: var(--f-kecil); font-weight: 700; cursor: pointer;
    -webkit-tap-highlight-color: transparent;
}
.batal { background: var(--s-surface-2); color: var(--s-text); border: 1px solid var(--s-border) !important; }
.ya { background: #B42318; color: #fff; }

.versi { text-align: center; color: var(--s-text-dekor); margin: 0; }

/* Layar sempit: foto mengecil supaya nama tetap punya ruang bernapas. */
@media (max-width: 360px) {
    .profil { gap: var(--s3); }
    .foto { width: 78px; }
}
</style>

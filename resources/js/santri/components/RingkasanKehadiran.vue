<script setup>
/**
 * Ringkasan kehadiran di beranda — satu panel, bukan dua kotak angka.
 *
 * Yang salah dengan versi sebelumnya: dua kartu sejajar yang masing-masing
 * hanya memuat ikon, persen besar, dan satu baris "x hadir dari y sesi".
 * Bentuk itu punya tiga masalah nyata, bukan sekadar selera:
 *
 *   1. Persennya mengambang. "92%" tanpa pembanding tidak memberi tahu wali
 *      apakah itu membaik atau memburuk — padahal /beranda SUDAH mengirim
 *      ruas `tren` enam bulan sejak awal dan tidak pernah digambar sekali pun.
 *   2. Rinciannya hilang. Telat, izin, sakit, dan alpa semuanya sudah ada di
 *      jawaban server, tapi kartunya hanya memakai `hadir`. Wali yang melihat
 *      88% tidak tahu 12% sisanya itu sakit (wajar) atau alpa (perlu
 *      ditindak) — dua hal yang jaraknya sejauh mungkin.
 *   3. Arti warnanya kosong. Kedua kartu berpenampilan sama baik angkanya 97
 *      maupun 54, jadi tidak ada satu pun isyarat kapan wali perlu bertanya.
 *
 * Susunan barunya menjawab ketiganya: cincin + persen (sekali lihat),
 * pecahan hadir/sesi (fakta), pil rincian HANYA untuk status yang berisi
 * (hening kalau tidak ada masalah), lalu satu bilah tren enam bulan di kaki
 * panel. Satu permukaan kaca untuk satu pertanyaan: "anak saya masuk tidak?"
 *
 * Warna tidak pernah jadi satu-satunya pembawa arti: setiap keadaan yang
 * perlu perhatian juga menyandang kata ("Perlu diperhatikan") dan ikon.
 */
import { computed, useId } from 'vue'
import Ikon from './Ikon.vue'

/* Satu panel bisa muncul lebih dari sekali dalam satu dokumen (halaman
   pratinjau menggambar empat keadaan sekaligus). Id gradien SVG bersifat
   global di dokumen, jadi id tetap akan membuat cincin instansi kedua
   mengacu pada gradien instansi pertama. `useId` memberi awalan unik. */
const uid = useId()

const props = defineProps({
    kbm: { type: Object, default: null },          // {hadir,telat,izin,sakit,alpha,total,persen_hadir}
    controlling: { type: Object, default: null },  // {hadir,telat,alpha,total,persen_hadir}
    tren: { type: Array, default: () => [] },      // 6 × {bulan,hadir,telat,alpha,total,persen}
    memuat: { type: Boolean, default: false },
})

/* ── Cincin ───────────────────────────────────────────────────────────────
   Jari-jari dan lingkarnya dihitung sekali di sini, bukan ditulis tangan di
   template: `stroke-dasharray` harus PERSIS sepanjang lingkaran, dan angka
   yang dibulatkan sendiri membuat ujung busurnya tidak pernah menutup di
   100%. */
const R = 26
const LINGKAR = 2 * Math.PI * R

/** Ambangnya sama dengan halaman laporan supaya satu santri tidak pernah
 *  disebut "baik" di beranda lalu "perlu tindak lanjut" satu ketukan
 *  setelahnya. */
function nadaDari(persen) {
    if (persen >= 85) return 'ok'
    if (persen >= 70) return 'warn'
    return 'danger'
}

/** Kata penilaian hanya muncul saat memang perlu perhatian. Memuji setiap
 *  bulan membuat pujiannya tak bernilai, dan ruangnya lebih berguna untuk
 *  rincian. */
const PENILAIAN = {
    warn: { teks: 'Perlu diperhatikan', ikon: 'circle-alert' },
    danger: { teks: 'Perlu tindak lanjut', ikon: 'circle-alert' },
}

/** Lima status, masing-masing dengan nada sendiri. Urutannya disengaja:
 *  yang paling perlu ditindak (alpa) muncul paling kanan — tempat mata
 *  berhenti terakhir — bukan tenggelam di antara izin dan sakit. */
const RINCI = [
    { kode: 'telat', label: 'telat', nada: 'warn' },
    { kode: 'izin', label: 'izin', nada: 'info' },
    { kode: 'sakit', label: 'sakit', nada: 'info' },
    { kode: 'alpha', label: 'tanpa keterangan', nada: 'danger' },
]

function susun(label, ikon, rute, rekap) {
    const total = Number(rekap?.total ?? 0)
    const hadir = Number(rekap?.hadir ?? 0)
    const persen = Number(rekap?.persen_hadir ?? 0)
    const nada = nadaDari(persen)

    return {
        label, ikon, rute, total, hadir, persen,
        nada,
        penilaian: total ? PENILAIAN[nada] : null,
        // Status bernilai nol tidak digambar. Pil "0 sakit" bukan informasi,
        // hanya kebisingan yang menumpulkan pil yang benar-benar berisi.
        rinci: RINCI
            .filter((r) => Number(rekap?.[r.kode] ?? 0) > 0)
            .map((r) => ({ ...r, nilai: Number(rekap[r.kode]) })),
        // Dibacakan pembaca layar sebagai satu kalimat utuh: tiga potongan
        // terpisah ("Sekolah", "92%", "21 dari 23") tidak pernah tersusun
        // jadi kalimat di telinga penggunanya.
        aria: total
            ? `Kehadiran ${label}: ${persen} persen, hadir ${hadir} dari ${total} sesi`
            : `Kehadiran ${label}: belum ada sesi bulan ini`,
    }
}

const baris = computed(() => [
    susun('Sekolah', 'clipboard-check', 'absensi', props.kbm),
    susun('Pesantren', 'moon-star', 'controlling', props.controlling),
])

/** Panjang busur yang digambar. Nol tetap menyisakan lintasan kosong —
 *  cincin yang hilang sama sekali terbaca sebagai "gagal memuat". */
const busur = (persen) => `${(Math.min(100, Math.max(0, persen)) / 100) * LINGKAR} ${LINGKAR}`

/* ── Tren enam bulan ──────────────────────────────────────────────────────
   Ruas `tren` dihitung server setiap kali beranda dibuka dan selama ini
   dibuang mentah-mentah di sisi klien. Isinya kehadiran KBM, jadi labelnya
   WAJIB menyebut "sekolah" — menyebutnya "kehadiran" saja akan terbaca
   sebagai gabungan sekolah dan pesantren, yang bukan isinya.

   Bulan tanpa sesi (libur, tahun ajaran belum mulai) TIDAK digambar sebagai
   0%: nol persen berarti "selalu absen", sedangkan yang sebenarnya terjadi
   adalah tidak ada sesi sama sekali. Bulan itu dibiarkan kosong. */
const trenTampil = computed(() => {
    const t = Array.isArray(props.tren) ? props.tren : []
    if (!t.some((m) => Number(m?.total ?? 0) > 0)) return []
    return t.map((m, i) => ({
        bulan: m.bulan,
        total: Number(m.total ?? 0),
        persen: Number(m.persen ?? 0),
        ada: Number(m.total ?? 0) > 0,
        kini: i === t.length - 1,
    }))
})

/** Satu kalimat untuk pembaca layar: bilah-bilahnya sendiri tidak bisa
 *  dibacakan, dan tabel enam baris untuk enam angka terlalu mahal. */
const trenAria = computed(() => {
    const isi = trenTampil.value.filter((m) => m.ada)
    if (!isi.length) return ''
    return 'Tren kehadiran sekolah enam bulan: '
        + isi.map((m) => `${m.bulan} ${m.persen} persen`).join(', ')
})
</script>

<template>
    <!-- Satu panel untuk dua baris: keduanya menjawab pertanyaan yang sama,
         jadi tidak ada alasan memberi masing-masing kotak, bayangan, dan
         tepi kacanya sendiri. Lebih sedikit kotak = lebih sedikit yang harus
         dipilah mata sebelum sampai ke angkanya. -->
    <div class="s-kartu panel">
        <span class="panel-kilap" aria-hidden="true"></span>

        <!-- Kerangka menahan tinggi akhir panel sejak awal supaya isi beranda
             di bawahnya tidak melompat saat data tiba. -->
        <template v-if="memuat">
            <div v-for="i in 2" :key="i" class="baris baris--rangka">
                <span class="rangka-cincin"></span>
                <span class="rangka-teks">
                    <i class="rangka-garis rangka-garis--judul"></i>
                    <i class="rangka-garis rangka-garis--ket"></i>
                </span>
            </div>
            <!-- Kaki tren ikut dikerangkai: tanpa ini panel bertambah ±90px
                 saat data tiba dan seluruh isi beranda di bawahnya melompat —
                 justru hal yang ingin dicegah oleh kerangka. -->
            <div class="tren baris--rangka">
                <i class="rangka-garis rangka-garis--kepala"></i>
                <div class="tren-bilah">
                    <span v-for="i in 6" :key="i" class="tren-sel">
                        <span class="tren-nilai"></span>
                        <span class="tren-lintasan"></span>
                        <i class="rangka-garis rangka-garis--bulan"></i>
                    </span>
                </div>
            </div>
        </template>

        <template v-else>
            <RouterLink v-for="b in baris" :key="b.label" class="baris" :to="{ name: b.rute }"
                        :aria-label="b.aria">
                <!-- Cincin: bentuk yang membuat 92% dan 54% terlihat berbeda
                     dari jarak satu meter, sebelum angkanya terbaca. -->
                <span class="cincin" :class="`nada--${b.nada}`" aria-hidden="true">
                    <svg viewBox="0 0 64 64">
                        <defs>
                            <!-- Gradien merek hanya untuk keadaan baik: kilau biru→cyan
                                 identitas An-Nur jadi IMBALAN, sementara keadaan yang
                                 perlu perhatian tampil rata dan tegas. Bedanya terasa
                                 sebelum angkanya terbaca. -->
                            <linearGradient :id="`${uid}-${b.rute}`" x1="0" y1="0" x2="1" y2="1">
                                <stop class="stop-a" offset="0%" />
                                <stop class="stop-b" offset="100%" />
                            </linearGradient>
                        </defs>
                        <circle class="cincin-lintasan" cx="32" cy="32" :r="R" />
                        <circle v-if="b.total" class="cincin-busur" cx="32" cy="32" :r="R"
                                :stroke="`url(#${uid}-${b.rute})`"
                                :stroke-dasharray="busur(b.persen)" />
                    </svg>
                    <b v-if="b.total" class="cincin-angka s-angka">{{ b.persen }}<small>%</small></b>
                    <b v-else class="cincin-angka cincin-angka--kosong">–</b>
                </span>

                <span class="isi">
                    <span class="isi-kepala">
                        <Ikon :nama="b.ikon" class="isi-ikon" />
                        <b class="isi-nama">{{ b.label }}</b>
                        <span v-if="b.penilaian" class="nilai" :class="`nada--${b.nada}`">
                            <Ikon :nama="b.penilaian.ikon" />{{ b.penilaian.teks }}
                        </span>
                    </span>

                    <span v-if="b.total" class="isi-fakta">
                        <b class="s-angka">{{ b.hadir }}</b> hadir dari
                        <b class="s-angka">{{ b.total }}</b> sesi
                    </span>
                    <span v-else class="isi-fakta isi-fakta--kosong">Belum ada sesi bulan ini</span>

                    <!-- Pil rincian: yang menjelaskan sisa persennya. Hening
                         ketika tidak ada satu pun status selain hadir. -->
                    <span v-if="b.rinci.length" class="pil-baris">
                        <span v-for="r in b.rinci" :key="r.kode" class="pil" :class="`nada--${r.nada}`">
                            <b class="s-angka">{{ r.nilai }}</b> {{ r.label }}
                        </span>
                    </span>
                </span>

                <Ikon nama="chevron-right" class="panah" />
            </RouterLink>

            <!-- Kaki panel: tren. Angka bulan ini saja tidak bisa menjawab
                 "membaik atau memburuk?" — pertanyaan yang justru paling
                 sering ditanya wali setelah melihat persennya. -->
            <div v-if="trenTampil.length" class="tren">
                <p class="tren-kepala">
                    <Ikon nama="chart-column" />
                    <span class="s-label">Tren 6 bulan · sekolah</span>
                </p>
                <div class="tren-bilah" role="img" :aria-label="trenAria">
                    <span v-for="(m, i) in trenTampil" :key="i" class="tren-sel"
                          :class="{ 'tren-sel--kini': m.kini }">
                        <!-- Angka hanya di bulan berjalan. Enam label persen
                             bertumpuk membuat bilahnya sibuk, padahal yang
                             dicari dari tren adalah BENTUKNYA. -->
                        <span class="tren-nilai s-angka">{{ m.kini && m.ada ? m.persen + '%' : '' }}</span>
                        <span class="tren-lintasan">
                            <span v-if="m.ada" class="tren-isi" :class="`nada--${nadaDari(m.persen)}`"
                                  :style="{ height: Math.max(6, m.persen) + '%' }"></span>
                            <span v-else class="tren-nihil" aria-hidden="true"></span>
                        </span>
                        <span class="tren-bulan">{{ m.bulan }}</span>
                    </span>
                </div>
            </div>
        </template>
    </div>
</template>

<style scoped>
/* ── Panel ──────────────────────────────────────────────────────────────── */
.panel { position: relative; overflow: hidden; border-radius: var(--s-r-xl); }
/* Kilap diagonal tipis — bahan kaca yang sama dengan banner laporan, tapi
   seperempat kekuatannya: di sini ia latar angka, bukan hiasan utama. */
.panel-kilap {
    position: absolute; inset: 0; pointer-events: none;
    background: linear-gradient(118deg, transparent 34%, rgba(255, 255, 255, .5) 50%, transparent 66%);
    opacity: .5;
}
@media (prefers-color-scheme: dark) {
    :root:not([data-tema="terang"]) .panel-kilap { opacity: .14; }
}
:root[data-tema="gelap"] .panel-kilap { opacity: .14; }

/* ── Satu baris = satu jenjang kehadiran ────────────────────────────────── */
.baris {
    position: relative;
    display: grid; grid-template-columns: 64px 1fr 18px;
    align-items: center; gap: var(--s4);
    /* 44px terpenuhi berlebih: barisnya sendiri ±84px, jadi tidak ada sasaran
       sentuh sempit di sini sekalipun pil rinciannya kosong. */
    min-height: 76px; padding: var(--s4);
    color: inherit; text-decoration: none;
    transition: background-color .18s var(--ease);
}
/* Garis pemisah, bukan dua kartu. Tepinya diinset supaya terbaca sebagai
   satu permukaan yang terbagi, bukan dua kotak yang ditempel. */
.baris + .baris { border-top: 1px solid var(--s-border); }
/* Keadaan tekan lewat warna latar, BUKAN transform: baris ini duduk di
   dalam panel bersama baris lain — menyusutkannya menggeser tetangganya. */
.baris:active { background: var(--lapis-isi); }
@media (hover: hover) and (pointer: fine) {
    .baris:hover { background: var(--lapis-isi); }
}
.baris:focus-visible { outline-offset: -3px; }

/* ── Cincin ─────────────────────────────────────────────────────────────── */
.cincin { position: relative; width: 64px; height: 64px; display: block; }
.cincin svg { width: 100%; height: 100%; display: block; transform: rotate(-90deg); }
.cincin circle { fill: none; stroke-width: 7; stroke-linecap: round; }
.cincin-lintasan { stroke: var(--s-border-kuat); opacity: .55; }
/* Warna cincin hanya PENEGAS: angka di tengahnya dan kata "Perlu diperhatikan"
   sudah membawa artinya tanpa warna sama sekali.
   Perhentian paling terang dijaga tetap pekat: #05B2EC di atas kaca putih
   hanya ±2,3:1, sedangkan #0F74CE (warna pita kartu, dipilih justru karena
   kontrasnya) mencapai 4,5:1. Di mode gelap kebalikannya yang benar, jadi
   perhentiannya ditukar di sana. */
.cincin .stop-a { stop-color: var(--s-primary-kuat); }
.cincin .stop-b { stop-color: #0F74CE; }
@media (prefers-color-scheme: dark) {
    :root:not([data-tema="terang"]) .cincin .stop-b { stop-color: var(--biru-muda); }
}
:root[data-tema="gelap"] .cincin .stop-b { stop-color: var(--biru-muda); }
.cincin.nada--warn .stop-a, .cincin.nada--warn .stop-b { stop-color: var(--s-warn); }
.cincin.nada--danger .stop-a, .cincin.nada--danger .stop-b { stop-color: var(--s-danger); }

/* Busurnya tersapu masuk sekali saat panel muncul: gerak yang menjelaskan
   "ini terisi sampai sini", bukan hiasan. Kedua ujung keyframe-nya angka
   tetap (2π·26 = 163,36) — bukan var() — supaya keadaan AKHIRNYA tidak
   pernah bergantung pada dukungan var() di dalam @keyframes.
   Aturan prefers-reduced-motion global di santri.css memangkas durasinya
   jadi nol, dan nilai akhirnya tetap benar. */
.cincin-busur { animation: sapu .7s var(--ease) both; }
@keyframes sapu {
    from { stroke-dashoffset: 163.36; }
    to { stroke-dashoffset: 0; }
}

.cincin-angka {
    position: absolute; inset: 0;
    display: grid; place-content: center;
    font-size: 17px; font-weight: 800; letter-spacing: -.02em;
    line-height: 1; color: var(--s-text);
}
.cincin-angka small { font-size: 10px; font-weight: 700; }
.cincin-angka--kosong { color: var(--s-text-dekor); font-size: 20px; font-weight: 700; }

/* ── Isi baris ──────────────────────────────────────────────────────────── */
.isi { min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.isi-kepala { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.isi-ikon { width: 15px; height: 15px; color: var(--s-text-muted); }
.isi-nama { font-size: var(--f-judul); font-weight: 800; letter-spacing: -.02em; color: var(--s-text); }
.isi-fakta { font-size: var(--f-kecil); color: var(--s-text-muted); }
.isi-fakta b { color: var(--s-text); font-weight: 700; }
/* Dekor (#7A8698) hanya sah untuk hiasan atau teks ≥18px — baris ini
   11,5px, jadi ia memakai muted (7,6:1). */
.isi-fakta--kosong { color: var(--s-text-muted); }

.nilai {
    display: inline-flex; align-items: center; gap: 3px;
    padding: 2px 7px 2px 5px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700; line-height: 1.3;
}
.nilai :deep(.ikon) { width: 11px; height: 11px; }
.nilai.nada--warn { background: var(--s-warn-soft); color: var(--s-warn-ink); }
.nilai.nada--danger { background: var(--s-danger-soft); color: var(--s-danger-ink); }

.pil-baris { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 2px; }
.pil {
    padding: 2px 8px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 600; line-height: 1.35;
    background: var(--s-surface-2); color: var(--s-text-muted);
}
.pil b { font-weight: 800; }
.pil.nada--warn { background: var(--s-warn-soft); color: var(--s-warn-ink); }
.pil.nada--info { background: var(--s-info-soft); color: var(--s-info-ink); }
.pil.nada--danger { background: var(--s-danger-soft); color: var(--s-danger-ink); }

.panah { width: 18px; height: 18px; color: var(--s-text-dekor); }

/* ── Tren ───────────────────────────────────────────────────────────────── */
.tren {
    padding: var(--s3) var(--s4) var(--s4);
    border-top: 1px solid var(--s-border);
    background: linear-gradient(180deg, transparent, var(--lapis-isi));
}
.tren-kepala { display: flex; align-items: center; gap: 6px; margin: 0 0 var(--s2); color: var(--s-text-muted); }
.tren-kepala :deep(.ikon) { width: 13px; height: 13px; }
.tren-bilah { display: flex; align-items: flex-end; gap: var(--s2); }
.tren-sel { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; align-items: center; gap: 3px; }
.tren-nilai {
    font-size: var(--f-label); font-weight: 700; line-height: 1;
    color: var(--s-text); min-height: 11px;
}
.tren-lintasan {
    position: relative; width: 100%; max-width: 26px; height: 38px;
    display: flex; align-items: flex-end;
    border-radius: 7px; overflow: hidden;
    background: var(--s-surface-2);
}
/* Bulan lampau memakai satu nada merek yang tenang; hanya bulan berjalan
   yang diberi warna keadaan. Enam bilah dalam tiga warna terbaca sebagai
   kerumunan, bukan sebagai arah. */
.tren-isi {
    width: 100%; border-radius: 7px;
    background: var(--lapis-pendar);
    transition: height .5s var(--ease);
}
.tren-sel--kini .tren-isi { background: var(--s-primary); }
.tren-sel--kini .tren-isi.nada--warn { background: var(--s-warn); }
.tren-sel--kini .tren-isi.nada--danger { background: var(--s-danger); }
/* Bulan tanpa sesi: satu garis datar, bukan bilah nol. Nol persen berarti
   "tidak pernah hadir"; yang terjadi di sini adalah "tidak ada sesi". */
.tren-nihil {
    width: 100%; height: 2px; margin: 0 auto;
    background: var(--s-border-kuat); border-radius: 2px;
}
.tren-bulan { font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.2; }
/* Bulan berjalan dipertegas supaya pembacanya tahu ujung mana yang "kini" —
   tanpa itu bilah enam kolom bisa terbaca dari arah mana saja. */
.tren-sel--kini .tren-bulan { color: var(--s-text); font-weight: 800; }
.tren-sel--kini .tren-lintasan { box-shadow: 0 0 0 2px var(--lapis-tepi); }

/* ── Kerangka ───────────────────────────────────────────────────────────── */
.baris--rangka { opacity: .6; animation: denyut 1.4s ease-in-out infinite; }
@keyframes denyut { 50% { opacity: .3; } }
.rangka-cincin {
    width: 64px; height: 64px; border-radius: 50%;
    border: 7px solid var(--s-surface-2);
}
.rangka-teks { display: flex; flex-direction: column; gap: 7px; }
.rangka-garis { display: block; height: 11px; border-radius: 999px; background: var(--s-surface-2); }
.rangka-garis--judul { width: 42%; height: 14px; }
.rangka-garis--ket { width: 68%; }
.rangka-garis--kepala { width: 44%; margin-bottom: var(--s2); height: 10px; }
.rangka-garis--bulan { width: 22px; height: 9px; }

@media (max-width: 360px) {
    .baris { grid-template-columns: 56px 1fr 16px; gap: var(--s3); }
    .cincin { width: 56px; height: 56px; }
    .rangka-cincin { width: 56px; height: 56px; }
    .cincin-angka { font-size: 15px; }
    .tren-lintasan { height: 32px; }
}
</style>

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
 * Anatomi panel/baris/pil-nya datang dari kelas `.s-*` di resources/css/
 * santri.css — dipakai bersama seksi beranda yang lain supaya semuanya
 * terbaca sebagai satu sistem, bukan enam kartu yang masing-masing
 * menemukan paddingnya sendiri.
 *
 * Warna tidak pernah jadi satu-satunya pembawa arti: setiap keadaan yang
 * perlu perhatian juga menyandang kata ("Perlu diperhatikan") dan ikon.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'
import Cincin from './Cincin.vue'

const props = defineProps({
    kbm: { type: Object, default: null },          // {hadir,telat,izin,sakit,alpha,total,persen_hadir}
    controlling: { type: Object, default: null },  // {hadir,telat,alpha,total,persen_hadir}
    tren: { type: Array, default: () => [] },      // 6 × {bulan,hadir,telat,alpha,total,persen}
    memuat: { type: Boolean, default: false },
})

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
    <div class="s-panel">
        <span class="s-panel-kilap" aria-hidden="true"></span>

        <!-- Kerangka menahan tinggi akhir panel sejak awal supaya isi beranda
             di bawahnya tidak melompat saat data tiba. -->
        <template v-if="memuat">
            <div v-for="i in 2" :key="i" class="s-baris rangka">
                <span class="rangka-cincin"></span>
                <span class="s-baris-isi">
                    <i class="rangka-garis rangka-garis--judul"></i>
                    <i class="rangka-garis rangka-garis--ket"></i>
                </span>
            </div>
            <!-- Kaki tren ikut dikerangkai: tanpa ini panel bertambah ±90px
                 saat data tiba dan seluruh isi beranda di bawahnya melompat —
                 justru hal yang ingin dicegah oleh kerangka. -->
            <div class="s-kaki s-kaki--tegak rangka">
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
            <RouterLink v-for="b in baris" :key="b.label" class="s-baris" :to="{ name: b.rute }"
                        :aria-label="b.aria">
                <!-- Cincin: bentuk yang membuat 92% dan 54% terlihat berbeda
                     dari jarak satu meter, sebelum angkanya terbaca. -->
                <Cincin :persen="b.persen" :nada="b.nada" :kosong="!b.total" aria-hidden="true">
                    <template v-if="b.total">{{ b.persen }}<small>%</small></template>
                    <span v-else class="cincin-kosong">–</span>
                </Cincin>

                <span class="s-baris-isi">
                    <span class="s-baris-kepala">
                        <Ikon :nama="b.ikon" class="baris-ikon" />
                        <b class="s-baris-nama">{{ b.label }}</b>
                        <span v-if="b.penilaian" class="s-pil s-pil--kuat" :class="`nada--${b.nada}`">
                            <Ikon :nama="b.penilaian.ikon" />{{ b.penilaian.teks }}
                        </span>
                    </span>

                    <span v-if="b.total" class="s-baris-fakta">
                        <b class="s-angka">{{ b.hadir }}</b> hadir dari
                        <b class="s-angka">{{ b.total }}</b> sesi
                    </span>
                    <span v-else class="s-baris-fakta fakta-kosong">Belum ada sesi bulan ini</span>

                    <!-- Pil rincian: yang menjelaskan sisa persennya. Hening
                         ketika tidak ada satu pun status selain hadir. -->
                    <span v-if="b.rinci.length" class="s-pil-baris">
                        <span v-for="r in b.rinci" :key="r.kode" class="s-pil" :class="`nada--${r.nada}`">
                            <b class="s-angka">{{ r.nilai }}</b> {{ r.label }}
                        </span>
                    </span>
                </span>

                <Ikon nama="chevron-right" class="s-baris-panah" />
            </RouterLink>

            <!-- Kaki panel: tren. Angka bulan ini saja tidak bisa menjawab
                 "membaik atau memburuk?" — pertanyaan yang justru paling
                 sering ditanya wali setelah melihat persennya. -->
            <div v-if="trenTampil.length" class="s-kaki s-kaki--tegak">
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
.baris-ikon { width: 15px; height: 15px; color: var(--s-text-muted); }
/* Cincin digambar komponen Cincin.vue; di sini hanya keadaan kosongnya. */
.cincin-kosong { color: var(--s-text-muted); font-size: 20px; font-weight: 700; }
/* Dekor (#7A8698) hanya sah untuk hiasan atau teks ≥18px — baris ini
   11,5px, jadi ia tetap memakai muted (7,6:1). */
.fakta-kosong { color: var(--s-text-muted); }

/* ── Tren ───────────────────────────────────────────────────────────────── */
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
.rangka { opacity: .6; animation: denyut 1.4s ease-in-out infinite; }
@keyframes denyut { 50% { opacity: .3; } }
.rangka-cincin {
    width: 64px; height: 64px; border-radius: 50%;
    border: 7px solid var(--s-surface-2);
}
.rangka-garis { display: block; height: 11px; border-radius: 999px; background: var(--s-surface-2); }
.rangka-garis--judul { width: 42%; height: 14px; }
.rangka-garis--ket { width: 68%; }
.rangka-garis--kepala { width: 44%; margin-bottom: var(--s2); height: 10px; }
.rangka-garis--bulan { width: 22px; height: 9px; }

@media (max-width: 360px) {
    .tren-lintasan { height: 32px; }
}
</style>

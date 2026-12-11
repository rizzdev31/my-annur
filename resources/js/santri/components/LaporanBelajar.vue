<script setup>
/**
 * Laporan pembelajaran — dipakai dua halaman: sekolah dan pesantren.
 *
 * Susunannya dibalik dari versi sebelumnya. Dulu halaman ini dibuka dengan
 * satu angka sebulan penuh ("86%") lalu kartu per mata pelajaran. Angka
 * sebulan itu benar, tapi ia MERATAKAN: hari yang hancur tenggelam di
 * antara hari-hari yang baik, dan wali tidak punya apa pun yang bisa
 * ditindaklanjuti malam itu juga.
 *
 * Sekarang urutannya mengikuti urutan pertanyaan yang sebenarnya:
 *   1. Hari ini (atau hari yang dipilih) anak saya ngapain saja, hasilnya
 *      bagaimana?            -> rel tanggal + linimasa harian
 *   2. Sebulan ini bagaimana secara keseluruhan?
 *                            -> rekap, dilipat, dibuka kalau dicari
 *   3. Pelajaran mana yang bermasalah?
 *                            -> kartu per mata pelajaran di dalam rekap
 *
 * Rekap bulanan TIDAK dihapus — cuma turun satu tingkat. Dua halaman tetap
 * memakai satu komponen karena bentuk laporannya memang sama; hanya
 * sumbunya berbeda (mata pelajaran vs kegiatan).
 */
import { ref, computed, watch, nextTick, onMounted } from 'vue'
import api from '../api'
import Ikon from './Ikon.vue'
import StripTanggal from './StripTanggal.vue'
import HariPembelajaran from './HariPembelajaran.vue'
import { STATUS, statusLabel, statusNada } from '../status'

const props = defineProps({
    endpoint: { type: String, required: true },   // '/absensi' | '/controlling'
    sumbu: { type: String, required: true },      // 'mapel'    | 'kegiatan'
    kunci: { type: String, required: true },      // 'per_mapel'| 'per_kegiatan'
    judul: { type: String, required: true },
    ikon: { type: String, default: 'clipboard-check' },
    labelSumbu: { type: String, required: true }, // 'Mata Pelajaran' | 'Kegiatan'
    materi: { type: Boolean, default: false },    // sekolah punya materi, pesantren tidak
    pengantar: { type: String, default: '' },
})

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)
const terbuka = ref(new Set())
const rekapBuka = ref(false)

/* Tanggal dirakit sendiri, bukan toISOString(): yang terakhir mengubah ke
   UTC dan memundurkan tanggal sebelum pukul 07.00 WIB. */
const keIso = (x) =>
    `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`
const hariIni = keIso(new Date())
const bulanIni = hariIni.slice(0, 7)

const bulan = ref(bulanIni)
const tanggal = ref('')

async function muat() {
    memuat.value = true; galat.value = false
    try {
        d.value = (await api.get(props.endpoint, { params: { bulan: bulan.value } })).data.data
        tanggal.value = hariAwal()
    } catch (_) { galat.value = true } finally { memuat.value = false }
}
onMounted(muat)
watch(bulan, muat)

/**
 * Hari mana yang dibuka lebih dulu.
 *
 * Hari ini kalau memang ada sesinya; kalau belum ada (pagi hari, atau
 * sedang libur), hari TERAKHIR yang punya catatan. Membuka halaman pada
 * hari kosong secara teknis jujur, tapi menyambut wali dengan layar
 * kosong padahal laporannya ada — tinggal satu hari di belakang.
 */
function hariAwal() {
    const hari = d.value?.per_hari || []
    if (!hari.length) return bulan.value === bulanIni ? hariIni : `${bulan.value}-01`
    if (hari.some((h) => h.iso === hariIni)) return hariIni
    return hari[hari.length - 1].iso
}

const panelHari = ref(null)

/**
 * Lompat ke satu hari dari dalam rekap bulanan.
 *
 * Mengganti tanggalnya saja tidak cukup: panel harian ada di ATAS rekap,
 * jadi tanpa digulirkan, mengetuk tanggal tidak mengubah apa pun yang
 * terlihat — pengguna menyimpulkan tombolnya rusak dan mengetuknya lagi.
 */
function bukaHari(iso) {
    tanggal.value = iso
    rekapBuka.value = false
    nextTick(() => {
        const kurangiGerak = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false
        panelHari.value?.scrollIntoView({ block: 'start', behavior: kurangiGerak ? 'auto' : 'smooth' })
    })
}

const perHari = computed(() => d.value?.per_hari || [])
const hariTerpilih = computed(() => perHari.value.find((h) => h.iso === tanggal.value) || null)

/* ── Bulan ──────────────────────────────────────────────────────────── */
const bisaMaju = computed(() => bulan.value < bulanIni)
function geserBulan(arah) {
    const [y, b] = bulan.value.split('-').map(Number)
    const t = new Date(y, b - 1 + arah, 1)
    const baru = `${t.getFullYear()}-${String(t.getMonth() + 1).padStart(2, '0')}`
    if (baru > bulanIni) return
    bulan.value = baru
}

/* ── Rekap bulanan (tetap ada, satu tingkat di bawah) ───────────────── */
function alih(nama) {
    const s = new Set(terbuka.value)
    s.has(nama) ? s.delete(nama) : s.add(nama)
    terbuka.value = s
}

const ringkasan = computed(() => {
    const r = d.value?.rekap || {}
    return Object.keys(STATUS).filter((k) => k in r)
        .map((k) => ({ kode: k, ...STATUS[k], nilai: r[k] ?? 0 }))
})

const total = computed(() => d.value?.rekap?.total ?? 0)
const ikut = computed(() => (d.value?.rekap?.hadir ?? 0) + (d.value?.rekap?.telat ?? 0))
const persen = computed(() => (total.value ? Math.round((ikut.value / total.value) * 100) : 0))

/** Ambang yang sama persis dipakai di beranda — satu halaman tidak boleh
    menyebut 84% "baik" sementara halaman lain menyebutnya bermasalah. */
const nadaPersen = (p) => (p >= 85 ? 'ok' : p >= 70 ? 'warn' : 'danger')

const nilaiKehadiran = computed(() => {
    if (!total.value) return null
    if (persen.value >= 95) return { nada: 'ok', teks: 'Sangat baik' }
    if (persen.value >= 85) return { nada: 'ok', teks: 'Baik' }
    if (persen.value >= 70) return { nada: 'warn', teks: 'Perlu diperhatikan' }
    return { nada: 'danger', teks: 'Perlu tindak lanjut' }
})

/** Yang kehadirannya paling rendah naik ke atas: wali membuka rekap untuk
    mencari masalah, bukan untuk membaca abjad dari A. */
const kelompok = computed(() => {
    const k = d.value?.[props.kunci] || []
    /* Yang kehadirannya paling rendah naik ke atas — TAPI pelajaran yang
       persennya null (tak satu pun sesinya tercatat) turun ke bawah, bukan
       memimpin daftar sebagai "0%". Ia bukan yang terburuk kehadirannya;
       ia yang tidak diketahui. */
    return [...k].sort((a, b) => {
        if ((a.persen === null) !== (b.persen === null)) return a.persen === null ? 1 : -1
        if (a.persen === null) return b.tak_tercatat - a.tak_tercatat
        return a.persen - b.persen || b.total - a.total
    })
})

/**
 * Materi kosong bukan kesalahan santri — jurnalnya yang belum diisi guru.
 *
 * Dihitung di server, atas sesi yang MEMANG mencatat materi saja. Rumus
 * lamanya (total − materi_terisi, semua sesi) melaporkan 1.610 sesi untuk
 * Desember 2026, padahal 1.496 di antaranya sesi Tahfidz/Tahsin yang tidak
 * pernah mencatat materi. Yang benar-benar bolong: 114.
 */
const materiKosong = computed(() => (props.materi ? (d.value?.materi_kosong ?? 0) : 0))

/** Jadwal sebulan yang tidak menghasilkan satu baris kehadiran pun. */
const takTercatat = computed(() => d.value?.tak_tercatat ?? 0)

/** Rekap per blok hari. Disembunyikan kalau cuma satu blok (laporan pesantren). */
const perBlok = computed(() => {
    const b = d.value?.per_blok || []
    return b.length > 1 ? b : []
})

const labelBulan = computed(() => d.value?.periode || '')
</script>

<template>
    <div v-if="galat" class="s-kartu keadaan">
        <p class="s-body-kuat">Gagal memuat {{ judul.toLowerCase() }}</p>
        <button type="button" class="tombol" @click="muat">Coba lagi</button>
    </div>

    <div v-else class="halaman">
        <!-- ══ Bilah bulan + rel tanggal ══════════════════════════════════
             Pemilih bulan tetap <input type="month"> bawaan sistem supaya
             wali bisa melompat ke bulan mana pun, tapi dua tombol panah
             ditambahkan untuk hal yang 9 dari 10 kali dilakukan: mundur
             satu bulan. Panah "maju" dimatikan di bulan berjalan — laporan
             masa depan tidak ada. -->
        <section class="s-panel bilah">
            <button type="button" class="bilah-nav" aria-label="Bulan sebelumnya" @click="geserBulan(-1)">
                <Ikon nama="chevron-left" />
            </button>
            <label class="bilah-bulan">
                <span class="s-label">Periode laporan</span>
                <input v-model="bulan" type="month" :max="bulanIni"
                       :aria-label="`Pilih bulan laporan, kini ${labelBulan}`">
            </label>
            <button type="button" class="bilah-nav" :disabled="!bisaMaju"
                    aria-label="Bulan berikutnya" @click="geserBulan(1)">
                <Ikon nama="chevron-right" />
            </button>
        </section>

        <div class="rel-bungkus">
            <StripTanggal :bulan="bulan" :hari="perHari" :terpilih="tanggal" @pilih="tanggal = $event" />
        </div>

        <!-- ══ Hari terpilih: inti halaman ════════════════════════════════ -->
        <div ref="panelHari" class="panel-hari">
            <HariPembelajaran :hari="hariTerpilih" :iso="tanggal" :sumbu="sumbu"
                              :materi="materi" :memuat="memuat" />
        </div>

        <p v-if="pengantar" class="pengantar">{{ pengantar }}</p>

        <!-- ══ Rekap bulanan — dilipat, bukan dihapus ═════════════════════ -->
        <section class="bagian">
            <button type="button" class="s-panel rekap-kepala" :aria-expanded="rekapBuka"
                    @click="rekapBuka = !rekapBuka">
                <span class="rekap-ikon"><Ikon :nama="ikon" /></span>
                <span class="rekap-teks">
                    <b>Rekap {{ labelBulan }}</b>
                    <span v-if="total">{{ ikut }} dari {{ total }} sesi diikuti</span>
                    <span v-else>Belum ada sesi tercatat</span>
                </span>
                <span v-if="total" class="rekap-persen s-angka" :class="`nada--${nadaPersen(persen)}`">
                    {{ persen }}<small>%</small>
                </span>
                <span class="rekap-panah" :class="{ buka: rekapBuka }" aria-hidden="true">
                    <Ikon nama="chevron-right" />
                </span>
            </button>

            <div v-if="rekapBuka" class="rekap-isi">
                <p v-if="nilaiKehadiran" class="rekap-nilai">
                    <span class="s-pil s-pil--kuat" :class="`nada--${nilaiKehadiran.nada}`">{{ nilaiKehadiran.teks }}</span>
                </p>

                <!-- ── Per blok hari ──
                     Satu angka untuk seluruh halaman menyembunyikan selisih
                     yang nyata: Desember 2026 sekolah 95%, Qur'an 85%,
                     pesantren 98% — gabungannya 92%, yang tidak
                     menggambarkan satu pun di antaranya. -->
                <ul v-if="perBlok.length" class="blok">
                    <li v-for="b in perBlok" :key="b.kode" class="blok-baris">
                        <span class="blok-nama">{{ b.label }}</span>
                        <span class="blok-bilah" role="img"
                              :aria-label="`${b.label}: ${b.ikut} dari ${b.total} sesi diikuti, ${b.persen} persen`">
                            <span :class="`isi--${nadaPersen(b.persen)}`"
                                  :style="{ width: Math.min(100, b.persen) + '%' }"></span>
                        </span>
                        <span class="blok-angka s-angka" :class="`nada--${nadaPersen(b.persen)}`">{{ b.persen }}%</span>
                        <span class="blok-sesi">{{ b.ikut }}/{{ b.total }}</span>
                    </li>
                </ul>

                <div v-if="total" class="status-kisi">
                    <div v-for="s in ringkasan" :key="s.kode" class="s-kartu status-sel" :class="`nada--${s.nada}`">
                        <p class="status-nilai s-angka">{{ s.nilai }}</p>
                        <p class="status-label">{{ s.label }}</p>
                    </div>
                </div>

                <h3 class="s-label judul">Per {{ labelSumbu }}</h3>

                <div v-if="memuat" class="s-kartu keadaan">
                    <span class="putar" aria-hidden="true"></span>
                    <p class="ket">Memuat laporan…</p>
                </div>

                <div v-else-if="!kelompok.length" class="s-kartu keadaan">
                    <Ikon nama="book-open" />
                    <p class="s-body-kuat">Belum ada laporan {{ labelBulan }}</p>
                    <p class="ket">Laporan muncul setelah guru mengisi jurnal pembelajaran.</p>
                </div>

                <div v-else class="daftar">
                    <article v-for="g in kelompok" :key="g[sumbu]" class="s-kartu mapel">
                        <!-- Seluruh kepala kartu jadi tombol: sasaran sentuhnya
                             selebar kartu, bukan ikon kecil di ujung. -->
                        <button type="button" class="mapel-kepala" :aria-expanded="terbuka.has(g[sumbu])"
                                @click="alih(g[sumbu])">
                            <span class="mapel-teks">
                                <b class="mapel-nama">{{ g[sumbu] }}</b>
                                <span v-if="g.guru" class="mapel-guru">{{ g.guru }}</span>
                            </span>
                            <!-- Persen NULL = tak satu pun sesinya tercatat.
                                 Menggambarnya 0% akan berbunyi "anaknya tidak
                                 pernah ikut", padahal yang tidak ada justru
                                 catatannya. -->
                            <span v-if="g.persen !== null" class="mapel-persen s-angka" :class="`nada--${nadaPersen(g.persen)}`">
                                {{ g.persen }}<small>%</small>
                            </span>
                            <span v-else class="mapel-persen mapel-persen--kosong">—</span>
                            <span class="mapel-panah" :class="{ buka: terbuka.has(g[sumbu]) }" aria-hidden="true">
                                <Ikon nama="chevron-right" />
                            </span>
                        </button>

                        <div v-if="g.persen !== null" class="bilah-isi" role="img"
                             :aria-label="`${g[sumbu]}: hadir ${g.hadir + g.telat} dari ${g.total} sesi`">
                            <span :class="`isi--${nadaPersen(g.persen)}`"
                                  :style="{ width: Math.min(100, g.persen) + '%' }"></span>
                        </div>

                        <p class="mapel-cuplik">
                            <span v-if="g.total">{{ g.hadir + g.telat }}/{{ g.total }} sesi</span>
                            <span v-if="g.tak_tercatat" class="s-pil pil--bayangan">
                                {{ g.tak_tercatat }} tidak tercatat
                            </span>
                            <template v-for="k in ['telat', 'izin', 'sakit', 'alpha']" :key="k">
                                <span v-if="g[k]" class="s-pil" :class="`nada--${statusNada(k)}`">
                                    {{ g[k] }} {{ statusLabel(k).toLowerCase() }}
                                </span>
                            </template>
                        </p>

                        <!-- Rincian sesi sebulan untuk pelajaran ini. Tanggalnya
                             dapat diketuk: membukanya memindahkan rel tanggal ke
                             hari itu, jadi rekap dan linimasa tidak pernah
                             bercerita tentang dua hari yang berbeda. -->
                        <ol v-if="terbuka.has(g[sumbu])" class="sesi">
                            <li v-for="(s, i) in g.sesi" :key="i" class="sesi-baris">
                                <span class="sesi-tanda" :class="`nada--${statusNada(s.status)}`" aria-hidden="true"></span>
                                <div class="sesi-isi">
                                    <p class="sesi-kepala">
                                        <button v-if="s.iso" type="button" class="sesi-tanggal"
                                                :aria-label="`Buka laporan ${s.tanggal}`"
                                                @click="bukaHari(s.iso)">
                                            {{ s.tanggal }}
                                        </button>
                                        <b v-else>{{ s.tanggal }}</b>
                                        <span class="s-pil" :class="`nada--${statusNada(s.status)}`">{{ statusLabel(s.status) }}</span>
                                        <span v-if="s.jam" class="sesi-jam">{{ s.jam }}</span>
                                        <span v-if="materi && s.jp" class="sesi-jam">{{ s.jp }} JP</span>
                                    </p>
                                    <p v-if="materi && s.materi" class="sesi-materi">{{ s.materi }}</p>
                                    <p v-else-if="materi" class="sesi-materi sesi-materi--kosong">Materi belum dicatat</p>
                                    <p v-if="s.catatan" class="sesi-catatan">
                                        <Ikon nama="file-text" /> {{ s.catatan }}
                                    </p>
                                </div>
                            </li>
                        </ol>
                    </article>
                </div>

                <p v-if="takTercatat" class="catatan-kaki">
                    {{ takTercatat }} jadwal bulan ini tidak menghasilkan catatan kehadiran.
                    Jadwal seperti itu tidak pernah dihitung sebagai ketidakhadiran.
                </p>
                <p v-if="materiKosong" class="catatan-kaki">
                    {{ materiKosong }} sesi belum ada catatan materinya dari guru.
                </p>
            </div>
        </section>
    </div>
</template>

<style scoped>
.halaman { display: flex; flex-direction: column; gap: var(--s4); padding-bottom: var(--s6); }
.judul { margin: var(--s5) 0 var(--s2) var(--s1); color: var(--s-text-muted); }
.pengantar { margin: 0 var(--s1); font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
.catatan-kaki { margin: var(--s3) var(--s1) 0; font-size: var(--f-label); color: var(--s-text-muted); }

/* ── Bilah bulan ───────────────────────────────────────────────────────── */
.bilah { display: flex; align-items: center; gap: var(--s2); padding: var(--s2) var(--s2) var(--s2) var(--s2); }
.bilah-nav {
    flex: 0 0 auto; width: 44px; height: 44px;
    display: grid; place-items: center;
    border: 0; border-radius: var(--s-r); background: none;
    color: var(--s-primary); cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.bilah-nav:active { background: var(--lapis-isi); }
.bilah-nav:disabled { color: var(--s-text-dekor); cursor: default; }
.bilah-nav:focus-visible { outline: 2px solid var(--s-primary); outline-offset: -2px; }
.bilah-nav :deep(.ikon) { width: 20px; height: 20px; }

.bilah-bulan { flex: 1 1 auto; min-width: 0; text-align: center; }
.bilah-bulan .s-label { display: block; margin: 0; color: var(--s-text-muted); }
.bilah-bulan input {
    width: 100%; min-height: 32px; padding: 0;
    border: 0; background: none; color: var(--s-text);
    font: inherit; font-size: var(--f-sedang); font-weight: 800;
    text-align: center; outline: none;
}
.bilah-bulan input:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; border-radius: var(--s-r-sm); }

.rel-bungkus { margin-top: calc(var(--s2) * -1); }
/* Panel harian jadi sasaran gulir dari rekap; diberi jarak aman dari bilah
   atas supaya judulnya tidak tertutup. Dulu var(--s6) — 24px, padahal
   bilahnya sekitar 76px, jadi judul panel memang tertutup ~50px setiap kali
   dilompati dari rekap. --bilah-h diukur Layout, jadi angkanya tidak perlu
   ditebak lagi. */
.panel-hari { scroll-margin-top: calc(var(--bilah-h) + var(--s3)); }

/* ── Kepala rekap ──────────────────────────────────────────────────────── */
.rekap-kepala {
    display: flex; align-items: center; gap: var(--s3);
    width: 100%; min-height: 64px; padding: var(--s3) var(--s4);
    border: 1px solid var(--kaca-tepi); color: inherit; font: inherit;
    text-align: left; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.rekap-kepala:active { background: var(--lapis-isi); }
.rekap-kepala:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }
.rekap-ikon {
    flex: 0 0 auto; width: 34px; height: 34px; display: grid; place-items: center;
    border-radius: 11px; background: var(--lapis-isi); color: var(--s-primary);
}
.rekap-ikon :deep(.ikon) { width: 17px; height: 17px; }
.rekap-teks { flex: 1 1 auto; min-width: 0; display: block; }
.rekap-teks b { display: block; font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
.rekap-teks span { display: block; margin-top: 1px; font-size: var(--f-label); color: var(--s-text-muted); }
.rekap-persen { flex: 0 0 auto; font-size: 19px; font-weight: 800; line-height: 1; }
.rekap-persen small { font-size: 11px; font-weight: 700; margin-left: 1px; }
.rekap-persen.nada--ok { color: var(--s-ok-ink); }
.rekap-persen.nada--warn { color: var(--s-warn-ink); }
.rekap-persen.nada--danger { color: var(--s-danger-ink); }
.rekap-panah {
    flex: 0 0 auto; display: grid; place-items: center; width: 20px; height: 20px;
    color: var(--s-text-muted); transition: transform .2s var(--ease);
}
.rekap-panah.buka { transform: rotate(90deg); }
.rekap-panah :deep(.ikon) { width: 16px; height: 16px; }

.rekap-isi { margin-top: var(--s3); }
.rekap-nilai { margin: 0 0 var(--s3); }

/* ── Rekap per blok hari ───────────────────────────────────────────────── */
.blok { list-style: none; margin: 0 0 var(--s4); padding: 0; display: flex; flex-direction: column; gap: var(--s3); }
.blok-baris {
    display: grid; grid-template-columns: minmax(74px, auto) minmax(0, 1fr) 38px 40px;
    align-items: center; gap: var(--s2);
    font-size: var(--f-label);
}
.blok-nama { font-weight: 700; color: var(--s-text); }
.blok-bilah {
    height: 6px; border-radius: 999px; background: var(--s-surface-2); overflow: hidden;
}
.blok-bilah span { display: block; height: 100%; border-radius: 999px; }
.blok-bilah .isi--ok { background: var(--s-ok); }
.blok-bilah .isi--warn { background: var(--s-warn); }
.blok-bilah .isi--danger { background: var(--s-danger); }
.blok-angka { text-align: right; font-weight: 800; }
.blok-angka.nada--ok { color: var(--s-ok-ink); }
.blok-angka.nada--warn { color: var(--s-warn-ink); }
.blok-angka.nada--danger { color: var(--s-danger-ink); }
.blok-sesi { text-align: right; color: var(--s-text-muted); }

/* ── Ringkasan status ──────────────────────────────────────────────────── */
.status-kisi { display: grid; grid-template-columns: repeat(auto-fit, minmax(62px, 1fr)); gap: var(--s2); }
.status-sel { padding: var(--s3) var(--s2); text-align: center; }
.status-nilai { margin: 0; font-size: 20px; font-weight: 800; line-height: 1.1; color: var(--s-text); }
.status-label { margin: 1px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.25; }
.status-sel.nada--ok .status-nilai { color: var(--s-ok-ink); }
.status-sel.nada--warn .status-nilai { color: var(--s-warn-ink); }
.status-sel.nada--info .status-nilai { color: var(--s-info-ink); }
.status-sel.nada--danger .status-nilai { color: var(--s-danger-ink); }

/* ── Kartu per mapel ───────────────────────────────────────────────────── */
.daftar { display: flex; flex-direction: column; gap: var(--s3); }
.mapel { padding: var(--s4); }
.mapel-kepala {
    display: flex; align-items: center; gap: var(--s3);
    width: 100%; min-height: 44px; padding: 0; margin: 0;
    background: none; border: 0; text-align: left; cursor: pointer;
    color: inherit; font: inherit;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.mapel-kepala:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 3px; border-radius: var(--s-r-sm); }
.mapel-teks { flex: 1 1 auto; min-width: 0; display: block; }
.mapel-nama { display: block; font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
.mapel-guru {
    display: block; margin-top: 1px; font-size: var(--f-label); color: var(--s-text-muted);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.mapel-persen { flex: 0 0 auto; font-size: 19px; font-weight: 800; line-height: 1; }
.mapel-persen small { font-size: 11px; font-weight: 700; margin-left: 1px; }
.mapel-persen.nada--ok { color: var(--s-ok-ink); }
.mapel-persen.nada--warn { color: var(--s-warn-ink); }
.mapel-persen.nada--danger { color: var(--s-danger-ink); }
.mapel-persen--kosong { font-size: 17px; font-weight: 800; color: var(--s-text-dekor); }
.pil--bayangan {
    background: var(--s-surface-2); color: var(--s-text-muted);
    border: 1px dashed var(--s-border-kuat);
}
.mapel-panah {
    flex: 0 0 auto; display: grid; place-items: center;
    width: 22px; height: 22px; color: var(--s-text-muted);
    transition: transform .2s var(--ease);
}
.mapel-panah.buka { transform: rotate(90deg); }
.mapel-panah :deep(.ikon) { width: 16px; height: 16px; }

.bilah-isi {
    position: relative; height: 6px; margin: var(--s3) 0 var(--s2);
    border-radius: 999px; background: var(--s-surface-2); overflow: hidden;
}
.bilah-isi span { display: block; height: 100%; border-radius: 999px; transition: width .5s var(--ease); }
.bilah-isi .isi--ok { background: var(--s-ok); }
.bilah-isi .isi--warn { background: var(--s-warn); }
.bilah-isi .isi--danger { background: var(--s-danger); }

.mapel-cuplik {
    display: flex; flex-wrap: wrap; align-items: center; gap: 5px;
    margin: 0; font-size: var(--f-label); color: var(--s-text-muted);
}

/* ── Rincian sesi di dalam rekap ───────────────────────────────────────── */
.sesi {
    list-style: none; margin: var(--s4) 0 0; padding: var(--s4) 0 0;
    border-top: 1px solid var(--s-border);
    display: flex; flex-direction: column; gap: var(--s4);
}
.sesi-baris { display: grid; grid-template-columns: 10px 1fr; gap: var(--s3); }
.sesi-tanda { width: 10px; height: 10px; margin-top: 4px; border-radius: 50%; background: var(--s-border-kuat); }
.sesi-tanda.nada--ok { background: var(--s-ok); }
.sesi-tanda.nada--warn { background: var(--s-warn); }
.sesi-tanda.nada--info { background: var(--s-info); }
.sesi-tanda.nada--danger { background: var(--s-danger); }
.sesi-isi { min-width: 0; }
.sesi-kepala {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
    margin: 0; font-size: var(--f-kecil); color: var(--s-text);
}
.sesi-tanggal {
    min-height: 28px; padding: 0 2px; margin: 0;
    border: 0; background: none; cursor: pointer;
    font: inherit; font-size: var(--f-kecil); font-weight: 700;
    color: var(--s-primary); text-decoration: underline; text-underline-offset: 3px;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.sesi-tanggal:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; border-radius: var(--s-r-sm); }
.sesi-jam { font-size: var(--f-label); color: var(--s-text-muted); }
.sesi-materi { margin: 3px 0 0; font-size: var(--f-kecil); color: var(--s-text); line-height: 1.5; }
.sesi-materi--kosong { color: var(--s-text-muted); font-style: italic; }
.sesi-catatan {
    display: flex; align-items: flex-start; gap: 5px;
    margin: 5px 0 0; padding: 6px 9px; border-radius: var(--s-r-sm);
    background: var(--s-surface-2); font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45;
}
.sesi-catatan :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; margin-top: 1px; }

/* ── Keadaan ───────────────────────────────────────────────────────────── */
.keadaan { padding: var(--s6) var(--s5); text-align: center; }
.keadaan :deep(.ikon) { width: 26px; height: 26px; color: var(--s-text-muted); margin-bottom: var(--s2); }
.keadaan p { margin: 0; }
.putar {
    display: inline-block; width: 26px; height: 26px; margin-bottom: var(--s3);
    border: 2px solid var(--lapis-tepi); border-top-color: var(--s-primary);
    border-radius: 50%; animation: putar .8s linear infinite;
}
@keyframes putar { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) {
    .putar { animation-duration: 2s; }
    .bilah-isi span, .mapel-panah, .rekap-panah { transition: none; }
}
.tombol {
    margin-top: var(--s3); min-height: 44px; padding: 0 var(--s5);
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: var(--s-primary); color: #fff; font: inherit; font-weight: 700;
}

.ket { margin: 4px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
</style>

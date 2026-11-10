<script setup>
/**
 * Laporan pembelajaran — dipakai dua halaman: sekolah dan pesantren.
 *
 * Yang berubah dari versi lama: ini BUKAN daftar absensi. Tiap baris di
 * basis data sebenarnya satu sesi pembelajaran yang punya MATERI dan
 * CATATAN guru; keduanya sudah lama tersimpan lewat jurnal mengajar tapi
 * dibuang di endpoint santri, sehingga wali cuma melihat kata "hadir".
 *
 * Susunannya mengikuti pertanyaan yang sebenarnya ditanya wali:
 *   1. Rajin masuk tidak bulan ini?  -> banner persentase + bilah
 *   2. Ada yang bolong?              -> baris peringatan + ringkasan status
 *   3. Pelajaran mana yang bermasalah? -> kartu per mata pelajaran, diurutkan
 *      dari yang kehadirannya paling rendah
 *   4. Apa saja yang dipelajari?     -> rincian sesi di dalam kartu
 *
 * Dua halaman memakai satu komponen karena bentuk laporannya memang sama;
 * hanya sumbunya berbeda (mata pelajaran vs kegiatan). Sisi server pun
 * memakai satu pengelompok yang sama.
 */
import { ref, computed, watch, onMounted } from 'vue'
import api from '../api'
import Ikon from './Ikon.vue'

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
const bulan = ref(new Date().toISOString().slice(0, 7))
const terbuka = ref(new Set())

async function muat() {
    memuat.value = true; galat.value = false
    try {
        d.value = (await api.get(props.endpoint, { params: { bulan: bulan.value } })).data.data
    } catch (_) { galat.value = true } finally { memuat.value = false }
}
onMounted(muat)
watch(bulan, muat)

/** Buka/tutup satu kartu. Set diganti baru supaya Vue melihat perubahannya. */
function alih(nama) {
    const s = new Set(terbuka.value)
    s.has(nama) ? s.delete(nama) : s.add(nama)
    terbuka.value = s
}

/**
 * Lima status dengan arti berbeda. Tiap status punya label teks DAN ikon
 * pendamping — warna saja tidak boleh jadi satu-satunya pembawa arti.
 */
const STATUS = {
    hadir: { label: 'Hadir', nada: 'ok' },
    telat: { label: 'Telat', nada: 'warn' },
    izin: { label: 'Izin', nada: 'info' },
    sakit: { label: 'Sakit', nada: 'info' },
    alpha: { label: 'Tanpa keterangan', nada: 'danger' },
}
const statusLabel = (s) => STATUS[s]?.label ?? s
const statusNada = (s) => STATUS[s]?.nada ?? 'netral'

/** Status mana yang layak ditampilkan di ringkasan: yang ada isinya saja. */
const ringkasan = computed(() => {
    const r = d.value?.rekap || {}
    return Object.keys(STATUS)
        .filter((k) => k in r)
        .map((k) => ({ kode: k, ...STATUS[k], nilai: r[k] ?? 0 }))
})

const total = computed(() => d.value?.rekap?.total ?? 0)
const ikut = computed(() => (d.value?.rekap?.hadir ?? 0) + (d.value?.rekap?.telat ?? 0))
const persen = computed(() => (total.value ? Math.round((ikut.value / total.value) * 100) : 0))

/**
 * Penilaian kehadiran dalam kata, bukan hanya warna bilah. Ambangnya
 * sengaja longgar: satu sesi bolong dari dua puluh bukan alarm.
 */
const nilaiKehadiran = computed(() => {
    if (!total.value) return null
    if (persen.value >= 95) return { nada: 'ok', teks: 'Sangat baik' }
    if (persen.value >= 85) return { nada: 'ok', teks: 'Baik' }
    if (persen.value >= 70) return { nada: 'warn', teks: 'Perlu diperhatikan' }
    return { nada: 'danger', teks: 'Perlu tindak lanjut' }
})

/**
 * Yang kehadirannya paling rendah naik ke atas. Wali membuka halaman ini
 * untuk mencari masalah, bukan untuk membaca abjad dari A.
 */
const kelompok = computed(() => {
    const k = d.value?.[props.kunci] || []
    return [...k].sort((a, b) => a.persen - b.persen || b.total - a.total)
})

const alpha = computed(() => d.value?.rekap?.alpha ?? 0)

/** Materi kosong bukan kesalahan santri — jurnalnya yang belum diisi guru. */
const materiKosong = computed(() => {
    if (!props.materi) return 0
    return kelompok.value.reduce((n, g) => n + (g.total - g.materi_terisi), 0)
})

const labelBulan = computed(() => d.value?.periode || '')
</script>

<template>
    <div v-if="galat" class="s-kartu keadaan">
        <p class="s-body-kuat">Gagal memuat {{ judul.toLowerCase() }}</p>
        <button type="button" class="tombol" @click="muat">Coba lagi</button>
    </div>

    <div v-else class="halaman">
        <!-- ══ Banner ringkasan ═══════════════════════════════════════════ -->
        <section class="banner">
            <div class="banner-kilap" aria-hidden="true"></div>

            <div class="banner-atas">
                <span class="banner-ikon"><Ikon :nama="ikon" /></span>
                <div class="banner-judul">
                    <p class="s-label">{{ judul }}</p>
                    <p class="banner-angka s-angka">
                        {{ memuat ? '–' : persen }}<small>%</small>
                    </p>
                </div>
                <span v-if="nilaiKehadiran" class="banner-nilai" :class="`nada--${nilaiKehadiran.nada}`">
                    {{ nilaiKehadiran.teks }}
                </span>
            </div>

            <!-- Angka persen sulit dibayangkan; bilahnya memberi rasa
                 "sejauh apa" dalam sekali lihat. -->
            <div class="bilah" role="img"
                 :aria-label="`Mengikuti ${ikut} dari ${total} sesi, ${persen} persen`">
                <span :style="{ width: Math.min(100, persen) + '%' }"></span>
            </div>

            <div class="banner-angka-kecil">
                <span><b class="s-angka">{{ ikut }}</b> dari {{ total }} sesi diikuti</span>
                <span v-if="kelompok.length"><b class="s-angka">{{ kelompok.length }}</b> {{ labelSumbu.toLowerCase() }}</span>
            </div>

            <p v-if="alpha" class="banner-ingat">
                <Ikon nama="info" /> {{ alpha }} sesi tanpa keterangan
            </p>

            <!-- Pemilih bulan ikut di banner: laporan selalu dibaca per
                 bulan, jadi kendalinya menempel pada angkanya. -->
            <label class="bulan">
                <span class="s-label">Periode</span>
                <input v-model="bulan" type="month" :aria-label="`Pilih bulan laporan, kini ${labelBulan}`" />
            </label>
        </section>

        <p v-if="pengantar" class="pengantar">{{ pengantar }}</p>

        <!-- ══ Ringkasan status ═══════════════════════════════════════════ -->
        <section v-if="!memuat && total" class="bagian">
            <h2 class="s-label judul">Ringkasan {{ labelBulan }}</h2>
            <div class="status-kisi">
                <div v-for="s in ringkasan" :key="s.kode" class="s-kartu status-sel" :class="`nada--${s.nada}`">
                    <p class="status-nilai s-angka">{{ s.nilai }}</p>
                    <p class="status-label">{{ s.label }}</p>
                </div>
            </div>
        </section>

        <!-- ══ Per mata pelajaran / kegiatan ══════════════════════════════ -->
        <section class="bagian">
            <h2 class="s-label judul">Per {{ labelSumbu }}</h2>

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
                        <span class="mapel-persen s-angka" :class="`nada--${g.persen >= 85 ? 'ok' : g.persen >= 70 ? 'warn' : 'danger'}`">
                            {{ g.persen }}<small>%</small>
                        </span>
                        <span class="mapel-panah" :class="{ buka: terbuka.has(g[sumbu]) }" aria-hidden="true">
                            <Ikon nama="chevron-right" />
                        </span>
                    </button>

                    <div class="bilah bilah--tipis" role="img"
                         :aria-label="`${g[sumbu]}: hadir ${g.hadir + g.telat} dari ${g.total} sesi`">
                        <span :class="`isi--${g.persen >= 85 ? 'ok' : g.persen >= 70 ? 'warn' : 'danger'}`"
                              :style="{ width: Math.min(100, g.persen) + '%' }"></span>
                    </div>

                    <p class="mapel-cuplik">
                        <span>{{ g.hadir + g.telat }}/{{ g.total }} sesi</span>
                        <template v-for="k in ['telat', 'izin', 'sakit', 'alpha']" :key="k">
                            <span v-if="g[k]" class="pil" :class="`nada--${statusNada(k)}`">
                                {{ g[k] }} {{ statusLabel(k).toLowerCase() }}
                            </span>
                        </template>
                    </p>

                    <!-- ── Rincian sesi: inti laporannya ── -->
                    <ol v-if="terbuka.has(g[sumbu])" class="sesi">
                        <li v-for="(s, i) in g.sesi" :key="i" class="sesi-baris">
                            <span class="sesi-tanda" :class="`nada--${statusNada(s.status)}`" aria-hidden="true"></span>
                            <div class="sesi-isi">
                                <p class="sesi-kepala">
                                    <b>{{ s.tanggal }}</b>
                                    <span class="pil" :class="`nada--${statusNada(s.status)}`">{{ statusLabel(s.status) }}</span>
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

            <p v-if="materiKosong" class="catatan-kaki">
                {{ materiKosong }} sesi belum ada catatan materinya dari guru.
            </p>
        </section>
    </div>
</template>

<style scoped>
.halaman { display: flex; flex-direction: column; gap: var(--s6); padding-bottom: var(--s6); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }
.pengantar { margin: calc(var(--s6) * -0.5) 0 0; font-size: var(--f-kecil); color: var(--s-text-muted); }
.catatan-kaki { margin: var(--s3) var(--s1) 0; font-size: var(--f-label); color: var(--s-text-muted); }

/* ── Banner ─────────────────────────────────────────────────────────────── */
.banner {
    position: relative; overflow: hidden;
    border-radius: var(--s-r-xl); padding: var(--s5);
    background: linear-gradient(135deg, var(--biru-tua) 0%, var(--biru-madya) 55%, var(--biru-muda) 140%);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .25), 0 18px 38px -22px rgba(4, 18, 80, .8);
}
.banner-kilap {
    position: absolute; inset: 0; pointer-events: none;
    background: linear-gradient(112deg, transparent 30%, rgba(255, 255, 255, .14) 46%, transparent 62%);
}
.banner-atas { display: flex; align-items: center; gap: var(--s3); }
.banner-ikon {
    width: 42px; height: 42px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 14px;
    background: rgba(255, 255, 255, .16);
    border: 1px solid rgba(255, 255, 255, .24);
}
.banner-judul { flex: 1 1 auto; min-width: 0; }
.banner-judul .s-label { margin: 0; opacity: .8; }
.banner-angka { margin: 0; font-size: 34px; font-weight: 800; line-height: 1.05; letter-spacing: -.02em; }
.banner-angka small { font-size: 17px; font-weight: 700; margin-left: 2px; }
.banner-nilai {
    flex: 0 0 auto; padding: 5px 10px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 800;
    background: rgba(255, 255, 255, .18); color: #fff;
    border: 1px solid rgba(255, 255, 255, .28);
}
.banner-nilai.nada--warn { background: var(--s-accent-dekor); color: #1A1304; border-color: transparent; }
.banner-nilai.nada--danger { background: #FFE0E0; color: #8A1020; border-color: transparent; }

.bilah {
    position: relative; height: 8px; margin: var(--s4) 0 var(--s3);
    border-radius: 999px; background: rgba(255, 255, 255, .22); overflow: hidden;
}
.bilah span { display: block; height: 100%; border-radius: 999px; background: #fff; transition: width .5s var(--ease); }
.bilah--tipis { height: 6px; margin: var(--s3) 0 var(--s2); background: var(--s-surface-2); }
.bilah--tipis .isi--ok { background: var(--s-ok); }
.bilah--tipis .isi--warn { background: var(--s-warn); }
.bilah--tipis .isi--danger { background: var(--s-danger); }

.banner-angka-kecil { display: flex; flex-wrap: wrap; gap: var(--s3); font-size: var(--f-kecil); opacity: .92; }
.banner-angka-kecil b { font-weight: 800; }
.banner-ingat {
    display: inline-flex; align-items: center; gap: 6px;
    margin: var(--s3) 0 0; padding: 6px 10px; border-radius: 999px;
    background: rgba(255, 255, 255, .16); font-size: var(--f-label); font-weight: 700;
}
.banner-ingat :deep(.ikon) { width: 13px; height: 13px; }

.bulan {
    display: flex; align-items: center; justify-content: space-between; gap: var(--s3);
    margin-top: var(--s4); padding-top: var(--s3);
    border-top: 1px solid rgba(255, 255, 255, .2);
}
.bulan .s-label { margin: 0; opacity: .8; }
.bulan input {
    /* 44px: ini kendali yang paling sering disentuh di halaman ini. */
    min-height: 44px; padding: 6px 12px;
    border-radius: var(--s-r-sm); border: 1px solid rgba(255, 255, 255, .3);
    background: rgba(255, 255, 255, .16); color: #fff;
    font: inherit; font-size: var(--f-kecil); font-weight: 700;
    outline: none; color-scheme: dark;
}
.bulan input:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }

/* ── Ringkasan status ───────────────────────────────────────────────────── */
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
.mapel-panah {
    flex: 0 0 auto; display: grid; place-items: center;
    width: 22px; height: 22px; color: var(--s-text-muted);
    transition: transform .2s var(--ease);
}
.mapel-panah.buka { transform: rotate(90deg); }
.mapel-panah :deep(.ikon) { width: 16px; height: 16px; }

.mapel-cuplik {
    display: flex; flex-wrap: wrap; align-items: center; gap: 5px;
    margin: 0; font-size: var(--f-label); color: var(--s-text-muted);
}
.pil {
    display: inline-block; padding: 1px 7px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700;
    background: var(--s-surface-2); color: var(--s-text-muted);
}
.pil.nada--ok { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.pil.nada--warn { background: var(--s-warn-soft); color: var(--s-warn-ink); }
.pil.nada--info { background: var(--s-info-soft); color: var(--s-info-ink); }
.pil.nada--danger { background: var(--s-danger-soft); color: var(--s-danger-ink); }

/* ── Rincian sesi ──────────────────────────────────────────────────────── */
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
    .bilah span, .mapel-panah { transition: none; }
}
.tombol {
    margin-top: var(--s3); min-height: 44px; padding: 0 var(--s5);
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: var(--s-primary); color: #fff; font: inherit; font-weight: 700;
}

.ket { margin: 4px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
</style>

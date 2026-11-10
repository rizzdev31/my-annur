<script setup>
/**
 * Tahsin — perbaikan bacaan, berjenjang enam level.
 *
 * Bedanya dengan tahfidz: tahfidz diukur sejauh mana hafalannya, tahsin
 * diukur selesai tidak materi level yang sedang dijalani. Satu level
 * dinyatakan lulus kalau SEMUA materinya lulus; sesudah itu santri boleh
 * ikut tasnif (ujian naik level), dan level ke-6 bernama Persiapan Tahfidz.
 *
 * Versi lama membuang hampir semua isi laporannya: nilai per materi dan
 * catatan guru dikembalikan service tapi tidak dipakai, nama penilai tidak
 * di-load, materi tambahan tidak dipanggil, riwayat naik level tidak
 * dibaca, dan tasnif yang sedang berjalan tersaring habis karena hanya
 * yang 'selesai' + lulus yang dikirim.
 *
 * Susunan halaman mengikuti pertanyaan wali:
 *   1. Level berapa, dari berapa?      -> banner + tangga level
 *   2. Sudah sejauh apa di level ini?  -> bilah + ringkasan
 *   3. Materi mana yang belum?         -> daftar materi level berjalan
 *   4. Sudah tasnif apa saja?          -> kartu tasnif + sertifikat
 *   5. Rinciannya?                     -> riwayat penilaian, bisa disaring
 *   6. Sejak kapan di level ini?       -> riwayat naik level
 */
import { ref, computed, onMounted } from 'vue'
import api from '../api'
import Ikon from '../components/Ikon.vue'

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)
const saring = ref('semua')
const rubrikBuka = ref(new Set())

async function muat() {
    memuat.value = true; galat.value = false
    try { d.value = (await api.get('/tahsin')).data.data }
    catch (_) { galat.value = true }
    finally { memuat.value = false }
}
onMounted(muat)

function alihRubrik(id) {
    const s = new Set(rubrikBuka.value)
    s.has(id) ? s.delete(id) : s.add(id)
    rubrikBuka.value = s
}

/**
 * Tangga level: enam petak, terisi sampai level berjalan. Angka "level 3"
 * sendirian tidak bercerita apa-apa tanpa tahu dari berapa.
 */
const tangga = computed(() => {
    const kini = d.value?.level ?? 1
    const maks = d.value?.level_max ?? 6
    return Array.from({ length: maks }, (_, i) => {
        const n = i + 1
        return {
            n,
            label: n >= maks ? 'Persiapan Tahfidz' : `Level ${n}`,
            tingkat: n < kini ? 'lewat' : n === kini ? 'kini' : 'belum',
        }
    })
})

/** Status satu materi dalam kata, bukan hanya warna. */
function statusMateri(m) {
    if (!m.sudah_dinilai) return { kode: 'belum', label: 'Belum dinilai', nada: 'netral' }
    if (m.lulus) return { kode: 'lulus', label: 'Lulus', nada: 'ok' }
    return { kode: 'gagal', label: 'Belum lulus', nada: 'warn' }
}

/** Materi yang belum lulus naik ke atas: itu yang perlu ditindaklanjuti. */
const materi = computed(() => {
    const urut = { gagal: 0, belum: 1, lulus: 2 }
    return [...(d.value?.materi || [])]
        .map((m) => ({ ...m, st: statusMateri(m) }))
        .sort((a, b) => urut[a.st.kode] - urut[b.st.kode] || (a.urutan ?? 0) - (b.urutan ?? 0))
})

const ringkas = computed(() => {
    const r = d.value?.ringkas || {}
    return [
        { label: 'Lulus', nilai: r.lulus ?? 0, nada: 'ok' },
        { label: 'Belum lulus', nilai: r.belum_lulus ?? 0, nada: 'warn' },
        { label: 'Belum dinilai', nilai: r.belum_dinilai ?? 0, nada: 'netral' },
    ]
})

const RUBRIK = {
    pemahaman_materi: 'Pemahaman',
    kelancaran: 'Kelancaran',
    fashohah: 'Fashohah',
    makhorijul_huruf: 'Makhorijul huruf',
}
const barisRubrik = (r) => Object.entries(RUBRIK)
    .map(([k, label]) => ({ label, nilai: r?.[k] }))
    .filter((x) => x.nilai !== null && x.nilai !== undefined)

const riwayat = computed(() => {
    const semua = d.value?.riwayat || []
    if (saring.value === 'lulus') return semua.filter((r) => r.lulus)
    if (saring.value === 'belum') return semua.filter((r) => !r.lulus)
    return semua
})

const SARINGAN = [
    { kode: 'semua', label: 'Semua' },
    { kode: 'lulus', label: 'Lulus' },
    { kode: 'belum', label: 'Belum lulus' },
]
</script>

<template>
    <div v-if="galat" class="s-kartu keadaan">
        <p class="s-body-kuat">Gagal memuat data tahsin</p>
        <button type="button" class="tombol" @click="muat">Coba lagi</button>
    </div>

    <div v-else class="halaman">
        <!-- ══ Banner level ═══════════════════════════════════════════════ -->
        <section class="banner">
            <div class="banner-kilap" aria-hidden="true"></div>

            <div class="banner-atas">
                <span class="banner-ikon"><Ikon nama="book-marked" /></span>
                <div class="banner-judul">
                    <p class="s-label">{{ memuat ? 'Tahsin' : d?.level_label }}</p>
                    <p class="banner-angka s-angka">
                        {{ memuat ? '–' : d?.persen ?? 0 }}<small>%</small>
                    </p>
                </div>
                <div v-if="!memuat && d?.selesai_semua" class="banner-khatam">
                    <Ikon nama="trophy" /> Tuntas
                </div>
            </div>

            <!-- Bilah = kemajuan di level BERJALAN, bukan seluruh program. -->
            <div class="bilah" role="img"
                 :aria-label="`${d?.ringkas?.lulus ?? 0} dari ${d?.ringkas?.materi ?? 0} materi level ini lulus`">
                <span :style="{ width: Math.min(100, d?.persen ?? 0) + '%' }"></span>
            </div>

            <div class="banner-angka-kecil">
                <span><b class="s-angka">{{ d?.ringkas?.lulus ?? 0 }}</b> dari {{ d?.ringkas?.materi ?? 0 }} materi lulus</span>
                <span v-if="d?.level_max">Level <b class="s-angka">{{ d.level }}</b> dari {{ d.level_max }}</span>
            </div>

            <p v-if="d?.tasnif_berjalan?.length" class="banner-ingat">
                <Ikon nama="info" /> Tasnif {{ d.tasnif_berjalan[0].level_label }} sedang berjalan
            </p>
            <p v-else-if="d?.siap_tasnif && !d?.selesai_semua" class="banner-ingat">
                <Ikon nama="badge-check" /> Semua materi lulus — siap ikut tasnif
            </p>

            <!-- Tangga enam level: posisi sekarang terlihat utuh. -->
            <div class="tangga" role="img"
                 :aria-label="`Berada di ${d?.level_label} dari ${d?.level_max ?? 6} level`">
                <span v-for="t in tangga" :key="t.n" class="undak" :class="`undak--${t.tingkat}`"
                      :title="t.label">{{ t.n }}</span>
            </div>
        </section>

        <!-- ══ Ringkasan materi level berjalan ════════════════════════════ -->
        <section v-if="!memuat && d?.ringkas?.materi" class="bagian">
            <h2 class="s-label judul">Materi {{ d.level_label }}</h2>
            <div class="status-kisi">
                <div v-for="r in ringkas" :key="r.label" class="s-kartu status-sel" :class="`nada--${r.nada}`">
                    <p class="status-nilai s-angka">{{ r.nilai }}</p>
                    <p class="status-label">{{ r.label }}</p>
                </div>
            </div>

            <!-- Nilai dan catatan guru per materi: inti laporannya, dan
                 justru bagian yang dulu dibuang tampilan. -->
            <ul class="materi">
                <li v-for="m in materi" :key="m.materi_id" class="s-kartu materi-baris">
                    <span class="materi-tanda" :class="`nada--${m.st.nada}`" aria-hidden="true"></span>
                    <div class="materi-isi">
                        <p class="materi-kepala">
                            <b>{{ m.nama }}</b>
                            <span class="pil" :class="`nada--${m.st.nada}`">{{ m.st.label }}</span>
                        </p>
                        <p v-if="m.catatan" class="materi-catatan">
                            <Ikon nama="file-text" /> {{ m.catatan }}
                        </p>
                    </div>
                    <span v-if="m.nilai !== null && m.nilai !== undefined" class="materi-nilai s-angka">{{ m.nilai }}</span>
                </li>
            </ul>
        </section>

        <div v-else-if="!memuat" class="s-kartu keadaan">
            <Ikon nama="book-open" />
            <p class="s-body-kuat">Belum ada materi tahsin</p>
            <p class="ket">Materi muncul setelah pengampu menetapkan daftar materi level ini.</p>
        </div>

        <!-- ══ Tasnif & sertifikat ════════════════════════════════════════ -->
        <section v-if="d?.tasnif_lulus?.length || d?.tasnif_berjalan?.length" class="bagian">
            <h2 class="s-label judul">Tasnif &amp; Sertifikat</h2>

            <div class="tasnif">
                <!-- Ujian berjalan ditaruh di atas: itu kabar terbaru. -->
                <div v-for="(t, i) in d.tasnif_berjalan" :key="`b${i}`" class="s-kartu tasnif-kartu tasnif-kartu--jalan">
                    <span class="tasnif-lencana tasnif-lencana--jalan">
                        <Ikon nama="info" />
                    </span>
                    <span class="tasnif-isi">
                        <b>{{ t.level_label }}</b>
                        <span>Sedang berjalan · {{ t.status }}</span>
                    </span>
                </div>

                <div v-for="t in d.tasnif_lulus" :key="t.id" class="s-kartu tasnif-kartu">
                    <div class="tasnif-atas">
                        <span class="tasnif-lencana"><Ikon nama="medal" /></span>
                        <span class="tasnif-isi">
                            <b>{{ t.level_label }}</b>
                            <span>{{ t.penguji }} · {{ t.tanggal }}</span>
                        </span>
                        <span class="tasnif-nilai s-angka">{{ t.nilai ?? '—' }}</span>
                    </div>

                    <p v-if="t.catatan" class="tasnif-catatan">
                        <Ikon nama="file-text" /> {{ t.catatan }}
                    </p>

                    <!-- Empat nilai rinci sudah lama dikirim server tapi tidak
                         pernah ditampilkan. Di situlah terlihat sisi mana yang
                         masih lemah, bukan di nilai gabungannya. -->
                    <button v-if="barisRubrik(t.rubrik).length" type="button" class="tasnif-alih"
                            :aria-expanded="rubrikBuka.has(t.id)" @click="alihRubrik(t.id)">
                        <span>Nilai rinci</span>
                        <span class="tasnif-panah" :class="{ buka: rubrikBuka.has(t.id) }" aria-hidden="true">
                            <Ikon nama="chevron-right" />
                        </span>
                    </button>
                    <dl v-if="rubrikBuka.has(t.id)" class="rubrik">
                        <div v-for="r in barisRubrik(t.rubrik)" :key="r.label" class="rubrik-sel">
                            <dt>{{ r.label }}</dt>
                            <dd class="s-angka">{{ r.nilai }}</dd>
                        </div>
                    </dl>

                    <RouterLink class="tasnif-tombol"
                                :to="{ name: 'sertifikat', params: { jenis: 'tasnif', id: t.id } }">
                        <Ikon nama="file-text" /> Lihat sertifikat
                    </RouterLink>
                </div>
            </div>
        </section>

        <!-- ══ Materi tambahan ════════════════════════════════════════════ -->
        <section v-if="d?.materi_tambahan?.length" class="bagian">
            <h2 class="s-label judul">Materi Tambahan</h2>
            <ul class="materi">
                <li v-for="m in d.materi_tambahan" :key="m.id" class="s-kartu materi-baris">
                    <span class="materi-tanda nada--info" aria-hidden="true"></span>
                    <div class="materi-isi">
                        <p class="materi-kepala"><b>{{ m.nama }}</b></p>
                        <p class="materi-ket">{{ m.tanggal }}</p>
                        <p v-if="m.catatan" class="materi-catatan">
                            <Ikon nama="file-text" /> {{ m.catatan }}
                        </p>
                    </div>
                    <span v-if="m.nilai !== null && m.nilai !== undefined" class="materi-nilai s-angka">{{ m.nilai }}</span>
                </li>
            </ul>
        </section>

        <!-- ══ Riwayat penilaian ══════════════════════════════════════════ -->
        <section v-if="d?.riwayat?.length" class="bagian">
            <h2 class="s-label judul">Riwayat Penilaian</h2>

            <div class="saring" role="tablist" aria-label="Saring riwayat penilaian">
                <button v-for="s in SARINGAN" :key="s.kode" type="button" role="tab"
                        class="saring-tombol" :class="{ aktif: saring === s.kode }"
                        :aria-selected="saring === s.kode" @click="saring = s.kode">
                    {{ s.label }}
                </button>
            </div>

            <ul class="materi">
                <li v-for="(r, i) in riwayat" :key="i" class="s-kartu materi-baris">
                    <span class="materi-tanda" :class="r.lulus ? 'nada--ok' : 'nada--warn'" aria-hidden="true"></span>
                    <div class="materi-isi">
                        <p class="materi-kepala">
                            <b>{{ r.materi }}</b>
                            <span class="pil" :class="r.lulus ? 'nada--ok' : 'nada--warn'">
                                {{ r.lulus ? 'Lulus' : 'Belum lulus' }}
                            </span>
                        </p>
                        <p class="materi-ket">
                            {{ r.tanggal }} · Level {{ r.level }}<template v-if="r.guru"> · {{ r.guru }}</template>
                        </p>
                        <p v-if="r.catatan" class="materi-catatan">
                            <Ikon nama="file-text" /> {{ r.catatan }}
                        </p>
                    </div>
                    <span v-if="r.nilai !== null && r.nilai !== undefined" class="materi-nilai s-angka">{{ r.nilai }}</span>
                </li>
            </ul>
            <p v-if="!riwayat.length" class="catatan-kaki">Tidak ada penilaian pada saringan ini.</p>
        </section>

        <!-- ══ Riwayat naik level ═════════════════════════════════════════ -->
        <section v-if="d?.riwayat_level?.length" class="bagian">
            <h2 class="s-label judul">Perjalanan Level</h2>
            <ol class="jejak">
                <li v-for="(r, i) in d.riwayat_level" :key="i" class="jejak-baris">
                    <span class="jejak-tanda" aria-hidden="true"></span>
                    <div class="jejak-isi">
                        <p class="jejak-kepala">
                            <b v-if="r.dari_label">{{ r.dari_label }} → {{ r.ke_label }}</b>
                            <b v-else>{{ r.ke_label }}</b>
                            <span class="pil">{{ r.sebab }}</span>
                        </p>
                        <p class="materi-ket">
                            {{ r.tanggal }}<template v-if="r.kelas"> · {{ r.kelas }}</template>
                        </p>
                        <p v-if="r.catatan" class="materi-catatan">
                            <Ikon nama="file-text" /> {{ r.catatan }}
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <div v-if="memuat" class="s-kartu keadaan">
            <span class="putar" aria-hidden="true"></span>
            <p class="ket">Memuat data tahsin…</p>
        </div>
    </div>
</template>

<style scoped>
.halaman { display: flex; flex-direction: column; gap: var(--s6); padding-bottom: var(--s6); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }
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
    background: rgba(255, 255, 255, .16); border: 1px solid rgba(255, 255, 255, .24);
}
.banner-judul { flex: 1 1 auto; min-width: 0; }
.banner-judul .s-label { margin: 0; opacity: .8; }
.banner-angka { margin: 0; font-size: 34px; font-weight: 800; line-height: 1.05; letter-spacing: -.02em; }
.banner-angka small { font-size: 17px; font-weight: 700; margin-left: 2px; }
.banner-khatam {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 5px 10px; border-radius: 999px;
    background: var(--s-accent-dekor); color: #1A1304;
    font-size: var(--f-label); font-weight: 800;
}
.banner-khatam :deep(.ikon) { width: 13px; height: 13px; }

.bilah {
    position: relative; height: 8px; margin: var(--s4) 0 var(--s3);
    border-radius: 999px; background: rgba(255, 255, 255, .22); overflow: hidden;
}
.bilah span { display: block; height: 100%; border-radius: 999px; background: #fff; transition: width .5s var(--ease); }
.banner-angka-kecil { display: flex; flex-wrap: wrap; gap: var(--s3); font-size: var(--f-kecil); opacity: .92; }
.banner-angka-kecil b { font-weight: 800; }
.banner-ingat {
    display: inline-flex; align-items: center; gap: 6px;
    margin: var(--s3) 0 0; padding: 6px 10px; border-radius: 999px;
    background: rgba(255, 255, 255, .16); font-size: var(--f-label); font-weight: 700;
}
.banner-ingat :deep(.ikon) { width: 13px; height: 13px; }

/* ── Tangga level ──────────────────────────────────────────────────────── */
.tangga {
    display: grid; grid-template-columns: repeat(6, 1fr); gap: 6px;
    margin-top: var(--s4); padding-top: var(--s4);
    border-top: 1px solid rgba(255, 255, 255, .2);
}
.undak {
    display: grid; place-items: center; height: 30px;
    border-radius: 9px; font-size: var(--f-label); font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.undak--lewat { background: rgba(255, 255, 255, .9); color: var(--biru-tua); }
.undak--kini {
    background: var(--s-accent-dekor); color: #1A1304;
    box-shadow: 0 0 0 2px rgba(255, 255, 255, .65);
}
.undak--belum { background: rgba(255, 255, 255, .16); color: rgba(255, 255, 255, .75); }

/* ── Ringkasan ─────────────────────────────────────────────────────────── */
.status-kisi { display: grid; grid-template-columns: repeat(3, 1fr); gap: var(--s2); margin-bottom: var(--s3); }
.status-sel { padding: var(--s3) var(--s2); text-align: center; }
.status-nilai { margin: 0; font-size: 20px; font-weight: 800; line-height: 1.1; color: var(--s-text); }
.status-label { margin: 1px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.25; }
.status-sel.nada--ok .status-nilai { color: var(--s-ok-ink); }
.status-sel.nada--warn .status-nilai { color: var(--s-warn-ink); }

/* ── Baris materi / riwayat ────────────────────────────────────────────── */
.materi { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: var(--s2); }
.materi-baris {
    display: grid; grid-template-columns: 10px 1fr auto;
    align-items: start; gap: var(--s3); padding: var(--s3) var(--s4);
}
.materi-tanda { width: 10px; height: 10px; margin-top: 5px; border-radius: 50%; background: var(--s-border-kuat); }
.materi-tanda.nada--ok { background: var(--s-ok); }
.materi-tanda.nada--warn { background: var(--s-warn); }
.materi-tanda.nada--info { background: var(--s-info); }
.materi-isi { min-width: 0; }
.materi-kepala {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
    margin: 0; font-size: var(--f-sedang); color: var(--s-text);
}
.materi-ket { margin: 2px 0 0; font-size: var(--f-label); color: var(--s-text-muted); }
.materi-catatan {
    display: flex; align-items: flex-start; gap: 5px;
    margin: 5px 0 0; padding: 6px 9px; border-radius: var(--s-r-sm);
    background: var(--s-surface-2); font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45;
}
.materi-catatan :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; margin-top: 1px; }
.materi-nilai { font-size: 18px; font-weight: 800; color: var(--s-text); line-height: 1.2; }

.pil {
    display: inline-block; padding: 1px 7px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700;
    background: var(--s-surface-2); color: var(--s-text-muted);
}
.pil.nada--ok { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.pil.nada--warn { background: var(--s-warn-soft); color: var(--s-warn-ink); }
.pil.nada--info { background: var(--s-info-soft); color: var(--s-info-ink); }

/* ── Tasnif ────────────────────────────────────────────────────────────── */
.tasnif { display: flex; flex-direction: column; gap: var(--s3); }
.tasnif-kartu { padding: var(--s4); }
.tasnif-kartu--jalan { display: grid; grid-template-columns: 38px 1fr; align-items: center; gap: var(--s3); }
.tasnif-atas { display: grid; grid-template-columns: 38px 1fr auto; align-items: center; gap: var(--s3); }
.tasnif-lencana {
    width: 38px; height: 38px; display: grid; place-items: center; border-radius: 12px;
    background: linear-gradient(160deg, #E2B94F, #B88A1B); color: #1A1304;
}
.tasnif-lencana--jalan { background: var(--lapis-isi); color: var(--s-primary); }
.tasnif-lencana :deep(.ikon) { width: 19px; height: 19px; }
.tasnif-isi { min-width: 0; display: flex; flex-direction: column; }
.tasnif-isi b { font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
.tasnif-isi span {
    font-size: var(--f-label); color: var(--s-text-muted);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.tasnif-nilai { font-size: 20px; font-weight: 800; color: var(--s-text); }
.tasnif-catatan {
    display: flex; align-items: flex-start; gap: 5px;
    margin: var(--s3) 0 0; padding: 6px 9px; border-radius: var(--s-r-sm);
    background: var(--s-surface-2); font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45;
}
.tasnif-catatan :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; margin-top: 1px; }

.tasnif-alih {
    display: flex; align-items: center; justify-content: space-between;
    width: 100%; min-height: 44px; margin-top: var(--s2); padding: 0;
    background: none; border: 0; cursor: pointer; color: var(--s-text-muted);
    font: inherit; font-size: var(--f-label); font-weight: 700;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.tasnif-alih:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 3px; border-radius: var(--s-r-sm); }
.tasnif-panah { display: grid; place-items: center; width: 20px; height: 20px; transition: transform .2s var(--ease); }
.tasnif-panah.buka { transform: rotate(90deg); }
.tasnif-panah :deep(.ikon) { width: 15px; height: 15px; }

.rubrik { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s2); margin: 0 0 var(--s3); }
.rubrik-sel {
    padding: var(--s3) var(--s2); border-radius: var(--s-r-sm);
    background: var(--s-surface-2); text-align: center;
}
.rubrik-sel dt { font-size: var(--f-label); color: var(--s-text-muted); }
.rubrik-sel dd { margin: 2px 0 0; font-size: 17px; font-weight: 800; color: var(--s-text); }

.tasnif-tombol {
    display: flex; align-items: center; justify-content: center; gap: 6px;
    min-height: 44px; border-radius: var(--s-r);
    background: var(--s-primary); color: var(--s-primary-ink);
    font-size: var(--f-kecil); font-weight: 700; text-decoration: none;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.tasnif-tombol :deep(.ikon) { width: 15px; height: 15px; }

/* ── Saringan riwayat ──────────────────────────────────────────────────── */
.saring { display: flex; gap: var(--s2); margin-bottom: var(--s3); }
.saring-tombol {
    flex: 1 1 0; min-height: 44px; padding: 0 var(--s2);
    border-radius: var(--s-r); border: 1px solid var(--s-border);
    background: var(--s-surface-2); color: var(--s-text-muted);
    font: inherit; font-size: var(--f-label); font-weight: 700; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.saring-tombol.aktif { background: var(--s-primary); color: var(--s-primary-ink); border-color: transparent; }
.saring-tombol:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }

/* ── Jejak level ───────────────────────────────────────────────────────── */
.jejak {
    list-style: none; margin: 0; padding: 0;
    display: flex; flex-direction: column; gap: var(--s4);
}
.jejak-baris { position: relative; display: grid; grid-template-columns: 10px 1fr; gap: var(--s3); }
.jejak-tanda {
    width: 10px; height: 10px; margin-top: 5px; border-radius: 50%;
    background: var(--s-primary); box-shadow: 0 0 0 3px var(--lapis-isi);
}
/* Garis penyambung: urutan waktunya terlihat tanpa harus dijelaskan. */
.jejak-baris:not(:last-child)::before {
    content: ''; position: absolute; left: 4px; top: 18px; bottom: calc(var(--s4) * -1);
    width: 2px; background: var(--s-border);
}
.jejak-isi { min-width: 0; }
.jejak-kepala {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
    margin: 0; font-size: var(--f-sedang); color: var(--s-text);
}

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
    .bilah span, .tasnif-panah { transition: none; }
}
.tombol {
    margin-top: var(--s3); min-height: 44px; padding: 0 var(--s5);
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: var(--s-primary); color: var(--s-primary-ink); font: inherit; font-weight: 700;
}

.ket { margin: 4px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
</style>

<script setup>
/**
 * Tahfidz — halaman paling padat di portal ini.
 *
 * Tahfidz punya EMPAT jenis setoran dengan arti berbeda: ziyadah (hafalan
 * baru), murojaah wajib, murojaah tambahan, dan tasmi'. Versi lama menumpuk
 * semuanya jadi satu daftar polos, sehingga wali tidak bisa membedakan anak
 * yang rajin menambah hafalan dari anak yang hanya mengulang.
 *
 * Susunan halaman mengikuti urutan pertanyaan yang sebenarnya ditanya wali:
 *   1. Sejauh mana hafalannya?        -> banner progres
 *   2. Sekarang sampai mana?          -> baris "lanjut dari" di banner
 *   3. Rajin tidak bulan ini?         -> empat kartu jenis
 *   4. Juz mana yang sudah?           -> peta 30 juz
 *   5. Sudah tasmi' apa saja?         -> kartu tasmi' + sertifikat
 *   6. Rinciannya?                    -> riwayat, bisa disaring
 */
import { ref, computed, onMounted } from 'vue'
import api from '../api'
import Ikon from '../components/Ikon.vue'

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)
const saring = ref('semua')

async function muat() {
    memuat.value = true; galat.value = false
    try { d.value = (await api.get('/tahfidz')).data.data }
    catch (_) { galat.value = true }
    finally { memuat.value = false }
}
onMounted(muat)

const IKON = {
    ziyadah: 'book-open', murojaah_wajib: 'badge-check',
    murojaah_tambahan: 'sparkles', tasmi: 'medal',
}

const jenis = computed(() => (d.value?.jenis || []).map((j) => ({ ...j, ikon: IKON[j.kode] || 'book-open' })))

// Peta 30 juz dibangun penuh di sini, bukan dari balasan server: santri yang
// belum punya setoran tetap melihat seluruh mushaf, bukan kotak kosong.
const petaJuz = computed(() => {
    const dari = new Map((d.value?.juz || []).map((j) => [j.juz, j]))
    return Array.from({ length: 30 }, (_, i) => {
        const n = i + 1
        const j = dari.get(n)
        const persen = j?.persen ?? 0
        const status = j?.status ?? 'belum'
        return {
            juz: n, persen, status,
            tingkat: status === 'tasmi_lulus' ? 'tasmi'
                : persen >= 100 ? 'penuh'
                : persen > 0 ? 'sebagian' : 'belum',
        }
    })
})

const riwayat = computed(() => {
    const r = d.value?.riwayat || []
    return saring.value === 'semua' ? r : r.filter((x) => x.jenis === saring.value)
})
const labelJenis = (k) => ({
    ziyadah: 'Hafalan Baru', murojaah_wajib: 'Murojaah Wajib',
    murojaah_tambahan: 'Murojaah +', tasmi: "Tasmi'",
}[k] || k)

const posisi = computed(() => {
    const t = d.value?.terakhir
    if (!t) return null
    const rentang = t.ayat_mulai && t.ayat_selesai ? ` ${t.ayat_mulai}–${t.ayat_selesai}` : ''
    return `${t.surah_selesai || t.surah}${rentang}`
})
const lanjut = computed(() => {
    const l = d.value?.lanjut_dari
    return l ? `${l.surah} ayat ${l.ayat}` : null
})
</script>

<template>
    <div v-if="galat" class="s-kartu keadaan">
        <p class="s-body-kuat">Gagal memuat data tahfidz</p>
        <button type="button" class="tombol" @click="muat">Coba lagi</button>
    </div>

    <div v-else class="halaman">
        <!-- ══ Banner progres ══ -->
        <section class="banner">
            <div class="banner-kilap" aria-hidden="true"></div>

            <div class="banner-atas">
                <span class="banner-ikon"><Ikon nama="book-marked" /></span>
                <div class="banner-judul">
                    <p class="s-label">Progres Hafalan</p>
                    <p class="banner-angka s-angka">
                        {{ memuat ? '–' : d?.persen ?? 0 }}<small>%</small>
                    </p>
                </div>
                <div v-if="!memuat && d?.selesai_semua" class="banner-khatam">
                    <Ikon nama="trophy" /> Khatam
                </div>
            </div>

            <!-- Bilah progres: angka persen saja sulit dibayangkan; bilahnya
                 memberi rasa "sejauh apa" dalam sekali lihat. -->
            <div class="bilah" role="img"
                 :aria-label="`Hafalan ${d?.persen ?? 0} persen dari 30 juz`">
                <span :style="{ width: Math.min(100, d?.persen ?? 0) + '%' }"></span>
            </div>

            <div class="banner-angka-kecil">
                <span><b class="s-angka">{{ d?.juz_selesai ?? 0 }}</b> juz selesai</span>
                <span><b class="s-angka">{{ (d?.total_ayat ?? 0).toLocaleString('id-ID') }}</b> ayat</span>
                <span v-if="d?.total_ayat_quran">dari {{ d.total_ayat_quran.toLocaleString('id-ID') }}</span>
            </div>

            <!-- Dua baris paling ditanya wali: sampai mana, dan lanjut ke mana. -->
            <div v-if="posisi || lanjut" class="banner-posisi">
                <p v-if="posisi"><Ikon nama="book-open" /> Terakhir: <b>{{ posisi }}</b></p>
                <p v-if="lanjut"><Ikon nama="chevron-right" /> Lanjut dari: <b>{{ lanjut }}</b></p>
            </div>

            <p v-if="d?.perlu_murojaah" class="banner-ingat">
                <Ikon nama="info" /> {{ d.perlu_murojaah }} juz perlu murojaah
            </p>
        </section>

        <!-- ══ Empat jenis setoran ══ -->
        <section class="bagian">
            <h2 class="s-label judul">Jenis Setoran</h2>
            <div class="jenis">
                <div v-for="j in jenis" :key="j.kode" class="s-kartu jenis-kartu">
                    <span class="jenis-ikon"><Ikon :nama="j.ikon" /></span>
                    <p class="jenis-label">{{ j.label }}</p>
                    <p class="jenis-nilai s-angka">{{ j.kali }}<small>×</small></p>
                    <p class="jenis-ket">
                        <template v-if="j.ayat">{{ j.ayat }} ayat</template>
                        <template v-else>belum ada</template>
                        <span v-if="j.bulan_ini_kali" class="jenis-bulan">+{{ j.bulan_ini_kali }} bln ini</span>
                    </p>
                </div>
            </div>
        </section>

        <!-- ══ Peta 30 juz ══ -->
        <section class="bagian">
            <h2 class="s-label judul">Peta 30 Juz</h2>
            <div class="s-kartu peta">
                <div class="peta-kisi">
                    <span v-for="j in petaJuz" :key="j.juz" class="sel" :class="`sel--${j.tingkat}`"
                          :title="`Juz ${j.juz} — ${j.persen}%`">{{ j.juz }}</span>
                </div>
                <!-- Keterangan WAJIB ada: tanpa ini warnanya cuma dekorasi,
                     dan pembaca yang sulit membedakan warna kehilangan isinya. -->
                <div class="peta-ket">
                    <span><i class="sel--tasmi"></i> Tasmi' lulus</span>
                    <span><i class="sel--penuh"></i> Hafal penuh</span>
                    <span><i class="sel--sebagian"></i> Sebagian</span>
                    <span><i class="sel--belum"></i> Belum</span>
                </div>
            </div>
        </section>

        <!-- ══ Tasmi' & sertifikat ══ -->
        <section class="bagian">
            <h2 class="s-label judul">Tasmi' &amp; Sertifikat</h2>
            <div v-if="d?.tasmi_lulus?.length" class="tasmi">
                <RouterLink v-for="t in d.tasmi_lulus" :key="t.id" class="s-kartu tasmi-kartu"
                            :to="{ name: 'sertifikat', params: { jenis: 'tasmi', id: t.id } }">
                    <span class="tasmi-juz">
                        <small>JUZ</small>
                        <b class="s-angka">{{ t.juz }}</b>
                    </span>
                    <span class="tasmi-isi">
                        <b>Nilai {{ t.nilai ?? '—' }}</b>
                        <span>{{ t.penguji }} · {{ t.tanggal }}</span>
                    </span>
                    <span class="tasmi-aksi"><Ikon nama="file-text" /></span>
                </RouterLink>
            </div>
            <p v-else-if="!memuat" class="s-kartu kosong">Belum ada tasmi' yang lulus.</p>
        </section>

        <!-- ══ Riwayat ══ -->
        <section class="bagian">
            <h2 class="s-label judul">Riwayat Setoran</h2>

            <div v-if="d?.riwayat?.length" class="saring" role="group" aria-label="Saring jenis setoran">
                <button type="button" :aria-pressed="saring === 'semua'" @click="saring = 'semua'">Semua</button>
                <button v-for="j in jenis" :key="j.kode" type="button"
                        :aria-pressed="saring === j.kode" @click="saring = j.kode">{{ j.label }}</button>
            </div>

            <div v-if="riwayat.length" class="riwayat">
                <div v-for="(r, i) in riwayat" :key="i" class="s-kartu baris">
                    <span class="baris-tanda" :class="`tanda--${r.jenis}`">{{ labelJenis(r.jenis) }}</span>
                    <div class="baris-isi">
                        <b>{{ r.tanggal }}</b>
                        <span v-if="r.jumlah_ayat">{{ r.jumlah_ayat }} ayat</span>
                        <span v-if="r.catatan" class="baris-catatan">{{ r.catatan }}</span>
                    </div>
                    <span v-if="r.nilai !== null" class="baris-nilai s-angka"
                          :class="{ 'baris-nilai--kurang': r.lulus === false }">{{ r.nilai }}</span>
                </div>
            </div>
            <p v-else-if="!memuat" class="s-kartu kosong">
                {{ saring === 'semua' ? 'Belum ada setoran.' : 'Tidak ada setoran untuk jenis ini.' }}
            </p>
        </section>
    </div>
</template>

<style scoped>
.halaman { display: flex; flex-direction: column; gap: var(--s6); padding-bottom: var(--s6); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }
.bagian { display: block; }

/* ── Banner ─────────────────────────────────────────────────────────────── */
.banner {
    position: relative; overflow: hidden;
    border-radius: var(--s-r-xl);
    padding: var(--s5);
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
.bilah span {
    display: block; height: 100%; border-radius: 999px;
    background: #fff;
    transition: width .5s var(--ease);
}
.banner-angka-kecil {
    display: flex; flex-wrap: wrap; gap: var(--s3);
    font-size: var(--f-kecil); opacity: .92;
}
.banner-angka-kecil b { font-weight: 800; }

.banner-posisi {
    margin-top: var(--s4); padding-top: var(--s3);
    border-top: 1px solid rgba(255, 255, 255, .2);
    display: flex; flex-direction: column; gap: 5px;
}
.banner-posisi p {
    display: flex; align-items: center; gap: 6px;
    margin: 0; font-size: var(--f-kecil); opacity: .95;
}
.banner-posisi :deep(.ikon) { width: 14px; height: 14px; opacity: .8; }
.banner-ingat {
    display: inline-flex; align-items: center; gap: 6px;
    margin: var(--s3) 0 0; padding: 6px 10px;
    border-radius: 999px; background: rgba(255, 255, 255, .16);
    font-size: var(--f-label); font-weight: 700;
}
.banner-ingat :deep(.ikon) { width: 13px; height: 13px; }

/* ── Jenis setoran ──────────────────────────────────────────────────────── */
.jenis { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s3); }
.jenis-kartu { padding: var(--s4); }
.jenis-ikon {
    width: 32px; height: 32px; display: grid; place-items: center;
    border-radius: 10px; background: var(--lapis-isi); color: var(--s-primary);
    margin-bottom: var(--s2);
}
.jenis-ikon :deep(.ikon) { width: 17px; height: 17px; }
.jenis-label { margin: 0; font-size: var(--f-label); font-weight: 700; color: var(--s-text-muted); }
.jenis-nilai { margin: 2px 0 0; font-size: 22px; font-weight: 800; color: var(--s-text); line-height: 1.1; }
.jenis-nilai small { font-size: 13px; font-weight: 700; color: var(--s-text-muted); margin-left: 1px; }
.jenis-ket { margin: 2px 0 0; font-size: var(--f-label); color: var(--s-text-muted); }
.jenis-bulan {
    display: inline-block; margin-left: 5px; padding: 1px 6px;
    border-radius: 999px; background: var(--s-ok-soft); color: var(--s-ok-ink); font-weight: 700;
}

/* ── Peta juz ───────────────────────────────────────────────────────────── */
.peta { padding: var(--s4); }
.peta-kisi { display: grid; grid-template-columns: repeat(6, 1fr); gap: 6px; }
.sel {
    display: grid; place-items: center;
    aspect-ratio: 1; border-radius: 9px;
    font-size: var(--f-label); font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.sel--belum    { background: var(--s-surface-2); color: var(--s-text-muted); box-shadow: inset 0 0 0 1px var(--s-border); }
.sel--sebagian { background: var(--lapis-isi); color: var(--s-primary); box-shadow: inset 0 0 0 1px var(--lapis-tepi); }
.sel--penuh    { background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua)); color: #fff; }
.sel--tasmi    { background: linear-gradient(160deg, #E2B94F, #B88A1B); color: #1A1304; }

.peta-ket {
    display: flex; flex-wrap: wrap; gap: var(--s3);
    margin-top: var(--s3); padding-top: var(--s3);
    border-top: 1px solid var(--s-border);
    font-size: var(--f-label); color: var(--s-text-muted);
}
.peta-ket span { display: inline-flex; align-items: center; gap: 5px; }
.peta-ket i { width: 11px; height: 11px; border-radius: 4px; }

/* ── Tasmi' ─────────────────────────────────────────────────────────────── */
.tasmi { display: flex; flex-direction: column; gap: var(--s2); }
.tasmi-kartu {
    display: grid; grid-template-columns: 46px 1fr 22px;
    align-items: center; gap: var(--s3);
    padding: var(--s3) var(--s4);
    color: inherit; text-decoration: none;
    transition: transform .15s var(--ease);
}
.tasmi-kartu:active { transform: scale(.99); }
.tasmi-juz {
    display: grid; place-items: center; padding: 5px 0;
    border-radius: var(--s-r); text-align: center;
    background: linear-gradient(160deg, #E2B94F, #B88A1B); color: #1A1304;
}
.tasmi-juz small { font-size: 8px; font-weight: 800; letter-spacing: .1em; }
.tasmi-juz b { font-size: 17px; font-weight: 800; line-height: 1; }
.tasmi-isi { min-width: 0; }
.tasmi-isi b { display: block; font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
.tasmi-isi span {
    display: block; font-size: var(--f-label); color: var(--s-text-muted);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.tasmi-aksi { color: var(--s-primary); justify-self: end; }
.tasmi-aksi :deep(.ikon) { width: 18px; height: 18px; }

/* ── Saring & riwayat ───────────────────────────────────────────────────── */
.saring {
    display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none;
    margin: 0 calc(var(--gutter) * -1) var(--s3); padding: 0 var(--gutter) 2px;
}
.saring::-webkit-scrollbar { display: none; }
.saring button {
    flex: 0 0 auto; min-height: 36px; padding: 0 var(--s3);
    border: 1px solid var(--s-border); border-radius: 999px;
    background: var(--s-surface); color: var(--s-text-muted);
    font: inherit; font-size: var(--f-label); font-weight: 700; cursor: pointer;
    -webkit-tap-highlight-color: transparent;
}
.saring button[aria-pressed="true"] {
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff; border-color: transparent;
}

.riwayat { display: flex; flex-direction: column; gap: var(--s2); }
.baris {
    display: grid; grid-template-columns: auto 1fr auto;
    align-items: center; gap: var(--s3);
    padding: var(--s3) var(--s4);
}
/* Jenis ditandai LABEL, bukan warna saja — empat jenis yang hanya dibedakan
   rona akan hilang maknanya bagi sebagian pembaca. */
.baris-tanda {
    align-self: start; padding: 3px 8px; border-radius: 999px;
    font-size: 9.5px; font-weight: 800; white-space: nowrap;
}
.tanda--ziyadah           { background: var(--lapis-isi); color: var(--s-primary); }
.tanda--murojaah_wajib    { background: var(--s-info-soft); color: var(--s-info-ink); }
.tanda--murojaah_tambahan { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.tanda--tasmi             { background: var(--s-accent-soft); color: var(--s-accent-soft-ink); }
.baris-isi { min-width: 0; }
.baris-isi b { display: block; font-size: var(--f-kecil); font-weight: 700; color: var(--s-text); }
.baris-isi span { display: block; font-size: var(--f-label); color: var(--s-text-muted); }
.baris-catatan { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.baris-nilai { font-size: 17px; font-weight: 800; color: var(--s-ok); }
.baris-nilai--kurang { color: var(--s-danger); }

.kosong, .keadaan {
    padding: var(--s6); text-align: center;
    font-size: var(--f-kecil); color: var(--s-text-muted); margin: 0;
}
.keadaan p { margin: 0 0 var(--s3); color: var(--s-text); }
.tombol {
    min-height: 44px; padding: 0 var(--s5);
    border: 0; border-radius: 999px;
    background: var(--s-primary); color: var(--s-primary-ink);
    font: inherit; font-weight: 700; font-size: var(--f-kecil); cursor: pointer;
}
</style>

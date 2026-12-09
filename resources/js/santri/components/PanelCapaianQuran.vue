<script setup>
/**
 * Capaian Qur'an di beranda — dua kemajuan dengan cincinnya, bukan tiga
 * angka berdiri sendiri.
 *
 * Bentuk lamanya: tiga sel sejajar (Juz, Tasmi', Tahsin) berisi lencana
 * gradien + satu angka + satu kata. Dua kelemahannya nyata:
 *
 *   1. "4 Juz" dan "1 Tahsin" tidak punya pembanding. Empat juz dari berapa?
 *      Tahsin level 1 dari berapa level, dan sudah sejauh apa di dalamnya?
 *      Angka tanpa penyebut membuat wali tidak bisa menilai apa pun.
 *   2. Setengah datanya dibuang. /beranda mengirim `tahfidz.persen`,
 *      `tahfidz.total_ayat`, `tahsin.label`, `tahsin.materi_lulus`,
 *      `tahsin.materi_total`, `tahsin.persen`, dan `tahsin.tasnif_lulus` —
 *      tujuh ruas, dan beranda hanya memakai tiga di antaranya.
 *
 * Sekarang dua baris dengan anatomi yang sama persis seperti panel
 * kehadiran: cincin kemajuan + nama + fakta berpenyebut + pil capaian.
 * Cincinnya memakai nada 'merek' (bukan ok/warn/danger) karena ini KEMAJUAN,
 * bukan penilaian — 30% hafalan di kelas 7 bukan nilai merah, dan portal ini
 * tidak berhak menghakiminya dengan warna.
 *
 * Kedua barisnya ditulis terbuka, tidak lewat v-for: isinya memang berbeda
 * (juz & ayat vs level & materi), dan memaksa keduanya lewat satu daftar
 * hanya akan melahirkan string HTML yang dirakit tangan.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'
import Cincin from './Cincin.vue'

const props = defineProps({
    // { persen, juz_selesai, total_ayat, tasmi_lulus }
    tahfidz: { type: Object, default: null },
    // { level, label, materi_lulus, materi_total, persen, tasnif_lulus }
    tahsin: { type: Object, default: null },
    memuat: { type: Boolean, default: false },
})

const n = (v) => Number(v ?? 0)
const ribuan = (v) => new Intl.NumberFormat('id-ID').format(n(v))

const tf = computed(() => {
    const t = props.tahfidz || {}
    return {
        persen: n(t.persen),
        juz: n(t.juz_selesai),
        ayat: n(t.total_ayat),
        tasmi: n(t.tasmi_lulus),
        // Hafalan 0% tetap digambar bercincin kosong, bukan disembunyikan:
        // santri baru pun berhak melihat barisnya ada dan belum terisi.
        kosong: !n(t.persen),
        aria: `Tahfidz: ${n(t.persen)} persen, ${n(t.juz_selesai)} juz selesai, `
            + `${n(t.total_ayat)} ayat terkumpul`,
    }
})

const th = computed(() => {
    const t = props.tahsin || {}
    const total = n(t.materi_total)
    return {
        persen: n(t.persen),
        level: n(t.level) || 1,
        label: t.label || '',
        lulus: n(t.materi_lulus),
        total,
        tasnif: n(t.tasnif_lulus),
        // Materi level ini belum disetel admin → cincinnya kosong, dan
        // alasannya ditulis. Tanpa itu 0% terbaca sebagai "anak saya tidak
        // mengerjakan apa pun".
        kosong: !total,
        aria: total
            ? `Tahsin level ${n(t.level) || 1}: ${n(t.persen)} persen, `
                + `${n(t.materi_lulus)} dari ${total} materi lulus`
            : `Tahsin level ${n(t.level) || 1}: materi level ini belum disetel`,
    }
})
</script>

<template>
    <div class="s-panel">
        <span class="s-panel-kilap" aria-hidden="true"></span>

        <template v-if="memuat">
            <div v-for="i in 2" :key="i" class="s-baris rangka">
                <span class="rangka-cincin"></span>
                <span class="s-baris-isi">
                    <i class="rangka-garis rangka-garis--judul"></i>
                    <i class="rangka-garis rangka-garis--ket"></i>
                </span>
            </div>
        </template>

        <template v-else>
            <!-- ── Tahfidz ── -->
            <RouterLink class="s-baris" :to="{ name: 'tahfidz' }" :aria-label="tf.aria">
                <Cincin :persen="tf.persen" nada="merek" :kosong="tf.kosong" aria-hidden="true">
                    <template v-if="!tf.kosong">{{ tf.persen }}<small>%</small></template>
                    <span v-else class="cincin-kosong">–</span>
                </Cincin>

                <span class="s-baris-isi">
                    <span class="s-baris-kepala">
                        <Ikon nama="book-marked" class="baris-ikon" />
                        <b class="s-baris-nama">Tahfidz</b>
                    </span>
                    <span class="s-baris-fakta">
                        <b class="s-angka">{{ tf.juz }}</b> juz selesai ·
                        <b class="s-angka">{{ ribuan(tf.ayat) }}</b> ayat terkumpul
                    </span>
                    <span v-if="tf.tasmi" class="s-pil-baris">
                        <span class="s-pil nada--ok">
                            <b class="s-angka">{{ tf.tasmi }}</b> tasmi' lulus
                        </span>
                    </span>
                </span>

                <Ikon nama="chevron-right" class="s-baris-panah" />
            </RouterLink>

            <!-- ── Tahsin ── -->
            <RouterLink class="s-baris" :to="{ name: 'tahsin' }" :aria-label="th.aria">
                <Cincin :persen="th.persen" nada="merek" :kosong="th.kosong" aria-hidden="true">
                    <template v-if="!th.kosong">{{ th.persen }}<small>%</small></template>
                    <span v-else class="cincin-kosong">–</span>
                </Cincin>

                <span class="s-baris-isi">
                    <span class="s-baris-kepala">
                        <Ikon nama="book-open" class="baris-ikon" />
                        <b class="s-baris-nama">Tahsin</b>
                        <span class="s-pil">Level <b class="s-angka">{{ th.level }}</b></span>
                    </span>
                    <span v-if="th.total" class="s-baris-fakta">
                        <b class="s-angka">{{ th.lulus }}</b> dari
                        <b class="s-angka">{{ th.total }}</b> materi lulus
                        <template v-if="th.label"> · {{ th.label }}</template>
                    </span>
                    <span v-else class="s-baris-fakta fakta-kosong">
                        Materi level ini belum disetel
                    </span>
                    <span v-if="th.tasnif" class="s-pil-baris">
                        <span class="s-pil nada--ok">
                            <b class="s-angka">{{ th.tasnif }}</b> tasnif lulus
                        </span>
                    </span>
                </span>

                <Ikon nama="chevron-right" class="s-baris-panah" />
            </RouterLink>
        </template>
    </div>
</template>

<style scoped>
.baris-ikon { width: 15px; height: 15px; color: var(--s-text-muted); }
.cincin-kosong { color: var(--s-text-muted); font-size: 20px; font-weight: 700; }
.fakta-kosong { color: var(--s-text-muted); }

/* ── Kerangka ───────────────────────────────────────────────────────────── */
.rangka { opacity: .6; animation: denyut 1.4s ease-in-out infinite; }
@keyframes denyut { 50% { opacity: .3; } }
.rangka-cincin {
    width: 64px; height: 64px; border-radius: 50%;
    border: 7px solid var(--s-surface-2);
}
.rangka-garis { display: block; height: 11px; border-radius: 999px; background: var(--s-surface-2); }
.rangka-garis--judul { width: 38%; height: 14px; }
.rangka-garis--ket { width: 64%; margin-top: 6px; }
</style>

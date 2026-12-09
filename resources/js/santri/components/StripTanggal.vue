<script setup>
/**
 * Rel tanggal satu bulan — pemilih hari untuk laporan pembelajaran.
 *
 * Bukan kalender 7 kolom. Kalender memaksa wali memindai dua sumbu untuk
 * menemukan "hari apa yang bermasalah", padahal pertanyaannya satu arah:
 * maju-mundur di sepanjang waktu. Rel mendatar yang bisa digeser menjawab
 * itu dalam satu gerakan jempol, dan muat di layar 375px tanpa mengecilkan
 * sasaran sentuh.
 *
 * Tiap manik membawa manik status di bawah angkanya, jadi sebulan penuh
 * bisa dipindai sekali lihat: yang merah adalah hari yang perlu dibuka.
 * Warnanya TIDAK sendirian — tiap manik punya aria-label berisi kalimat
 * utuh, dan hari terpilih ditandai tebal + latar, bukan cuma warna.
 */
import { computed, ref, watch, nextTick, onMounted } from 'vue'
import { nadaHari } from '../status'

const props = defineProps({
    /** 'YYYY-MM' */
    bulan: { type: String, required: true },
    /** Larik `per_hari` dari server: hanya hari yang PUNYA sesi tercatat. */
    hari: { type: Array, default: () => [] },
    /** ISO hari yang sedang dibuka. */
    terpilih: { type: String, default: '' },
})
const emit = defineEmits(['pilih'])

const rel = ref(null)

const FMT_HARI = new Intl.DateTimeFormat('id-ID', { weekday: 'short' })
const FMT_TGL = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long' })

/* Tanggal dirakit sendiri, bukan lewat toISOString(): toISOString()
   mengubah ke UTC, dan di WIB (UTC+7) itu memundurkan tanggal setiap kali
   waktunya sebelum pukul 07.00 — manik hari ini akan jatuh ke kemarin. */
const keIso = (d) =>
    `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

const hariIni = keIso(new Date())

const peta = computed(() => {
    const m = {}
    for (const h of props.hari) m[h.iso] = h
    return m
})

const manik = computed(() => {
    const [y, b] = String(props.bulan).split('-').map(Number)
    if (!y || !b) return []
    const jumlah = new Date(y, b, 0).getDate()   // hari ke-0 bulan depan = hari terakhir bulan ini
    const out = []
    for (let t = 1; t <= jumlah; t++) {
        const tgl = new Date(y, b - 1, t)
        const iso = keIso(tgl)
        const data = peta.value[iso] || null
        out.push({
            iso,
            angka: t,
            hari: FMT_HARI.format(tgl).replace('.', ''),
            data,
            depan: iso > hariIni,
            iniHari: iso === hariIni,
            nada: nadaHari(data),
            label: kalimat(FMT_TGL.format(tgl), data, iso > hariIni),
        })
    }
    return out
})

/** Satu kalimat utuh untuk pembaca layar — manik warna tidak terbaca. */
function kalimat(tanggal, h, depan) {
    if (depan) return `${tanggal}, belum berlangsung`
    if (!h || !h.total) {
        return h?.tak_tercatat
            ? `${tanggal}, ${h.tak_tercatat} pelajaran terjadwal, tidak ada yang tercatat`
            : `${tanggal}, tidak ada pelajaran terjadwal`
    }
    const bagian = [`${h.total} sesi`, `${h.hadir + h.telat} diikuti`]
    if (h.alpha) bagian.push(`${h.alpha} tanpa keterangan`)
    if (h.izin) bagian.push(`${h.izin} izin`)
    if (h.sakit) bagian.push(`${h.sakit} sakit`)
    if (h.telat) bagian.push(`${h.telat} telat`)
    if (h.tak_tercatat) bagian.push(`${h.tak_tercatat} tidak tercatat`)
    return `${tanggal}, ${bagian.join(', ')}`
}

/**
 * Geser rel sampai hari terpilih di tengah.
 *
 * scrollLeft dihitung sendiri, BUKAN scrollIntoView(): scrollIntoView juga
 * menggulir halaman secara tegak, jadi memilih tanggal akan melompatkan
 * seluruh laporan ke posisi yang tidak diminta siapa pun.
 */
function keTengah(halus = true) {
    const el = rel.value
    if (!el || !props.terpilih) return
    const m = el.querySelector(`[data-iso="${props.terpilih}"]`)
    if (!m) return
    const kurangiGerak = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches ?? false
    el.scrollTo({
        left: m.offsetLeft - (el.clientWidth - m.offsetWidth) / 2,
        behavior: halus && !kurangiGerak ? 'smooth' : 'auto',
    })
}

onMounted(() => nextTick(() => keTengah(false)))
watch(() => [props.terpilih, props.bulan, props.hari.length], () => nextTick(() => keTengah()))
</script>

<template>
    <div ref="rel" class="rel" role="group" aria-label="Pilih tanggal laporan">
        <button v-for="m in manik" :key="m.iso" type="button"
                class="manik" :class="[`nada--${m.nada}`, { pilih: m.iso === terpilih, depan: m.depan, kini: m.iniHari }]"
                :data-iso="m.iso" :disabled="m.depan"
                :aria-pressed="m.iso === terpilih" :aria-label="m.label"
                @click="emit('pilih', m.iso)">
            <span class="manik-hari">{{ m.hari }}</span>
            <span class="manik-angka s-angka">{{ m.angka }}</span>
            <span class="manik-titik" aria-hidden="true"></span>
        </button>
    </div>
</template>

<style scoped>
.rel {
    display: flex; gap: 6px;
    margin-inline: calc(var(--gutter) * -1);
    padding: var(--s2) var(--gutter);
    overflow-x: auto; scroll-snap-type: x proximity;
    -webkit-overflow-scrolling: touch; scrollbar-width: none;
}
.rel::-webkit-scrollbar { display: none; }

.manik {
    /* 44px: rel ini kendali yang paling sering disentuh di halaman laporan. */
    flex: 0 0 auto; width: 44px; min-height: 62px;
    display: grid; gap: 1px; place-items: center; align-content: center;
    padding: var(--s2) 0; scroll-snap-align: center;
    border: 1px solid transparent; border-radius: var(--s-r);
    background: var(--s-surface); color: var(--s-text-muted);
    font: inherit; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
    transition: background-color .18s var(--ease), color .18s var(--ease);
}
.manik:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }
.manik:active { background: var(--lapis-isi); }

.manik-hari { font-size: 10px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
.manik-angka { font-size: 16px; font-weight: 800; line-height: 1.1; color: var(--s-text); }
.manik-titik {
    width: 6px; height: 6px; margin-top: 2px; border-radius: 50%;
    background: var(--s-border-kuat);
}

.manik.nada--ok .manik-titik { background: var(--s-ok); }
.manik.nada--warn .manik-titik { background: var(--s-warn); }
.manik.nada--danger .manik-titik { background: var(--s-danger); }
/* Hari tanpa sesi tercatat: manik berongga, bukan abu-abu penuh — rongga
   berarti "tidak ada kabar", bukan "kabarnya buruk". */
.manik.nada--kosong .manik-titik { background: none; box-shadow: inset 0 0 0 1.5px var(--s-border-kuat); }
.manik.nada--kosong .manik-angka { color: var(--s-text-muted); font-weight: 700; }

/* Hari yang ADA jadwalnya tapi tak satu pun tercatat. Dibedakan dari hari
   benar-benar kosong: yang satu tidak ada kabar karena memang tidak ada
   apa-apa, yang lain tidak ada kabar padahal ada empat pelajaran. */
.manik.nada--bayangan .manik-titik {
    width: 10px; height: 3px; border-radius: 2px;
    background: repeating-linear-gradient(90deg,
        var(--s-text-dekor) 0 3px, transparent 3px 5px);
}
.manik.nada--bayangan .manik-angka { color: var(--s-text-muted); }

/* Hari ini: cincin tipis, tetap terlihat walau bukan hari yang dibuka. */
.manik.kini { border-color: var(--s-border-kuat); }

.manik.pilih {
    background: var(--s-primary); border-color: transparent;
    color: rgba(255, 255, 255, .82);
    box-shadow: 0 8px 18px -10px var(--biru);
}
.manik.pilih .manik-angka { color: #fff; }
.manik.pilih .manik-titik { background: rgba(255, 255, 255, .9); box-shadow: none; }

.manik.depan { opacity: .4; cursor: default; }
.manik.depan .manik-titik { background: none; box-shadow: none; }

@media (prefers-reduced-motion: reduce) { .manik { transition: none; } }
</style>

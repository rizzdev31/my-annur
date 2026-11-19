<script setup>
/**
 * Strip tanggal satu pekan — pengganti menu 10 tile di beranda.
 *
 * Bukan hiasan: memilih tanggal memancarkan `pilih` dengan 'YYYY-MM', dan
 * beranda memakainya sebagai parameter `?bulan=` ke /api/santri/beranda
 * (endpoint itu memang sudah menerimanya). Jadi menggeser pekan ke bulan lain
 * benar-benar memuat ulang rekapnya.
 *
 * Pekan dimulai Ahad mengikuti rancangan, dan nama harinya "Ahd" — istilah
 * yang dipakai di seluruh sistem ini, bukan "Min".
 */
import { ref, computed } from 'vue'
import Ikon from './Ikon.vue'

const emit = defineEmits(['pilih'])

const NAMA_HARI = ['Ahd', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab']
const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']

const nolkan = (d) => { const x = new Date(d); x.setHours(0, 0, 0, 0); return x }
const geser = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x }
const mulaiPekan = (d) => nolkan(geser(d, -new Date(d).getDay()))
const kunci = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`

const hariIni = nolkan(new Date())
const terpilih = ref(nolkan(new Date()))
const awalPekan = ref(mulaiPekan(new Date()))

const hari = computed(() => Array.from({ length: 7 }, (_, i) => geser(awalPekan.value, i)))

// Kalau satu pekan menyeberang bulan, keduanya ditulis — menulis hanya bulan
// hari pertama akan menyesatkan di pekan peralihan.
const labelBulan = computed(() => {
    const a = hari.value[0], z = hari.value[6]
    return a.getMonth() === z.getMonth()
        ? `${NAMA_BULAN[a.getMonth()]} ${a.getFullYear()}`
        : `${NAMA_BULAN[a.getMonth()].slice(0, 3)} – ${NAMA_BULAN[z.getMonth()].slice(0, 3)} ${z.getFullYear()}`
})

const sama = (a, b) => a.getTime() === b.getTime()

function pilih(d) {
    const bulanLama = kunci(terpilih.value)
    terpilih.value = d
    if (kunci(d) !== bulanLama) emit('pilih', kunci(d))
}
function pindahPekan(n) {
    awalPekan.value = geser(awalPekan.value, n)
}
</script>

<template>
    <section class="tanggal">
        <div class="tanggal-kartu s-kartu">
            <div class="tanggal-kepala">
                <h2 class="s-angka">{{ labelBulan }}</h2>
                <div class="tanggal-nav">
                    <button type="button" aria-label="Pekan sebelumnya" @click="pindahPekan(-7)">
                        <Ikon nama="chevron-left" />
                    </button>
                    <button type="button" aria-label="Pekan berikutnya" @click="pindahPekan(7)">
                        <Ikon nama="chevron-right" />
                    </button>
                </div>
            </div>

            <div class="tanggal-hari" role="group" aria-label="Pilih tanggal">
                <button v-for="d in hari" :key="d.getTime()" type="button" class="hari"
                        :aria-pressed="sama(d, terpilih)" @click="pilih(d)">
                    <span class="hari-nama">{{ NAMA_HARI[d.getDay()] }}</span>
                    <span class="hari-angka">{{ String(d.getDate()).padStart(2, '0') }}</span>
                    <span class="sembunyi-visual">
                        {{ d.getDate() }} {{ NAMA_BULAN[d.getMonth()] }} {{ d.getFullYear() }}{{ sama(d, hariIni) ? ', hari ini' : '' }}
                    </span>
                    <span v-if="sama(d, hariIni)" class="hari-titik" aria-hidden="true"></span>
                </button>
            </div>
        </div>
    </section>
</template>

<style scoped>
.tanggal { position: relative; z-index: 1; margin: -36px var(--gutter) 0; }
.tanggal-kartu {
    border-radius: var(--s-r-xl);
    /* 36px tersisip ke balik kartu + 50px dorongan = 14px ruang bersih. */
    padding: 50px var(--s4) var(--s4);
    box-shadow: var(--bayang-2), var(--kaca-kilau);
}
.tanggal-kepala {
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3); margin-bottom: var(--s3);
}
.tanggal-kepala h2 {
    margin: 0; font-size: var(--f-judul); font-weight: 800;
    letter-spacing: -.02em; color: var(--s-text);
}
.tanggal-nav { display: flex; gap: var(--s2); flex: 0 0 auto; }
/* Lingkarannya 36px seperti rancangan, tapi kotak tombolnya 44px demi ambang
   sentuh — lingkarannya digambar pseudo-element di tengahnya. */
.tanggal-nav button {
    position: relative; width: 44px; height: 44px;
    display: grid; place-items: center;
    border: 0; padding: 0; background: transparent;
    color: var(--s-text-muted); cursor: pointer;
    transition: transform .15s var(--ease), color .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.tanggal-nav button::before {
    content: "";
    position: absolute; left: 50%; top: 50%;
    width: 36px; height: 36px; margin: -18px 0 0 -18px;
    border: 1px solid var(--s-border); border-radius: 50%;
    transition: background .2s var(--ease);
}
.tanggal-nav button:active { transform: scale(.9); }
.tanggal-nav button:active::before { background: var(--lapis-isi); }
.tanggal-nav :deep(.ikon) { position: relative; width: calc(var(--ikon) - 3px); height: calc(var(--ikon) - 3px); }

/* minmax(44px,…) menjaga ambang sentuh: kalau tujuh kolom tidak muat (±320px)
   barisnya menggeser, bukan menyusut jadi target yang mustahil dipencet. */
.tanggal-hari {
    display: grid; grid-template-columns: repeat(7, minmax(44px, 1fr));
    gap: var(--s1);
    overflow-x: auto; scrollbar-width: none;
    margin-inline: calc(var(--s1) * -1); padding-inline: var(--s1);
}
.tanggal-hari::-webkit-scrollbar { display: none; }

.hari {
    position: relative;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    gap: 3px; min-height: 56px; padding: var(--s2) 0;
    border: 0; border-radius: 999px; background: transparent;
    color: var(--s-text-muted); cursor: pointer;
    transition: transform .18s var(--ease), color .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.hari::before {
    content: ""; position: absolute; inset: 0; z-index: 0;
    border-radius: inherit;
    background: var(--lapis-isi);
    box-shadow: inset 0 0 0 1px var(--lapis-tepi);
    opacity: 0; transition: opacity .18s var(--ease);
}
.hari > * { position: relative; z-index: 1; }
@media (hover: hover) and (pointer: fine) { .hari:hover::before { opacity: 1; } }
.hari:active { transform: scale(.94); }
.hari:active::before { opacity: 1; }
.hari-nama { font-size: var(--f-label); font-weight: 600; letter-spacing: .02em; }
.hari-angka { font-size: 15px; font-weight: 700; font-variant-numeric: tabular-nums; }
/* Hari ini ditandai titik, BUKAN hanya warna — aturan color-not-only. */
.hari-titik {
    position: absolute; bottom: 7px; left: 50%; margin-left: -2px;
    width: 4px; height: 4px; border-radius: 50%; background: var(--s-primary);
}
.hari[aria-pressed="true"] {
    color: #fff;
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, .28), 0 6px 16px -8px rgba(1, 41, 171, .8);
}
.hari[aria-pressed="true"] .hari-titik { background: #fff; }
.hari[aria-pressed="true"]::before { background: rgba(255, 255, 255, .16); box-shadow: none; }
</style>

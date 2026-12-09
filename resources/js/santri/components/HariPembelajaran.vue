<script setup>
/**
 * Satu hari pembelajaran: jadwalnya, dan hasilnya.
 *
 * Inilah jawaban yang dicari wali lebih dulu daripada rekap sebulan.
 * "86% bulan ini" tidak memberi tahu apa pun yang bisa ditindaklanjuti
 * malam itu juga; "Selasa kemarin dua jam pertama kosong tanpa
 * keterangan" memberi tahu.
 *
 * Susunannya linimasa berurutan jam — sama dengan urutan hari anaknya
 * berjalan, bukan urutan abjad mata pelajaran. Jamnya ada di kolom kiri
 * sebagai gutter supaya mata bisa menuruni waktu tanpa membaca isi.
 */
import { computed } from 'vue'
import Ikon from './Ikon.vue'
import Cincin from './Cincin.vue'
import { statusLabel, statusNada, nadaHari } from '../status'

const props = defineProps({
    /** Satu entri `per_hari`, atau null kalau hari itu tidak punya sesi. */
    hari: { type: Object, default: null },
    /** ISO hari yang dibuka — dipakai menamai hari yang kosong. */
    iso: { type: String, default: '' },
    sumbu: { type: String, required: true },     // 'mapel' | 'kegiatan'
    materi: { type: Boolean, default: false },
    memuat: { type: Boolean, default: false },
})

const FMT_PANJANG = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long', day: 'numeric', month: 'long', year: 'numeric',
})

/* Hari kosong tidak punya label dari server, jadi dirakit di sini dari
   ISO-nya. Dibaca sebagai waktu setempat (bukan Date('YYYY-MM-DD') yang
   ditafsirkan UTC dan memundurkan tanggalnya di WIB). */
const judul = computed(() => {
    if (props.hari?.label) return props.hari.label
    const [y, b, t] = String(props.iso).split('-').map(Number)
    if (!y) return ''
    return FMT_PANJANG.format(new Date(y, b - 1, t))
})

const nada = computed(() => nadaHari(props.hari))
const ikut = computed(() => (props.hari?.hadir ?? 0) + (props.hari?.telat ?? 0))

/** Hanya status yang ADA isinya yang jadi pil. Nol bukan kabar. */
const rincian = computed(() => {
    const h = props.hari
    if (!h) return []
    return ['telat', 'izin', 'sakit', 'alpha']
        .filter((k) => h[k] > 0)
        .map((k) => ({ kode: k, nilai: h[k], label: statusLabel(k), nada: statusNada(k) }))
})
</script>

<template>
    <section class="s-panel panel" aria-live="polite">
        <span class="s-panel-kilap" aria-hidden="true"></span>

        <header class="kepala">
            <div class="kepala-teks">
                <p class="s-label kepala-ket">Laporan harian</p>
                <h2 class="kepala-tanggal">{{ judul }}</h2>
            </div>

            <!-- Cincin hanya kalau ADA sesi tercatat. Hari yang seluruh
                 jadwalnya tidak terisi punya baris, tapi tidak punya persen:
                 0% di situ akan terbaca sebagai "anaknya bolos sehari". -->
            <Cincin v-if="hari?.total" :persen="hari.persen" :nada="nada === 'kosong' ? 'merek' : nada" :ukuran="58" :tebal="6">
                <span class="cincin-angka s-angka">{{ hari.persen }}</span>
            </Cincin>
        </header>

        <!-- ── Memuat: tinggi dijaga supaya laporan tidak melompat ── -->
        <div v-if="memuat" class="rangka" aria-hidden="true">
            <span v-for="n in 3" :key="n" class="rangka-baris"></span>
        </div>

        <!-- ── Hari tanpa jadwal sama sekali ──
             Kalimatnya sengaja diperbarui: dulu berbunyi "mungkin libur,
             atau jurnalnya belum diisi guru" karena jadwal yang tak terisi
             memang hilang dari laporan. Sekarang jadwal seperti itu tampil
             sebagai baris bayangan, jadi layar kosong di sini benar-benar
             berarti tidak ada pelajaran yang dijadwalkan — diukur: 33 dari
             33 slot terjadwal selalu punya baris sesi. -->
        <div v-else-if="!hari" class="kosong">
            <Ikon nama="calendar-days" />
            <template v-if="sumbu === 'mapel'">
                <p class="s-body-kuat">Tidak ada pelajaran terjadwal</p>
                <p class="ket">Hari libur atau akhir pekan. Hari tanpa jadwal tidak pernah dihitung sebagai ketidakhadiran.</p>
            </template>
            <!-- Kegiatan pesantren tidak punya baris bayangan: tidak ada
                 "jadwal kegiatan" yang bisa dibandingkan, yang ada hanya
                 catatan petugas. Jadi kalimatnya tidak boleh menjanjikan
                 kepastian yang sama dengan laporan sekolah. -->
            <template v-else>
                <p class="s-body-kuat">Belum ada kegiatan tercatat</p>
                <p class="ket">Petugas belum mencatat kegiatan pada hari ini. Hari tanpa catatan tidak dihitung sebagai ketidakhadiran.</p>
            </template>
        </div>

        <template v-else>
            <p class="ikhtisar">
                <template v-if="hari.total">
                    <b class="s-angka">{{ ikut }}</b> dari <b class="s-angka">{{ hari.total }}</b> sesi diikuti
                </template>
                <template v-else>Tidak ada sesi yang tercatat hari ini</template>
            </p>
            <div v-if="rincian.length || hari.tak_tercatat" class="s-pil-baris">
                <span v-for="r in rincian" :key="r.kode" class="s-pil" :class="`nada--${r.nada}`">
                    {{ r.nilai }} {{ r.label.toLowerCase() }}
                </span>
                <!-- Jumlah jadwal yang tidak menghasilkan catatan. Bukan
                     kehadiran maupun ketidakhadiran, jadi tidak diberi nada
                     peringatan — ini kabar tentang pencatatan, bukan tentang
                     anaknya. -->
                <span v-if="hari.tak_tercatat" class="s-pil">{{ hari.tak_tercatat }} tidak tercatat</span>
            </div>

            <!-- ── Linimasa: jadwal hari itu, berurutan jam ── -->
            <ol class="linimasa">
                <li v-for="(s, i) in hari.sesi" :key="i" class="sesi" :class="{ 'sesi--bayangan': s.bayangan }">
                    <span class="sesi-jam s-angka">{{ s.mulai || '—' }}</span>
                    <span class="sesi-rel" aria-hidden="true">
                        <span class="sesi-titik" :class="s.bayangan ? 'titik--bayangan' : `nada--${statusNada(s.status)}`"></span>
                    </span>
                    <div class="sesi-isi">
                        <p class="sesi-kepala">
                            <b class="sesi-nama">{{ s[sumbu] }}</b>
                            <!-- Sesi bayangan memakai KEADAANNYA, bukan status
                                 kehadiran: anaknya tidak hadir maupun absen di
                                 sesi yang tidak pernah dicatat. -->
                            <span v-if="s.bayangan" class="s-pil pil--bayangan">{{ s.keadaan }}</span>
                            <span v-else class="s-pil" :class="`nada--${statusNada(s.status)}`">{{ statusLabel(s.status) }}</span>
                            <!-- Penanda blok hanya untuk pelajaran pesantren
                                 malam: "Bahasa Arab pukul 20.00" tidak bisa
                                 dibedakan dari Bahasa Arab sekolah tanpa ini.
                                 Sesi Qur'an tidak diberi penanda karena nama
                                 pelajarannya sudah "Tahfidz"/"Tahsin". -->
                            <span v-if="s.blok === 'pesantren'" class="sesi-blok">Pesantren</span>
                        </p>
                        <p class="sesi-meta">
                            <span v-if="s.guru && s.guru !== '—'">{{ s.guru }}</span>
                            <span v-if="s.jam">{{ s.jam }}</span>
                            <span v-if="materi && s.jp">{{ s.jp }} JP</span>
                        </p>
                        <p v-if="materi && s.materi" class="sesi-materi">{{ s.materi }}</p>
                        <!-- Baris "belum dicatat" HANYA untuk sesi yang memang
                             mencatat materi. Sesi Tahfidz/Tahsin tidak, dan
                             tanpa penjaga ini tiap hari akan memuat dua
                             tuduhan palsu kepada guru Qur'an. -->
                        <p v-else-if="materi && s.materi_berlaku !== false"
                           class="sesi-materi sesi-materi--kosong">Materi belum dicatat guru</p>
                        <p v-if="s.catatan" class="sesi-catatan">
                            <Ikon nama="file-text" /> {{ s.catatan }}
                        </p>
                    </div>
                </li>
            </ol>
        </template>
    </section>
</template>

<style scoped>
.panel { padding: var(--s4) var(--s4) var(--s5); }

.kepala { display: flex; align-items: center; gap: var(--s3); }
.kepala-teks { flex: 1 1 auto; min-width: 0; }
.kepala-ket { margin: 0; color: var(--s-text-muted); }
.kepala-tanggal {
    margin: 2px 0 0; font-size: var(--f-judul); font-weight: 800;
    line-height: 1.25; color: var(--s-text); letter-spacing: -.01em;
}
.cincin-angka { font-size: 15px; font-weight: 800; color: var(--s-text); }

.ikhtisar { margin: var(--s4) 0 0; font-size: var(--f-kecil); color: var(--s-text-muted); }
.ikhtisar b { font-size: var(--f-sedang); font-weight: 800; color: var(--s-text); }
.s-pil-baris { margin-top: var(--s2); }

/* ── Linimasa ──────────────────────────────────────────────────────────── */
.linimasa {
    list-style: none; margin: var(--s4) 0 0; padding: var(--s4) 0 0;
    border-top: 1px solid var(--s-border);
    display: flex; flex-direction: column; gap: var(--s4);
}
.sesi { position: relative; display: grid; grid-template-columns: 42px 12px minmax(0, 1fr); gap: var(--s3); }
.sesi-jam { font-size: var(--f-label); font-weight: 700; color: var(--s-text-muted); padding-top: 1px; }

/* Garis penghubung antarsesi: bentuk yang membuat deretan ini terbaca
   sebagai satu hari yang mengalir, bukan empat kartu yang kebetulan
   bertumpuk. Tidak digambar setelah sesi terakhir. */
.sesi-rel { position: relative; display: block; }
.sesi-titik {
    position: absolute; top: 3px; left: 1px;
    width: 10px; height: 10px; border-radius: 50%;
    background: var(--s-border-kuat);
    box-shadow: 0 0 0 3px var(--s-surface);
}
.sesi:not(:last-child) .sesi-rel::after {
    content: ''; position: absolute; left: 5px; top: 17px;
    bottom: calc(var(--s4) * -1); width: 2px; border-radius: 2px;
    background: var(--s-border);
}
.sesi-titik.nada--ok { background: var(--s-ok); }
.sesi-titik.nada--warn { background: var(--s-warn); }
.sesi-titik.nada--info { background: var(--s-info); }
.sesi-titik.nada--danger { background: var(--s-danger); }

.sesi-isi { min-width: 0; }
.sesi-kepala { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0; }
.sesi-nama { font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
/* ── Sesi bayangan ──
   Jadwal yang tidak meninggalkan catatan apa pun. Digambar meredup dengan
   titik berongga dan garis putus-putus: hadir di harinya supaya jadwalnya
   utuh, tapi jelas bukan baris kehadiran. */
.sesi--bayangan .sesi-nama { color: var(--s-text-muted); font-weight: 600; }
.sesi--bayangan .sesi-jam { color: var(--s-text-dekor); }
.titik--bayangan {
    background: none !important;
    box-shadow: 0 0 0 3px var(--s-surface), inset 0 0 0 1.5px var(--s-border-kuat) !important;
}
.pil--bayangan {
    background: var(--s-surface-2); color: var(--s-text-muted);
    border: 1px dashed var(--s-border-kuat);
}
.sesi-blok {
    padding: 1px 7px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700;
    background: var(--lapis-isi); color: var(--s-primary);
}
.sesi-meta {
    display: flex; flex-wrap: wrap; gap: 4px 10px;
    margin: 2px 0 0; font-size: var(--f-label); color: var(--s-text-muted);
}
.sesi-materi { margin: 5px 0 0; font-size: var(--f-kecil); color: var(--s-text); line-height: 1.5; }
.sesi-materi--kosong { color: var(--s-text-muted); font-style: italic; }
.sesi-catatan {
    display: flex; align-items: flex-start; gap: 5px;
    margin: 6px 0 0; padding: 6px 9px; border-radius: var(--s-r-sm);
    background: var(--lapis-isi); font-size: var(--f-label);
    color: var(--s-text-muted); line-height: 1.45;
}
.sesi-catatan :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; margin-top: 1px; }

/* ── Kosong & memuat ───────────────────────────────────────────────────── */
.kosong { margin-top: var(--s4); padding: var(--s5) var(--s3) var(--s3); text-align: center; }
.kosong :deep(.ikon) { width: 26px; height: 26px; color: var(--s-text-muted); margin-bottom: var(--s2); }
.kosong p { margin: 0; }
.ket { margin-top: 4px !important; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }

.rangka { margin-top: var(--s4); display: flex; flex-direction: column; gap: var(--s4); }
.rangka-baris {
    display: block; height: 46px; border-radius: var(--s-r);
    background: var(--lapis-isi);
    animation: kedip 1.4s var(--ease) infinite;
}
@keyframes kedip { 50% { opacity: .55; } }
@media (prefers-reduced-motion: reduce) { .rangka-baris { animation: none; } }
</style>

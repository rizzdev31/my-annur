<script setup>
/**
 * Agenda Santri — layar wali.
 *
 * Isinya satu hal yang harus benar: QR yang dipindai petugas. Semua
 * keputusan lain (siapa terundang, apa arti pemindaian, telat atau tidak)
 * sudah diputuskan peladen; layar ini tidak menghitung apa pun sendiri.
 *
 * QR digambar BESAR dan berlatar putih pekat apa pun temanya. Mode gelap
 * yang membalik warna QR membuatnya gagal dibaca banyak pemindai, dan
 * kegagalan itu terjadi tepat di depan meja petugas saat antrean panjang.
 */
import { ref, computed, onMounted } from 'vue'
import QRCode from 'qrcode'
import api from '../api'
import Ikon from '../components/Ikon.vue'

const memuat = ref(true)
const galat = ref(false)
const aktif = ref([])
const riwayat = ref([])
const gambarQr = ref({})      // { [agendaId]: dataURL }
const terbuka = ref(null)     // agenda yang QR-nya ditampilkan penuh

async function muat() {
    memuat.value = true
    galat.value = false
    try {
        const r = (await api.get('/agenda')).data
        aktif.value = r.aktif ?? []
        riwayat.value = r.riwayat ?? []
        await gambarkanQr(aktif.value)
    } catch (_) {
        galat.value = true
    } finally {
        memuat.value = false
    }
}
onMounted(muat)

/** Gambar QR sekali per agenda, simpan sebagai data URL. */
async function gambarkanQr(daftar) {
    for (const a of daftar) {
        if (!a.qr || gambarQr.value[a.id]) continue
        try {
            gambarQr.value[a.id] = await QRCode.toDataURL(a.qr, {
                margin: 1,
                width: 512,
                errorCorrectionLevel: 'M',
                // Dipaksa hitam-putih, bukan warna tema — lihat catatan di atas.
                color: { dark: '#000000', light: '#FFFFFF' },
            })
        } catch (_) { /* satu QR gagal tidak boleh menjatuhkan halaman */ }
    }
}

function bukaQr(a) {
    terbuka.value = a
    document.body.style.overflow = 'hidden'
}
function tutupQr() {
    terbuka.value = null
    document.body.style.overflow = ''
}

/** Kalimat keadaan — ditulis, bukan hanya diwarnai. */
function keadaan(a) {
    if (a.status === 'hadir') return { teks: `Hadir pukul ${a.waktu.hadir}`, nada: 'ok' }
    if (a.status === 'kembali') {
        return a.terlambat_teks
            ? { teks: `Kembali ${a.waktu.kembali} · terlambat ${a.terlambat_teks}`, nada: 'telat' }
            : { teks: `Selesai · kembali pukul ${a.waktu.kembali}`, nada: 'ok' }
    }
    if (a.status === 'dijemput') {
        return {
            teks: `Dijemput pukul ${a.waktu.jemput}` +
                (a.batas_kembali ? ` · kembalikan sebelum ${a.batas_kembali}` : ''),
            nada: 'jalan',
        }
    }
    if (a.status === 'tidak_hadir') return { teks: 'Tidak hadir', nada: 'alpa' }
    return { teks: 'Belum dipindai petugas', nada: 'nanti' }
}

/** Langkah berikutnya untuk wali — kalimat perintah, bukan status. */
function arahan(a) {
    if (!a.penjengukan) {
        return a.status === 'hadir' ? null : 'Tunjukkan QR ini kepada petugas saat tiba di lokasi.'
    }
    if (a.status === 'diundang') return 'Tunjukkan QR saat menjemput ananda.'
    if (a.status === 'dijemput') return 'Tunjukkan QR lagi saat mengembalikan ananda.'
    return null
}

const adaAktif = computed(() => aktif.value.length > 0)
</script>

<template>
    <div class="agenda">
        <div v-if="memuat" class="bagian">
            <div class="s-kartu keadaan-kosong"><p class="s-kecil">Memuat agenda…</p></div>
        </div>

        <div v-else-if="galat" class="bagian">
            <div class="s-kartu keadaan-kosong">
                <p class="s-body-kuat">Gagal memuat agenda</p>
                <p class="s-kecil">Periksa koneksi, lalu coba lagi.</p>
                <button type="button" class="ulang s-tap" @click="muat">Coba lagi</button>
            </div>
        </div>

        <template v-else>
            <!-- ══ Agenda berjalan ══ -->
            <section v-if="adaAktif" class="bagian">
                <p class="s-label judul">Agenda Berjalan</p>

                <article v-for="a in aktif" :key="a.id" class="s-kartu kartu">
                    <div class="kartu-kepala">
                        <span class="jenis" :class="a.penjengukan ? 'jenis--jenguk' : 'jenis--undang'">
                            {{ a.penjengukan ? 'Penjengukan' : 'Undangan' }}
                        </span>
                        <h2>{{ a.judul }}</h2>
                    </div>

                    <ul class="rinci">
                        <li><Ikon nama="calendar-days" /> {{ a.tanggal_teks }}</li>
                        <li v-if="a.jam_mulai">
                            <Ikon nama="clock" />
                            {{ a.jam_mulai }}<span v-if="a.jam_selesai"> – {{ a.jam_selesai }}</span>
                        </li>
                        <li v-if="a.lokasi"><Ikon nama="map-pin" /> {{ a.lokasi }}</li>
                        <li v-if="a.penjengukan && a.batas_kembali" class="rinci--tegas">
                            <Ikon nama="hourglass" /> Batas kembali {{ a.batas_kembali }}
                        </li>
                    </ul>

                    <p v-if="a.deskripsi" class="deskripsi">{{ a.deskripsi }}</p>

                    <p class="status" :class="`status--${keadaan(a).nada}`">
                        <Ikon :nama="keadaan(a).nada === 'ok' ? 'check'
                                   : keadaan(a).nada === 'telat' ? 'circle-alert'
                                   : keadaan(a).nada === 'jalan' ? 'clock' : 'info'" />
                        {{ keadaan(a).teks }}
                    </p>

                    <!-- QR hanya selama masih ada yang perlu dipindai. -->
                    <button v-if="a.qr && gambarQr[a.id] && arahan(a)" type="button"
                            class="qr-tombol" @click="bukaQr(a)">
                        <img :src="gambarQr[a.id]" alt="" class="qr-kecil">
                        <span class="qr-teks">
                            <b>Tunjukkan QR</b>
                            <small>{{ arahan(a) }}</small>
                        </span>
                        <Ikon nama="chevron-right" />
                    </button>
                </article>
            </section>

            <div v-else class="bagian">
                <div class="s-kartu keadaan-kosong">
                    <span class="kosong-ikon"><Ikon nama="calendar-days" /></span>
                    <p class="s-body-kuat">Belum ada agenda</p>
                    <p class="s-kecil">Undangan kegiatan dan penjengukan akan muncul di sini.</p>
                </div>
            </div>

            <!-- ══ Riwayat ══ -->
            <section v-if="riwayat.length" class="bagian">
                <p class="s-label judul">Riwayat</p>
                <ul class="s-kartu daftar-riwayat">
                    <li v-for="a in riwayat" :key="a.id">
                        <span class="riw-isi">
                            <b>{{ a.judul }}</b>
                            <small>{{ a.tanggal_teks }}</small>
                        </span>
                        <span class="riw-status" :class="`status--${keadaan(a).nada}`">
                            {{ keadaan(a).teks }}
                        </span>
                    </li>
                </ul>
            </section>
        </template>

        <!-- ══ QR penuh layar ══ -->
        <Teleport to="body">
            <Transition name="qr">
                <div v-if="terbuka" class="tirai" @click.self="tutupQr">
                    <div class="lembar" role="dialog" aria-modal="true" :aria-label="`QR ${terbuka.judul}`">
                        <button type="button" class="tutup" @click="tutupQr" aria-label="Tutup">
                            <Ikon nama="x" />
                        </button>

                        <p class="lembar-judul">{{ terbuka.judul }}</p>
                        <p class="lembar-arah">{{ arahan(terbuka) }}</p>

                        <!-- Latar putih pekat dipaksa di sini, bukan diwarisi tema. -->
                        <div class="qr-besar">
                            <img :src="gambarQr[terbuka.id]" :alt="`Kode QR untuk ${terbuka.judul}`">
                        </div>

                        <p class="lembar-ket">
                            Tunjukkan kode ini kepada petugas. Jangan dibagikan kepada orang lain.
                        </p>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.bagian { padding-inline: var(--gutter); margin-top: var(--s5); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }

.keadaan-kosong { padding: var(--s6) var(--s5); text-align: center; display: grid; gap: var(--s2); justify-items: center; }
.kosong-ikon {
    width: 44px; height: 44px; display: grid; place-items: center;
    border-radius: 999px; background: var(--lapis-isi); color: var(--s-primary);
}
.kosong-ikon :deep(.ikon) { width: 22px; height: 22px; }
.ulang {
    margin-top: var(--s2); padding: 10px 18px; border: 0; border-radius: var(--s-r);
    background: var(--s-primary); color: var(--s-primary-ink); font-weight: 700; cursor: pointer;
}

/* ── Kartu agenda ───────────────────────────────────────────────────── */
.kartu { padding: var(--s4); display: grid; gap: var(--s3); margin-bottom: var(--s3); }
.kartu-kepala { display: grid; gap: 6px; }
.jenis {
    justify-self: start; padding: 3px 10px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 800; letter-spacing: .02em;
}
.jenis--jenguk { background: var(--s-accent-soft); color: var(--s-accent-soft-ink); }
.jenis--undang { background: var(--s-primary-soft); color: var(--s-primary-soft-ink); }
.kartu-kepala h2 {
    margin: 0; font-size: var(--f-judul); font-weight: 800;
    letter-spacing: -.02em; line-height: 1.3; color: var(--s-text);
}

.rinci { list-style: none; margin: 0; padding: 0; display: grid; gap: 6px; }
.rinci li {
    display: flex; align-items: center; gap: var(--s2);
    font-size: var(--f-kecil); color: var(--s-text-muted);
}
.rinci :deep(.ikon) { width: 15px; height: 15px; flex: 0 0 auto; }
.rinci--tegas { color: var(--s-accent-soft-ink); font-weight: 700; }

.deskripsi {
    margin: 0; font-size: var(--f-kecil); line-height: 1.55;
    color: var(--s-text); white-space: pre-line;
}

.status {
    margin: 0; display: flex; align-items: center; gap: var(--s2);
    padding: 10px var(--s3); border-radius: var(--s-r);
    font-size: var(--f-kecil); font-weight: 700;
}
.status :deep(.ikon) { width: 15px; height: 15px; flex: 0 0 auto; }
.status--ok    { background: var(--s-ok-soft);     color: var(--s-ok-ink); }
.status--telat { background: var(--s-danger-soft); color: var(--s-danger-ink); }
.status--jalan { background: var(--s-accent-soft); color: var(--s-accent-soft-ink); }
.status--alpa  { background: var(--s-danger-soft); color: var(--s-danger-ink); }
.status--nanti { background: var(--lapis-isi);     color: var(--s-text-muted); }

.qr-tombol {
    display: grid; grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center; gap: var(--s3);
    width: 100%; padding: var(--s3); min-height: 64px;
    border: 1px solid var(--s-border); border-radius: var(--s-r);
    background: var(--s-surface); cursor: pointer; text-align: left;
    -webkit-tap-highlight-color: transparent;
}
.qr-kecil { width: 46px; height: 46px; border-radius: 6px; background: #fff; padding: 2px; }
.qr-teks { min-width: 0; display: grid; gap: 2px; }
.qr-teks b { font-size: var(--f-sedang); color: var(--s-text); }
.qr-teks small { font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.35; }

/* ── Riwayat ────────────────────────────────────────────────────────── */
.daftar-riwayat { list-style: none; margin: 0; padding: var(--s2) 0; }
.daftar-riwayat li {
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3); padding: var(--s3) var(--s4);
}
.daftar-riwayat li + li { border-top: 1px solid var(--s-border); }
.riw-isi { min-width: 0; display: grid; }
.riw-isi b { font-size: var(--f-sedang); color: var(--s-text); }
.riw-isi small { font-size: var(--f-label); color: var(--s-text-muted); }
.riw-status {
    flex: 0 0 auto; padding: 4px 10px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700; text-align: right;
}

/* ── QR penuh ───────────────────────────────────────────────────────── */
.tirai {
    position: fixed; inset: 0; z-index: 95;
    display: grid; place-items: center; padding: var(--s5);
    background: rgba(2, 10, 35, .72); backdrop-filter: blur(3px);
}
.lembar {
    position: relative; width: 100%; max-width: 380px;
    background: var(--s-surface); border-radius: var(--s-r-xl);
    padding: var(--s6) var(--s5) var(--s5);
    display: grid; gap: var(--s3); justify-items: center; text-align: center;
}
.tutup {
    position: absolute; top: 10px; right: 10px;
    width: 36px; height: 36px; border: 0; border-radius: 999px;
    display: grid; place-items: center; cursor: pointer;
    background: var(--lapis-isi); color: var(--s-text-muted);
}
.lembar-judul { margin: 0; font-size: var(--f-judul); font-weight: 800; color: var(--s-text); }
.lembar-arah { margin: 0; font-size: var(--f-kecil); color: var(--s-text-muted); line-height: 1.45; }
.qr-besar {
    /* Putih pekat, selalu — pemindai gagal membaca QR yang terbalik warnanya. */
    background: #fff; padding: var(--s3); border-radius: var(--s-r);
    width: 100%; max-width: 280px;
}
.qr-besar img { display: block; width: 100%; height: auto; }
.lembar-ket { margin: 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45; }

.qr-enter-active, .qr-leave-active { transition: opacity .2s var(--ease); }
.qr-enter-from, .qr-leave-to { opacity: 0; }

@media (prefers-reduced-motion: reduce) {
    .qr-enter-active, .qr-leave-active { transition: none; }
}
</style>

<script setup>
/**
 * Wadah "Untuk Ananda" — pengumuman yang disasarkan ke santri ini, baik
 * personal maupun lewat kelas/jenjangnya.
 *
 * Dibedakan tegas dari pengumuman umum, dan itu bukan soal selera:
 * tagihan pembayaran, panggilan wali, dan surat pribadi tidak boleh
 * tenggelam di antara pamflet kegiatan. Wadahnya memakai warna aksen emas
 * (bukan biru seperti seluruh halaman), judulnya menyebut ananda, dan yang
 * belum dibaca diberi titik — tiga penanda yang berbeda, bukan warna saja
 * (aturan "jangan sampaikan makna lewat warna saja").
 *
 * Tanda baca dikirim saat pengumuman DIBUKA, bukan saat kartunya terlihat:
 * yang dicatat harus "wali benar-benar membacanya", karena angka itulah
 * yang dipakai admin untuk tahu tagihan mana yang belum sampai.
 */
import { ref, onMounted } from 'vue'
import { pengumuman } from '../store/pengumuman'
import Ikon from './Ikon.vue'

const terbuka = ref(null)

onMounted(() => pengumuman.muat())

function buka(p) {
    terbuka.value = p
    pengumuman.tandaiDibaca(p.id)
    document.body.style.overflow = 'hidden'
}
function tutup() {
    terbuka.value = null
    document.body.style.overflow = ''
}
function unduh(p) {
    if (p?.file_url) window.open(p.file_url, '_blank', 'noopener')
}

const potong = (t, n = 90) => {
    const b = String(t || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
    return b.length > n ? b.slice(0, n).trimEnd() + '…' : b
}
</script>

<template>
    <section v-if="pengumuman.khusus.length" class="bagian">
        <div class="kepala">
            <span class="kepala-ikon"><Ikon nama="mail" /></span>
            <div class="kepala-teks">
                <h2>Untuk Ananda</h2>
                <p>Informasi yang ditujukan khusus, bukan pengumuman umum</p>
            </div>
            <span v-if="pengumuman.khususBelum" class="lencana-belum">
                {{ pengumuman.khususBelum }} baru
            </span>
        </div>

        <!-- Satu panel berisi beberapa baris, bukan satu kartu per
             pengumuman: daftar bergaya kotak masuk membuat "belum dibaca"
             bisa dibedakan dengan latar barisnya sendiri — penanda yang
             mustahil terbaca kalau setiap baris sudah punya kotak, tepi,
             dan bayangannya masing-masing.

             Catatan bug yang ikut terbetulkan: kartu lama menulis
             `box-shadow: inset 3px 0 0 ..., var(--s-bayang)` padahal token
             bernama --bayang-1. Satu var() yang tidak ada membatalkan SELURUH
             properti, jadi garis aksen di tepi kiri yang dijanjikan komentarnya
             tidak pernah sekali pun tergambar. -->
        <div class="s-panel">
            <span class="s-panel-kilap" aria-hidden="true"></span>
            <ul class="daftar">
                <li v-for="p in pengumuman.khusus" :key="p.id">
                    <button type="button" class="s-baris s-baris--tanda"
                            :class="{ 'baris--belum': !p.sudah_dibaca }" @click="buka(p)">
                        <span class="tanda" aria-hidden="true"></span>

                        <span class="s-baris-isi">
                            <span class="baris-atas">
                                <b class="judul">{{ p.judul || 'Pengumuman' }}</b>
                                <!-- Status belum dibaca ditulis, tidak hanya diwarnai. -->
                                <span v-if="!p.sudah_dibaca" class="s-pil nada--aksen">Belum dibaca</span>
                            </span>

                            <span v-if="p.isi" class="cuplikan">{{ potong(p.isi) }}</span>

                            <span class="kaki">
                                <span v-if="p.tanggal" class="waktu">
                                    <Ikon nama="calendar-days" /> {{ p.tanggal }}
                                </span>
                                <span v-if="p.file_url || p.gambar_url" class="lampiran">
                                    <Ikon :nama="p.file_url ? 'file-text' : 'image'" />
                                    {{ p.file_url ? (p.nama_file || 'Berkas') : 'Gambar' }}
                                </span>
                            </span>
                        </span>

                        <Ikon nama="chevron-right" class="s-baris-panah" />
                    </button>
                </li>
            </ul>
        </div>
    </section>

    <!-- ══ Lembar rincian ══ -->
    <Teleport to="body">
        <Transition name="lembar">
            <div v-if="terbuka" class="tirai" @click.self="tutup">
                <div class="lembar" role="dialog" aria-modal="true"
                     :aria-label="terbuka.judul || 'Pengumuman'">
                    <div class="lembar-kepala">
                        <span class="lembar-cip">Untuk Ananda</span>
                        <button type="button" class="tutup" @click="tutup" aria-label="Tutup">
                            <Ikon nama="x" />
                        </button>
                    </div>

                    <div class="lembar-isi">
                        <h3>{{ terbuka.judul || 'Pengumuman' }}</h3>
                        <p v-if="terbuka.tanggal" class="lembar-waktu">
                            <Ikon nama="calendar-days" /> {{ terbuka.tanggal }}
                        </p>

                        <img v-if="terbuka.gambar_url" :src="terbuka.gambar_url"
                             :alt="terbuka.judul || 'Lampiran pengumuman'" class="gambar">

                        <p v-if="terbuka.isi" class="teks">{{ terbuka.isi }}</p>

                        <button v-if="terbuka.file_url" type="button" class="berkas"
                                @click="unduh(terbuka)">
                            <span class="berkas-ikon"><Ikon nama="file-text" /></span>
                            <span class="berkas-teks">
                                <b>{{ terbuka.nama_file || 'Buka berkas' }}</b>
                                <small>Ketuk untuk membuka atau mengunduh</small>
                            </span>
                            <Ikon nama="download" />
                        </button>

                        <a v-if="terbuka.link_url" :href="terbuka.link_url" class="tautan"
                           target="_blank" rel="noopener">
                            Buka tautan terkait <Ikon nama="chevron-right" />
                        </a>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
/* Irama tegak sama dengan beranda: s6, bukan s7. */
.bagian { padding-inline: var(--gutter); margin-top: var(--s6); }

/* ── Kepala ─────────────────────────────────────────────────────────── */
.kepala { display: flex; align-items: center; gap: var(--s3); margin-bottom: var(--s3); }
.kepala-ikon {
    flex: 0 0 auto; width: 34px; height: 34px;
    display: grid; place-items: center; border-radius: var(--s-r);
    background: var(--s-accent-soft); color: var(--s-accent-soft-ink);
}
.kepala-ikon :deep(.ikon) { width: 18px; height: 18px; }
.kepala-teks { flex: 1 1 auto; min-width: 0; }
.kepala-teks h2 {
    margin: 0; font-size: var(--f-judul); font-weight: 800;
    letter-spacing: -.02em; color: var(--s-text);
}
.kepala-teks p {
    margin: 2px 0 0; font-size: var(--f-label);
    color: var(--s-text-muted); line-height: 1.35;
}
.lencana-belum {
    flex: 0 0 auto;
    padding: 4px 10px; border-radius: 999px;
    background: var(--s-accent-soft); color: var(--s-accent-soft-ink);
    font-size: var(--f-label); font-weight: 800; white-space: nowrap;
}

/* ── Baris ──────────────────────────────────────────────────────────── */
.daftar { list-style: none; margin: 0; padding: 0; }
.daftar button { width: 100%; border: 0; background: none; font: inherit; cursor: pointer; }
/* Garis pemisah tidak bisa mengandalkan `.s-baris + .s-baris`: tiap baris
   terbungkus <li> sendiri, jadi keduanya bukan saudara langsung. */
.daftar li + li .s-baris { border-top: 1px solid var(--s-border); }

/* Belum dibaca: latar beraksen + garis emas di tepi kiri + pil berteks.
   Tiga penanda, dan dua di antaranya tetap terbaca tanpa warna. */
/* Keadaan tekan DIBIARKAN milik `.s-baris` di santri.css: `button.s-baris:active`
   lebih spesifik daripada kelas ini, jadi baris belum-dibaca tetap memberi
   umpan balik sentuh alih-alih membeku di warna aksennya. */
.baris--belum { background: var(--s-accent-soft); box-shadow: inset 3px 0 0 var(--s-accent-dekor); }

.tanda { width: 10px; height: 10px; border-radius: 999px; background: transparent; }
.baris--belum .tanda { background: var(--s-accent); }

.baris-atas { display: flex; align-items: baseline; gap: var(--s2); flex-wrap: wrap; }
.judul {
    font-size: var(--f-sedang); font-weight: 800; color: var(--s-text);
    line-height: 1.3; min-width: 0;
}
.cuplikan {
    font-size: var(--f-kecil); color: var(--s-text-muted); line-height: 1.45;
}
.kaki {
    display: flex; flex-wrap: wrap; gap: var(--s1) var(--s3);
    margin-top: 2px; font-size: var(--f-label); color: var(--s-text-muted);
}
.kaki > span { display: inline-flex; align-items: center; gap: 4px; min-width: 0; }
.kaki :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; }
.lampiran { font-weight: 700; color: var(--s-accent-soft-ink); }

/* ── Lembar rincian ─────────────────────────────────────────────────── */
.tirai {
    position: fixed; inset: 0; z-index: 95;
    display: flex; align-items: flex-end; justify-content: center;
    background: rgba(2, 10, 35, .55); backdrop-filter: blur(3px);
}
.lembar {
    width: 100%; max-width: 520px;
    max-height: 88vh; overflow-y: auto;
    background: var(--s-surface);
    border-radius: var(--s-r-xl) var(--s-r-xl) 0 0;
    /* Ruang aman untuk bilah gestur ponsel. */
    padding-bottom: calc(var(--s6) + env(safe-area-inset-bottom, 0px));
}
.lembar-kepala {
    position: sticky; top: 0; z-index: 1;
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3); padding: var(--s4) var(--s5) var(--s3);
    background: var(--s-surface);
}
.lembar-cip {
    padding: 5px 12px; border-radius: 999px;
    background: var(--s-accent-soft); color: var(--s-accent-soft-ink);
    font-size: var(--f-label); font-weight: 800;
}
.tutup {
    width: 36px; height: 36px; border: 0; border-radius: 999px;
    display: grid; place-items: center; cursor: pointer;
    background: var(--lapis-isi); color: var(--s-text-muted);
}
.lembar-isi { padding: 0 var(--s5); display: grid; gap: var(--s3); }
.lembar-isi h3 {
    margin: 0; font-size: var(--f-judul); font-weight: 800;
    letter-spacing: -.02em; color: var(--s-text); line-height: 1.3;
}
.lembar-waktu {
    margin: 0; display: inline-flex; align-items: center; gap: 5px;
    font-size: var(--f-label); color: var(--s-text-muted);
}
.lembar-waktu :deep(.ikon) { width: 13px; height: 13px; }
.gambar {
    width: 100%; border-radius: var(--s-r); display: block;
    background: var(--s-surface-2);
}
.teks {
    margin: 0; font-size: var(--f-sedang); line-height: 1.6;
    color: var(--s-text); white-space: pre-line;
}

.berkas, .tautan {
    display: grid; grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center; gap: var(--s3);
    width: 100%; padding: var(--s3) var(--s4);
    border: 1px solid var(--s-border); border-radius: var(--s-r);
    background: var(--s-surface); cursor: pointer; text-align: left;
    color: var(--s-text); text-decoration: none;
    min-height: 56px;
}
.berkas-ikon {
    width: 36px; height: 36px; border-radius: var(--s-r-sm);
    display: grid; place-items: center;
    background: var(--s-accent-soft); color: var(--s-accent-soft-ink);
}
.berkas-teks { min-width: 0; display: grid; }
.berkas-teks b { font-size: var(--f-sedang); font-weight: 700; }
.berkas-teks small { font-size: var(--f-label); color: var(--s-text-muted); }
.tautan { grid-template-columns: minmax(0, 1fr) auto; font-weight: 700; }

/* ── Gerak ──────────────────────────────────────────────────────────── */
.lembar-enter-active, .lembar-leave-active { transition: opacity .22s var(--ease); }
.lembar-enter-active .lembar, .lembar-leave-active .lembar { transition: transform .26s var(--ease); }
.lembar-enter-from, .lembar-leave-to { opacity: 0; }
.lembar-enter-from .lembar, .lembar-leave-to .lembar { transform: translateY(14px); }

@media (prefers-reduced-motion: reduce) {
    .kartu, .lembar-enter-active, .lembar-leave-active,
    .lembar-enter-active .lembar, .lembar-leave-active .lembar { transition: none; }
    .lembar-enter-from .lembar, .lembar-leave-to .lembar { transform: none; }
}
</style>

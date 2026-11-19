<script setup>
/**
 * Prestasi Santri — layar wali.
 *
 * Halaman ini ada karena beranda dulu memberi judul "Prestasi Santri" pada
 * Juz / Tasmi' / Level Tahsin, padahal itu kemajuan Qur'an. Sekarang yang
 * dihitung adalah penghargaan yang benar-benar diraih, lengkap dengan foto
 * dan keterangannya.
 *
 * Prestasi tim ditampilkan utuh beserta nama anggota lain, dengan ananda
 * ditebalkan — wali ingin melihat anaknya di antara satu tim, bukan hanya
 * namanya sendiri yang dipotong dari konteks.
 */
import { ref, computed, onMounted } from 'vue'
import api from '../api'
import Ikon from '../components/Ikon.vue'

const memuat = ref(true)
const galat = ref(false)
const daftar = ref([])
const rekap = ref({ total: 0, juara: 0, per_tingkat: {} })
const saringan = ref('semua')
const fotoTerbuka = ref(null)   // { foto: [], ke: 0, judul }

async function muat() {
    memuat.value = true
    galat.value = false
    try {
        const r = (await api.get('/prestasi')).data
        daftar.value = r.data ?? []
        rekap.value = r.rekap ?? rekap.value
    } catch (_) {
        galat.value = true
    } finally {
        memuat.value = false
    }
}
onMounted(muat)

/* Saringan dibangun DARI DATA, bukan daftar tetap: kategori yang belum
   pernah diraih tidak perlu jadi tombol kosong yang mengecewakan. */
const kategoriAda = computed(() => {
    const peta = new Map()
    for (const p of daftar.value) {
        if (!peta.has(p.kategori)) peta.set(p.kategori, p.kategori_label)
    }
    return [...peta].map(([nilai, label]) => ({ nilai, label }))
})

const tersaring = computed(() => saringan.value === 'semua'
    ? daftar.value
    : daftar.value.filter((p) => p.kategori === saringan.value))

/* Juara 1–3 ditonjolkan; sisanya tetap dihargai tanpa berpura-pura juara. */
const juara = (p) => ['juara_1', 'juara_2', 'juara_3'].includes(p.peringkat)

function bukaFoto(p, ke = 0) {
    if (!p.foto?.length) return
    fotoTerbuka.value = { foto: p.foto, ke, judul: p.judul }
    document.body.style.overflow = 'hidden'
}
function tutupFoto() {
    fotoTerbuka.value = null
    document.body.style.overflow = ''
}
function geser(arah) {
    if (!fotoTerbuka.value) return
    const n = fotoTerbuka.value.foto.length
    fotoTerbuka.value.ke = (fotoTerbuka.value.ke + arah + n) % n
}
</script>

<template>
    <div class="prestasi-hal">
        <div v-if="memuat" class="bagian">
            <div class="s-kartu kosong"><p class="s-kecil">Memuat prestasi…</p></div>
        </div>

        <div v-else-if="galat" class="bagian">
            <div class="s-kartu kosong">
                <p class="s-body-kuat">Gagal memuat prestasi</p>
                <p class="s-kecil">Periksa koneksi, lalu coba lagi.</p>
                <button type="button" class="ulang s-tap" @click="muat">Coba lagi</button>
            </div>
        </div>

        <template v-else>
            <!-- ══ Ringkasan ══ -->
            <section class="bagian">
                <div class="s-kartu ringkas">
                    <div class="angka">
                        <b>{{ rekap.total }}</b>
                        <span>Total prestasi</span>
                    </div>
                    <div class="pemisah" aria-hidden="true"></div>
                    <div class="angka">
                        <b>{{ rekap.juara }}</b>
                        <span>Juara 1–3</span>
                    </div>
                </div>

                <ul v-if="Object.keys(rekap.per_tingkat || {}).length" class="tingkat">
                    <li v-for="(jml, t) in rekap.per_tingkat" :key="t">
                        <b>{{ jml }}</b> {{ t }}
                    </li>
                </ul>
            </section>

            <!-- ══ Saringan kategori ══ -->
            <section v-if="kategoriAda.length > 1" class="bagian">
                <div class="saring">
                    <button type="button" :class="{ pilih: saringan === 'semua' }"
                            @click="saringan = 'semua'">Semua</button>
                    <button v-for="k in kategoriAda" :key="k.nilai"
                            type="button" :class="{ pilih: saringan === k.nilai }"
                            @click="saringan = k.nilai">{{ k.label }}</button>
                </div>
            </section>

            <!-- ══ Daftar prestasi ══ -->
            <section class="bagian">
                <article v-for="p in tersaring" :key="p.id" class="s-kartu kartu">
                    <!-- Foto: satu besar, sisanya jadi deret kecil. -->
                    <button v-if="p.foto.length" type="button" class="foto-utama" @click="bukaFoto(p, 0)">
                        <img :src="p.foto[0].url" :alt="`Dokumentasi ${p.judul}`" loading="lazy">
                        <span v-if="p.foto.length > 1" class="foto-jumlah">
                            <Ikon nama="image" /> {{ p.foto.length }}
                        </span>
                    </button>

                    <div class="isi">
                        <div class="lencana-baris">
                            <span class="lencana" :class="juara(p) ? 'lencana--juara' : 'lencana--ikut'">
                                <Ikon :nama="juara(p) ? 'medal' : 'badge-check'" />
                                {{ p.peringkat_label }}
                            </span>
                            <span class="lencana lencana--tingkat">{{ p.tingkat_label }}</span>
                            <span class="lencana lencana--kategori">{{ p.kategori_label }}</span>
                        </div>

                        <h2>{{ p.judul }}</h2>

                        <ul class="rinci">
                            <li><Ikon nama="calendar-days" /> {{ p.tanggal_teks }}</li>
                            <li v-if="p.penyelenggara"><Ikon nama="trophy" /> {{ p.penyelenggara }}</li>
                            <li v-if="p.tempat"><Ikon nama="map-pin" /> {{ p.tempat }}</li>
                        </ul>

                        <p v-if="p.deskripsi" class="deskripsi">{{ p.deskripsi }}</p>

                        <!-- Anggota tim; ananda ditebalkan. -->
                        <p v-if="p.tim" class="tim">
                            <Ikon nama="users" />
                            <span>
                                <template v-for="(s, i) in p.santri" :key="s.id">
                                    <b v-if="s.ini_dia">{{ s.nama }}</b><span v-else>{{ s.nama }}</span><span
                                        v-if="s.peran" class="peran"> ({{ s.peran }})</span><span
                                        v-if="i < p.santri.length - 1">, </span>
                                </template>
                            </span>
                        </p>

                        <a v-if="p.sertifikat_url" :href="p.sertifikat_url" target="_blank" rel="noopener"
                           class="sertifikat">
                            <Ikon nama="file-text" />
                            <span>Lihat sertifikat</span>
                            <Ikon nama="chevron-right" />
                        </a>
                    </div>
                </article>

                <div v-if="!tersaring.length" class="s-kartu kosong">
                    <span class="kosong-ikon"><Ikon nama="medal" /></span>
                    <p class="s-body-kuat">
                        {{ daftar.length ? 'Tidak ada pada kategori ini' : 'Belum ada prestasi tercatat' }}
                    </p>
                    <p class="s-kecil">
                        {{ daftar.length
                            ? 'Coba pilih kategori lain.'
                            : 'Prestasi yang diraih ananda akan muncul di sini beserta fotonya.' }}
                    </p>
                </div>
            </section>
        </template>

        <!-- ══ Foto layar penuh ══ -->
        <Teleport to="body">
            <Transition name="ft">
                <div v-if="fotoTerbuka" class="tirai" @click.self="tutupFoto">
                    <button type="button" class="tutup" @click="tutupFoto" aria-label="Tutup">
                        <Ikon nama="x" />
                    </button>

                    <img :src="fotoTerbuka.foto[fotoTerbuka.ke].url"
                         :alt="`Dokumentasi ${fotoTerbuka.judul}`" class="ft-gambar">

                    <div v-if="fotoTerbuka.foto.length > 1" class="ft-nav">
                        <button type="button" @click="geser(-1)" aria-label="Foto sebelumnya">
                            <Ikon nama="chevron-left" />
                        </button>
                        <span>{{ fotoTerbuka.ke + 1 }} / {{ fotoTerbuka.foto.length }}</span>
                        <button type="button" @click="geser(1)" aria-label="Foto berikutnya">
                            <Ikon nama="chevron-right" />
                        </button>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>

<style scoped>
.bagian { padding-inline: var(--gutter); margin-top: var(--s5); }

.kosong { padding: var(--s6) var(--s5); text-align: center; display: grid; gap: var(--s2); justify-items: center; }
.kosong-ikon {
    width: 44px; height: 44px; display: grid; place-items: center;
    border-radius: 999px; background: var(--s-accent-soft); color: var(--s-accent-soft-ink);
}
.kosong-ikon :deep(.ikon) { width: 22px; height: 22px; }
.ulang {
    margin-top: var(--s2); padding: 10px 18px; border: 0; border-radius: var(--s-r);
    background: var(--s-primary); color: var(--s-primary-ink); font-weight: 700; cursor: pointer;
}

/* ── Ringkasan ──────────────────────────────────────────────────────── */
.ringkas { display: flex; align-items: center; padding: var(--s5) var(--s4); }
.angka { flex: 1 1 0; display: grid; justify-items: center; gap: 2px; }
.angka b { font-size: 30px; font-weight: 800; letter-spacing: -.03em; color: var(--s-text); line-height: 1; }
.angka span { font-size: var(--f-label); color: var(--s-text-muted); }
.pemisah { width: 1px; align-self: stretch; background: var(--s-border); }

.tingkat {
    list-style: none; margin: var(--s2) 0 0; padding: 0;
    display: flex; flex-wrap: wrap; gap: 6px;
}
.tingkat li {
    padding: 4px 10px; border-radius: 999px;
    background: var(--lapis-isi); color: var(--s-text-muted);
    font-size: var(--f-label); text-transform: capitalize;
}
.tingkat b { color: var(--s-text); }

/* ── Saringan ───────────────────────────────────────────────────────── */
.saring { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; padding-bottom: 2px; }
.saring::-webkit-scrollbar { display: none; }
.saring button {
    flex: 0 0 auto; padding: 7px 14px; border-radius: 999px; cursor: pointer;
    border: 1px solid var(--s-border); background: var(--s-surface);
    color: var(--s-text-muted); font-size: var(--f-label); font-weight: 700;
    -webkit-tap-highlight-color: transparent;
}
.saring .pilih { background: var(--s-primary); border-color: var(--s-primary); color: var(--s-primary-ink); }

/* ── Kartu prestasi ─────────────────────────────────────────────────── */
.kartu { padding: 0; overflow: hidden; margin-bottom: var(--s3); }

.foto-utama {
    display: block; width: 100%; padding: 0; border: 0; cursor: pointer;
    position: relative; background: var(--s-surface-2);
    -webkit-tap-highlight-color: transparent;
}
.foto-utama img {
    display: block; width: 100%; aspect-ratio: 16 / 10; object-fit: cover;
}
.foto-jumlah {
    position: absolute; right: 10px; bottom: 10px;
    display: inline-flex; align-items: center; gap: 4px;
    padding: 4px 9px; border-radius: 999px;
    background: rgba(0, 0, 0, .6); color: #fff;
    font-size: var(--f-label); font-weight: 700;
}
.foto-jumlah :deep(.ikon) { width: 13px; height: 13px; }

.isi { padding: var(--s4); display: grid; gap: var(--s2); }

.lencana-baris { display: flex; flex-wrap: wrap; gap: 5px; }
.lencana {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 9px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 800;
}
.lencana :deep(.ikon) { width: 12px; height: 12px; }
/* Juara ditandai warna DAN ikon medali — bukan warna saja. */
.lencana--juara { background: var(--s-accent); color: #fff; }
.lencana--ikut { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.lencana--tingkat { background: var(--s-primary-soft); color: var(--s-primary-soft-ink); }
.lencana--kategori { background: var(--lapis-isi); color: var(--s-text-muted); }

.isi h2 {
    margin: 0; font-size: var(--f-judul); font-weight: 800;
    letter-spacing: -.02em; line-height: 1.3; color: var(--s-text);
}

.rinci { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; }
.rinci li {
    display: flex; align-items: center; gap: var(--s2);
    font-size: var(--f-kecil); color: var(--s-text-muted);
}
.rinci :deep(.ikon) { width: 14px; height: 14px; flex: 0 0 auto; }

.deskripsi {
    margin: 0; font-size: var(--f-kecil); line-height: 1.55;
    color: var(--s-text); white-space: pre-line;
}

.tim {
    margin: 0; display: flex; gap: var(--s2);
    padding: var(--s2) var(--s3); border-radius: var(--s-r);
    background: var(--lapis-isi);
    font-size: var(--f-kecil); color: var(--s-text-muted); line-height: 1.5;
}
.tim :deep(.ikon) { width: 14px; height: 14px; flex: 0 0 auto; margin-top: 3px; }
.tim b { color: var(--s-text); }
.peran { opacity: .75; }

.sertifikat {
    display: grid; grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center; gap: var(--s2);
    padding: 10px var(--s3); min-height: 44px;
    border: 1px solid var(--s-border); border-radius: var(--s-r);
    color: var(--s-text); text-decoration: none;
    font-size: var(--f-kecil); font-weight: 700;
}

/* ── Foto penuh ─────────────────────────────────────────────────────── */
.tirai {
    position: fixed; inset: 0; z-index: 95;
    display: grid; place-items: center; padding: var(--s4);
    background: rgba(2, 8, 24, .92);
}
.tutup {
    position: absolute; top: calc(var(--s4) + env(safe-area-inset-top, 0px)); right: var(--s4);
    width: 40px; height: 40px; border: 0; border-radius: 999px;
    display: grid; place-items: center; cursor: pointer;
    background: rgba(255, 255, 255, .15); color: #fff;
}
.ft-gambar { max-width: 100%; max-height: 78vh; object-fit: contain; border-radius: var(--s-r); }
.ft-nav {
    position: absolute; left: 0; right: 0; bottom: calc(var(--s6) + env(safe-area-inset-bottom, 0px));
    display: flex; align-items: center; justify-content: center; gap: var(--s4);
    color: #fff; font-size: var(--f-kecil); font-weight: 700;
}
.ft-nav button {
    width: 44px; height: 44px; border: 0; border-radius: 999px; cursor: pointer;
    display: grid; place-items: center;
    background: rgba(255, 255, 255, .15); color: #fff;
}

.ft-enter-active, .ft-leave-active { transition: opacity .2s var(--ease); }
.ft-enter-from, .ft-leave-to { opacity: 0; }

@media (prefers-reduced-motion: reduce) {
    .ft-enter-active, .ft-leave-active { transition: none; }
}
</style>

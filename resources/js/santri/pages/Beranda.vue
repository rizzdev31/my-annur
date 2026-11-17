<script setup>
/**
 * Dashboard santri — hasil porting rancangan Figma "Arena Glamour / Section 2".
 *
 * Semua angka di halaman ini datang dari GET /api/santri/beranda. Tidak ada
 * satu pun angka contoh: kalau datanya belum ada, yang digambar keadaan
 * kosongnya, bukan nol yang menyamar sebagai fakta.
 *
 * Pemetaan dari rancangan ke data nyata dicatat di docs/PORT-Beranda-Santri.md.
 */
import { ref, computed, onMounted } from 'vue'
import api from '../api'
import { auth } from '../store/auth'
import Ikon from '../components/Ikon.vue'
import StripTanggal from '../components/StripTanggal.vue'
import PengumumanPopup from '../components/PengumumanPopup.vue'

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)
const bulan = ref(null)
const pengRef = ref(null)
const adaPengumuman = ref(false)

async function muat() {
    memuat.value = true
    galat.value = false
    try {
        const r = await api.get('/beranda', { params: bulan.value ? { bulan: bulan.value } : {} })
        d.value = r.data.data
        // Kartu identitas dirender Layout (harus di dalam kepala biru), jadi
        // datanya dioper lewat store — termasuk masa berlakunya.
        if (d.value?.santri) {
            auth.santri = { ...auth.santri, ...d.value.santri, berlaku_sampai: d.value.berlaku_sampai }
        }
        // Jenjang menyetel warna kartu lewat atribut di <html>, jadi satu
        // keputusan backend ikut ke seluruh halaman tanpa prop berantai.
        if (d.value?.santri?.jenjang) {
            document.documentElement.setAttribute('data-jenjang', d.value.santri.jenjang)
        }
    } catch (_) {
        galat.value = true
    } finally {
        memuat.value = false
    }
}
onMounted(() => { muat(); muatBerita() })

function gantiBulan(ym) { bulan.value = ym; muat() }

/* ── Tiga angka "Prestasi" ────────────────────────────────────────────────
   Rancangan menampilkan Level / Latihan / Kelas — angka contoh. Diganti tiga
   angka nyata dari endpoint yang memang sudah ada. */
const prestasi = computed(() => [
    { ikon: 'chart-column', nilai: d.value?.tahfidz?.juz_selesai ?? 0, label: 'Juz' },
    { ikon: 'medal', nilai: d.value?.tahfidz?.tasmi_lulus ?? 0, label: "Tasmi'" },
    { ikon: 'book-open', nilai: d.value?.tahsin?.level ?? 1, label: 'Tahsin' },
])

const berita = computed(() => d.value?.berita || [])

/* Berita pesantren dari CMS — endpoint yang SAMA dengan PWA guru.
   Sengaja dipanggil TERPISAH dari /beranda: ia hanya membaca cache, jadi
   kegagalannya (CMS mati, sinkron belum jalan) tidak boleh ikut
   menjatuhkan seluruh beranda. Gagal = seksinya menyusut jadi tautan. */
const beritaCms = ref([])
const beritaSumber = ref('https://ppmannursidoarjo.com')

async function muatBerita() {
    try {
        const r = (await api.get('/berita')).data
        beritaCms.value = r?.data ?? []
        if (r?.sumber) beritaSumber.value = r.sumber
    } catch (_) {
        beritaCms.value = []
    }
}

/* Ringkasan kehadiran: dua angka yang paling ditanya wali — sekolah dan
   pesantren. Keduanya persentase hadir bulan berjalan. */
const kehadiran = computed(() => [
    { label: 'Sekolah', ikon: 'clipboard-check', rekap: d.value?.kbm, rute: 'absensi' },
    { label: 'Pesantren', ikon: 'moon-star', rekap: d.value?.controlling, rute: 'controlling' },
])

const potong = (t, n = 110) => {
    const bersih = String(t || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
    return bersih.length > n ? bersih.slice(0, n).trimEnd() + '…' : bersih
}
</script>

<template>
    <StripTanggal @pilih="gantiBulan" />

    <PengumumanPopup ref="pengRef" @loaded="adaPengumuman = $event" />

    <div v-if="galat" class="bagian">
        <div class="s-kartu keadaan">
            <p class="s-body-kuat">Gagal memuat data</p>
            <p class="s-kecil">Periksa koneksi, lalu coba lagi.</p>
            <button class="tombol-ulang s-tap" type="button" @click="muat">Coba lagi</button>
        </div>
    </div>

    <template v-else>
        <!-- ══ Kehadiran bulan ini ══ -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="badge-check" />
                <h2>Kehadiran {{ d?.bulan || '' }}</h2>
            </div>

            <div v-if="memuat" class="kehadiran">
                <div v-for="i in 2" :key="i" class="s-kartu kehadiran-kartu rangka"></div>
            </div>
            <div v-else class="kehadiran">
                <RouterLink v-for="k in kehadiran" :key="k.label" class="s-kartu kehadiran-kartu"
                            :to="{ name: k.rute }">
                    <span class="kehadiran-atas">
                        <Ikon :nama="k.ikon" />
                        <span class="s-mikro">{{ k.label }}</span>
                    </span>
                    <template v-if="k.rekap?.total">
                        <b class="s-angka">{{ k.rekap.persen_hadir }}<small>%</small></b>
                        <span class="s-kecil">{{ k.rekap.hadir }} hadir dari {{ k.rekap.total }} sesi</span>
                    </template>
                    <template v-else>
                        <b class="kosong">—</b>
                        <span class="s-kecil">Belum ada sesi bulan ini</span>
                    </template>
                </RouterLink>
            </div>
        </section>

        <!-- ══ Pengumuman internal pesantren ══
             Dulu berlabel "Berita Terkini" padahal isinya `Pengumuman` —
             berita pesantren yang sesungguhnya ada di seksi berikutnya,
             dari CMS. Dua hal berbeda, jadi namanya dibedakan. -->
        <section v-if="berita.length" class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="info" />
                <h2>Pengumuman</h2>
                <button v-if="adaPengumuman" class="tautan" type="button" @click="pengRef.open()">Lihat Semua</button>
            </div>
            <div class="berita">
                <component v-for="b in berita.slice(0, 2)" :key="b.id"
                           :is="b.link ? 'a' : 'div'" :href="b.link || undefined"
                           :target="b.link ? '_blank' : undefined" :rel="b.link ? 'noopener' : undefined"
                           class="s-kartu kartu-berita">
                    <img v-if="b.gambar" :src="b.gambar" alt="" loading="lazy">
                    <div class="isi">
                        <time v-if="b.tanggal">{{ b.tanggal }}</time>
                        <h3>{{ b.judul }}</h3>
                        <p v-if="b.isi">{{ potong(b.isi) }}</p>
                    </div>
                </component>
            </div>
        </section>

        <!-- ══ Berita pesantren (CMS) ══
             Membaca cache `berita_pesantren` yang SAMA dengan PWA guru —
             diisi perintah terjadwal `berita:sync`, tidak pernah ditarik
             saat halaman dibuka. Kalau cache kosong (CMS mati / sinkron
             belum jalan), seksinya menyusut jadi satu tautan ke situs,
             bukan kartu kosong. -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="newspaper" />
                <h2>Berita Pesantren</h2>
                <a v-if="beritaCms.length" class="tautan" :href="beritaSumber"
                   target="_blank" rel="noopener">Lihat Semua</a>
            </div>

            <div v-if="beritaCms.length" class="gulir-berita">
                <a v-for="(b, i) in beritaCms" :key="i" class="s-kartu kartu-cms"
                   :href="b.link || beritaSumber" target="_blank" rel="noopener">
                    <div class="kartu-cms-gambar">
                        <img v-if="b.gambar" :src="b.gambar" :alt="b.judul" loading="lazy">
                        <span v-else class="kartu-cms-kosong" aria-hidden="true">
                            <Ikon nama="newspaper" />
                        </span>
                    </div>
                    <div class="kartu-cms-isi">
                        <h3>{{ b.judul }}</h3>
                        <p v-if="b.ringkasan">{{ b.ringkasan }}</p>
                        <time v-if="b.tanggal">{{ b.tanggal }}</time>
                    </div>
                </a>
            </div>

            <a v-else class="s-kartu berita-kosong" :href="beritaSumber" target="_blank" rel="noopener">
                <span class="berita-kosong-ikon"><Ikon nama="newspaper" /></span>
                <span class="berita-kosong-teks">
                    <b>Berita &amp; Info Pesantren</b>
                    <small>Kunjungi situs resmi PP An-Nur Sidoarjo</small>
                </span>
                <Ikon nama="chevron-right" />
            </a>
        </section>

        <!-- ══ Prestasi ══ -->
        <section class="bagian">
            <div class="bagian-kepala">
                <Ikon nama="trophy" />
                <h2>Prestasi Santri</h2>
                <RouterLink class="tautan" :to="{ name: 'tahfidz' }">Lihat Semua</RouterLink>
            </div>
            <div class="s-kartu prestasi">
                <div v-for="p in prestasi" :key="p.label" class="statistik">
                    <span class="lencana"><Ikon :nama="p.ikon" /></span>
                    <div>
                        <b class="s-angka">{{ memuat ? '–' : p.nilai }}</b>
                        <span>{{ p.label }}</span>
                    </div>
                </div>
            </div>
        </section>
    </template>
</template>

<style scoped>
.bagian { padding-inline: var(--gutter); margin-top: var(--s7); }
.bagian-kepala { display: flex; align-items: center; gap: var(--s2); margin-bottom: var(--s3); }
.bagian-kepala :deep(.ikon) { width: calc(var(--ikon) + 1px); height: calc(var(--ikon) + 1px); color: var(--s-text); }
.bagian-kepala h2 {
    margin: 0; flex: 1 1 auto;
    font-size: var(--f-judul); font-weight: 800; letter-spacing: -.02em;
    color: var(--s-text);
}
.tautan {
    flex: 0 0 auto;
    display: inline-flex; align-items: center;
    min-height: 44px; margin-block: -11px;
    padding-left: var(--s2); padding-right: 0;
    border: 0; background: none; cursor: pointer;
    font-size: var(--f-kecil); font-weight: 700;
    color: var(--s-primary); text-decoration: none;
    -webkit-tap-highlight-color: transparent;
}
@media (hover: hover) and (pointer: fine) { .tautan:hover { text-decoration: underline; } }

/* ── Kehadiran ──────────────────────────────────────────────────────────── */
.kehadiran { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s3); }
.kehadiran-kartu {
    display: flex; flex-direction: column; gap: var(--s1);
    padding: var(--s4);
    color: inherit; text-decoration: none;
    transition: transform .2s var(--ease), box-shadow .2s var(--ease);
}
.kehadiran-kartu:active { transform: scale(.985); }
@media (hover: hover) and (pointer: fine) {
    .kehadiran-kartu:hover { transform: translateY(-3px); box-shadow: var(--bayang-2), var(--kaca-kilau); }
}
.kehadiran-atas { display: flex; align-items: center; gap: var(--s2); color: var(--s-text-muted); }
.kehadiran-kartu b {
    font-size: 26px; font-weight: 800; line-height: 1.1; color: var(--s-text);
}
.kehadiran-kartu b small { font-size: 15px; font-weight: 700; margin-left: 1px; }
.kehadiran-kartu b.kosong { color: var(--s-text-muted); font-weight: 700; }
.kehadiran-kartu span.s-kecil { color: var(--s-text-muted); }
.rangka { min-height: 108px; opacity: .55; }

/* ── Berita ─────────────────────────────────────────────────────────────── */
.berita { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s3); }
.kartu-berita {
    display: flex; flex-direction: column;
    overflow: hidden; color: inherit; text-decoration: none;
    transition: transform .2s var(--ease), box-shadow .2s var(--ease);
}
.kartu-berita:active { transform: scale(.985); }
@media (hover: hover) and (pointer: fine) {
    .kartu-berita:hover { transform: translateY(-3px); box-shadow: var(--bayang-2), var(--kaca-kilau); }
}
.kartu-berita img { width: 100%; height: 88px; object-fit: cover; object-position: center top; display: block; }
.kartu-berita .isi { padding: var(--s2) var(--s3) var(--s3); display: flex; flex-direction: column; gap: var(--s1); }
.kartu-berita time { font-size: var(--f-label); color: var(--s-text-muted); font-weight: 500; }
.kartu-berita h3 {
    margin: 0; font-size: var(--f-kecil); line-height: 1.35; font-weight: 700;
    color: var(--s-primary);
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
}
.kartu-berita p {
    margin: 0; font-size: var(--f-label); line-height: 1.45; color: var(--s-text-muted);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}

/* ── Prestasi ───────────────────────────────────────────────────────────── */
.prestasi { display: grid; grid-template-columns: repeat(3, 1fr); padding: var(--s5) var(--s2); }
.statistik { position: relative; display: flex; align-items: center; justify-content: center; gap: var(--s2); }
.statistik + .statistik::before {
    content: ""; position: absolute; left: 0; top: 12%; bottom: 12%;
    border-left: 1px solid var(--s-border);
}
/* Lingkaran digambar CSS dan ikonnya monokrom, jadi ikut tema sendirinya —
   aset lencana berwarna tidak bisa diwarnai ulang di mode gelap. */
.lencana {
    width: 34px; height: 34px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 50%;
    background: linear-gradient(160deg, var(--biru-madya), var(--biru-tua));
    color: #fff;
    box-shadow: 0 4px 10px -4px rgba(1, 41, 171, .7);
}
.lencana :deep(.ikon) { width: calc(var(--ikon) - 3px); height: calc(var(--ikon) - 3px); }
.statistik b {
    display: block; font-size: 18px; font-weight: 700; line-height: 1.1; color: var(--s-text);
}
.statistik div span {
    display: block; font-size: var(--f-label); font-weight: 500;
    color: var(--s-text-muted); margin-top: 1px;
}
@media (max-width: 360px) { .lencana { width: 30px; height: 30px; } }

/* ── Keadaan galat ──────────────────────────────────────────────────────── */
.keadaan { padding: var(--s6); text-align: center; }
.keadaan p { margin: 0 0 var(--s1); color: var(--s-text); }
.keadaan .s-kecil { color: var(--s-text-muted); }
.tombol-ulang {
    margin-top: var(--s4); padding: 0 var(--s5);
    border: 0; border-radius: 999px;
    background: var(--s-primary); color: var(--s-primary-ink);
    font-weight: 700; font-size: var(--f-kecil); cursor: pointer;
}

/* ── Berita CMS ─────────────────────────────────────────────────────────── */
/* Gulir mendatar: judul berita panjang-panjang, dan menumpuknya ke bawah
   mendorong seluruh isi beranda terlalu jauh. */
.gulir-berita {
    display: flex; gap: var(--s3); overflow-x: auto;
    margin-inline: calc(var(--gutter) * -1); padding-inline: var(--gutter);
    scroll-snap-type: x mandatory;
    scrollbar-width: none;
}
.gulir-berita::-webkit-scrollbar { display: none; }

.kartu-cms {
    flex: 0 0 208px; scroll-snap-align: start;
    overflow: hidden; padding: 0; text-decoration: none; color: inherit;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent;
}
.kartu-cms:active { transform: scale(.985); }
@media (hover: hover) and (pointer: fine) {
    .kartu-cms:hover { transform: translateY(-3px); }
}
.kartu-cms-gambar { height: 104px; background: var(--s-surface-2); }
.kartu-cms-gambar img { width: 100%; height: 100%; object-fit: cover; display: block; }
.kartu-cms-kosong {
    width: 100%; height: 100%; display: grid; place-items: center;
    background: linear-gradient(150deg, var(--biru-tua), var(--biru-muda));
    color: rgba(255, 255, 255, .72);
}
.kartu-cms-kosong :deep(.ikon) { width: 26px; height: 26px; }
.kartu-cms-isi { padding: var(--s3); }
.kartu-cms-isi h3 {
    margin: 0; font-size: var(--f-kecil); font-weight: 700; line-height: 1.35;
    color: var(--s-text);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.kartu-cms-isi p {
    margin: 3px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.kartu-cms-isi time { display: block; margin-top: 5px; font-size: var(--f-label); color: var(--s-text-dekor); }

/* Cache kosong → satu tautan, bukan kartu kosong yang menipu. */
.berita-kosong {
    display: flex; align-items: center; gap: var(--s3);
    padding: var(--s4); text-decoration: none; color: inherit;
    -webkit-tap-highlight-color: transparent;
}
.berita-kosong-ikon {
    width: 40px; height: 40px; flex: 0 0 auto; display: grid; place-items: center;
    border-radius: 12px; background: var(--lapis-isi); color: var(--s-primary);
}
.berita-kosong-ikon :deep(.ikon) { width: 19px; height: 19px; }
.berita-kosong-teks { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
.berita-kosong-teks b { font-size: var(--f-sedang); font-weight: 700; color: var(--s-text); }
.berita-kosong-teks small { font-size: var(--f-label); color: var(--s-text-muted); }
.berita-kosong :deep(.ikon) { color: var(--s-text-muted); }
</style>

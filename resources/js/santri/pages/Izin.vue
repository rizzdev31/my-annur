<script setup>
/**
 * Perizinan Santri — pintu pengajuan milik WALI.
 *
 * Dulu halaman ini hanya daftar baca-saja: wali melihat izin yang
 * dibuatkan guru, tanpa bisa mengajukan apa pun. Sekarang ia jadi pintu
 * masuk: wali mengajukan sendiri, petugas langsung diberi tahu, dan
 * keputusannya kembali lewat lonceng di kepala halaman.
 *
 * Tiga hal yang menentukan tata letaknya:
 *
 *   1. Tombol ajukan harus yang pertama terlihat — itu alasan wali membuka
 *      halaman ini. Riwayat menyusul di bawah.
 *   2. Batas-batas (mundur 3 hari, maju 90 hari, 30 hari sekali ajukan, 3
 *      pengajuan menunggu) datang dari server dan dipasang langsung ke
 *      ruas tanggal. Lebih baik tombolnya mati dengan alasan tertulis
 *      daripada wali mengisi penuh lalu ditolak.
 *   3. Status pengajuan ditulis dengan kata, bukan hanya warna, dan tiap
 *      penolakan selalu membawa catatan petugas.
 */
import { ref, computed, onMounted, nextTick, watch } from 'vue'
import api from '../api'
import Ikon from '../components/Ikon.vue'

const d = ref(null)
const memuat = ref(true)
const galat = ref(false)

const formBuka = ref(false)
/**
 * Formulir dibagi dua langkah.
 *
 * Sejak jenis izin datang dari Setting Perizinan, langkah tunggal berisi
 * enam kartu jenis + dua tanggal + alasan + lampiran + tombol: delapan blok
 * dalam satu lembar bawah yang tingginya dibatasi layar ponsel. Wali harus
 * menggulir melewati pilihan yang sudah dibuatnya untuk sampai ke tanggal.
 *
 * Dipecah: pilih jenis, lalu isi detailnya. Keduanya pendek, dan langkah
 * kedua bisa menyebut aturan jenis terpilih dengan ringkas justru karena
 * jenisnya sudah pasti.
 */
const langkah = ref(1)
const mengirim = ref(false)
const galatForm = ref('')
const galatRuas = ref({})
const sukses = ref('')
const lembar = ref(null)          // wadah bergulir, untuk dikembalikan ke atas
const ruasPertama = ref(null)     // baris jenis pertama (langkah 1)
const ruasTanggal = ref(null)     // tanggal mulai (langkah 2)
const berkas = ref(null)

const kosong = () => ({
    jenis_izin_santri_id: null,
    alasan: '',
    tanggal_mulai: new Date().toISOString().slice(0, 10),
    tanggal_selesai: new Date().toISOString().slice(0, 10),
    lampiran: null,
})
const f = ref(kosong())

async function muat() {
    memuat.value = true; galat.value = false
    try { d.value = (await api.get('/izin')).data.data }
    catch (_) { galat.value = true }
    finally { memuat.value = false }
}
onMounted(muat)

const rows = computed(() => d.value?.rows || [])

/**
 * Jenis izin datang dari Setting Perizinan, bukan dari daftar di layar ini.
 * Dulu wali hanya memilih "Syar'i"/"Non-Syar'i" lalu mengarang alasannya;
 * hasilnya 46 dari 48 izin pertama bertanda syar'i dan tidak ada satu pun
 * batas yang bisa ditegakkan.
 */
const daftarJenis = computed(() => d.value?.jenis || [])
const jenisDipilih = computed(() =>
    daftarJenis.value.find(j => j.id === f.value.jenis_izin_santri_id) || null)

/** Semua pilihan habis kuotanya — tombol ajukan tidak ada gunanya. */
const semuaHabis = computed(() =>
    daftarJenis.value.length > 0 && daftarJenis.value.every(j => j.habis))
const kuota = computed(() => d.value?.kuota
    || { menunggu: 0, maks: 3, lainnya_menunggu: 0, lainnya_maks: 1 })
const batas = computed(() => d.value?.batas || { mundur_hari: 3, maju_hari: 90, durasi_hari: 30 })

const penuh = computed(() => kuota.value.menunggu >= kuota.value.maks)

/**
 * Pintu darurat tetap terbuka walau pengajuan lain menumpuk — pagar
 * anti-banjir tidak boleh menutup satu-satunya jalan untuk keadaan
 * mendadak. Selama pintu itu ada dan belum dipakai, tombol tidak mati.
 */
const pintuDarurat = computed(() =>
    daftarJenis.value.find(j => j.is_lainnya && !j.habis) || null)
const daruratTerbuka = computed(() =>
    !!pintuDarurat.value && (kuota.value.lainnya_menunggu || 0) < (kuota.value.lainnya_maks ?? 1))

/**
 * Satu alasan saja yang ditampilkan, yang paling dekat dengan tindakan
 * wali. Menumpuk dua peringatan di satu tombol membuat keduanya tak dibaca.
 */
const alasanMati = computed(() => {
    if (!daftarJenis.value.length) return 'Belum ada jenis izin yang dibuka pengurus — hubungi Petugas Perizinan.'
    if (daruratTerbuka.value) return ''
    if (penuh.value) return `${kuota.value.menunggu} pengajuan belum diputuskan — tunggu keputusannya dulu`
    if (semuaHabis.value) return 'Semua kuota izin sudah terpakai. Bila ini keadaan darurat, hubungi Petugas Perizinan.'
    return ''
})
const tombolMati = computed(() => !!alasanMati.value)

const kapital = (t) => t.charAt(0).toUpperCase() + t.slice(1)

/**
 * Aturan jenis terpilih sebagai SATU kalimat.
 *
 * Dulu tiga blok bantu berdiri berurutan — aturan jenis, batas tanggal,
 * dan hitungan durasi — dan tiga paragraf abu-abu bertumpuk dibaca sebagai
 * satu blok yang bisa dilewati. Digabung jadi satu baris yang hanya muncul
 * bila memang ada yang perlu dikatakan.
 */
const aturanJenis = computed(() => {
    const j = jenisDipilih.value
    if (!j) return ''

    const bagian = []
    if (j.maks_hari) bagian.push(`maksimal ${j.maks_hari} hari sekali ajukan`)
    if (j.min_hari_sebelumnya) bagian.push(`harus diajukan paling lambat H-${j.min_hari_sebelumnya}`)
    if (j.butuh_lampiran) {
        bagian.push(j.keterangan_lampiran
            ? `wajib dilampiri bukti (${j.keterangan_lampiran})`
            : 'wajib dilampiri bukti')
    }

    if (j.is_lainnya) {
        return (bagian.length ? `${kapital(bagian.join(', '))}. ` : '')
            + 'Tuliskan keterangan selengkap mungkin — petugas tidak punya nama izin '
            + 'untuk berpegangan, hanya keterangan Anda.'
    }

    return bagian.length ? `${kapital(bagian.join(', '))}.` : ''
})

/** Keterangan: tombol hidup, tapi hanya pintu darurat yang tersisa. */
const hanyaDarurat = computed(() =>
    !tombolMati.value && (penuh.value || semuaHabis.value) && daruratTerbuka.value)

/** Batas durasi yang berlaku: yang paling ketat antara jenis dan sistem. */
const durasiMaks = computed(() => {
    const j = jenisDipilih.value?.maks_hari
    return j ? Math.min(j, batas.value.durasi_hari) : batas.value.durasi_hari
})

/** Rentang tanggal yang boleh dipilih, dipasang ke atribut min/max. */
function geser(hari) {
    const t = new Date()
    t.setDate(t.getDate() + hari)
    return t.toISOString().slice(0, 10)
}
const minTanggal = computed(() => geser(-batas.value.mundur_hari))
const maxTanggal = computed(() => geser(batas.value.maju_hari))

/** Durasi hidup, supaya salah ketik tanggal langsung terlihat. */
const durasi = computed(() => {
    const a = new Date(f.value.tanggal_mulai), b = new Date(f.value.tanggal_selesai)
    if (isNaN(a) || isNaN(b) || b < a) return null
    return Math.round((b - a) / 86400000) + 1
})
const durasiLebih = computed(() => durasi.value && durasi.value > durasiMaks.value)

/** Tanggal paling awal yang boleh dipilih untuk jenis ini (aturan H-). */
const minTanggalJenis = computed(() => {
    const h = jenisDipilih.value?.min_hari_sebelumnya || 0
    return h > 0 ? geser(h) : minTanggal.value
})

/**
 * Pindahkan tanggal yang sudah terlanjur terisi begitu wali berganti jenis.
 *
 * Tanpa ini, memilih jenis ber-aturan H-3 meninggalkan tanggal hari ini di
 * ruasnya: nilainya di bawah `min`, peramban cuma menggumam "tanggal tidak
 * valid" saat tombol ditekan, dan wali tidak diberi tahu aturan mana yang
 * dilanggar. Tanggal digeser sekalian supaya yang terlihat selalu sah.
 */
watch(minTanggalJenis, (min) => {
    if (!min) return
    if (f.value.tanggal_mulai < min) f.value.tanggal_mulai = min
    if (f.value.tanggal_selesai < f.value.tanggal_mulai) f.value.tanggal_selesai = f.value.tanggal_mulai
})

/** Rapikan juga bila jenis baru punya batas durasi lebih pendek. */
watch(durasiMaks, (maks) => {
    if (!maks || !durasi.value || durasi.value <= maks) return
    const akhir = new Date(f.value.tanggal_mulai)
    akhir.setDate(akhir.getDate() + maks - 1)
    f.value.tanggal_selesai = akhir.toISOString().slice(0, 10)
})

const STATUS = {
    diajukan:   { label: 'Menunggu keputusan', nada: 'warn', ikon: 'hourglass' },
    disetujui:  { label: 'Disetujui', nada: 'ok', ikon: 'check' },
    ditolak:    { label: 'Ditolak', nada: 'danger', ikon: 'x' },
    selesai:    { label: 'Selesai', nada: 'netral', ikon: 'check' },
    dibatalkan: { label: 'Dibatalkan', nada: 'netral', ikon: 'x' },
}
const st = (s) => STATUS[s] || { label: s, nada: 'netral', ikon: 'info' }

async function bukaForm() {
    galatForm.value = ''; galatRuas.value = {}; sukses.value = ''
    f.value = kosong(); berkas.value = null

    // Bila yang tersisa cuma pintu darurat, langkah memilih jenis tidak
    // menawarkan pilihan apa pun — jadi dilewati, bukan ditampilkan kosong.
    if (hanyaDarurat.value) {
        f.value.jenis_izin_santri_id = pintuDarurat.value.id
        langkah.value = 2
    } else {
        f.value.jenis_izin_santri_id = null
        langkah.value = 1
    }

    formBuka.value = true
    await nextTick()
    ;(langkah.value === 1 ? ruasPertama.value : ruasTanggal.value)?.focus()
}

/** Pilih jenis sekaligus maju: dua ketukan jadi satu. */
async function pilihJenis(j) {
    if (j.habis) return
    f.value.jenis_izin_santri_id = j.id
    galatRuas.value = {}
    langkah.value = 2
    await nextTick()
    keAtas()
    // Fokus pindah ke ruas pertama langkah 2. Tanpa ini fokus tertinggal di
    // tombol yang baru saja hilang, artinya jatuh ke body: pemakai papan
    // tombol dan pembaca layar kehilangan tempatnya di tengah formulir.
    ruasTanggal.value?.focus()
}

async function kembaliKeJenis() {
    langkah.value = 1
    await nextTick()
    keAtas()
    ruasPertama.value?.focus()
}

/**
 * Lembar dikembalikan ke atas tiap ganti langkah.
 *
 * Tanpa ini, wali yang menggulir sampai jenis terakhir lalu memilihnya
 * mendarat di langkah 2 pada posisi gulir yang sama — di tengah formulir,
 * dengan jenis terpilih dan tanggal tak terlihat di atasnya.
 */
function keAtas() {
    lembar.value?.scrollTo({ top: 0, behavior: 'instant' })
}

function tutupForm() {
    if (mengirim.value) return
    formBuka.value = false
    langkah.value = 1
}

function pilihBerkas(e) {
    const b = e.target.files?.[0] || null
    berkas.value = b
    f.value.lampiran = b
}

function hapusBerkas() {
    berkas.value = null
    f.value.lampiran = null
}

async function kirim() {
    mengirim.value = true
    galatForm.value = ''; galatRuas.value = {}

    // FormData, bukan JSON: ada lampiran berkas di dalamnya.
    const fd = new FormData()
    fd.append('jenis_izin_santri_id', f.value.jenis_izin_santri_id)
    fd.append('alasan', f.value.alasan)
    fd.append('tanggal_mulai', f.value.tanggal_mulai)
    fd.append('tanggal_selesai', f.value.tanggal_selesai)
    if (f.value.lampiran) fd.append('lampiran', f.value.lampiran)

    try {
        const r = await api.post('/izin', fd, { headers: { 'Content-Type': 'multipart/form-data' } })
        formBuka.value = false
        sukses.value = r.data.message || 'Pengajuan terkirim.'
        await muat()
    } catch (e) {
        const res = e.response
        // 422 dari validasi ruas vs 422 dari aturan service: yang pertama
        // ditempel ke ruasnya, yang kedua tampil sebagai satu pesan.
        if (res?.status === 422 && res.data?.errors) {
            galatRuas.value = Object.fromEntries(
                Object.entries(res.data.errors).map(([k, v]) => [k, v[0]])
            )
            galatForm.value = 'Periksa kembali isian yang ditandai.'
            // Galat yang menempel pada pilihan jenis hidup di langkah 1;
            // dibiarkan di langkah 2 ia tidak pernah terlihat sama sekali.
            if (galatRuas.value.jenis_izin_santri_id && !hanyaDarurat.value) {
                langkah.value = 1
            }
        } else {
            galatForm.value = res?.data?.message || 'Gagal mengirim pengajuan. Coba lagi.'
        }
    } finally {
        mengirim.value = false
    }
}

const membatalkan = ref(null)
async function batalkan(izin) {
    if (membatalkan.value) return
    membatalkan.value = izin.id
    try {
        const r = await api.post(`/izin/${izin.id}/batal`)
        sukses.value = r.data.message || 'Pengajuan dibatalkan.'
        await muat()
    } catch (e) {
        galat.value = false
        sukses.value = ''
        alert(e.response?.data?.message || 'Gagal membatalkan pengajuan.')
    } finally {
        membatalkan.value = null
    }
}

function padaTombol(e) {
    if (e.key !== 'Escape' || !formBuka.value) return
    // Escape di langkah kedua mundur dulu. Menutup seluruh lembar akan
    // membuang tanggal dan alasan yang sudah diisi hanya karena wali ingin
    // mengganti jenisnya.
    if (langkah.value === 2 && !hanyaDarurat.value) kembaliKeJenis()
    else tutupForm()
}
</script>

<template>
    <div v-if="galat" class="s-kartu keadaan">
        <p class="s-body-kuat">Gagal memuat data perizinan</p>
        <button type="button" class="tombol" @click="muat">Coba lagi</button>
    </div>

    <div v-else class="halaman" @keydown="padaTombol">
        <!-- ══ Banner + ajakan ════════════════════════════════════════════ -->
        <section class="banner">
            <div class="banner-kilap" aria-hidden="true"></div>

            <div class="banner-atas">
                <span class="banner-ikon"><Ikon nama="clipboard-check" /></span>
                <div class="banner-judul">
                    <p class="s-label">Perizinan Santri</p>
                    <p class="banner-teks">Ajukan izin langsung dari sini</p>
                </div>
            </div>

            <p class="banner-ket">
                Pengajuan diteruskan ke Petugas Perizinan saat itu juga.
                Keputusannya masuk ke lonceng di kanan atas.
            </p>

            <button type="button" class="banner-tombol" :disabled="tombolMati" @click="bukaForm">
                <Ikon nama="plus" /> Ajukan Izin Baru
            </button>

            <!-- Tombol mati harus menyebutkan alasannya; tanpa ini wali cuma
                 melihat tombol yang tidak bisa ditekan. -->
            <p v-if="alasanMati" class="banner-ingat">
                <Ikon nama="info" /> {{ alasanMati }}
            </p>
            <p v-else-if="hanyaDarurat" class="banner-ingat">
                <Ikon nama="info" />
                Kuota izin biasa sudah terpakai — yang tersisa hanya
                “{{ pintuDarurat.nama }}” untuk keadaan mendadak
            </p>
        </section>

        <p v-if="sukses" class="kabar kabar--ok" role="status">
            <Ikon nama="check" /> {{ sukses }}
        </p>

        <!-- ══ Riwayat pengajuan ══════════════════════════════════════════ -->
        <section class="bagian">
            <h2 class="s-label judul">Riwayat Pengajuan</h2>

            <div v-if="memuat" class="s-kartu keadaan">
                <span class="putar" aria-hidden="true"></span>
                <p class="ket">Memuat…</p>
            </div>

            <div v-else-if="!rows.length" class="s-kartu keadaan">
                <Ikon nama="clipboard-check" />
                <p class="s-body-kuat">Belum ada pengajuan izin</p>
                <p class="ket">Pengajuan yang Anda kirim akan muncul di sini beserta keputusannya.</p>
            </div>

            <div v-else class="daftar">
                <article v-for="z in rows" :key="z.id" class="s-kartu izin">
                    <div class="izin-atas">
                        <span class="pil" :class="`nada--${z.jenis === 'syari' ? 'info' : 'netral'}`">
                            {{ z.jenis_label }}
                        </span>
                        <span class="pil pil--status" :class="`nada--${st(z.status).nada}`">
                            <Ikon :nama="st(z.status).ikon" /> {{ st(z.status).label }}
                        </span>
                    </div>

                    <p class="izin-rentang">
                        <Ikon nama="calendar-days" />
                        <b>{{ z.rentang }}</b>
                        <span v-if="z.hari" class="izin-hari">{{ z.hari }} hari</span>
                    </p>

                    <p class="izin-alasan">{{ z.alasan }}</p>

                    <p v-if="z.catatan" class="izin-catatan" :class="`nada--${st(z.status).nada}`">
                        <Ikon nama="file-text" />
                        <span>
                            <b>{{ z.status === 'ditolak' ? 'Alasan penolakan' : 'Catatan petugas' }}:</b>
                            {{ z.catatan }}
                        </span>
                    </p>

                    <div class="izin-kaki">
                        <span v-if="z.diputuskan">Diputuskan {{ z.diputuskan }}<template v-if="z.petugas"> · {{ z.petugas }}</template></span>
                        <span v-else>Diajukan {{ z.diajukan }}</span>
                    </div>

                    <div v-if="z.lampiran || z.bisa_batal" class="izin-aksi">
                        <a v-if="z.lampiran" class="aksi aksi--halus" :href="z.lampiran" target="_blank" rel="noopener">
                            <Ikon nama="paperclip" /> Lampiran
                        </a>
                        <button v-if="z.bisa_batal" type="button" class="aksi aksi--batal"
                                :disabled="membatalkan === z.id" @click="batalkan(z)">
                            <Ikon nama="x" /> {{ membatalkan === z.id ? 'Membatalkan…' : 'Batalkan' }}
                        </button>
                    </div>
                </article>
            </div>
        </section>
    </div>

    <!-- ══ Formulir: lembar dari bawah ════════════════════════════════════ -->
    <Teleport to="body">
        <div v-if="formBuka" class="tudung" @click="tutupForm" aria-hidden="true"></div>

        <div v-if="formBuka" ref="lembar" class="lembar" role="dialog" aria-modal="true"
             aria-labelledby="judul-form" @keydown="padaTombol">
            <div class="lembar-genggam" aria-hidden="true"></div>

            <div class="lembar-kepala">
                <!-- Tombol mundur menggantikan tempat yang sama, bukan tambahan:
                     di langkah kedua wali butuh jalan keluar yang tidak
                     membuang isian, dan "tutup" bukan jalan itu. -->
                <button v-if="langkah === 2 && !hanyaDarurat" type="button" class="lembar-mundur"
                        aria-label="Kembali memilih jenis izin" @click="kembaliKeJenis">
                    <Ikon nama="chevron-left" />
                </button>
                <div class="lembar-teks">
                    <h2 id="judul-form" class="lembar-judul">
                        {{ langkah === 1 ? 'Pilih jenis izin' : 'Detail pengajuan' }}
                    </h2>
                    <p v-if="!hanyaDarurat" class="lembar-langkah">Langkah {{ langkah }} dari 2</p>
                </div>
                <button type="button" class="lembar-tutup" aria-label="Tutup formulir" @click="tutupForm">
                    <Ikon nama="x" />
                </button>
            </div>

            <!-- ── Langkah 1: jenis ──────────────────────────────────── -->
            <!-- Baris ketuk, bukan radio: satu ketukan memilih DAN maju.
                 Yang habis tetap tampil dengan angkanya — wali berhak tahu
                 kuotanya memang sudah terpakai, bukan menemukan pilihannya
                 hilang tanpa penjelasan. -->
            <div v-if="langkah === 1" class="pilihan" role="group" aria-label="Jenis izin yang tersedia">
                <button v-for="(j, i) in daftarJenis" :key="j.id" type="button"
                        class="baris" :class="{ terpilih: f.jenis_izin_santri_id === j.id, mati: j.habis, darurat: j.is_lainnya }"
                        :ref="i === 0 ? (el) => (ruasPertama = el) : null"
                        :disabled="j.habis" @click="pilihJenis(j)">
                    <span class="baris-isi">
                        <span class="baris-atas">
                            <b class="baris-nama">{{ j.nama }}</b>
                            <span v-if="j.berkuota" class="kuota-pil"
                                  :class="j.habis ? 'kuota-pil--habis' : 'kuota-pil--sisa'">
                                {{ j.habis ? 'habis' : `sisa ${j.sisa}` }}
                            </span>
                        </span>
                        <span class="baris-ket">
                            <template v-if="j.habis">
                                Terpakai {{ j.terpakai }} dari {{ j.maks }}
                                {{ j.satuan === 'hari' ? 'hari' : 'kali' }} {{ j.periode }}
                            </template>
                            <template v-else-if="j.deskripsi">{{ j.deskripsi }}</template>
                            <template v-else-if="j.berkuota">
                                {{ j.maks }} {{ j.satuan === 'hari' ? 'hari' : 'kali' }} {{ j.periode }}
                            </template>
                            <template v-else>Tanpa batas kuota</template>
                        </span>
                    </span>
                    <Ikon v-if="!j.habis" nama="chevron-right" />
                </button>

                <p v-if="galatRuas.jenis_izin_santri_id" class="galat-ruas">
                    {{ galatRuas.jenis_izin_santri_id }}
                </p>
                <p class="bantuan bantuan--kecil">
                    Daftar ini ditentukan pengurus. Bila yang Anda perlukan tidak ada,
                    pilih “Izin Lainnya”.
                </p>
            </div>

            <!-- ── Langkah 2: detail ─────────────────────────────────────── -->
            <form v-else class="form" @submit.prevent="kirim">
                <!-- Jenis terpilih tetap terlihat: tanpa ini wali mengisi
                     tanggal tanpa tahu lagi aturan mana yang sedang berlaku. -->
                <div v-if="jenisDipilih" class="terpilih-kartu">
                    <div class="terpilih-teks">
                        <b>{{ jenisDipilih.nama }}</b>
                        <span v-if="jenisDipilih.berkuota && jenisDipilih.sisa !== null">
                            Sisa {{ jenisDipilih.sisa }} dari {{ jenisDipilih.maks }}
                            {{ jenisDipilih.satuan === 'hari' ? 'hari' : 'kali' }} {{ jenisDipilih.periode }}
                        </span>
                        <span v-else>Tanpa batas kuota</span>
                    </div>
                    <button v-if="!hanyaDarurat" type="button" class="terpilih-ubah" @click="kembaliKeJenis">
                        Ubah
                    </button>
                </div>

                <!-- Aturan jenis ini, satu kalimat. Dibaca sebelum mengisi,
                     bukan muncul sebagai penolakan setelah tombol ditekan. -->
                <p v-if="aturanJenis" class="aturan">
                    <Ikon nama="info" />
                    <span>{{ aturanJenis }}</span>
                </p>

                <div class="ruas-baris">
                    <div class="ruas">
                        <label class="label" for="mulai">Tanggal mulai</label>
                        <input id="mulai" ref="ruasTanggal" v-model="f.tanggal_mulai" type="date" class="masukan"
                               :min="minTanggalJenis" :max="maxTanggal" required
                               @change="f.tanggal_selesai < f.tanggal_mulai && (f.tanggal_selesai = f.tanggal_mulai)" />
                        <p v-if="galatRuas.tanggal_mulai" class="galat-ruas">{{ galatRuas.tanggal_mulai }}</p>
                    </div>
                    <div class="ruas">
                        <label class="label" for="selesai">
                            Tanggal selesai
                            <!-- Durasi menempel pada ruas yang menentukannya, bukan
                                 jadi paragraf sendiri di bawah: begitu angkanya
                                 melebihi batas, yang merah adalah ruas yang salah. -->
                            <span v-if="durasi" class="pil-durasi"
                                  :class="{ lebih: durasiLebih }">{{ durasi }} hari</span>
                        </label>
                        <input id="selesai" v-model="f.tanggal_selesai" type="date" class="masukan"
                               :min="f.tanggal_mulai" :max="maxTanggal" required />
                        <p v-if="galatRuas.tanggal_selesai" class="galat-ruas">{{ galatRuas.tanggal_selesai }}</p>
                    </div>
                </div>

                <p class="bantuan bantuan--kecil">
                    Bisa dipilih dari {{ batas.mundur_hari }} hari lalu sampai
                    {{ batas.maju_hari }} hari ke depan.
                </p>

                <div class="ruas">
                    <label class="label" for="alasan">Alasan izin</label>
                    <textarea id="alasan" v-model="f.alasan" class="masukan area" rows="3" maxlength="255"
                              required placeholder="Contoh: Sakit demam, dirawat di rumah selama dua hari"></textarea>
                    <div class="ruas-kaki">
                        <p v-if="galatRuas.alasan" class="galat-ruas">{{ galatRuas.alasan }}</p>
                        <p v-else class="bantuan bantuan--kecil">Tuliskan keterangan yang jelas untuk petugas.</p>
                        <span class="hitung" :class="{ hampir: f.alasan.length > 230 }">{{ f.alasan.length }}/255</span>
                    </div>
                </div>

                <div class="ruas">
                    <span class="label">
                        Lampiran
                        <span v-if="jenisDipilih?.butuh_lampiran" class="wajib">(wajib)</span>
                        <span v-else class="opsional">(opsional)</span>
                    </span>
                    <label v-if="!berkas" class="unggah">
                        <input type="file" class="sr" accept="image/jpeg,image/png,image/webp,application/pdf"
                               @change="pilihBerkas" />
                        <Ikon nama="paperclip" />
                        <span>Pilih surat dokter atau bukti lain</span>
                        <small>JPG, PNG, WEBP, atau PDF — maksimal 4 MB</small>
                    </label>
                    <div v-else class="berkas">
                        <Ikon nama="paperclip" />
                        <span class="berkas-nama">{{ berkas.name }}</span>
                        <button type="button" class="berkas-hapus" aria-label="Hapus lampiran" @click="hapusBerkas">
                            <Ikon nama="x" />
                        </button>
                    </div>
                    <p v-if="galatRuas.lampiran" class="galat-ruas">{{ galatRuas.lampiran }}</p>
                </div>

                <p v-if="galatForm" class="kabar kabar--galat" role="alert">
                    <Ikon nama="circle-alert" /> {{ galatForm }}
                </p>

                <button type="submit" class="kirim" :disabled="mengirim || durasiLebih">
                    <span v-if="mengirim" class="putar putar--kecil" aria-hidden="true"></span>
                    {{ mengirim ? 'Mengirim…' : 'Kirim Pengajuan' }}
                </button>
                <p class="bantuan bantuan--kecil tengah">
                    Petugas Perizinan menerima pemberitahuan segera setelah dikirim.
                </p>
            </form>
        </div>
    </Teleport>
</template>

<style scoped>
.halaman { display: flex; flex-direction: column; gap: var(--s6); padding-bottom: var(--s6); }
.judul { margin: 0 0 var(--s2) var(--s1); color: var(--s-text-muted); }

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
.banner-teks { margin: 1px 0 0; font-size: var(--f-judul); font-weight: 800; letter-spacing: -.015em; }
.banner-ket { margin: var(--s4) 0 0; font-size: var(--f-kecil); line-height: 1.5; opacity: .9; }

.banner-tombol {
    display: flex; align-items: center; justify-content: center; gap: 7px;
    width: 100%; min-height: 48px; margin-top: var(--s4);
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: #fff; color: var(--biru-tua);
    font: inherit; font-size: var(--f-sedang); font-weight: 800;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.banner-tombol:active { transform: scale(.98); }
.banner-tombol:disabled { opacity: .55; cursor: not-allowed; transform: none; }
.banner-tombol :deep(.ikon) { width: 17px; height: 17px; }
.banner-ingat {
    display: flex; align-items: center; gap: 6px;
    margin: var(--s3) 0 0; padding: 7px 10px; border-radius: 999px;
    background: rgba(255, 255, 255, .16); font-size: var(--f-label); font-weight: 700;
}
.banner-ingat :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; }

/* ── Kabar ──────────────────────────────────────────────────────────────── */
.kabar {
    display: flex; align-items: flex-start; gap: 7px;
    margin: 0; padding: var(--s3) var(--s4); border-radius: var(--s-r);
    font-size: var(--f-kecil); font-weight: 600; line-height: 1.45;
}
.kabar :deep(.ikon) { width: 15px; height: 15px; flex: 0 0 auto; margin-top: 1px; }
.kabar--ok { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.kabar--galat { background: var(--s-danger-soft); color: var(--s-danger-ink); }

/* ── Kartu izin ─────────────────────────────────────────────────────────── */
.daftar { display: flex; flex-direction: column; gap: var(--s3); }
.izin { padding: var(--s4); }
.izin-atas { display: flex; flex-wrap: wrap; align-items: center; gap: var(--s2); margin-bottom: var(--s3); }
.pil {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 2px 8px; border-radius: 999px;
    font-size: var(--f-label); font-weight: 700;
    background: var(--s-surface-2); color: var(--s-text-muted);
}
.pil :deep(.ikon) { width: 12px; height: 12px; }
.pil--status { margin-left: auto; }
.pil.nada--ok { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.pil.nada--warn { background: var(--s-warn-soft); color: var(--s-warn-ink); }
.pil.nada--info { background: var(--s-info-soft); color: var(--s-info-ink); }
.pil.nada--danger { background: var(--s-danger-soft); color: var(--s-danger-ink); }

.izin-rentang {
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
    margin: 0; font-size: var(--f-sedang); color: var(--s-text);
}
.izin-rentang :deep(.ikon) { width: 15px; height: 15px; color: var(--s-text-muted); }
.izin-hari {
    padding: 1px 7px; border-radius: 999px;
    background: var(--s-surface-2); color: var(--s-text-muted);
    font-size: var(--f-label); font-weight: 700;
}
.izin-alasan { margin: var(--s2) 0 0; font-size: var(--f-kecil); color: var(--s-text); line-height: 1.5; }

.izin-catatan {
    display: flex; align-items: flex-start; gap: 6px;
    margin: var(--s3) 0 0; padding: 8px 10px; border-radius: var(--s-r-sm);
    background: var(--s-surface-2); color: var(--s-text-muted);
    font-size: var(--f-label); line-height: 1.5;
}
.izin-catatan.nada--danger { background: var(--s-danger-soft); color: var(--s-danger-ink); }
.izin-catatan.nada--ok { background: var(--s-ok-soft); color: var(--s-ok-ink); }
.izin-catatan :deep(.ikon) { width: 13px; height: 13px; flex: 0 0 auto; margin-top: 1px; }

.izin-kaki { margin-top: var(--s3); font-size: var(--f-label); color: var(--s-text-muted); }

.izin-aksi { display: flex; gap: var(--s2); margin-top: var(--s3); }
.aksi {
    display: inline-flex; align-items: center; justify-content: center; gap: 5px;
    flex: 1 1 0; min-height: 44px; padding: 0 var(--s3);
    border-radius: var(--s-r); border: 1px solid var(--s-border);
    background: var(--s-surface-2); color: var(--s-text-muted);
    font: inherit; font-size: var(--f-label); font-weight: 700;
    text-decoration: none; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.aksi :deep(.ikon) { width: 14px; height: 14px; }
.aksi--batal { background: var(--s-danger-soft); color: var(--s-danger-ink); border-color: transparent; }
.aksi:disabled { opacity: .6; cursor: progress; }

/* ── Lembar formulir ────────────────────────────────────────────────────── */
.tudung {
    position: fixed; inset: 0; z-index: 90;
    background: rgba(4, 12, 40, .5);
    -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px);
    animation: pudar .2s var(--ease);
}
.lembar {
    position: fixed; z-index: 91; left: 0; right: 0; bottom: 0;
    max-height: 92vh; overflow-y: auto;
    padding: var(--s3) var(--s5) calc(var(--s6) + env(safe-area-inset-bottom));
    border-radius: var(--s-r-xl) var(--s-r-xl) 0 0;
    background: var(--s-surface);
    border-top: 1px solid var(--s-border);
    box-shadow: 0 -20px 50px -24px rgba(4, 18, 80, .5);
    animation: naik .26s var(--ease);
}
/* Di layar lebar lembar jadi kotak di tengah; menempel ke bawah di monitor
   terlihat seperti cacat, bukan pilihan. */
@media (min-width: 640px) {
    .lembar {
        left: 50%; bottom: auto; top: 50%; right: auto;
        transform: translate(-50%, -50%);
        width: 480px; border-radius: var(--s-r-xl);
        animation: munculTengah .22s var(--ease);
    }
}
@keyframes pudar { from { opacity: 0; } }
@keyframes naik { from { transform: translateY(18px); opacity: .6; } }
@keyframes munculTengah { from { transform: translate(-50%, -48%); opacity: .6; } }
@media (prefers-reduced-motion: reduce) {
    .tudung, .lembar { animation: none; }
}

.lembar-genggam {
    width: 38px; height: 4px; margin: 0 auto var(--s3);
    border-radius: 999px; background: var(--s-border-kuat);
}
@media (min-width: 640px) { .lembar-genggam { display: none; } }

.lembar-kepala { display: flex; align-items: center; gap: var(--s3); margin-bottom: var(--s4); }
.lembar-judul {
    margin: 0;
    font-size: var(--f-judul); font-weight: 800; color: var(--s-text); letter-spacing: -.015em;
}
.lembar-tutup {
    flex: 0 0 auto; width: 44px; height: 44px; margin-right: -10px;
    display: grid; place-items: center;
    background: none; border: 0; border-radius: var(--s-r); cursor: pointer;
    color: var(--s-text-muted);
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.lembar-tutup :deep(.ikon) { width: 19px; height: 19px; }

/* ── Ruas formulir ──────────────────────────────────────────────────────── */
.form { display: flex; flex-direction: column; gap: var(--s4); }
.ruas { border: 0; padding: 0; margin: 0; min-width: 0; }
.ruas-baris { display: grid; grid-template-columns: 1fr 1fr; gap: var(--s3); }
.label {
    display: block; margin: 0 0 6px; padding: 0;
    font-size: var(--f-label); font-weight: 700; color: var(--s-text-muted);
    text-transform: uppercase; letter-spacing: .04em;
}
.opsional { text-transform: none; letter-spacing: 0; font-weight: 500; }

.masukan {
    width: 100%; min-height: 48px; padding: 0 var(--s3);
    border-radius: var(--s-r); border: 1px solid var(--s-border);
    background: var(--s-surface-2); color: var(--s-text);
    /* 16px: di bawah itu iOS memperbesar layar sendiri saat ruas disentuh. */
    font: inherit; font-size: 16px;
    outline: none;
}
.masukan:focus-visible { border-color: var(--s-primary); box-shadow: 0 0 0 3px var(--lapis-isi); }
.area { min-height: 92px; padding: var(--s3); line-height: 1.5; resize: vertical; }

.sr {
    position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
    overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;
}

/* ── Langkah 1: baris pilihan jenis ─────────────────────────────────────── */
.pilihan { display: flex; flex-direction: column; gap: var(--s2); }

.baris {
    display: flex; align-items: center; gap: var(--s3);
    width: 100%; min-height: 60px; padding: var(--s3);
    text-align: left; font: inherit; cursor: pointer;
    border-radius: var(--s-r); border: 1px solid var(--s-border);
    background: var(--s-surface-2); color: var(--s-text);
    transition: border-color .15s var(--ease), background .15s var(--ease);
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.baris:hover:not(.mati) { border-color: var(--s-border-kuat); }
.baris:active:not(.mati) { background: var(--lapis-isi); }
.baris:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }
.baris :deep(.ikon) { flex: 0 0 auto; width: 16px; height: 16px; color: var(--s-text-dekor); }

.baris-isi { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.baris-atas { display: flex; align-items: center; gap: var(--s2); }
.baris-nama {
    flex: 1 1 auto; min-width: 0;
    font-size: var(--f-sedang); font-weight: 700; line-height: 1.3;
}
.baris-ket {
    font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.4;
    /* Satu baris saja: deskripsi jenis panjang tidak boleh membuat enam
       baris pilihan setinggi layar — itu persis masalah yang dipecah
       langkah ini. */
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

/* Terpilih tetap ditandai: wali yang mundur dari langkah 2 harus melihat
   pilihannya yang sekarang, bukan daftar yang tampak belum tersentuh. */
.baris.terpilih {
    border-color: var(--s-primary); background: var(--lapis-isi);
    box-shadow: inset 0 0 0 1px var(--s-primary);
}
.baris.darurat { border-style: dashed; }
.baris.mati { cursor: not-allowed; background: var(--s-surface); }
.baris.mati .baris-nama { color: var(--s-text-dekor); }

.kuota-pil {
    flex: 0 0 auto; padding: 2px var(--s2);
    border-radius: 999px; font-size: var(--f-label); font-weight: 800;
    letter-spacing: .01em; white-space: nowrap;
}
.kuota-pil--sisa  { background: var(--s-ok-soft);     color: var(--s-ok-ink); }
.kuota-pil--habis { background: var(--s-danger-soft); color: var(--s-danger-ink); }

/* ── Langkah 2: jenis terpilih + aturannya ──────────────────────────────── */
.terpilih-kartu {
    display: flex; align-items: center; gap: var(--s3);
    padding: var(--s3);
    border-radius: var(--s-r); border: 1px solid var(--s-primary);
    background: var(--s-primary-soft);
}
.terpilih-teks { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.terpilih-teks b {
    font-size: var(--f-sedang); font-weight: 800; color: var(--s-primary-soft-ink);
}
.terpilih-teks span { font-size: var(--f-label); color: var(--s-primary-soft-ink); opacity: .85; }
.terpilih-ubah {
    flex: 0 0 auto; min-height: 36px; padding: 0 var(--s3);
    border-radius: var(--s-r-sm); border: 1px solid var(--s-primary);
    background: transparent; color: var(--s-primary-soft-ink);
    font: inherit; font-size: var(--f-kecil); font-weight: 800; cursor: pointer;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.terpilih-ubah:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }

.aturan {
    display: flex; gap: var(--s2); align-items: flex-start;
    margin: calc(var(--s3) * -1) 0 0;
    font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5;
}
.aturan :deep(.ikon) { flex: 0 0 auto; width: 14px; height: 14px; margin-top: 1px; }
.wajib { text-transform: none; letter-spacing: 0; font-weight: 700; color: var(--s-danger-ink); }

/* Durasi menempel di label ruas yang menentukannya. */
.pil-durasi {
    margin-left: var(--s2); padding: 1px var(--s2);
    border-radius: 999px; text-transform: none; letter-spacing: 0;
    background: var(--s-info-soft); color: var(--s-info-ink); font-weight: 800;
}
.pil-durasi.lebih { background: var(--s-danger-soft); color: var(--s-danger-ink); }

/* ── Kepala lembar bertahap ─────────────────────────────────────────────── */
.lembar-teks { flex: 1 1 auto; min-width: 0; }
.lembar-langkah {
    margin: 1px 0 0; font-size: var(--f-label); color: var(--s-text-dekor);
    font-weight: 600; letter-spacing: .02em;
}
.lembar-mundur {
    flex: 0 0 auto; width: 40px; height: 40px; margin-left: -8px;
    display: grid; place-items: center;
    background: none; border: 0; border-radius: var(--s-r); cursor: pointer;
    color: var(--s-text-muted);
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.lembar-mundur:focus-visible { outline: 2px solid var(--s-primary); outline-offset: 2px; }
.lembar-mundur :deep(.ikon) { width: 20px; height: 20px; }

.bantuan { margin: 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
.bantuan--kecil { margin: 0; }
.tengah { text-align: center; }
.ruas-kaki { display: flex; align-items: baseline; justify-content: space-between; gap: var(--s3); margin-top: 5px; }
.hitung { flex: 0 0 auto; font-size: var(--f-label); color: var(--s-text-muted); font-variant-numeric: tabular-nums; }
.hitung.hampir { color: var(--s-warn-ink); font-weight: 700; }
.galat-ruas { margin: 5px 0 0; font-size: var(--f-label); font-weight: 700; color: var(--s-danger-ink); }

.unggah {
    display: flex; flex-direction: column; align-items: center; gap: 3px;
    padding: var(--s5) var(--s4); cursor: pointer;
    border-radius: var(--s-r); border: 1px dashed var(--s-border-kuat);
    background: var(--s-surface-2); text-align: center;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.unggah :deep(.ikon) { width: 20px; height: 20px; color: var(--s-text-muted); }
.unggah span { font-size: var(--f-kecil); font-weight: 600; color: var(--s-text); }
.unggah small { font-size: var(--f-label); color: var(--s-text-muted); }
.unggah:focus-within { outline: 2px solid var(--s-primary); outline-offset: 2px; }

.berkas {
    display: flex; align-items: center; gap: var(--s2);
    min-height: 48px; padding: 0 var(--s2) 0 var(--s3);
    border-radius: var(--s-r); border: 1px solid var(--s-border);
    background: var(--s-surface-2);
}
.berkas :deep(.ikon) { width: 15px; height: 15px; color: var(--s-text-muted); }
.berkas-nama {
    flex: 1 1 auto; min-width: 0; font-size: var(--f-kecil); color: var(--s-text);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.berkas-hapus {
    flex: 0 0 auto; width: 44px; height: 44px;
    display: grid; place-items: center;
    background: none; border: 0; cursor: pointer; color: var(--s-text-muted);
    -webkit-tap-highlight-color: transparent;
}

.kirim {
    display: flex; align-items: center; justify-content: center; gap: 8px;
    width: 100%; min-height: 50px;
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: var(--s-primary); color: var(--s-primary-ink);
    font: inherit; font-size: var(--f-sedang); font-weight: 800;
    transition: transform .15s var(--ease);
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.kirim:active { transform: scale(.985); }
.kirim:disabled { opacity: .6; cursor: not-allowed; transform: none; }

/* ── Keadaan ───────────────────────────────────────────────────────────── */
.keadaan { padding: var(--s6) var(--s5); text-align: center; }
.keadaan :deep(.ikon) { width: 26px; height: 26px; color: var(--s-text-muted); margin-bottom: var(--s2); }
.keadaan p { margin: 0; }
.putar {
    display: inline-block; width: 26px; height: 26px; margin-bottom: var(--s3);
    border: 2px solid var(--lapis-tepi); border-top-color: var(--s-primary);
    border-radius: 50%; animation: putar .8s linear infinite;
}
.putar--kecil {
    width: 16px; height: 16px; margin: 0;
    border-color: rgba(255, 255, 255, .4); border-top-color: #fff;
}
@keyframes putar { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .putar { animation-duration: 2s; } }
.tombol {
    margin-top: var(--s3); min-height: 44px; padding: 0 var(--s5);
    border: 0; border-radius: var(--s-r); cursor: pointer;
    background: var(--s-primary); color: var(--s-primary-ink); font: inherit; font-weight: 700;
}

.ket { margin: 4px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
</style>

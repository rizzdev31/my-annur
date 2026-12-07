import { reactive } from 'vue'

/**
 * Periode yang sedang DILIHAT di beranda.
 *
 * Dulu bulan hanya hidup di dalam StripTanggal: pemilihnya satu komponen
 * dengan yang memakainya, jadi state-nya cukup lokal. Sekarang pemilihnya
 * duduk di kepala biru (dirender Layout lewat KartuSantri) sedangkan yang
 * memuat datanya adalah Beranda — dua pohon komponen yang tidak bertemu.
 * Jadi bulannya diangkat ke sini, bukan dioper lewat rantai prop/emit yang
 * harus menembus Layout.
 *
 * `label` ditulis Beranda dari jawaban server, BUKAN dihitung di sini:
 * yang berhak menyatakan "ini bulan apa" adalah bulan yang angkanya benar
 * benar diambil. Kalau jam perangkat wali meleset, pil tanggal tetap
 * menyebut bulan yang datanya sedang ditampilkan.
 */

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember']

/** Awal bulan, digeser n bulan dari hari ini. Tanggal 1 dulu supaya
 *  31 Januari + 1 bulan tidak melompat ke Maret. */
function bulanKe(n) {
    const d = new Date()
    d.setDate(1)
    d.setHours(0, 0, 0, 0)
    d.setMonth(d.getMonth() + n)
    return d
}

export const periode = reactive({
    /** 0 = bulan ini. Negatif = ke belakang. Tidak pernah positif:
     *  bulan yang belum terjadi tidak punya sesi untuk direkap. */
    offset: 0,

    /** Label dari server ("Desember 2026") dan offset yang dijawabnya.
     *  Keduanya sepasang: label tanpa pemiliknya akan tetap terpampang
     *  setelah wali menggeser bulan, sehingga pil menyebut bulan lama
     *  sementara anak panah sudah menunjuk bulan baru. */
    label: '',
    labelUntuk: null,

    /** true selagi beranda memuat ulang — pil tanggal memakainya untuk
     *  menonaktifkan tombol, supaya ketukan beruntun tidak menumpuk
     *  permintaan yang jawabannya saling mendahului. */
    memuat: false,

    get diBulanIni() { return this.offset === 0 },

    /** Parameter `?bulan=` untuk /api/santri/beranda. Selalu dikirim —
     *  dengan begitu label yang dipulangkan server pasti bulan yang sama
     *  dengan yang ditunjuk pil tanggal. */
    get kunci() {
        const d = bulanKe(this.offset)
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
    },

    /** Label cadangan selagi jawaban server belum datang. */
    get labelLokal() {
        const d = bulanKe(this.offset)
        return `${NAMA_BULAN[d.getMonth()]} ${d.getFullYear()}`
    },

    /** Yang dibaca pil tanggal.
     *
     *  Hitungan perangkat dipakai SEGERA saat diketuk — tanpa itu labelnya
     *  diam sampai jaringan menjawab, dan tombol yang tidak mengubah apa
     *  pun selama satu detik terbaca sebagai tombol rusak. Begitu jawaban
     *  datang, kata-kata server yang menang: dia yang tahu angka-angka di
     *  halaman ini milik bulan apa. */
    get labelTampil() {
        return this.label && this.labelUntuk === this.offset ? this.label : this.labelLokal
    },

    /** Dipanggil beranda setiap kali jawaban datang. `untuk` adalah offset
     *  SAAT PERMINTAAN DIKIRIM, bukan saat jawabannya tiba. */
    catatLabel(untuk, label) {
        if (!label) return
        this.label = label
        this.labelUntuk = untuk
    },

    /** Dipanggil beranda saat halaman dibuka: periode selalu mulai dari
     *  bulan berjalan. Store ini hidup selama tab dibuka, jadi tanpa ini
     *  wali yang tadi melihat September lalu berpindah halaman dan kembali
     *  akan menemukan beranda masih di September tanpa sebab yang terlihat. */
    mulaiUlang() {
        this.offset = 0
        this.label = ''
        this.labelUntuk = null
    },

    geser(n) {
        const tujuan = this.offset + n
        if (tujuan > 0) return          // tidak ke masa depan
        this.offset = tujuan
    },

    reset() { this.offset = 0 },
})

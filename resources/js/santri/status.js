/**
 * Lima status kehadiran santri — satu sumber untuk seluruh portal.
 *
 * Dulu peta ini ditulis ulang di tiap komponen yang membutuhkannya. Begitu
 * halaman laporan dipecah jadi beberapa komponen, salinan itu berubah jadi
 * jebakan: satu salinan menyebut 'alpha' sebagai "Alpha", salinan lain
 * "Tanpa keterangan", dan wali membaca dua kata untuk satu kejadian yang
 * sama di halaman yang sama.
 *
 * Tiap status punya LABEL TEKS di samping nadanya — warna tidak pernah
 * boleh jadi satu-satunya pembawa arti.
 */
export const STATUS = {
    hadir: { label: 'Hadir', nada: 'ok' },
    telat: { label: 'Telat', nada: 'warn' },
    izin:  { label: 'Izin', nada: 'info' },
    sakit: { label: 'Sakit', nada: 'info' },
    alpha: { label: 'Tanpa keterangan', nada: 'danger' },
}

export const statusLabel = (s) => STATUS[s]?.label ?? s
export const statusNada = (s) => STATUS[s]?.nada ?? 'netral'

/**
 * Nada satu HARI, dibaca dari status terburuk di dalamnya.
 *
 * Sengaja pesimistis: satu sesi alpha di antara lima sesi hadir membuat
 * hari itu merah. Hari yang ditandai hijau padahal ada bolong di dalamnya
 * adalah laporan yang menenangkan orang tua secara keliru — persis lawan
 * dari gunanya halaman ini.
 */
export function nadaHari(h) {
    if (!h || !h.total) {
        /* Hari tanpa kehadiran tercatat ada dua rupa, dan menggambar
           keduanya sama membuat rel tanggal berbohong: hari Minggu yang
           memang kosong terlihat persis seperti hari yang dijadwalkan empat
           pelajaran lalu tak satu pun dicatat. */
        return h?.tak_tercatat ? 'bayangan' : 'kosong'
    }
    if (h.alpha) return 'danger'
    if (h.telat || h.izin || h.sakit) return 'warn'
    return 'ok'
}

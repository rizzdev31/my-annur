import { ref } from 'vue'

/**
 * Setelan tampilan yang dipilih wali, di luar tema terang/gelap.
 *
 * Satu-satunya isinya saat ini: desain kartu identitas. Kartu lama
 * (KartuSantri.vue) TIDAK dihapus saat desain baru masuk — selama desain
 * barunya belum diputuskan, wali dan pengurus harus bisa menengok keduanya
 * di ponsel sungguhan, bukan menilai dari tangkapan layar.
 *
 * `desainKartu` adalah ref tingkat-modul, jadi Layout dan Akun memegang
 * NILAI YANG SAMA: menukar pilihan di Akun langsung mengubah kartu di
 * beranda tanpa muat ulang. Kalau tiap layar menyimpan salinannya sendiri,
 * keduanya akan berselisih sampai halaman disegarkan.
 */
const KUNCI = 'santri_desain_kartu'
export const DESAIN_BAWAAN = 'baru'

function muat() {
    try {
        return localStorage.getItem(KUNCI) === 'klasik' ? 'klasik' : DESAIN_BAWAAN
    } catch (_) {
        // Mode privat sebagian peramban melempar saat localStorage dibaca.
        return DESAIN_BAWAAN
    }
}

export const desainKartu = ref(muat())

export function pasangDesainKartu(nilai) {
    const v = nilai === 'klasik' ? 'klasik' : DESAIN_BAWAAN
    desainKartu.value = v
    try { localStorage.setItem(KUNCI, v) } catch (_) { /* mode privat: abaikan */ }
}

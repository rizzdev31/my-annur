import { reactive } from 'vue'
import api from '../api'

/**
 * Satu sumber pengumuman untuk seluruh PWA santri.
 *
 * Ada DUA tempat yang menampilkannya — pop-up papan pengumuman dan wadah
 * "Untuk Ananda" di beranda. Kalau keduanya memanggil /pengumuman sendiri,
 * endpoint yang sama ditarik dua kali tiap beranda dibuka, dan lebih buruk:
 * keduanya bisa memegang daftar yang sedikit berbeda bila salah satu gagal.
 *
 * Pembagian tugasnya tegas, supaya satu pengumuman tidak muncul dua kali:
 *   umum   → pop-up  (tempelan papan pengumuman, untuk semua)
 *   khusus → wadah   (ditujukan ke ananda; tidak dibuang ke pop-up)
 */
export const pengumuman = reactive({
    umum: [],
    khusus: [],
    dimuat: false,
    memuat: false,

    get khususBelum() {
        return this.khusus.filter((p) => !p.sudah_dibaca).length
    },

    async muat(paksa = false) {
        if (this.memuat || (this.dimuat && !paksa)) return
        this.memuat = true
        try {
            const r = (await api.get('/pengumuman')).data
            // Pakai `khusus`/`umum` bila server sudah mengirimkannya; kalau
            // tidak, pisahkan sendiri dari `daftar`. Ini menjaga PWA tetap
            // hidup bila peladen belum diperbarui.
            if (Array.isArray(r?.khusus) || Array.isArray(r?.umum)) {
                this.khusus = r.khusus ?? []
                this.umum = r.umum ?? []
            } else {
                const semua = r?.daftar ?? (r?.data ? [r.data] : [])
                this.khusus = semua.filter((x) => x?.khusus)
                this.umum = semua.filter((x) => x && !x.khusus)
            }
            this.dimuat = true
        } catch (_) {
            // Diamkan: pengumuman bukan tulang punggung beranda, dan
            // kegagalannya tidak boleh menjatuhkan halaman.
        } finally {
            this.memuat = false
        }
    },

    /**
     * Tandai sudah dibaca. Keadaan di layar diubah LEBIH DULU supaya titik
     * "belum dibaca" hilang seketika; kegagalan jaringan hanya berarti
     * tanda bacanya terkirim lain kali, bukan layar yang membeku.
     */
    async tandaiDibaca(id) {
        const p = this.khusus.find((x) => x.id === id) || this.umum.find((x) => x.id === id)
        if (!p || p.sudah_dibaca) return
        p.sudah_dibaca = true
        try { await api.post(`/pengumuman/${id}/baca`) } catch (_) { /* diamkan */ }
    },
})

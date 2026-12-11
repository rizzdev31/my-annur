import { watch, onBeforeUnmount } from 'vue'

/**
 * Seret-untuk-menggulir pada penggulir mendatar.
 *
 * HANYA untuk tetikus. Di layar sentuh peramban sudah menggulir sendiri,
 * lengkap dengan momentum dan karet di ujungnya; mengambil alih sentuhan
 * berarti menulis ulang semua itu dengan tangan dan selalu kalah. Yang benar-
 * benar tidak punya cara menggeser adalah penunjuk halus: di laptop, petak
 * berita dan menu hanya bisa digulir dengan roda mendatar atau Shift+roda,
 * dua gerakan yang tidak akan ditemukan sendiri oleh siapa pun.
 *
 * Tiga hal yang membuatnya tidak menipu:
 *
 *   1. AMBANG 6px. Di bawah itu gerakan tetap dianggap ketukan, jadi tangan
 *      yang bergetar sedikit saat mengklik berita tetap membuka beritanya.
 *
 *   2. Satu klik ditahan sesudah menggeser. Tanpa ini, melepas tetikus di
 *      akhir seretan akan membuka berita yang kebetulan ada di bawah kursor
 *      — seretan berubah jadi navigasi yang tidak diminta.
 *
 *   3. dragstart dicegah. Petak berita berisi <img> di dalam <a>, dan
 *      keduanya bawaan-seret di peramban desktop: tanpa ini yang terjadi
 *      bukan menggulir melainkan menyeret bayangan gambar ke luar jendela.
 */
const AMBANG = 6

export function useGeser(elRef) {
    let aktif = false, menggeser = false, baruGeser = false
    let mulaiX = 0, mulaiGulir = 0, pid = null

    function turun(e) {
        if (e.pointerType !== 'mouse' || e.button !== 0) return
        const el = elRef.value
        if (!el) return
        aktif = true
        menggeser = false
        mulaiX = e.clientX
        mulaiGulir = el.scrollLeft
        pid = e.pointerId
    }

    function gerak(e) {
        if (!aktif) return
        const el = elRef.value
        if (!el) return
        const dx = e.clientX - mulaiX
        if (!menggeser) {
            if (Math.abs(dx) < AMBANG) return
            menggeser = true
            try { el.setPointerCapture(pid) } catch (_) { /* peramban lawas */ }
            el.classList.add('sedang-geser')
        }
        el.scrollLeft = mulaiGulir - dx
        e.preventDefault()
    }

    function naik() {
        const el = elRef.value
        if (menggeser) {
            el?.classList.remove('sedang-geser')
            // Klik menyusul tepat setelah pointerup; bendera ini hidup selama
            // satu putaran saja supaya tidak ada klik lain yang ikut tertelan.
            baruGeser = true
            setTimeout(() => { baruGeser = false }, 0)
        }
        aktif = false
        menggeser = false
    }

    function klik(e) {
        if (!baruGeser) return
        e.preventDefault()
        e.stopPropagation()
    }

    function seret(e) { e.preventDefault() }

    function pasang(el) {
        el.addEventListener('pointerdown', turun)
        el.addEventListener('pointermove', gerak)
        el.addEventListener('pointerup', naik)
        el.addEventListener('pointercancel', naik)
        el.addEventListener('click', klik, true)
        el.addEventListener('dragstart', seret)
    }

    function lepas(el) {
        el.removeEventListener('pointerdown', turun)
        el.removeEventListener('pointermove', gerak)
        el.removeEventListener('pointerup', naik)
        el.removeEventListener('pointercancel', naik)
        el.removeEventListener('click', klik, true)
        el.removeEventListener('dragstart', seret)
    }

    /*
     * watch, BUKAN onMounted.
     *
     * Penggulir berita hidup di balik `v-if="item.length"`, dan beritanya
     * datang dari API sesudah komponen terpasang. Dengan onMounted, elRef
     * masih null saat itu dan pendengarnya tidak pernah terpasang: begitu
     * berita muncul, elemennya ada tapi mati. Gejalanya paling menyesatkan
     * karena di layar sentuh semuanya tetap bekerja — hanya seretan tetikus
     * yang diam-diam tidak pernah hidup.
     *
     * watch juga membereskan arah sebaliknya: saat v-if berbalik jadi false,
     * pendengar dilepas dari elemen yang akan dibuang.
     */
    const berhenti = watch(elRef, (baru, lama) => {
        if (lama) lepas(lama)
        if (baru) pasang(baru)
    }, { immediate: true, flush: 'post' })

    onBeforeUnmount(() => {
        berhenti()
        if (elRef.value) lepas(elRef.value)
    })
}

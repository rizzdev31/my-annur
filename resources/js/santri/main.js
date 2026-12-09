import { createApp } from 'vue'
import router from './router'
import App from './App.vue'
import '../../css/santri.css'

createApp(App).use(router).mount('#santri-app')

/* ══ Layar pembuka ═════════════════════════════════════════════════════════
   Markupnya ada di santri.blade.php supaya tergambar seketika; di sini
   hanya aturan KAPAN ia pergi.

   Tiga angka, tiga alasan berbeda:

   • MINIMUM 2200ms — layar pembuka yang berkelip 200ms lalu hilang lebih
     buruk daripada tidak ada sama sekali: yang terasa bukan sambutan, tapi
     kedipan. Ini juga panjang denyutnya, jadi batangnya selesai tepat saat
     layarnya pergi. Inilah satu-satunya angka yang mengubah berapa lama
     layarnya BENAR-BENAR terlihat pada pemakaian normal.

   • DIBUKA saat router siap, bukan saat waktu habis. Kalau aplikasinya siap
     di 300ms, pengguna tetap hanya menunggu 1,5 detik — bukan 5. Menahan
     orang di depan logo yang indah selama lima detik setiap kali membuka
     aplikasi adalah pajak harian, bukan desain.

   • BATAS ATAS 8000ms — jaring pengaman, BUKAN lama tampil. Angka ini
     hanya menjawab satu pertanyaan: kalau potongan rute gagal diunduh
     (sinyal pesantren naik-turun) sehingga router.isReady() tidak pernah
     selesai, berapa lama wali boleh terkurung sebelum dipaksa masuk.
     Dinaikkan dari 5 ke 8 detik: di jaringan lambat, 5 detik kadang belum
     cukup untuk bundel tiba, dan layar pembuka yang menyerah lebih dulu
     justru melempar wali ke halaman setengah jadi.                        */
const PEMBUKA_MIN = 2200
const PEMBUKA_BATAS = 8000

function tutupPembuka() {
    const el = document.getElementById('pembuka')
    if (!el || el.dataset.tutup) return
    el.dataset.tutup = '1'

    // performance.now() dihitung sejak halaman mulai dimuat, jadi sisanya
    // tidak perlu stopwatch sendiri.
    setTimeout(() => {
        el.classList.add('pembuka--pergi')
        el.addEventListener('transitionend', () => el.remove(), { once: true })
        // Transisi tidak selalu menyalakan transitionend (tab tersembunyi,
        // gerak dimatikan di tingkat sistem). Dibuang paksa setelahnya —
        // lapisan tak terlihat yang menutupi seluruh layar lebih berbahaya
        // daripada kehilangan animasinya.
        setTimeout(() => el.remove(), 700)
    }, Math.max(0, PEMBUKA_MIN - performance.now()))
}

router.isReady().then(tutupPembuka, tutupPembuka)
setTimeout(tutupPembuka, PEMBUKA_BATAS)

/* Yang sudah tidak sabar boleh lewat. Menahan orang yang jelas-jelas sudah
   siap memakai aplikasinya demi menyelesaikan animasi adalah mementingkan
   pertunjukan di atas orangnya. Satu ketukan = lewati sisa waktu minimum.
   Pola ini diambil dari aplikasi guru, yang sudah lebih dulu memakainya. */
document.getElementById('pembuka')?.addEventListener('pointerdown', () => {
    const el = document.getElementById('pembuka')
    if (!el) return
    el.dataset.tutup = '1'          // tandai selesai: tutupPembuka() berhenti di gerbangnya
    el.classList.add('pembuka--pergi')
    el.addEventListener('transitionend', () => el.remove(), { once: true })
    setTimeout(() => el.remove(), 700)
}, { once: true })

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/santri-sw.js', { scope: '/santri/' }).catch(() => {})
    })
}

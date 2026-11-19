import { createRouter, createWebHistory } from 'vue-router'
import { auth } from './store/auth'
import Login from './pages/Login.vue'
import Beranda from './pages/Beranda.vue'

const routes = [
    { path: '/login', name: 'login', component: Login, meta: { guest: true } },
    { path: '/', name: 'beranda', component: Beranda, meta: { title: 'Beranda' } },
    { path: '/absensi', name: 'absensi', component: () => import('./pages/Absensi.vue'), meta: { title: 'Laporan Pembelajaran' } },
    { path: '/tahfidz', name: 'tahfidz', component: () => import('./pages/Tahfidz.vue'), meta: { title: 'Tahfidz' } },
    { path: '/tahsin', name: 'tahsin', component: () => import('./pages/Tahsin.vue'), meta: { title: 'Tahsin' } },
    { path: '/controlling', name: 'controlling', component: () => import('./pages/Controlling.vue'), meta: { title: 'Kegiatan Pesantren' } },
    { path: '/izin', name: 'izin', component: () => import('./pages/Izin.vue'), meta: { title: 'Perizinan' } },
    { path: '/agenda', name: 'agenda', component: () => import('./pages/Agenda.vue'), meta: { title: 'Agenda Santri' } },
    { path: '/prestasi', name: 'prestasi', component: () => import('./pages/Prestasi.vue'), meta: { title: 'Prestasi Santri' } },
    { path: '/kesehatan', name: 'kesehatan', component: () => import('./pages/Kesehatan.vue'), meta: { title: 'Kesehatan' } },
    { path: '/keuangan', name: 'keuangan', component: () => import('./pages/Keuangan.vue'), meta: { title: 'Keuangan' } },
    { path: '/agent', name: 'agent', component: () => import('./pages/Agent.vue'), meta: { title: 'An Nur Agent' } },
    { path: '/akun', name: 'akun', component: () => import('./pages/Akun.vue'), meta: { title: 'Akun' } },
    { path: '/sertifikat/:jenis/:id', name: 'sertifikat', component: () => import('./pages/Sertifikat.vue'), meta: { title: 'Sertifikat', bare: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
]

// Halaman pratinjau desain HANYA ada saat pengembangan. `import.meta.env.DEV`
// bernilai false pada build produksi, jadi rutenya tidak pernah ikut terkirim
// ke server — pratinjau tidak boleh bisa dibuka wali santri.
if (import.meta.env.DEV) {
    routes.unshift({
        path: '/pratinjau',
        name: 'pratinjau',
        component: () => import('./pages/Pratinjau.vue'),
        // `bebas` = lewati pemeriksaan auth ke dua arah. Tidak memakai `guest`
        // karena rute guest justru dialihkan ke beranda bila sudah login,
        // sehingga pratinjaunya tidak bisa dibuka saat sedang masuk.
        meta: { title: 'Pratinjau Desain', bebas: true },
    })
}

const router = createRouter({ history: createWebHistory('/santri'), routes, scrollBehavior: () => ({ top: 0 }) })

router.beforeEach((to) => {
    if (to.meta.bebas) return true
    if (!to.meta.guest && !auth.isLoggedIn) return { name: 'login' }
    if (to.meta.guest && auth.isLoggedIn) return { name: 'beranda' }
    return true
})

export default router

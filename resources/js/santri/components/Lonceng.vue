<script setup>
/**
 * Lonceng notifikasi wali santri.
 *
 * Penjaringan, bukan push: push sungguhan butuh langganan Web Push yang
 * tabelnya (push_subscriptions) berkunci ke users.id, sedangkan wali bukan
 * user. Jadi di sini jumlah belum-terbaca dijaring tiap 45 detik — cukup
 * cepat untuk terasa langsung, cukup jarang untuk tidak membebani baterai.
 *
 * Penjaringan dihentikan saat tab disembunyikan: tidak ada gunanya menyapa
 * server untuk layar yang tidak dilihat siapa pun.
 */
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '../api'
import Ikon from './Ikon.vue'

const JEDA_MS = 45_000

const router = useRouter()
const buka = ref(false)
const memuat = ref(false)
const rows = ref([])
const belum = ref(0)
let pewaktu = null

async function ambilJumlah() {
    try { belum.value = (await api.get('/notifikasi/jumlah')).data.data.belum_dibaca ?? 0 }
    catch (_) { /* diamkan: lonceng tak boleh membuat halaman galat */ }
}

async function ambilDaftar() {
    memuat.value = true
    try {
        const d = (await api.get('/notifikasi')).data.data
        rows.value = d.rows ?? []
        belum.value = d.belum_dibaca ?? 0
    } catch (_) { /* diamkan */ } finally { memuat.value = false }
}

function jalankanJaring() {
    hentikanJaring()
    if (document.visibilityState !== 'visible') return
    pewaktu = setInterval(ambilJumlah, JEDA_MS)
}
function hentikanJaring() {
    if (pewaktu) { clearInterval(pewaktu); pewaktu = null }
}
function padaVisibilitas() {
    if (document.visibilityState === 'visible') { ambilJumlah(); jalankanJaring() }
    else hentikanJaring()
}

onMounted(() => {
    ambilJumlah()
    jalankanJaring()
    document.addEventListener('visibilitychange', padaVisibilitas)
})
onUnmounted(() => {
    hentikanJaring()
    document.removeEventListener('visibilitychange', padaVisibilitas)
})

function alih() {
    buka.value = !buka.value
    if (buka.value) ambilDaftar()
}

async function bukaNotif(n) {
    if (!n.dibaca) {
        n.dibaca = true
        belum.value = Math.max(0, belum.value - 1)
        try { await api.post(`/notifikasi/${n.id}/baca`) } catch (_) { /* biar saja */ }
    }
    buka.value = false
    if (n.data?.route) router.push(n.data.route)
}

async function bacaSemua() {
    rows.value.forEach((n) => { n.dibaca = true })
    belum.value = 0
    try { await api.post('/notifikasi/baca-semua') } catch (_) { /* biar saja */ }
}

/** Lencana tidak pernah menampilkan angka tiga digit. */
const lencana = computed(() => (belum.value > 9 ? '9+' : String(belum.value)))

// Hanya nama yang BENAR ADA di sprite: <use> ke id yang tidak ada
// menghasilkan kotak kosong tanpa galat apa pun, jadi salah tulis di sini
// tidak akan kelihatan sampai ada yang melaporkannya.
const IKON = { izin: 'clipboard-check', pengumuman: 'newspaper', tahfidz: 'book-marked' }
const ikonUntuk = (t) => IKON[t] || 'info'

function padaTombol(e) {
    if (e.key === 'Escape' && buka.value) buka.value = false
}
</script>

<template>
    <div class="lonceng" @keydown="padaTombol">
        <button type="button" class="lonceng-tombol" :aria-expanded="buka"
                :aria-label="belum ? `Notifikasi, ${belum} belum dibaca` : 'Notifikasi'"
                @click="alih">
            <Ikon nama="bell" />
            <span v-if="belum" class="lonceng-lencana" aria-hidden="true">{{ lencana }}</span>
        </button>

        <!-- Tudung penutup: ketuk di luar panel untuk menutupnya. Halaman di
             belakang tidak boleh bisa ditekan sementara panel terbuka. -->
        <div v-if="buka" class="tudung" @click="buka = false" aria-hidden="true"></div>

        <div v-if="buka" class="panel" role="dialog" aria-label="Notifikasi">
            <div class="panel-kepala">
                <p class="s-label">Notifikasi</p>
                <button v-if="belum" type="button" class="panel-aksi" @click="bacaSemua">
                    Tandai terbaca
                </button>
            </div>

            <div v-if="memuat" class="panel-keadaan">
                <span class="putar" aria-hidden="true"></span>
                <p class="ket">Memuat…</p>
            </div>

            <div v-else-if="!rows.length" class="panel-keadaan">
                <Ikon nama="bell" />
                <p class="ket">Belum ada notifikasi</p>
            </div>

            <ul v-else class="panel-daftar">
                <li v-for="n in rows" :key="n.id">
                    <button type="button" class="notif" :class="{ 'notif--baru': !n.dibaca }"
                            @click="bukaNotif(n)">
                        <span class="notif-ikon"><Ikon :nama="ikonUntuk(n.tipe)" /></span>
                        <span class="notif-isi">
                            <b>{{ n.judul }}</b>
                            <span class="notif-pesan">{{ n.pesan }}</span>
                            <span class="notif-waktu">{{ n.relatif }}</span>
                        </span>
                        <span v-if="!n.dibaca" class="notif-titik" aria-hidden="true"></span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>

<style scoped>
.lonceng { position: relative; flex: 0 0 auto; }

.lonceng-tombol {
    position: relative; width: 44px; height: 44px; margin-right: -10px;
    display: grid; place-items: center;
    /* Hantu, sepasang dengan tombol menu di kiri: di atas bidang berwarna,
       ikon telanjang lebih bersih daripada kotak kaca bertepi. */
    background: transparent; border: 0; border-radius: 50%;
    color: #fff;              /* <button> tidak mewarisi color */
    cursor: pointer;
    transition: background .18s var(--ease), transform .18s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.lonceng-tombol:active { background: rgba(255, 255, 255, .22); transform: scale(.92); }
.lonceng-tombol:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
.lonceng-tombol :deep(.ikon) { width: calc(var(--ikon) + 2px); height: calc(var(--ikon) + 2px); }
@media (hover: hover) and (pointer: fine) {
    .lonceng-tombol:hover { background: rgba(255, 255, 255, .16); }
}

.lonceng-lencana {
    position: absolute; top: -3px; right: -3px;
    min-width: 18px; height: 18px; padding: 0 4px;
    display: grid; place-items: center;
    border-radius: 999px;
    background: #FF3B30; color: #fff;
    font-size: 10px; font-weight: 800; line-height: 1;
    /* Cincin pemisah mengikuti warna bilah; nilai tetap akan terlihat
       sebagai garis salah warna begitu bilahnya berubah atau tema beralih. */
    border: 2px solid var(--lencana-tepi, var(--biru-madya));
    font-variant-numeric: tabular-nums;
}

.tudung { position: fixed; inset: 0; z-index: 60; }

.panel {
    position: absolute; z-index: 61; top: calc(100% + 8px); right: 2px;
    width: min(320px, calc(100vw - 32px));
    max-height: min(420px, 70vh); overflow-y: auto;
    border-radius: var(--s-r-lg);
    background: var(--s-surface);
    border: 1px solid var(--s-border);
    box-shadow: 0 20px 44px -20px rgba(4, 18, 80, .45);
    color: var(--s-text);
    animation: masuk .18s var(--ease);
}
@keyframes masuk { from { opacity: 0; transform: translateY(-6px); } }
@media (prefers-reduced-motion: reduce) { .panel { animation: none; } }

.panel-kepala {
    position: sticky; top: 0; z-index: 1;
    display: flex; align-items: center; justify-content: space-between;
    gap: var(--s3); padding: var(--s3) var(--s4);
    background: var(--s-surface);
    border-bottom: 1px solid var(--s-border);
}
.panel-kepala .s-label { margin: 0; color: var(--s-text-muted); }
.panel-aksi {
    min-height: 32px; padding: 0 10px;
    border: 0; border-radius: 999px; cursor: pointer;
    background: var(--lapis-isi); color: var(--s-primary);
    font: inherit; font-size: var(--f-label); font-weight: 700;
    -webkit-tap-highlight-color: transparent;
}

.panel-keadaan { padding: var(--s6) var(--s4); text-align: center; }
.panel-keadaan p { margin: var(--s2) 0 0; }
.panel-keadaan :deep(.ikon) { width: 22px; height: 22px; color: var(--s-text-muted); }

.panel-daftar { list-style: none; margin: 0; padding: 0; }
.panel-daftar li + li { border-top: 1px solid var(--s-border); }

.notif {
    display: grid; grid-template-columns: 30px 1fr 8px;
    align-items: start; gap: var(--s3);
    width: 100%; min-height: 44px; padding: var(--s3) var(--s4);
    background: none; border: 0; text-align: left; cursor: pointer;
    color: inherit; font: inherit;
    -webkit-tap-highlight-color: transparent; touch-action: manipulation;
}
.notif--baru { background: var(--lapis-isi); }
.notif:focus-visible { outline: 2px solid var(--s-primary); outline-offset: -2px; }
.notif-ikon {
    width: 30px; height: 30px; display: grid; place-items: center;
    border-radius: 10px; background: var(--s-surface-2); color: var(--s-primary);
}
.notif-ikon :deep(.ikon) { width: 15px; height: 15px; }
.notif-isi { min-width: 0; display: flex; flex-direction: column; gap: 1px; }
.notif-isi b { font-size: var(--f-kecil); font-weight: 700; }
.notif-pesan {
    font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.45;
    /* Pesan panjang dipotong tiga baris; isi penuhnya ada di halamannya. */
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
}
.notif-waktu { margin-top: 2px; font-size: var(--f-label); color: var(--s-text-muted); opacity: .85; }
.notif-titik { width: 8px; height: 8px; margin-top: 6px; border-radius: 50%; background: var(--s-primary); }

.putar {
    display: inline-block; width: 22px; height: 22px;
    border: 2px solid var(--lapis-tepi); border-top-color: var(--s-primary);
    border-radius: 50%; animation: putar .8s linear infinite;
}
@keyframes putar { to { transform: rotate(360deg); } }

.ket { margin: 4px 0 0; font-size: var(--f-label); color: var(--s-text-muted); line-height: 1.5; }
</style>

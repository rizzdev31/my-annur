<script setup>
/**
 * An Nur Agent — pratayang percakapan.
 *
 * Belum ada layanan AI di sistem ini: tidak ada endpoint, tidak ada kunci,
 * tidak ada model. Yang dibangun di sini PERAGAAN cara kerjanya, lalu
 * berhenti dan menyerahkan pemakai ke pintasan yang benar-benar jalan.
 *
 * ── Aturan yang dipegang peragaan ini ──────────────────────────────────────
 *
 * Jawaban agennya memakai DATA ASLI dari store — kelas, sekolah, program
 * Qur'an milik santri yang sedang masuk. Bukan angka karangan.
 *
 * Itu bukan sekadar kehati-hatian: peragaan yang menyebut "hafalan 7 juz"
 * pada santri yang belum sampai ke sana adalah catatan palsu di layar wali,
 * dan wali tidak punya cara membedakannya dari jawaban sungguhan. Untuk hal
 * yang datanya TIDAK dipegang halaman ini — rekap absensi, misalnya — agennya
 * menunjuk ke halaman yang memuatnya, bukan mengarang angkanya.
 *
 * Di atas utas ada lencana "Contoh percakapan" yang tidak bisa dilewatkan
 * mata, dan di ujungnya panel yang menyatakan fiturnya masih dibuat.
 *
 * Seluruh adegan dilewati saat prefers-reduced-motion: utasnya langsung utuh
 * dan panel penutupnya langsung ada. Tidak ada isi yang hanya bisa dicapai
 * lewat animasi.
 */
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { auth } from '../store/auth'
import Ikon from '../components/Ikon.vue'
import RobotAgent from '../components/RobotAgent.vue'

const router = useRouter()

const panggilan = computed(() => (auth.santri?.nama || 'Santri').split(' ')[0])

/* Adegan disusun dari data yang BENAR-BENAR dipegang store. Kalau sebuah
   ruas kosong, kalimatnya mundur ke bentuk yang tetap jujur — bukan ke
   nilai contoh yang terbaca sebagai fakta. */
const adegan = computed(() => {
    const s = auth.santri || {}
    const nama = panggilan.value
    const kelas = s.kelas ? `kelas ${s.kelas}` : 'kelasnya'
    const sekolah = s.sekolah || 'sekolahnya'
    const program = s.program || null

    const kenal = program
        ? `${nama} tercatat di ${kelas} ${sekolah}, dan mengikuti program ${program}.`
        : `${nama} tercatat di ${kelas} ${sekolah}.`

    return [
        { dari: 'wali', teks: `Assalamualaikum. Bagaimana perkembangan ${nama} di pesantren?` },
        { dari: 'agent', teks: `Waalaikumussalam warahmatullah, Bapak/Ibu. ${kenal}` },
        { dari: 'wali', teks: 'Alhamdulillah. Kalau kehadirannya bulan ini?' },
        { dari: 'agent', teks: 'Rekap kehadirannya saya ambil langsung dari absensi harian — nanti saya bacakan di sini, lengkap dengan hari yang izin atau sakit.' },
    ]
})

const tampil = ref([])        // pesan yang sudah muncul
const mengetik = ref(false)
const selesai = ref(false)

const laku = computed(() => {
    if (mengetik.value) return 'berpikir'
    if (tampil.value.length === 0) return 'melambai'
    return 'diam'
})

let jeda = []
const tunggu = (ms) => new Promise((r) => jeda.push(setTimeout(r, ms)))

function hentikan() {
    jeda.forEach(clearTimeout)
    jeda = []
}

const hematGerak = () =>
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true

async function mainkan() {
    hentikan()
    tampil.value = []
    mengetik.value = false
    selesai.value = false

    if (hematGerak()) {
        tampil.value = [...adegan.value]
        selesai.value = true
        return
    }

    await tunggu(900)
    for (const p of adegan.value) {
        if (p.dari === 'agent') {
            mengetik.value = true
            // Lama mengetik ikut panjang kalimat, dibatasi 1,1–2,2 detik:
            // balasan panjang yang muncul secepat balasan pendek terbaca
            // sebagai teks yang sudah disiapkan, bukan sebagai jawaban.
            await tunggu(Math.min(2200, 1100 + p.teks.length * 9))
            mengetik.value = false
        } else {
            await tunggu(700)
        }
        tampil.value = [...tampil.value, p]
        await tunggu(260)
    }
    await tunggu(700)
    selesai.value = true
}

onMounted(mainkan)
onBeforeUnmount(hentikan)   // pindah halaman di tengah adegan: timer ikut mati

const pintasan = [
    { label: 'Absen sekolah saya bulan ini', ikon: 'clipboard-check', rute: 'absensi' },
    { label: 'Absen pesantren saya', ikon: 'moon-star', rute: 'controlling' },
    { label: 'Progres hafalan saya', ikon: 'book-marked', rute: 'tahfidz' },
    { label: 'Level tahsin saya', ikon: 'book-open', rute: 'tahsin' },
    { label: 'Riwayat perizinan', ikon: 'file-text', rute: 'izin' },
    { label: 'Catatan kesehatan', ikon: 'heart-pulse', rute: 'kesehatan' },
]
</script>

<template>
    <div class="agent">

        <!-- ══ Kepala: maskot + identitas ══ -->
        <header class="kepala">
            <span class="panggung">
                <span class="aura" aria-hidden="true"></span>
                <RobotAgent :laku="laku" :ukuran="92" />
            </span>
            <h2 class="s-h2">An Nur Agent</h2>
            <p class="s-kecil">Asisten yang menjawab pertanyaan wali dari catatan
               pesantren — absensi, hafalan, tahsin, perizinan.</p>
        </header>

        <!-- ══ Peragaan percakapan ══ -->
        <section class="s-kartu panggung-utas" aria-label="Contoh percakapan">
            <p class="lencana"><Ikon nama="sparkles" /><span>Contoh percakapan</span></p>

            <div class="utas" aria-live="polite">
                <TransitionGroup name="gelembung">
                    <div v-for="(p, i) in tampil" :key="i" class="baris" :class="`baris--${p.dari}`">
                        <span v-if="p.dari === 'agent'" class="rupa" aria-hidden="true"><Ikon nama="bot" /></span>
                        <p class="gelembung">{{ p.teks }}</p>
                    </div>
                </TransitionGroup>

                <div v-if="mengetik" class="baris baris--agent">
                    <span class="rupa" aria-hidden="true"><Ikon nama="bot" /></span>
                    <p class="gelembung gelembung--ketik" aria-label="An Nur Agent sedang mengetik">
                        <i></i><i></i><i></i>
                    </p>
                </div>
            </div>
        </section>

        <!-- ══ Penutup: keadaan sebenarnya ══ -->
        <Transition name="naik">
            <section v-if="selesai" class="s-kartu tutup">
                <span class="tutup-ikon"><Ikon nama="hourglass" /></span>
                <div class="tutup-teks">
                    <p class="s-body-kuat">Fitur ini sedang dibuat</p>
                    <p class="s-kecil">Percakapan di atas peragaan cara kerjanya. Layanannya
                       belum tersambung, jadi untuk sekarang gunakan pintasan di bawah.</p>
                </div>
                <button type="button" class="ulang s-tap" @click="mainkan">
                    <Ikon nama="sparkles" /><span>Putar ulang</span>
                </button>
            </section>
        </Transition>

        <!-- ══ Yang sudah benar-benar jalan ══ -->
        <p class="s-label judul-kecil">Yang bisa dibuka sekarang</p>
        <div class="pintasan">
            <button v-for="p in pintasan" :key="p.rute" type="button" class="s-kartu baris-aksi"
                    @click="router.push({ name: p.rute })">
                <span class="aksi-ikon"><Ikon :nama="p.ikon" /></span>
                <span class="aksi-teks">{{ p.label }}</span>
                <span class="aksi-panah"><Ikon nama="chevron-right" /></span>
            </button>
        </div>
    </div>
</template>

<style scoped>
.agent { display: flex; flex-direction: column; gap: var(--s4); padding-bottom: var(--s6); }

/* ── Kepala ─────────────────────────────────────────────────────────────── */
.kepala { text-align: center; display: flex; flex-direction: column; align-items: center; gap: var(--s1); }
.panggung { position: relative; display: grid; place-items: center; margin-bottom: var(--s2); }
/* Aura hologram: cincin pelangi yang berputar pelan di belakang maskot.
   Blur-nya besar supaya ia jadi CAHAYA, bukan cakram berwarna. */
.aura {
    position: absolute; width: 124px; height: 124px; border-radius: 50%;
    background: conic-gradient(from 0deg,
        rgba(127, 227, 192, .55), rgba(76, 125, 240, .55),
        rgba(214, 176, 101, .5), rgba(127, 227, 192, .55));
    filter: blur(20px); opacity: .62;
    animation: aura-putar 9s linear infinite;
}
@keyframes aura-putar { to { transform: rotate(1turn); } }
.kepala h2 { margin: 0; color: var(--s-text); }
.kepala p { margin: 0; max-width: 34ch; color: var(--s-text-muted); }

/* ── Utas ───────────────────────────────────────────────────────────────── */
.panggung-utas { padding: var(--s4); }
.lencana {
    display: inline-flex; align-items: center; gap: 6px;
    margin: 0 0 var(--s3);
    padding: 4px 10px 4px 8px; border-radius: 999px;
    background: var(--lapis-isi); color: var(--s-primary);
    font-size: var(--f-label); font-weight: 700; letter-spacing: .02em;
}
.lencana :deep(.ikon) { width: 13px; height: 13px; }

/* Tinggi minimum: tanpa ini kartunya memuai tiap gelembung datang dan
   seluruh halaman di bawahnya ikut melompat empat kali. */
.utas { display: flex; flex-direction: column; gap: var(--s3); min-height: 232px; }
.baris { display: flex; align-items: flex-end; gap: var(--s2); max-width: 92%; }
.baris--wali { align-self: flex-end; flex-direction: row-reverse; }
.baris--agent { align-self: flex-start; }

.rupa {
    width: 26px; height: 26px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 50%;
    background: linear-gradient(145deg, var(--biru-muda), var(--biru-tua));
    color: #fff;
}
.rupa :deep(.ikon) { width: 15px; height: 15px; }

.gelembung {
    margin: 0; padding: 10px var(--s3);
    font-size: var(--f-sedang); line-height: 1.5;
    border-radius: 16px;
}
.baris--agent .gelembung {
    background: var(--s-surface-2); color: var(--s-text);
    border-bottom-left-radius: 5px;
}
.baris--wali .gelembung {
    background: var(--s-primary); color: var(--s-primary-ink);
    border-bottom-right-radius: 5px;
}

/* Tiga titik mengetik. */
.gelembung--ketik { display: flex; align-items: center; gap: 4px; padding: 14px var(--s3); }
.gelembung--ketik i {
    width: 6px; height: 6px; border-radius: 50%;
    background: var(--s-text-muted);
    animation: ketik 1.3s ease-in-out infinite;
}
.gelembung--ketik i:nth-child(2) { animation-delay: .18s; }
.gelembung--ketik i:nth-child(3) { animation-delay: .36s; }
@keyframes ketik {
    0%, 60%, 100% { transform: translateY(0); opacity: .45; }
    30%           { transform: translateY(-4px); opacity: 1; }
}

/* Gelembung masuk dari bawah — arah yang sama dengan percakapan tumbuh. */
.gelembung-enter-active { transition: opacity .28s var(--ease), transform .28s var(--ease); }
.gelembung-enter-from { opacity: 0; transform: translateY(10px) scale(.97); }

/* ── Penutup ────────────────────────────────────────────────────────────── */
.tutup {
    display: grid; grid-template-columns: 34px minmax(0, 1fr); gap: var(--s3);
    padding: var(--s4); align-items: start;
}
.tutup-ikon {
    width: 34px; height: 34px;
    display: grid; place-items: center; border-radius: 50%;
    background: var(--s-warn-soft); color: var(--s-warn-ink);
}
.tutup-ikon :deep(.ikon) { width: 18px; height: 18px; }
.tutup-teks p { margin: 0; color: var(--s-text); }
.tutup-teks .s-kecil { margin-top: 2px; color: var(--s-text-muted); }
.ulang {
    grid-column: 2; justify-self: start;
    display: inline-flex; align-items: center; gap: 6px;
    min-height: 40px; margin-top: var(--s2); padding: 0 var(--s3);
    border: 1px solid var(--kaca-tepi); border-radius: 999px;
    background: none; cursor: pointer;
    font: inherit; font-size: var(--f-kecil); font-weight: 700;
    color: var(--s-primary);
}
.ulang :deep(.ikon) { width: 15px; height: 15px; }
.naik-enter-active { transition: opacity .3s var(--ease), transform .3s var(--ease); }
.naik-enter-from { opacity: 0; transform: translateY(12px); }

/* ── Pintasan ───────────────────────────────────────────────────────────── */
.judul-kecil { margin: var(--s2) 0 calc(var(--s2) * -1); color: var(--s-text-muted); }
.pintasan { display: flex; flex-direction: column; gap: var(--s2); }
.baris-aksi {
    display: grid; grid-template-columns: 38px 1fr 18px;
    align-items: center; gap: var(--s3);
    min-height: 56px; padding: var(--s2) var(--s3);
    border: 1px solid var(--kaca-tepi);
    text-align: left; cursor: pointer;
    color: var(--s-text); font: inherit;
    transition: transform .15s var(--ease), box-shadow .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.baris-aksi:active { transform: scale(.99); }
@media (hover: hover) and (pointer: fine) {
    .baris-aksi:hover { box-shadow: var(--bayang-2), var(--kaca-kilau); }
}
.aksi-ikon {
    width: 38px; height: 38px;
    display: grid; place-items: center; border-radius: var(--s-r);
    background: var(--lapis-isi); color: var(--s-primary);
}
.aksi-teks { font-size: var(--f-sedang); font-weight: 600; }
.aksi-panah { color: var(--s-text-muted); opacity: .7; }
.aksi-panah :deep(.ikon) { width: 16px; height: 16px; }

@media (prefers-reduced-motion: reduce) {
    .aura { animation: none; }
    .gelembung--ketik i { animation: none; }
}
</style>

import { ref, computed, onUnmounted } from 'vue'

/**
 * Pengambilan lokasi GPS — SATU sumber untuk seluruh PWA guru.
 *
 * Dulu tiap halaman memanggil `getCurrentPosition` sendiri dengan
 * `{ enableHighAccuracy: true, timeout: 8000 }` dan langsung memakai apa pun
 * yang keluar. Dua akibatnya:
 *
 *  1. Posisi dari CACHE diterima sebagai hasil GPS. Satu HP pernah mengirim
 *     koordinat yang identik sampai 8 angka desimal — 15 kali selama dua bulan,
 *     meleset 734 m dari pesantren — sementara guru lain selalu mendapat
 *     koordinat baru di tiap absen (n absen = n koordinat unik).
 *  2. `coords.accuracy` dibuang. Fix ±5 m dan fix ±2 km dikirim sama saja,
 *     jadi tidak ada yang bisa membedakan absen sah dari tebakan jaringan.
 *
 * Yang dilakukan di sini:
 *  - `maximumAge: 0` → tolak cache.
 *  - MEMANTAU beberapa detik, bukan sekali tembak: fix pertama sering masih
 *    kasar (dari menara seluler/WiFi); GPS perlu waktu mengunci satelit.
 *    Yang disimpan selalu fix TERBAIK sejauh ini.
 *  - Berhenti lebih awal begitu akurasinya sudah bagus, supaya tidak
 *    membuat guru menunggu sia-sia.
 *  - Keadaan `kasar`: ada fix, tapi terlalu lebar untuk membuktikan kehadiran.
 *    Halaman WAJIB memperlakukan ini sebagai belum siap kirim.
 */

/** Sudah cukup presisi → berhenti memantau. */
export const AKURASI_BAIK = 50

/**
 * Akurasi terburuk yang masih boleh dikirim (meter).
 * WAJIB sama dengan `LokasiAbsensiService::AKURASI_MAKS_METER`. Kalau beda,
 * guru melihat "Lokasi terkunci" lalu ditolak server — atau sebaliknya,
 * dan itu jauh lebih membingungkan daripada ditolak sejak di layar.
 */
export const AKURASI_MAKS = 150

/** Waktu memberi GPS kesempatan mengunci. */
export const TUNGGU_MS = 20000

export function useLokasi() {
    const gps = ref('idle')      // idle | getting | ok | kasar | fail
    const pos = ref(null)        // { lat, lng } fix terbaik
    const akurasi = ref(null)    // meter; null = peramban tak melaporkannya
    let watchId = null
    let jagaWaktu = null

    function hentikan() {
        if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null }
        if (jagaWaktu !== null) { clearTimeout(jagaWaktu); jagaWaktu = null }
    }

    function selesai() {
        hentikan()
        if (!pos.value) { gps.value = 'fail'; return }
        // Akurasi null tetap diterima: jangan membuat guru tak bisa absen hanya
        // karena perambannya tidak melaporkan angka itu.
        gps.value = (akurasi.value === null || akurasi.value <= AKURASI_MAKS) ? 'ok' : 'kasar'
    }

    function minta() {
        if (!navigator.geolocation) { gps.value = 'fail'; return }
        hentikan()
        gps.value = 'getting'; pos.value = null; akurasi.value = null
        const mulai = Date.now()

        watchId = navigator.geolocation.watchPosition(
            (p) => {
                const acc = typeof p.coords.accuracy === 'number' ? p.coords.accuracy : null
                const lebihBaik = pos.value === null || akurasi.value === null
                    || (acc !== null && acc < akurasi.value)
                if (lebihBaik) {
                    pos.value = { lat: p.coords.latitude, lng: p.coords.longitude }
                    akurasi.value = acc
                }
                if (acc !== null && acc <= AKURASI_BAIK) { selesai(); return }
                if (Date.now() - mulai >= TUNGGU_MS) selesai()
            },
            () => { hentikan(); gps.value = 'fail' },
            { enableHighAccuracy: true, timeout: TUNGGU_MS, maximumAge: 0 },
        )

        // Jaring pengaman: HP dengan lokasi mati total tidak pernah memanggil
        // callback mana pun, jadi pemantauan tak akan menutup dirinya sendiri.
        jagaWaktu = setTimeout(() => { if (watchId !== null) selesai() }, TUNGGU_MS + 500)
    }

    const akurasiLabel = computed(() => {
        if (akurasi.value === null) return ''
        return akurasi.value >= 1000
            ? `±${(akurasi.value / 1000).toFixed(1)} km`
            : `±${Math.round(akurasi.value)} m`
    })

    /** Siap dikirim? `kasar` sengaja TIDAK siap. */
    const siap = computed(() => gps.value === 'ok')

    /** Lampirkan ke FormData (absensi harian pakai multipart karena ada foto). */
    function lampirkanKe(fd) {
        if (!pos.value) return
        fd.append('latitude', pos.value.lat)
        fd.append('longitude', pos.value.lng)
        if (akurasi.value !== null) fd.append('akurasi', Math.round(akurasi.value))
    }

    /** Bentuk objek untuk badan JSON. */
    function payload() {
        return {
            latitude: pos.value?.lat ?? null,
            longitude: pos.value?.lng ?? null,
            akurasi: akurasi.value === null ? null : Math.round(akurasi.value),
        }
    }

    onUnmounted(hentikan)

    return { gps, pos, akurasi, akurasiLabel, siap, minta, hentikan, lampirkanKe, payload }
}

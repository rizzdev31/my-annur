<script setup>
/**
 * An Nur Agent.
 *
 * Belum ada layanan AI di sistem ini — tidak ada endpoint, tidak ada kunci,
 * tidak ada model. Jadi yang dibangun di sini KERANGKANYA, dan kerangka itu
 * dibuat berguna sejak hari pertama:
 *
 *   · Pintasan cepat yang benar-benar membuka halaman nyata. Ini membuat
 *     layar Agent punya alasan untuk dibuka walau AI-nya belum ada.
 *   · Kolom tanya yang JUJUR dinonaktifkan, bukan kolom hidup yang diam saja
 *     saat ditekan. Kendali yang kelihatan bisa dipakai tapi tidak melakukan
 *     apa-apa adalah cacat, bukan tempat penampung.
 *
 * Begitu layanannya ada, yang berubah hanya `kirim()` dan sakelar `siap`.
 */
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { auth } from '../store/auth'
import Ikon from '../components/Ikon.vue'

const router = useRouter()

// Satu sakelar: ubah ke true begitu layanannya tersambung.
const siap = ref(false)

// WAJIB computed, bukan nilai sekali-baca: saat halaman ini dibuka langsung
// lewat URL, store-nya belum terisi dan sapaannya akan membeku di "Santri"
// walau namanya datang sedetik kemudian.
const panggilan = computed(() => (auth.santri?.nama || 'Santri').split(' ')[0])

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
        <div class="sapa">
            <span class="sapa-ikon"><Ikon nama="bot" /></span>
            <div>
                <h2 class="s-h2">Assalamualaikum, {{ panggilan }}</h2>
                <p class="s-kecil">Saya An Nur Agent. Pilih salah satu di bawah untuk
                   langsung membuka catatanmu.</p>
            </div>
        </div>

        <p class="s-label judul-kecil">Yang sering ditanya</p>
        <div class="pintasan">
            <button v-for="p in pintasan" :key="p.rute" type="button" class="s-kartu baris"
                    @click="router.push({ name: p.rute })">
                <span class="baris-ikon"><Ikon :nama="p.ikon" /></span>
                <span class="baris-teks">{{ p.label }}</span>
                <span class="baris-panah"><Ikon nama="chevron-right" /></span>
            </button>
        </div>

        <!-- Keadaan sebenarnya, bukan kolom hidup yang diam saat ditekan. -->
        <div v-if="!siap" class="s-kartu belum">
            <span class="belum-ikon"><Ikon nama="sparkles" /></span>
            <div>
                <p class="s-body-kuat">Tanya bebas belum aktif</p>
                <p class="s-kecil">Layanan percakapannya belum tersambung ke sistem.
                   Untuk sekarang gunakan pintasan di atas.</p>
            </div>
        </div>

        <div class="tanya" :class="{ 'tanya--mati': !siap }">
            <input type="text" :disabled="!siap"
                   :placeholder="siap ? 'Tanya apa saja…' : 'Belum tersedia'"
                   aria-label="Pertanyaan untuk An Nur Agent">
            <button type="button" class="kirim s-tap" :disabled="!siap" aria-label="Kirim pertanyaan">
                <Ikon nama="chevron-right" />
            </button>
        </div>
    </div>
</template>

<style scoped>
.agent { display: flex; flex-direction: column; gap: var(--s4); padding-bottom: var(--s6); }

.sapa { display: flex; gap: var(--s3); align-items: flex-start; }
.sapa-ikon {
    width: 46px; height: 46px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 16px;
    background: linear-gradient(145deg, var(--biru-muda) -20%, var(--biru-madya) 45%, var(--biru-tua) 100%);
    color: #fff;
    box-shadow: 0 8px 18px -8px rgba(1, 41, 171, .8);
}
.sapa-ikon :deep(.ikon) { width: 24px; height: 24px; }
.sapa h2 { margin: 0; color: var(--s-text); }
.sapa p { margin: 2px 0 0; color: var(--s-text-muted); }

.judul-kecil { margin: var(--s2) 0 calc(var(--s2) * -1); color: var(--s-text-muted); }

.pintasan { display: flex; flex-direction: column; gap: var(--s2); }
.baris {
    display: grid; grid-template-columns: 38px 1fr 18px;
    align-items: center; gap: var(--s3);
    min-height: 56px; padding: var(--s2) var(--s3);
    border: 1px solid var(--kaca-tepi);
    text-align: left; cursor: pointer;
    color: var(--s-text);
    font: inherit;
    transition: transform .15s var(--ease), box-shadow .2s var(--ease);
    -webkit-tap-highlight-color: transparent;
    touch-action: manipulation;
}
.baris:active { transform: scale(.99); }
@media (hover: hover) and (pointer: fine) {
    .baris:hover { box-shadow: var(--bayang-2), var(--kaca-kilau); }
}
.baris-ikon {
    width: 38px; height: 38px;
    display: grid; place-items: center; border-radius: var(--s-r);
    background: var(--lapis-isi); color: var(--s-primary);
}
.baris-teks { font-size: var(--f-sedang); font-weight: 600; }
.baris-panah { color: var(--s-text-muted); opacity: .7; }
.baris-panah :deep(.ikon) { width: 16px; height: 16px; }

.belum { display: flex; gap: var(--s3); padding: var(--s4); align-items: flex-start; }
.belum-ikon {
    width: 34px; height: 34px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 50%;
    background: var(--s-warn-soft); color: var(--s-warn-ink);
}
.belum-ikon :deep(.ikon) { width: 18px; height: 18px; }
.belum p { margin: 0; color: var(--s-text); }
.belum .s-kecil { margin-top: 2px; color: var(--s-text-muted); }

.tanya {
    display: flex; align-items: center; gap: var(--s2);
    background: var(--s-surface);
    border: 1px solid var(--s-border);
    border-radius: 999px;
    padding: 4px 4px 4px var(--s4);
}
.tanya input {
    flex: 1 1 auto; min-width: 0;
    min-height: 44px; border: 0; background: none;
    font: inherit; font-size: var(--f-sedang); color: var(--s-text);
}
.tanya input::placeholder { color: var(--s-text-dekor); }
.tanya input:focus { outline: none; }
.kirim {
    width: 44px; height: 44px; flex: 0 0 auto;
    display: grid; place-items: center;
    border: 0; border-radius: 50%;
    background: var(--s-primary); color: var(--s-primary-ink);
    cursor: pointer;
}
/* Aturan disabled-states: opasitas turun + kursor berubah + benar-benar
   tidak bisa ditekan. Kendali yang kelihatan hidup tapi diam itu cacat. */
.tanya--mati { opacity: .55; }
.tanya--mati input, .tanya--mati .kirim { cursor: not-allowed; }
</style>

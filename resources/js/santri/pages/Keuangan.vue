<script setup>
/**
 * Keuangan — modulnya BELUM ADA di basis data.
 *
 * Tidak ada tabel saldo, tagihan, maupun pembayaran di sistem ini. Halaman
 * ini sengaja tidak menampilkan angka apa pun: nol rupiah di layar keuangan
 * akan dibaca wali santri sebagai "tidak ada tagihan", dan itu keliru.
 * Yang ditampilkan keadaan sebenarnya, plus jalan keluar yang nyata.
 */
import { useRouter } from 'vue-router'
import Ikon from '../components/Ikon.vue'

const router = useRouter()
</script>

<template>
    <div class="kosong">
        <span class="kosong-ikon"><Ikon nama="wallet" /></span>
        <h2 class="s-h2">Keuangan belum tersedia</h2>
        <p class="s-body">Modul keuangan santri belum aktif di sistem. Begitu
           dibuka, rincian tagihan dan pembayaran akan muncul di halaman ini.</p>

        <div class="s-kartu catatan">
            <span class="catatan-ikon"><Ikon nama="info" /></span>
            <p class="s-kecil">Untuk urusan pembayaran, silakan hubungi bagian
               administrasi pesantren secara langsung.</p>
        </div>

        <button type="button" class="tombol s-tap" @click="router.push({ name: 'beranda' })">
            Kembali ke Beranda
        </button>
    </div>
</template>

<style scoped>
.kosong {
    display: flex; flex-direction: column; align-items: center;
    text-align: center; gap: var(--s3);
    padding: var(--s8) var(--s2) var(--s6);
}
.kosong-ikon {
    width: 64px; height: 64px;
    display: grid; place-items: center; border-radius: 22px;
    background: var(--lapis-isi); color: var(--s-primary);
    box-shadow: inset 0 0 0 1px var(--lapis-tepi);
}
.kosong-ikon :deep(.ikon) { width: 30px; height: 30px; }
.kosong h2 { margin: var(--s2) 0 0; color: var(--s-text); }
.kosong > p { margin: 0; max-width: 32ch; color: var(--s-text-muted); }

.catatan {
    display: flex; gap: var(--s3); align-items: flex-start;
    text-align: left; padding: var(--s4); margin-top: var(--s2);
}
.catatan-ikon {
    width: 30px; height: 30px; flex: 0 0 auto;
    display: grid; place-items: center; border-radius: 50%;
    background: var(--s-info-soft); color: var(--s-info-ink);
}
.catatan-ikon :deep(.ikon) { width: 17px; height: 17px; }
.catatan p { margin: 0; color: var(--s-text-muted); }

.tombol {
    margin-top: var(--s2); padding: 0 var(--s6);
    border: 0; border-radius: 999px;
    background: var(--s-primary); color: var(--s-primary-ink);
    font: inherit; font-size: var(--f-sedang); font-weight: 700;
    cursor: pointer;
    -webkit-tap-highlight-color: transparent;
}
.tombol:active { transform: scale(.98); }
</style>

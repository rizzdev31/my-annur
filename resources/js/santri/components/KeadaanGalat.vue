<script setup>
/**
 * Keadaan GALAT — yang paling penting dan sebelumnya TIDAK ADA.
 *
 * Seluruh halaman santri memakai `catch (_) {}`: galat ditelan, lalu layar
 * tampil kosong. Bagi wali, "gagal memuat" dan "anak saya tidak punya data"
 * terlihat persis sama — dan kesimpulan yang diambilnya yang kedua.
 * Karena itu galat harus punya tampilan sendiri, beserta tombol coba lagi.
 */
defineProps({
    pesan: { type: String, default: 'Data gagal dimuat.' },
})
defineEmits(['ulangi'])
</script>

<template>
    <div class="s-kartu px-5 py-8 text-center">
        <div class="w-12 h-12 mx-auto rounded-2xl grid place-items-center mb-3"
            :style="{ background: 'var(--s-danger-soft)' }">
            <svg class="w-6 h-6" :style="{ color: 'var(--s-danger-ink)' }" fill="none"
                viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round"
                    d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z" />
            </svg>
        </div>
        <p class="s-body-kuat" style="color: var(--s-text)">Gagal memuat data</p>
        <p class="s-kecil mt-1 max-w-[280px] mx-auto" style="color: var(--s-text-muted)">
            {{ pesan }} Ini masalah koneksi atau server — bukan berarti data anak Anda tidak ada.
        </p>
        <button @click="$emit('ulangi')"
            class="s-tap mt-4 px-5 rounded-xl s-body-kuat active:scale-95 transition"
            :style="{ background: 'var(--s-primary)', color: 'var(--s-primary-ink)' }">
            Coba lagi
        </button>
    </div>
</template>

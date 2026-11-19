import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'
import path from 'path'

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/js/app.js',       // Admin (Inertia)
                'resources/js/guru/main.js',  // Guru mobile-web (PWA SPA)
                'resources/js/santri/main.js', // Santri/Wali portal (PWA SPA)
                'resources/css/tamu.css',     // Buku tamu publik (hanya CSS, tanpa bundel admin)
            ],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'resources/js'),
        },
    },

    server: {
        watch: {
            /**
             * Di Windows, pengawas berkas bawaan Vite sering MELEWATKAN tulisan
             * yang mengganti berkas utuh (hasil skrip, generator, git checkout,
             * atau penyuntingan lewat perkakas) — ia hanya andal untuk suntingan
             * di tempat dari editor. Gejalanya menyesatkan: sumbernya sudah
             * berubah, tapi Vite tetap menyajikan modul lama, sehingga memuat
             * ulang halaman "tidak mengubah apa-apa" dan orang menyangka
             * Laravel-nya yang bermasalah.
             *
             * Polling menutup celah itu. 400ms cukup responsif dan bebannya
             * ringan; naikkan intervalnya kalau kipas terdengar bekerja.
             */
            usePolling: true,
            interval: 400,
        },
    },
})
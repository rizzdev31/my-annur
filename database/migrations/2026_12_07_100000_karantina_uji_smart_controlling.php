<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T0 — Mode karantina pengujian Smart Controlling (absensi kegiatan santri).
 *
 * Fitur absensi kegiatan dikerjakan langsung di atas produksi tanpa pernah diuji,
 * jadi harus ada cara menyatakan "baris ini hasil uji coba" supaya bisa dibuang
 * tanpa menyentuh data asli, dan supaya selama diuji ia tidak pernah:
 *   • terkirim sebagai WA ke wali,
 *   • terkirim ke RamahAnak,
 *   • terbaca di PWA wali / rekap admin / dashboard.
 *
 * `controlling_periode.is_uji` adalah SUMBER KEBENARANNYA. Nilainya DISTEMPEL
 * TURUN ke tiap baris `controlling_absensi` saat baris itu dibuat — disengaja
 * didenormalisasi, supaya baris tetap tahu asalnya walau flag periodenya diubah
 * belakangan. Tanpa stempel itu, "bersihkan data uji" akan ikut menghapus data
 * sungguhan begitu periodenya dialihkan menjadi non-uji.
 *
 * Aditif & aman: kedua kolom default false, jadi semua baris yang sudah ada
 * (saat migrasi ini dibuat: nol baris) terbaca sebagai data sungguhan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('controlling_periode', function (Blueprint $t) {
            $t->boolean('is_uji')->default(false)->after('is_aktif');
        });

        Schema::table('controlling_absensi', function (Blueprint $t) {
            $t->boolean('is_uji')->default(false)->after('dikirim_outbox');
            // Hampir setiap pembaca menyaring kolom ini, dan pembersih data uji
            // mencarinya langsung — tanpa indeks, penyaringnya memindai tabel.
            $t->index(['is_uji', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::table('controlling_absensi', function (Blueprint $t) {
            $t->dropIndex(['is_uji', 'tanggal']);
            $t->dropColumn('is_uji');
        });

        Schema::table('controlling_periode', function (Blueprint $t) {
            $t->dropColumn('is_uji');
        });
    }
};

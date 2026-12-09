<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * T4 — masa berlaku jadwal kegiatan.
 * T5 — hari libur yang berarti SANTRI PULANG.
 *
 * ── T4 ────────────────────────────────────────────────────────────────────
 * Jam kegiatan bergeser (Ramadhan, pekan ujian) dan pergeserannya berlaku
 * untuk SEBAGIAN bulan. Tanpa masa berlaku, satu-satunya cara mengubahnya
 * adalah menghapus barisnya — dan itu menghapus riwayat sesi yang menggantung
 * padanya (FK cascade). Polanya meniru `jadwal_mengajar.berlaku_dari/sampai`
 * yang sudah dipakai sesi ujian sekolah.
 *
 * ── T5 ────────────────────────────────────────────────────────────────────
 * `hari_libur` dibaca ~20 tempat, termasuk hari kerja penggajian, dan
 * sumbernya bercampur: libur NASIONAL tidak memulangkan santri — mereka tetap
 * di pesantren dan tetap sholat jamaah. Dulu `autoAlpha()` melewatkan hari
 * bila ada baris libur aktif APA PUN, sehingga absensi kegiatan hilang tanpa
 * jejak pada setiap tanggal merah.
 *
 * `libur_santri` memisahkan dua hal yang selama ini tertukar:
 *   • libur yang mengubah gaji/absen tendik  → kolom lama, tidak disentuh;
 *   • libur yang membuat santri TIDAK ADA di pesantren → kolom ini.
 *
 * Nilai awal diturunkan dari `sumber`: 'pesantren' → true (libur semester,
 * santri pulang), 'nasional' & 'darurat' → false. Darurat dengan sengaja
 * false: banjir atau kabut asap belum tentu memulangkan santri, dan menebak
 * di sini berarti kegiatan sebulan hilang tanpa ada yang menyadarinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('controlling_jadwal', function (Blueprint $t) {
            $t->date('berlaku_dari')->nullable()->after('is_aktif');
            $t->date('berlaku_sampai')->nullable()->after('berlaku_dari');
            $t->index(['berlaku_dari', 'berlaku_sampai']);
        });

        Schema::table('hari_libur', function (Blueprint $t) {
            $t->boolean('libur_santri')->default(false)->after('sumber');
            $t->index('libur_santri');
        });

        DB::table('hari_libur')->where('sumber', 'pesantren')->update(['libur_santri' => true]);
    }

    public function down(): void
    {
        Schema::table('hari_libur', function (Blueprint $t) {
            $t->dropIndex(['libur_santri']);
            $t->dropColumn('libur_santri');
        });

        Schema::table('controlling_jadwal', function (Blueprint $t) {
            $t->dropIndex(['berlaku_dari', 'berlaku_sampai']);
            $t->dropColumn(['berlaku_dari', 'berlaku_sampai']);
        });
    }
};

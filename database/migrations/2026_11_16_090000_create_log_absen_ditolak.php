<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak percobaan absen mengajar yang DITOLAK.
 *
 * Alasannya konkret. Saat guru mengeluh "batas pengisian terlalu cepat"
 * (16 Nov 2026), seluruh basis data tidak bisa menjawabnya: percobaan yang
 * ditolak tidak meninggalkan apa pun, sehingga sesi yang gurunya terlambat
 * membuka aplikasi berbentuk PERSIS SAMA dengan sesi yang memang tidak
 * terjadi. Lima pengukuran berbeda hanya bisa menyimpulkan "tidak terlihat".
 *
 * Yang dicatat hanya metadata waktu — tidak ada materi, foto, atau isi
 * jurnal. Tujuannya menghitung, bukan menyimpan pekerjaan yang gagal.
 *
 * Sengaja TANPA foreign key ke jadwal_mengajar: jadwal bisa dihapus/diganti
 * tiap tahun ajaran, dan jejak keluhan tidak boleh ikut hilang bersamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('log_absen_ditolak')) {
            return;
        }

        Schema::create('log_absen_ditolak', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenaga_pendidik_id')->constrained('tenaga_pendidik')->cascadeOnDelete();
            $t->unsignedBigInteger('jadwal_mengajar_id')->nullable();
            $t->date('tanggal');

            // terlalu_awal   : jendela belum buka (jam_mulai - 15)
            // sudah_ditandai : scheduler sudah menandai tidak_terlaksana lebih
            //                  dulu, lalu penjaga duplikat menolak guru dengan
            //                  pesan "Anda sudah melakukan absen" — padahal
            //                  bukan dia yang melakukannya
            // sudah_absen    : memang sudah pernah diabsen orang
            $t->enum('sebab', ['terlalu_awal', 'sudah_ditandai', 'sudah_absen']);

            $t->time('jam_mulai')->nullable();
            $t->time('jam_selesai')->nullable();
            $t->timestamp('dicoba_pada');
            // Menit dari batas yang dilanggar. Negatif = sebelum jendela buka.
            $t->integer('selisih_menit')->nullable();
            $t->timestamps();

            $t->index(['tanggal', 'sebab']);
            $t->index('tenaga_pendidik_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_absen_ditolak');
    }
};

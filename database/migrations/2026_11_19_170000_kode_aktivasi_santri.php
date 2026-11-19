<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode aktivasi/reset akun wali — diterbitkan admin, bukan ditebak.
 *
 * ── Kenapa ini ada ──────────────────────────────────────────────────────
 * Aktivasi portal wali sebelumnya memakai NISN + TANGGAL LAHIR. Ketiga
 * kelemahannya saling menguatkan:
 *
 *  1. NISN bukan rahasia — tercetak di kartu santri, daftar kelas, kartu
 *     ujian, dan bahkan ditampilkan di dalam PWA itu sendiri.
 *  2. Tanggal lahir diketahui teman sekelas, dan ruangnya hanya ~2.500
 *     kemungkinan untuk santri usia 12–18.
 *  3. Pintu aktivasi TIDAK punya pembatasan laju sama sekali, sementara
 *     login dan OTP punya.
 *
 * Lebih buruk lagi: aktivasi menimpa password tanpa memeriksa apakah akun
 * sudah aktif, sehingga tebakan yang berhasil bukan cuma membuka akun baru
 * — ia MEREBUT akun wali yang sudah berjalan, diam-diam.
 *
 * ── Kenapa kode, bukan OTP WhatsApp ─────────────────────────────────────
 * Tidak satu pun dari 168 santri aktif punya nomor WhatsApp tersimpan
 * (terukur 19 Nov 2026), jadi jalur OTP memang mati sejak awal. Kode
 * diterbitkan admin dan diserahkan langsung — satu-satunya jalur yang
 * benar-benar bisa jalan, sekaligus yang paling bisa dipertanggungjawabkan
 * karena ada jejak siapa menerbitkan untuk siapa.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('kode_aktivasi_santri')) {
            return;
        }

        Schema::create('kode_aktivasi_santri', function (Blueprint $t) {
            $t->id();
            $t->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();

            // aktivasi : membuat password pertama kali
            // reset    : mengganti password akun yang sudah aktif
            $t->string('tipe', 10)->default('aktivasi');

            // DI-HASH, tidak pernah disimpan apa adanya. Bocornya basis data
            // tidak boleh berarti bocornya seluruh akun wali — dan admin pun
            // tidak bisa mengintip kode yang sudah terbit, hanya menerbitkan
            // yang baru.
            $t->string('kode_hash', 255);
            // Empat huruf pertama, untuk mencocokkan slip yang tercecer tanpa
            // membuka kodenya ("yang berawalan K7P2…").
            $t->string('petunjuk', 8)->nullable();

            $t->timestamp('berlaku_sampai');
            $t->timestamp('dipakai_pada')->nullable();
            $t->string('dipakai_dari_ip', 45)->nullable();
            $t->timestamp('dicabut_pada')->nullable();

            $t->foreignId('diterbitkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            $t->index(['santri_id', 'tipe']);
            $t->index('berlaku_sampai');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kode_aktivasi_santri');
    }
};

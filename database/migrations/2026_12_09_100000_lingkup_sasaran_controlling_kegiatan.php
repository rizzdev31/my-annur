<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T1 — Lingkup (putra/putri) & sasaran peserta kegiatan santri.
 *
 * Sampai sekarang Smart Controlling tidak punya konsep PESERTA: siapa pun yang
 * aktif dianggap wajib hadir di setiap kegiatan. Padahal kegiatan putra dan
 * putri beda tempat, beda waktu, beda petugas (K1) — tanpa lingkup, absensi
 * asrama putri akan menagih kehadiran santri putra.
 *
 * LINGKUP DITURUNKAN DARI `santri.jenis_kelamin`, BUKAN DARI KELAS. Kelas SMP
 * sudah terpisah putra/putri, tapi kelas X/XI/XII CAMPUR (terukur 7 Des 2026:
 * X = 8L/6P, XI = 6L/11P, XII = 9L/6P). Menurunkan lingkup dari kelas berarti
 * 23 santri putra ikut tertagih di kegiatan asrama putri.
 *
 * `sasaran` + `sasaran_nilai` hanya PENYEMPIT DI DALAM lingkup (mis. "kajian
 * Ahad, putra, SMA saja"), bukan penggantinya. Penerjemahannya satu pintu:
 * ControllingPesertaService, yang meneruskan jenjang/kelas ke
 * SasaranSantriService supaya aturan jenjang tidak punya dua salinan.
 *
 * Aditif & aman: nilai bawaan `semua` membuat seluruh baris yang sudah ada
 * (saat migrasi ini dibuat: nol baris) berperilaku persis seperti sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('controlling_kegiatan', function (Blueprint $t) {
            $t->enum('lingkup', ['putra', 'putri', 'semua'])->default('semua')->after('jenis');

            // Judul form petugas, mis. "Masjid Putri". Bukan sekadar hiasan:
            // petugas yang membuka HP di tempat yang salah harus langsung sadar.
            $t->string('tempat')->nullable()->after('lingkup');

            $t->enum('sasaran', ['semua', 'jenjang', 'kelas', 'program'])->default('semua')->after('tempat');

            // Isi sasaran: ['smp','ma'] / [kelas_id...] / ['tahsin','tahfidz'].
            // JSON karena ketiganya berbeda bentuk dan hanya dibaca satu service.
            $t->json('sasaran_nilai')->nullable()->after('sasaran');

            $t->index('lingkup');
        });
    }

    public function down(): void
    {
        Schema::table('controlling_kegiatan', function (Blueprint $t) {
            $t->dropIndex(['lingkup']);
            $t->dropColumn(['lingkup', 'tempat', 'sasaran', 'sasaran_nilai']);
        });
    }
};

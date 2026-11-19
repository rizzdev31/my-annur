<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda Santri — kegiatan yang mengundang KEHADIRAN WALI, dicatat lewat
 * pemindaian QR di akun wali masing-masing.
 *
 * Dua bentuk, satu mesin:
 *
 *   undangan     — wali datang, dipindai SEKALI. Untuk wisuda, rapat wali,
 *                  pengajian, dan sejenisnya.
 *   penjengukan  — wali MENJEMPUT santri lalu MENGEMBALIKANNYA. Dipindai
 *                  DUA kali: saat menjemput dan saat mengembalikan. Lewat
 *                  dari `batas_kembali`, selisihnya dicatat sebagai telat.
 *
 * Dibuat satu tabel, bukan dua, karena selain jumlah pemindaian seluruh
 * alurnya identik: sasaran, undangan, token, rekap, penutupan. Memisahkannya
 * berarti dua layar admin, dua rekap, dan dua tempat memperbaiki bug yang
 * sama — pola yang sudah menyusahkan proyek ini di tempat lain (payload
 * sertifikat tersalin empat kali dan menyimpang).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agenda')) {
            Schema::create('agenda', function (Blueprint $t) {
                $t->id();
                $t->string('judul', 150);
                $t->string('jenis', 15)->default('undangan');   // undangan | penjengukan
                $t->text('deskripsi')->nullable();
                $t->string('lokasi', 150)->nullable();

                $t->date('tanggal');
                $t->time('jam_mulai')->nullable();
                $t->time('jam_selesai')->nullable();

                // Hanya dipakai jenis 'penjengukan'. Santri yang dikembalikan
                // setelah jam ini dihitung telat, dan selisihnya disimpan di
                // agenda_peserta.terlambat_menit.
                $t->time('batas_kembali')->nullable();
                // Penjengukan yang tidak mengharuskan kembali di hari yang
                // sama (mis. pulang kampung): cukup satu pemindaian.
                $t->boolean('wajib_kembali')->default(true);

                // draf → terbit → selesai. 'batal' menghentikan tanpa menghapus
                // jejak, karena peserta mungkin sudah terlanjur dipindai.
                $t->string('status', 10)->default('draf');
                $t->timestamp('terbit_pada')->nullable();
                $t->timestamp('ditutup_pada')->nullable();

                $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();

                $t->index(['status', 'tanggal']);
            });
        }

        // Aturan sasaran — SIAPA yang diundang, disimpan sebagai aturan.
        if (!Schema::hasTable('agenda_sasaran')) {
            Schema::create('agenda_sasaran', function (Blueprint $t) {
                $t->id();
                $t->foreignId('agenda_id')->constrained('agenda')->cascadeOnDelete();
                $t->string('tipe', 10);   // semua | santri | kelas | jenjang
                $t->foreignId('santri_id')->nullable()->constrained('santri')->cascadeOnDelete();
                $t->foreignId('kelas_id')->nullable()->constrained('kelas')->cascadeOnDelete();
                $t->string('jenjang', 5)->nullable();
                $t->timestamps();

                $t->index(['agenda_id', 'tipe']);
            });
        }

        /**
         * Peserta — hasil aturan sasaran yang SUDAH DIWUJUDKAN jadi baris.
         *
         * Berbeda dengan pengumuman yang sasarannya dinilai saat dibaca,
         * agenda harus diwujudkan saat terbit: tiap peserta butuh token QR
         * sendiri dan menyimpan keadaannya. Kalau dinilai ulang tiap saat,
         * santri yang pindah kelas di tengah agenda akan kehilangan tokennya
         * — dan bersamanya hilang pula catatan bahwa walinya sudah datang.
         */
        if (!Schema::hasTable('agenda_peserta')) {
            Schema::create('agenda_peserta', function (Blueprint $t) {
                $t->id();
                $t->foreignId('agenda_id')->constrained('agenda')->cascadeOnDelete();
                $t->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();

                // Isi QR di akun wali. Acak, bukan turunan id: token yang bisa
                // ditebak berarti kehadiran orang lain bisa dicatatkan.
                $t->string('token', 32)->unique();

                // diundang → hadir (undangan)
                // diundang → dijemput → kembali (penjengukan)
                // tidak_hadir ditetapkan saat agenda ditutup.
                $t->string('status', 12)->default('diundang');

                $t->timestamp('waktu_hadir')->nullable();
                $t->timestamp('waktu_jemput')->nullable();
                $t->timestamp('waktu_kembali')->nullable();
                $t->integer('terlambat_menit')->nullable();

                // Siapa yang menjemput — sering bukan wali utama (paman, kakak).
                $t->string('penjemput_nama', 100)->nullable();
                $t->string('penjemput_hubungan', 40)->nullable();
                $t->string('catatan', 255)->nullable();

                $t->foreignId('dipindai_oleh')->nullable()->constrained('users')->nullOnDelete();

                // Izin pembelajaran yang terbit otomatis saat santri dijemput.
                // Disimpan agar bisa dicabut bila pemindaian dibatalkan, dan
                // agar jelas izin itu lahir dari agenda, bukan diajukan wali.
                $t->foreignId('izin_santri_id')->nullable()->constrained('izin_santri')->nullOnDelete();

                $t->timestamps();

                // Satu santri satu baris per agenda — dijaga DB, bukan hanya
                // kode: penerbitan ulang agenda tidak boleh menggandakan
                // peserta beserta tokennya.
                $t->unique(['agenda_id', 'santri_id']);
                $t->index(['agenda_id', 'status']);
            });
        }

        // Guru yang DITUGASKAN memindai agenda ini. Hak memindai menempel pada
        // penugasan, bukan pada jabatan — supaya penjengukan di gerbang bisa
        // dijaga siapa pun yang ditunjuk hari itu.
        if (!Schema::hasTable('agenda_petugas')) {
            Schema::create('agenda_petugas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('agenda_id')->constrained('agenda')->cascadeOnDelete();
                $t->foreignId('tenaga_pendidik_id')->constrained('tenaga_pendidik')->cascadeOnDelete();
                $t->timestamps();

                $t->unique(['agenda_id', 'tenaga_pendidik_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agenda_petugas');
        Schema::dropIfExists('agenda_peserta');
        Schema::dropIfExists('agenda_sasaran');
        Schema::dropIfExists('agenda');
    }
};

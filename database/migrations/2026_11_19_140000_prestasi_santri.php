<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prestasi Santri — catatan penghargaan yang benar-benar diraih.
 *
 * ── Kenapa tabel ini baru ada sekarang ──────────────────────────────────
 * PWA santri sudah lama punya bagian berjudul "Prestasi Santri", tetapi
 * isinya Juz / Tasmi' / Level Tahsin — kemajuan Qur'an yang diberi judul
 * prestasi. Di seluruh basis data tidak ada satu pun tabel prestasi, jadi
 * angkanya bukan "kurang sesuai": memang tidak pernah ada yang dihitung.
 *
 * ── Satu prestasi, banyak santri ────────────────────────────────────────
 * Juara tim futsal dan juara pidato perorangan disimpan dengan bentuk yang
 * SAMA; perorangan hanyalah tim beranggota satu. Tanpa itu, prestasi tim
 * harus diketik ulang per anggota beserta fotonya — dan begitu salah satu
 * salinan disunting, riwayat lomba yang sama mulai berbeda-beda isinya.
 *
 * Fotonya pun ikut satu kali unggah untuk seluruh anggota.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('prestasi')) {
            Schema::create('prestasi', function (Blueprint $t) {
                $t->id();
                $t->string('judul', 180);
                $t->text('deskripsi')->nullable();

                // akademik | tahfidz | olahraga | seni | keagamaan | bahasa | lainnya
                $t->string('kategori', 20)->default('lainnya');
                // pesantren | kecamatan | kabupaten | provinsi | nasional | internasional
                $t->string('tingkat', 20)->default('pesantren');
                // juara_1..3 | harapan_1..3 | finalis | peserta | penghargaan
                $t->string('peringkat', 20)->default('juara_1');

                $t->string('penyelenggara', 150)->nullable();
                $t->string('tempat', 150)->nullable();
                $t->date('tanggal');

                // Satu pindaian sertifikat per prestasi (gambar atau PDF).
                $t->string('sertifikat', 255)->nullable();
                $t->string('sertifikat_nama', 255)->nullable();

                // Siapa yang mencatat, dan dari pintu mana. Dipakai layar
                // admin untuk memisahkan catatan guru dari catatan admin
                // tanpa harus menebak dari namanya.
                $t->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
                $t->string('sumber', 10)->default('admin');   // admin | guru

                $t->timestamps();

                $t->index(['tanggal', 'kategori']);
                $t->index('tingkat');
            });
        }

        if (!Schema::hasTable('prestasi_santri')) {
            Schema::create('prestasi_santri', function (Blueprint $t) {
                $t->id();
                $t->foreignId('prestasi_id')->constrained('prestasi')->cascadeOnDelete();
                $t->foreignId('santri_id')->constrained('santri')->cascadeOnDelete();
                // Peran di dalam tim, mis. "Kapten", "Vokal". Kosong untuk
                // prestasi perorangan.
                $t->string('peran', 60)->nullable();
                $t->timestamps();

                // Dijaga DB, bukan hanya kode: menyunting peserta prestasi
                // tidak boleh bisa memasukkan santri yang sama dua kali dan
                // membuat hitungan prestasinya menggelembung.
                $t->unique(['prestasi_id', 'santri_id']);
                $t->index('santri_id');
            });
        }

        if (!Schema::hasTable('prestasi_foto')) {
            Schema::create('prestasi_foto', function (Blueprint $t) {
                $t->id();
                $t->foreignId('prestasi_id')->constrained('prestasi')->cascadeOnDelete();
                $t->string('path', 255);
                $t->unsignedSmallInteger('urutan')->default(0);
                $t->timestamps();

                $t->index(['prestasi_id', 'urutan']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('prestasi_foto');
        Schema::dropIfExists('prestasi_santri');
        Schema::dropIfExists('prestasi');
    }
};
